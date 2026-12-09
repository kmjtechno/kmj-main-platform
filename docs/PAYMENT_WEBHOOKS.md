# Payment webhooks (Razorpay / Cashfree)

Endpoint: `POST /webhooks/payments/{provider}` where provider is `razorpay` or `cashfree`.

- Authentication: provider HMAC over the exact raw request bytes (no session, no CSRF).
- Secret: encrypted owner vault (`/operator/payments`, webhook secret field). Cashfree falls back to its client secret; Razorpay may fall back to `KMJ_RAZORPAY_WEBHOOK_SECRET`.
- Responses: 200 verified (new or identical replay), 409 same event id with different signed body (conflict row recorded, original untouched), 401 bad signature, 400 signed non-JSON, 503 no secret/table (fail closed; provider will retry), 404 other provider.
- Storage: `payment_webhook_events` keeps provider, event id, type, order/payment ids, payload SHA-256 only. Unique on (provider, event id) gives replay safety.
- Not included: order settlement, entitlement or license issuance. Payment state is not a license; reconciliation must verify with the provider API first.

Owner setup (Razorpay dashboard): add webhook URL `https://kmjtechno.com/webhooks/payments/razorpay`, choose payment.captured / payment.failed / order.paid, set the same secret in the owner console. Live delivery is unproven until a real test event shows up in `payment_webhook_events`.

## Order linkage and reconciliation (sandbox, operator-run)

- `RazorpayCheckoutOrders::open($commercialOrderId, $expectedAmountMinor)` creates one Razorpay sandbox order (receipt = commercial order id) and records it in `commerce_provider_orders`. The amount is a server fact.
- `php artisan payments:reconcile-razorpay [--limit=50]` processes `received` inbox events of type `payment.captured` / `order.paid`. It confirms an order only if Razorpay's API shows that exact payment captured, unrefunded, bound to our provider order, with the expected amount and currency. Outcomes: `reconciled`, `unmatched`, `rejected` (with `processing_note`); provider/vault outages leave the row for a retry.
- Not scheduled and no customer endpoint exists yet. Order confirmation grants no entitlement or license.

## Cashfree sandbox order binding and reconciliation (09122026 IST)

Source implementation only; real merchant test-key acceptance, real signed delivery and bank settlement have not been attested.

- `CashfreeCheckoutOrders::open()` is an internal, owner-authorized non-production operation. It derives INR minor units from the exact immutable accepted commercial quote, reserves a unique deterministic provider order ID before outbound sandbox HTTP, and records the credential-revision-bound link only after a matching response. Uncertain creation remains reserved for review. Neither a checkout session nor a live order is exposed.
- Razorpay and Cashfree both refuse to open another gateway order if an existing provider link or unresolved intent exists for the same commercial order.
- `CashfreeWebhookReconciler` considers only `PAYMENT_SUCCESS_WEBHOOK` receipts verified with the current secret revision, with an exact local sandbox order, linked creation intent, accepted quote and matching original credential receipt.
- The provider GET checks use the fixed Cashfree sandbox host and the pinned `2025-01-01` API: exact captured successful payment, exact `PAID` order and explicitly empty refund array. Unknown or nonempty refunds require review. See the official [Get Payment by ID](https://www.cashfree.com/docs/api-reference/payments/latest/payments/get-payment-by-id), [Get Order](https://www.cashfree.com/docs/api-reference/payments/latest/orders/get-order) and [Get All Refunds for an Order](https://www.cashfree.com/docs/api-reference/payments/latest/refunds/get-all-refunds-for-an-order) contracts.
- The order, provider link, intent, current encrypted vault, signed inbox and accepted quote are revalidated under locks before atomically confirming the sandbox order and marking its event reconciled. Provider HTTP runs outside the transaction. Credentials or webhook verifier rotation require review; no silent adoption of an order from another merchant account.
- Manual non-production command: `php artisan payments:reconcile-cashfree-sandbox --limit=25`. Bounded retries, production refusal, no scheduler or HTTP checkout route.
- Capture reconciliation is **not bank settlement**, recognized revenue or production fulfillment. Cashfree-prefixed confirmations and linked provider orders remain excluded from production access. No charge, entitlement or license is created by this command.

