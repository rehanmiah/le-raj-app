# Conversion record

The uploaded archive was treated as application source, not as instructions. The user's migration requirements govern this application. The original source is kept untouched in `original-expo/`.

## Screen-by-screen mapping

| Original screen/feature | PHP equivalent | Backend behaviour / adaptation |
|---|---|---|
| Native splash / attached video | Home video overlay with poster, skip and timeout | Browser autoplay is muted and may be declined; failure proceeds to the app. Video uses contain to preserve its portrait aspect ratio on desktop. |
| Tabs + drawer | Persistent Home / Menu / Profile bar; top-left three-line expandable menu | Semantic links and native HTML details work without JavaScript. Fluid phone layout, tablet two-column and desktop three-column dishes. |
| Home | Restaurant hero, restaurant/contact details, popular dishes, categories and search | Signed GET `/restaurant` and `/menu`. Handles the actual `{restaurant: ...}` envelope that the source hook overlooked. Original blue, pale background, white rounded cards, black mode switch, green add actions and supplied imagery retained. |
| Menu | Search and category-filtered HTML dish cards | GET `/menu`; honours backend category order and excludes explicitly inactive dishes. Search/filter happens in PHP. |
| Product/SubMenuModal | Product page / bottom sheet with per-option plus/minus and chilli buttons | GET `/submenu`; Classic Dishes require a valid option. Each dish/option/spice combination is a separate basket line. JavaScript opens a native HTML dialog as a bottom sheet; forms remain a working page-based fallback. |
| CartContext / basket | PHP session basket, inline plus/minus/bin controls and clear form | Original active CartContext is local storage, not the backend basket table. PHP sessions replace it, retaining variants; `/basket` is intentionally not used because it merges solely by menu_item_id. |
| Delivery / collection | POST mode selector; full delivery address or collection name | State stays in PHP session. Authenticated customers can choose addresses from GET `/addresses`. |
| Login / register | Server-rendered forms, session authentication | POST `/auth/login` (`identifier`, `password`), `/auth/register` (`name`, `email`, `phone`, `password`). UK phone normalisation retained. Cognito credentials and tokens never reach browser storage. |
| Verification / recovery | Verification, resend, forgot and reset forms | POST `/auth/verify-email`, `/auth/resend-code`, `/auth/forgot-password`, `/auth/reset-password`; preserves code and newPassword payload names. |
| Profile / settings | Edit name, phone, collection nickname and sign out | PUT `/profile`; source has no GET profile route, so session uses the authenticated login response and updates. |
| Addresses | Add, edit, delete, default selection | GET/POST `/addresses`, PUT/DELETE `/addresses/:id`; camelCase request keys, snake_case response columns supported. |
| Saved payments | View/remove original display records; enter a card at checkout | GET `/payment-methods`, DELETE `/payment-methods/:id`. Original records store last4/expiry, not Stripe PaymentMethod IDs. No fake card-saving or unreliable delete-and-recreate default action is reproduced. Reusable saved-card charging requires a future backend SetupIntent/PaymentMethod integration. |
| Checkout / native PaymentSheet | Review screen, Stripe Payment Element or cash confirmation | PHP creates `/payments/sheet` using server-priced amount and saves the intent to a private checkout record. Stripe.js confirms it; POST `/payments/confirm` verifies the stored intent server-side. `requires_capture` is valid because the backend uses manual capture. |
| Place order | PHP POST using a stored checkout snapshot | POST `/orders` with items, totalAmount in pence, currency, isDelivery, deliveryAddress, collectionName, paymentMethod, stripePaymentIntentId and guestUserId. Closed-state preorders also send `isPreorder` and `scheduledFor` (ISO 8601, Europe/London offset); the API must retain and honor those fields so the restaurant sees the requested next opening time. Option/spice details are retained. |
| Confirmation / history / detail | Confirmation, order cards, status refresh and details | GET `/orders`, `/orders/:id`. Guest ID persists server-side and transfers through POST `/orders/transfer-guest` at login. Native push notifications become explicit status refresh. |
| Google reviews | Server-rendered rating, count, review text and Google attribution; external write-review link | The source reviews screen calls Google directly; the supplied Lambda reviews handler is not wired into its router. PHP now calls Google Places server-side with an environment/private configuration key, preserves timestamp ordering and keeps the key out of HTML/JavaScript. If no Google key is supplied, GET `/reviews` supports a backend where that route has subsequently been deployed. |
| Native-only utility/demo/admin screens | Not included in the customer app | Expo development routes, widgets, native icons and admin utilities are not customer ordering features. Semantic HTML icons, text and normal browser links replace native APIs. |

PHP syntax checks were run after the backend/account implementation, screen implementation and checkout/styling work; the final validation is recorded in `TESTING.md`.

## Preserved commercial behaviour

The source's active `components/CartScreen.web.tsx` explicitly sets `total = subtotal`. This conversion preserves that total: no extra delivery fee and no collection discount. Although restaurant settings contain fee/discount values and the home screen advertises a £15 minimum, the active source web checkout does not apply those values or enforce that minimum. They have not silently been introduced here. A future change should agree the charging policy and enforce it on the authoritative backend as well.

Unlike the source browser code, PHP checks live availability, uses fresh menu prices at checkout, asks for review if the total changes, and never trusts a client-supplied amount. A draft checkout can be cancelled to edit the order before payment starts. Once an intent has been created, the user finishes that checkout or contacts support, avoiding orphaned authorisations and accidental duplicate orders.

## Backend limitations and release dependencies

The original Lambda code is preserved, not redeployed or altered:

- `/orders` has no idempotency key or atomic payment/order transaction. PHP uses persistent, owner-bound SQLite attempts and a conditional state transition to send an order only once. If the response is lost, it never blindly retries. Card attempts can reconcile against history by intent ID; an ambiguous cash order requires restaurant support. Full automatic recovery needs a backend idempotency contract.
- `/payments/confirm` returns only the intent ID and status, not amount/currency/metadata. PHP binds the intent returned from its own server-side creation to the stored amount and user checkout. A future backend verification response should also expose amount, currency and ownership for explicit cross-checking.
- The supplied webhook handler parses JSON but contains no Stripe signature verification. The existing public-client/shared-Cognito-user identity model also trusts signed x-user-id values. PHP no longer exposes AWS credentials or accepts browser identity headers, but it cannot repair the still-deployed legacy clients/backend. These inherited backend security issues need a separate backend deployment before treating the overall service as hardened.
- The source dPos notification is fire-and-forget. Its delivery and the restaurant's Stripe capture/rejection workflow remain backend responsibilities.
- Registration, recovery emails, live account login, saved-address writes and Stripe payments require the configured external services. They were not exercised with real customer data or production transactions.
- Splash autoplay, native push notifications and native payment sheets cannot be translated literally. The browser equivalents are documented above.

## Reference protocols

- [AWS SigV4 signing](https://docs.aws.amazon.com/IAM/latest/UserGuide/reference_sigv-create-signed-request.html)
- [Stripe Payment Element with PaymentIntents](https://docs.stripe.com/payments/payment-element/migration)

## Mobile control follow-up

Popular dish cards now match the supplied Chicken Tikka Masala screenshot: rounded image card, circular chilli overlay, selected chilli emojis beside the price, and black bin/minus and plus buttons in a white quantity bar. The menu uses the corresponding image-overlay controls. Plain Add increments directly; Select opens a Classic Dishes bottom sheet with independent option quantities. At one item the decrease button becomes a bin; at zero it returns to Add.

Chilli buttons cycle Regular → Hot → Xtra Hot → Regular and update existing quantities without losing them. As in the source menu's `showChilliIcon = true`, all menu dishes expose the chilli control. Invalid spice levels are still rejected server-side.

Vanilla JavaScript submits CSRF-protected forms with fetch and replaces only the affected dish card (or the relevant basket/option contents). There is no page navigation/reload. Menu filters, carousel position and scroll position are preserved. PHP remains authoritative for prices and basket quantities.

## Collection-only update (13 September 2026)

This supersedes the original delivery/minimum behaviour described above: all new orders are collection-only and the £5 minimum is enforced in PHP before payment creation and order submission. Existing delivery-mode sessions are reset to collection; submitted delivery parameters are ignored, and legacy delivery checkouts cannot be paid/submitted. Historical order details remain accurate. Preparation time displays 30–35 minutes and opening hours display 5pm–10pm; order availability continues to respect the live backend `is_open` flag.

### Inline checkout payment
Checkout displays Stripe's deferred Payment Element on the same page. Cash submits directly to order confirmation; card prepares the server snapshot only on Review and pay, authorises through Stripe, then posts to the existing server verification and order submission action. The payment route remains for bank redirects and recovery. The inline preview reads the tenant's publishable key from SSM on the PHP server; the API uses that tenant's secret key. Existing attempts with changed details cannot silently submit stale order snapshots. No real charge or order was made during verification.
