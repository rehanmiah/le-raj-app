# The Palace — PHP web application

A server-rendered PHP 8.2 application converted from the supplied Expo source. HTML and CSS render the screens; small vanilla JavaScript files handle the splash, inline basket/spice controls, option sheets, navigation dismissal, saved-address selection and Stripe Elements. There is no React, Expo, React Native, Node, npm, Composer or build step in this application. Stripe.js is loaded directly from Stripe, as required for secure card entry.

The extracted source in `../original-expo/` is unchanged. Deploy only this PHP application; it never loads files from the original app.

## Run locally

Requires PHP **8.2 or later** with `curl`, `pdo_sqlite`, `json`, `hash` and `session`. No MySQL credentials are needed: the existing Lambda API retains its database access. SQLite stores private checkout attempts to prevent duplicate order submissions.

From this directory:

```sh
php -S 127.0.0.1:8080 -t public public/router.php
```

Open http://127.0.0.1:8080/. On the development machine, the available modern executable is `/usr/local/opt/php/bin/php`; the default `php` executable is an old 7.4 installation. The installed `php@8.2` symlink actually points to PHP 8.4.5. Do not infer a runtime version from its directory name.

The source's real Lambda URL and public Cognito identifiers are configured by default. Set `PALACE_TENANT_ID` in the PHP server environment to choose the tenant (currently defaults to `786`); the PHP backend includes it as `X-Tenant-Id` on every signed API request. Override other values with environment variables from `.env.example` for a staging backend. `.env.example` is documentation, not an automatically loaded secrets file.

## Production deployment

1. Install PHP 8.2 FPM with cURL and PDO SQLite and configure HTTPS.
2. Copy `php-app/` to the server and set its **document root to `php-app/public/`**. Never expose the workspace root, `includes/`, `classes/`, `tests/`, `var/`, or the extracted Expo archive.
3. Use `deploy/nginx.conf.example` or `deploy/apache.conf.example` inside the site's HTTPS virtual host. Assets are served through an alias or the supplied `public/assets -> ../assets` symlink. Preserve that link when copying, or use the alias configuration. `public/router.php` is for local development only.
4. Set `APP_HTTPS=1` behind a trusted HTTPS reverse proxy. Supply application environment variables to PHP-FPM; FPM's default `clear_env` may require explicit `env[NAME]` entries.
5. Set `PALACE_STORAGE_PATH` to a persistent directory writable by the PHP service user and shared by every replica. The app stores SQLite checkout state and PHP sessions under this directory. For Kubernetes, mount the shared volume at that path in every replica; the app defaults to `/var/www/html/storage`, so point `PALACE_STORAGE_PATH` there or keep the default. Session files are created in its `sessions/` subdirectory. Use a storage solution that supports SQLite locking; do not place SQLite on an unreliable network filesystem.
6. Confirm the Cognito identity pool allows the existing guest and authenticated API invocation flow. The app exchanges and caches temporary credentials only on the PHP server; it fails closed if signing fails. The public client ID allows refresh-token renewal; failed refresh asks the user to sign in again. The API uses `X-Tenant-Id` to read that tenant's database and Stripe settings from SSM; the PHP app never retrieves database credentials or the Stripe secret key.
7. Store tenant Stripe keys in SSM at `/app/tenants/tenant-<id>/stripe-publishable-key` and `/app/tenants/tenant-<id>/stripe-secret-key`. The PHP server reads only the publishable key with its Cognito temporary AWS credentials; grant both Cognito identity roles `ssm:GetParameters` on the publishable-key parameter. The API reads and uses the Stripe secret key. AWS credentials, identity tokens, refresh tokens and Stripe API secret keys never reach the browser. The PaymentIntent client secret is returned only for that checkout.
8. Validate registration/email delivery, a real test-account login, and Stripe test-mode success, decline and 3-D Secure against a staging backend before accepting payments. No production account was registered and no real order/payment was submitted during conversion.

Protect private checkout backups and set a retention policy for completed attempts. Uncertain attempts must be reconciled before removal. Configure rate limiting at the reverse proxy/WAF for authentication and checkout; the login form also has a session-level attempt limit. Do not log request bodies, session contents, payment return query strings or upstream credentials. Prefer access logs that record the URI path without the query string.

Google reviews use `GOOGLE_PLACES_API_KEY` on the server. For this local conversion, the existing supplied key was migrated into ignored `includes/config.local.php` (mode 0600), so reviews work without exposing it to the browser. For deployment, use a server-restricted key in the environment. The original Lambda includes a reviews handler but does not route `/reviews`; PHP provides the server-side Google equivalent.

## Screens and security

See `CONVERSION.md` for screen mapping, API routes, intentional equivalents and inherited backend limitations.

All state-changing web forms use POST with session-bound CSRF tokens. Authentication regenerates the session ID; cookies are HttpOnly, SameSite=Lax and Secure under HTTPS. User identity headers are generated only from the authenticated PHP session and included in the AWS signature. HTML output is escaped, remote image URLs are restricted to HTTPS, and private database operations use PDO prepared statements. The server recalculates basket prices from the real menu and submenu before checkout; the browser cannot submit a price or payment status.

The four-second video plays once per PHP session, with Skip, Escape, autoplay-failure handling, a five-second fail-safe, and reduced-motion support. Without JavaScript the intro is skipped and server-rendered ordering still works, including cash checkout. Card entry requires Stripe.js.

## Verification

```sh
find . -name '*.php' -exec php -l '{}' \;
php tests/run.php
python3 tests/render_all.py php
```

`tests/run.php` uses a fake backend and temporary SQLite files. It never sends orders or creates payments. It tests price/spice validation, checkout ownership, manual capture, duplicate submission, uncertain writes and AWS's published SigV4 signature vector. See `TESTING.md` for observed live/browser results and remaining staging checks.

The live backend deliberately remains REST/Lambda, so it may still have its own Node runtime. This PHP application's build and runtime do not depend on it locally.
# the-palace-site-app
# le-raj-app
# le-raj-app
