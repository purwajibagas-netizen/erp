# Authentication and access setup

## Authentication model

The ERP browser frontend uses Laravel Sanctum stateful cookie/session authentication. The first-party SPA does not store bearer tokens in browser storage.

- SPA requests first call \`/sanctum/csrf-cookie\`.
- Login: \`POST /api/v1/auth/login\`.
- Current identity: \`GET /api/v1/auth/me\`.
- Logout: \`POST /api/v1/auth/logout\`.
- Login is rate-limited by normalized email and source IP.
- Inactive accounts cannot authenticate.
- Public self-registration is intentionally disabled.

## Local development

The Vite development server proxies \`/api\` and \`/sanctum\` to \`http://127.0.0.1:8000\` by default. Override the target with \`ERP_API_PROXY_TARGET\` when needed.

The backend \`.env.example\` includes localhost stateful domains for the default Vite port. If the frontend uses a different host or port, update \`SANCTUM_STATEFUL_DOMAINS\` accordingly.

## Deployment requirements

Sanctum SPA authentication requires the frontend and API to share the same top-level domain. Separate subdomains are supported when configured correctly.

1. Set \`APP_URL\` to the canonical backend URL.
2. Set \`SANCTUM_STATEFUL_DOMAINS\` to the exact SPA hostnames and ports, without URL schemes.
3. If frontend and API are cross-origin subdomains, set \`CORS_ALLOWED_ORIGINS\` to the exact trusted frontend origins and keep credential support enabled.
4. Set \`SESSION_DOMAIN\` to the appropriate parent domain only when cookies must be shared across subdomains.
5. Set \`SESSION_SECURE_COOKIE=true\` in production and serve the application over HTTPS.
6. Keep \`SESSION_HTTP_ONLY=true\`; do not expose session cookies to JavaScript.
7. Use a durable session store and configure database/cache infrastructure before production rollout.

Do not use wildcard origins with credentialed cookies. Do not commit production secrets or real user credentials.

## First administrator

After migrations are applied, run \`php artisan erp:admin:create\` from a trusted server console. The command refuses to run when any user already exists, prompts for the administrator identity and password, validates the password, and assigns the system super-admin role. It does not create a known default account.

The command is an initial bootstrap mechanism, not a routine user-management interface. Later administrators must be provisioned through protected administration workflows.

## Authorization

Roles grant permission codes. Super administrators bypass permission checks. Branch and warehouse access are explicit user assignments; branch access includes warehouses under that branch. API controllers must apply both permission authorization and requested branch/warehouse scope checks. Authentication alone is not sufficient authorization.

The role/permission management API and user administration UI are not yet implemented.
