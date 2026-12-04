# KMJ Mail Engine: product transactional mail source-scope integrity
**Date:** 02122026 IST
**State:** SOURCE ONLY. No mail transport or delivery activation.

## Owner-defined boundary

The canonical mail backend is `kmjtechno/kmj-mail-engine`; Main Platform products can queue outbound transactional email through authorized internal services, but customers never receive Mail Engine logins, mailbox protocols, API secrets or Super Admin privileges. This change is in Main Platform only.

## Source integrity and tenant isolation

The existing commerce domain outbox is already persisted and idempotent. Its authorized Laravel publisher may emit `DomainOutboxPublished`. The `BrandedCustomerEvents` handler now requires:

1. An allowlisted commerce order event type with current persisted order state.
2. A nonempty event organization ID exactly matching the authoritative order's organization ID.
3. A structured event payload whose status equals that persisted order state.
4. For order requests, an event product ID matching the persisted order product.
5. For confirmation events, amount, ISO currency and confirmation reference exactly matching the persisted order's payment facts.

These are message source checks, **not** recipient inbox delivery proofs. A mismatch silently suppresses email without mutating the order or customer data.

## Negative verification

`BrandedTransactionalSuiteTest` exercises cross-organization events, missing organization, incorrect status, incorrect product identity, missing payload and mismatched payment amount/currency/reference. A correct matching event still notifies the authoritative requester in the test using `Notification::fake()`. It does not send mail over SMTP.

## Remaining production gates

- Real server-to-server KMJ Mail API with internal product audiences and scoped identities
- Mail Engine staff-only JMAP/SMTP/IMAP credential enforcement (protected repository access required)
- SMTP STARTTLS/IMAP/JMAP isolated protocol tests and anti-relay checks
- Postgres/blob backup restore and signed rollback proof
- Approved staging SPF/DKIM/DMARC/PTR and actual external inbox receipt
- Exact-head GitHub CI, independent review, owner-authorized Elite-only production release

Zero additional cost; preserve existing Postfix/OpenDKIM, MX, DNS and customer mailboxes until authorized verified single-authority cutover. No CI, licensing or approval bypass.
