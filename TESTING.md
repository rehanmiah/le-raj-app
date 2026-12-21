# Verification record — 12 September 2026

## Completed

- All 21 PHP files passed `php -l` on the installed PHP **8.4.5** runtime. Code targets PHP 8.2 language features; no 8.3/8.4-only language feature is used. The local `php@8.2` link points to 8.4.5, and Docker's daemon was unavailable, so execution on an actual 8.2 runtime remains a deployment check.
- **29 application/security assertions passed** in `tests/run.php`: canonical AWS published signature vector; signed user identity; query canonicalisation; server credential caching; expired authentication fails closed; option/quantity/spice validation; server repricing; owner-bound checkout; intent reuse; status verification; manual capture; exactly one order POST; ambiguous-network handling; draft cancellation; preserving items added after checkout.
- **20 screen renders passed** in `tests/render_all.py`, including authenticated profile, addresses, saved cards, order details and reviews using fixtures. PHP warnings/errors fail the test. Malicious dish, review and user names are escaped.
- **29 local HTTP checks passed** in `tests/http_smoke.py`: home/account forms, cookie security flags, CSP, private routes, payment method restriction, invalid CSRF, actual signed menu reads, product/basket persistence, collection switch, clear and reflected-search escaping. These checks mutate only a local test session, never accounts, orders or payments.
- Live restaurant details, popular dishes, categories and submenu prices were fetched successfully through the original Cognito/SigV4/Lambda integration.
- Live Google reviews were fetched successfully through the PHP Google Places adapter: rating, total count and five returned review records rendered. The source's unrouted Lambda reviews handler was discovered during validation and replaced with this server-side equivalent.
- Browser inspection at desktop 1280px and phone 390px and 320px: home, menu, product, basket, checkout, review confirmation and login. The narrow menu and login had no horizontal document overflow. Browser error/warning log was empty at inspection.
- Browser flow: Classic Dishes → Bhuna → Chicken → Xtra Hot → basket at £8.45 → collection checkout → local cash-review draft → cancel draft. **Place order was not clicked.** No Stripe intent or real payment was created.
- Supplied splash inspected and integrated with muted playback, skip and responsive contain sizing.
- **287 original archive files verified byte-for-byte unchanged** against their ZIP contents.
- Public PHP entry points and JS/CSS were checked for Google/Stripe API secret keys. The Google key is confined to ignored, private server configuration; production should use an environment variable.

## Reproduce

From `php-app/`:

```sh
find . -name '*.php' -exec php -l '{}' \;
php tests/run.php
python3 tests/render_all.py php
# With the PHP development server running:
python3 tests/http_smoke.py http://127.0.0.1:8080
```

Python is only an optional test runner, not an application dependency. Fixtures and unit tests make no network requests. HTTP tests use read-only live menu requests plus local session forms; they reject non-local base URLs.

## Before production acceptance

Run the checks on actual PHP 8.2 with the intended web server and HTTPS configuration. With a staging backend and test Stripe credentials, validate registration/verification emails, login and token refresh, password recovery, address/profile writes, guest-order transfer, card success/decline/3-D Secure, cash submission, and restaurant capture/rejection. Those external writes were intentionally not performed against the live restaurant.

Review the inherited Lambda issues in `CONVERSION.md`, particularly unsigned webhook payload handling and the lack of backend order idempotency. The PHP conversion does not constitute a backend security remediation or production payment certification.

## Mobile controls follow-up

- 36 application assertions and 20 fixture screen renders pass after adding the inline controls. New checks cover pre-add chilli selection, quantity-preserving spice changes, wrapping from two chillies to regular, minus/bin removal, and Classic Dishes option selection.
- Browser checked Chicken Tikka Masala Add, plus, minus and chilli changes in place on the home screen. The screenshot-style card displays the real £9.95 price, black circular controls, and selected chilli emojis.
- The HTTP smoke script's markup assertions were updated for output counters and inline forms.
