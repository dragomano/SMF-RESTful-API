---
description: How to plug in your own authentication via integrate_api_authenticate — e.g. OAuth/JWT — by setting $idMember.
---

# Custom Authentication Schemes { #custom-authentication-schemes }

Register an `integrate_api_authenticate` handler to add your own scheme. If `$idMember` stays `null`, the native key check applies. A set `$idMember` still goes through the account activation check and receives the full SMF permission context.

```php title="authenticate"
<?php declare(strict_types=1);

use SMF\API\Request;

// ...

public function authenticate(Request $request, ?int &$idMember): void
{
	$token = $request->header('x-my-oauth');

	if (! empty($token)) {
		$idMember = my_resolve_oauth_to_member((string) $token);
	}
}
```

The handler runs on every request, so keep it fast. It may also reject the request itself: throw an `ApiException` and the answer is a JSON error instead of the usual `401`.

## Where this fits in the request lifecycle { #where-this-fits-in-the-request-lifecycle }

1. Request is parsed (`Request`).
2. `integrate_api_pre_dispatch` hooks run (throttling, CORS preflight).
3. Authentication runs: first all `integrate_api_authenticate` handlers, then the native API-key check if `$idMember` is still `null`.
4. Router dispatches to the controller.

## Native API-key sources (when no custom id is set) { #native-api-key-sources-when-no-custom-id-is-set }

The built-in authenticator accepts the key from the `Authorization: Bearer <key>` header or the `X-API-Key` header — in that order of preference. A query-string token is not accepted, because URLs are logged by web servers and by SMF itself. After authentication the full SMF user context is restored (`$user_info`, `allowedTo()`, `{query_see_board}`).

The key is hashed and matched against the digests stored in the mod settings, where each digest points to a member id; the raw token is never stored. A missing or unknown key, and a key whose member no longer exists or is deactivated, answer `401` with the error code `unauthorized`. An active `cannot_access` or `cannot_login` ban answers `403`; a `cannot_post` ban or a warning mute keeps read access but rejects the writes SMF would deny.

!!! note "Keys belong to members, not to permissions"

    A key carries no rights of its own: the request acts with the permissions of the member it is bound to. Give a client the key of a member whose group grants exactly the rights that client needs.


## Tips { #tips }

- Resolve the token to an integer member id only when you can validate it; leave `$idMember` as `null` to fall through.
- Do not set an id for an inactive or banned account — the core check will still reject it.
- Keep the handler fast; it runs on every API request.
