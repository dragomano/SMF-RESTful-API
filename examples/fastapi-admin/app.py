import hmac
import os
import secrets
import time
from contextlib import asynccontextmanager
from enum import StrEnum
from pathlib import Path
from typing import Annotated

import httpx
from fastapi import APIRouter, Depends, FastAPI, HTTPException, Request, Response
from fastapi import Path as PathParam
from fastapi import Query, status
from fastapi.responses import JSONResponse
from fastapi.staticfiles import StaticFiles
from pydantic import BaseModel
from starlette.middleware.trustedhost import TrustedHostMiddleware

COOKIE = "smf_fastapi_session"
SESSION_AGE = 8 * 60 * 60
ResourceId = Annotated[int, PathParam(gt=0)]


class Resource(StrEnum):
    MEMBERS = "members"
    GROUPS = "groups"
    CATEGORIES = "categories"
    BOARDS = "boards"
    TOPICS = "topics"


class Credentials(BaseModel):
    password: str


@asynccontextmanager
async def lifespan(app: FastAPI):
    app.state.signing_key = secrets.token_bytes(32)
    app.state.password = os.environ["PANEL_PASSWORD"].encode()
    app.state.forum_url = os.environ["FORUM_URL"]
    async with httpx.AsyncClient(
        base_url=os.environ["SMF_API_URL"],
        headers={
            "Authorization": f"Bearer {os.environ['SMF_API_KEY']}",
            "Accept": "application/json",
        },
        timeout=8,
    ) as client:
        app.state.smf = client
        yield


app = FastAPI(title="SMF FastAPI Admin", lifespan=lifespan)
app.add_middleware(TrustedHostMiddleware, allowed_hosts=["localhost", "127.0.0.1"])


def sign(request: Request, value: str) -> str:
    return hmac.digest(request.app.state.signing_key, value.encode(), "sha256").hex()


def authenticated(request: Request) -> bool:
    value, _, signature = request.cookies.get(COOKIE, "").partition(".")
    if not signature.isascii() or not value.isascii():
        return False
    expires, _, nonce = value.partition("-")
    return (
        len(expires) == 10
        and expires.isdecimal()
        and bool(nonce)
        and int(expires) > time.time()
        and hmac.compare_digest(signature, sign(request, value))
    )


def same_origin(request: Request) -> None:
    if request.headers.get("origin") != str(request.base_url).rstrip("/"):
        raise HTTPException(403, "Same-origin request required")


def require_session(request: Request) -> None:
    if not authenticated(request):
        raise HTTPException(401, "Panel login required")
    if request.method != "GET":
        same_origin(request)


@app.get("/api/session")
def session(request: Request):
    return JSONResponse(
        {"authenticated": authenticated(request), "forum_url": request.app.state.forum_url},
        headers={"Cache-Control": "no-store"},
    )


@app.post("/api/session", status_code=status.HTTP_204_NO_CONTENT)
def login(request: Request, credentials: Credentials, response: Response):
    same_origin(request)
    if not hmac.compare_digest(credentials.password.encode(), request.app.state.password):
        raise HTTPException(401, "Invalid panel password")
    value = f"{int(time.time()) + SESSION_AGE}-{secrets.token_urlsafe(16)}"
    response.set_cookie(
        COOKIE,
        f"{value}.{sign(request, value)}",
        max_age=SESSION_AGE,
        httponly=True,
        samesite="strict",
        secure=request.url.scheme == "https",
    )


@app.delete("/api/session", status_code=status.HTTP_204_NO_CONTENT)
def logout(request: Request, response: Response):
    same_origin(request)
    response.delete_cookie(COOKIE)


async def smf_request(request: Request, method: str, path: str, **kwargs) -> Response:
    headers = {"Cache-Control": "no-store"}
    try:
        upstream = await request.app.state.smf.request(method, path, **kwargs)
        if upstream.status_code == 204:
            return Response(status_code=204, headers=headers)
        payload = upstream.json()
        field = "error" if upstream.is_error else "data"
        if upstream.is_redirect or not isinstance(payload, dict) or field not in payload:
            raise ValueError("Unexpected SMF response")
    except (httpx.RequestError, ValueError):
        return JSONResponse(
            {"error": {"code": "bad_gateway", "message": "SMF did not return an API response."}},
            status_code=502,
            headers=headers,
        )
    return JSONResponse(payload, status_code=upstream.status_code, headers=headers)


@app.get("/health", include_in_schema=False)
async def health(request: Request):
    upstream = await smf_request(request, "GET", "categories", params={"limit": 1}, timeout=4)
    ready = upstream.status_code == 200
    return JSONResponse({"ready": ready}, status_code=200 if ready else 503)


resources = APIRouter(prefix="/api/resources", dependencies=[Depends(require_session)])


@resources.get("/{resource}")
async def list_resources(
    request: Request,
    resource: Resource,
    limit: Annotated[int, Query(ge=1, le=100)] = 25,
    offset: Annotated[int, Query(ge=0)] = 0,
):
    return await smf_request(request, "GET", resource, params={"limit": limit, "offset": offset})


@resources.post("/{resource}", status_code=status.HTTP_201_CREATED)
async def create_resource(request: Request, resource: Resource, payload: dict):
    return await smf_request(request, "POST", resource, json=payload)


@resources.get("/{resource}/{item_id}")
async def read_resource(request: Request, resource: Resource, item_id: ResourceId):
    return await smf_request(request, "GET", f"{resource}/{item_id}")


@resources.patch("/{resource}/{item_id}")
async def update_resource(request: Request, resource: Resource, item_id: ResourceId, payload: dict):
    return await smf_request(request, "PATCH", f"{resource}/{item_id}", json=payload)


@resources.delete("/{resource}/{item_id}", status_code=status.HTTP_204_NO_CONTENT)
async def delete_resource(request: Request, resource: Resource, item_id: ResourceId):
    return await smf_request(request, "DELETE", f"{resource}/{item_id}")


app.include_router(resources)
app.mount("/", StaticFiles(directory=Path(__file__).with_name("dist"), html=True), name="frontend")
