# SMF administration with FastAPI and Vue

[Русская версия](README.ru.md)

This Docker Compose example runs SMF 2.1.8 with the RESTful API mod and an
admin panel built with Python, FastAPI and Vue 3. It reuses the forum services
and seed data from [moonshine-admin](../moonshine-admin/) in its own Compose
project with separate database and forum volumes.

The panel provides list, detail, create, edit and delete screens for members,
groups, categories, boards and topics. Categories and sibling boards can be
reordered by dragging or using the arrow buttons. The panel opens in English.
Use the language selector on the sign-in screen or in the top bar to switch to
Russian. The browser remembers your choice.

Use **Appearance** to follow your system theme or choose dark or light mode
and an accent color. The browser saves these settings.

Topic forms open SCEditor in visual mode. Use **View source** in the toolbar
to edit the BBCode directly.

![FastAPI and Vue admin dashboard showing data from the SMF forum](preview.png)

## API documentation

The panel's API is documented in [Swagger UI](http://localhost:8180/docs)
and [ReDoc](http://localhost:8180/redoc). **API documentation** in the panel
sidebar opens Swagger UI. Sign in to the
[panel](http://localhost:8180/) before testing resource endpoints.

![Swagger UI showing the session and resource endpoints](swagger-ui.png)

## Run locally

1. Use Docker Compose 2.24.4 or newer. From the repository root, enter
   `examples/fastapi-admin`.
2. Save the official [SMF](https://download.simplemachines.org/) install archive
   `smf_2-1-8_install.zip` in [../moonshine-admin/dockerfiles/downloads/](../moonshine-admin/dockerfiles/downloads/).
   Both examples use that directory. If the archive is already there, reuse it.
3. Copy `.env.example` to `.env` and review the local ports and credentials.
4. Package this checkout's mod and start the services:

   ```sh
   docker compose run --rm mod-build
   docker compose up -d --build --wait
   ```

5. Open the [Vue panel](http://localhost:8180/) with the password set in
   `PANEL_PASSWORD` (`change-me` by default). Open the
   [SMF forum](https://localhost:8543/) with `Test` / `test`.
   The forum uses the same self-signed certificate setup as MoonShine.

FastAPI serves the built Vue app and forwards its resource requests to
`http://nginx:8081/api/v1/`. The SMF key is sent as a Bearer header from Python.
The browser uses an HTTP-only panel session cookie. Both published services
listen on loopback. The panel is intended for local demos.

Use `docker compose ps` to check readiness and
`docker compose logs panel nginx php db` for startup failures. The
`/health` endpoint checks a real request to the forum API.

`docker compose down` stops the project and preserves its data. MariaDB
seeds the key only on the first start with a new volume. If you rotate the
key in an existing forum, update `SMF_API_KEY` in `.env` and recreate the
panel container.

To apply changes from `src/` to an existing forum volume, run these from
`examples/fastapi-admin`:

```sh
docker compose run --rm mod-build
docker compose cp ../moonshine-admin/dockerfiles/downloads/smf_restful_api.zip php:/var/www/html/Packages/smf_restful_api.zip
docker compose exec php sh -c 'unzip -q -o /var/www/html/Packages/smf_restful_api.zip -d /var/www/html'
```
