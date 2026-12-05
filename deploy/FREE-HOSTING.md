# EDUVERSE trial on free hosting (Render + Neon)

Stack: Laravel 12 API (PHP 8.4) + Next.js 14 + PostgreSQL. Redis is NOT used on this setup
(cache/session = file, queue = sync). Everything below is a trial setup, not production.

## Accounts (Ahmed creates them himself, with his own email)
1. GitHub: a repo holding this project (private is fine; Render can read it after you connect).
2. Neon (neon.com): free Postgres. Create project, region Frankfurt. Copy the connection string
   (Connection details -> "Direct" connection, not pooled), it ends with `?sslmode=require`.
3. Render (render.com): connect the GitHub repo -> New -> Blueprint -> pick `render.yaml`.

## Env vars Render will ask for (render.yaml marks them `sync: false`)
eduverse-api:
- APP_KEY            `base64:` + 32 random bytes (a ready value is provided separately)
- APP_URL            https://<api-service>.onrender.com
- FRONTEND_URL       https://<web-service>.onrender.com
- SANCTUM_STATEFUL_DOMAINS and EDUVERSE_PLATFORM_DOMAIN   <web-service>.onrender.com (no https://)
- DB_URL             Neon connection string
- ADMIN_EMAIL / ADMIN_PASSWORD   Super Admin login (password 12+ chars). Entered by Ahmed only.
- EDUVERSE_DEMO_PASSWORD         password for the demo teacher/student/parent accounts
- EDUVERSE_SEED_DEMO             true = demo data (teacher@eduverse.test, sara@..., youssef@...), false = empty platform
eduverse-web:
- NEXT_PUBLIC_API_URL   https://<api-service>.onrender.com   (set BEFORE the first build)

Order: create the API first (to learn its URL), then the web service with that URL, then go back and
set FRONTEND_URL on the API to the web URL and redeploy the API.

## What happens on each API start (docker-entrypoint-render.sh)
migrate --force -> db:seed (roles + plans, idempotent) -> eduverse:create-admin -> config/route cache -> serve.

## Limits to expect
- Services sleep after 15 min idle; first request takes about 1 minute.
- Render free Postgres is NOT used (it expires after 30 days). Neon free does not expire.
- Uploaded files (course media, PDFs) are lost on every restart/redeploy (no persistent disk on free).
- Outbound SMTP ports are blocked on Render free: email is `log` only on this setup.
- Teacher subdomains / custom domains need a real domain, not available on *.onrender.com.
- No queue worker: jobs run synchronously. Payment gateways, video, Zoom, AI run in fake/local mode until keys are added.
