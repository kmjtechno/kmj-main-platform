# KMJ Mail Engine — Native staff passkey boundary

**Date:** 02122026 IST  
**State:** source-only P0 security, pending exact-head CI and independent review. No production transport, DNS, MX, mailbox or staff account mutation.

## Issue

The canonical `MailEngineAccessPolicy` requires a verified email, registered passkey, a current staff grant and no customer profile. Legacy `NativeMailService::staffAllowed()` previously checked staff email verification and grant, but **not** passkey presence. Both `NativeMailController` and `NativeMailAiController` use this legacy predicate; mail and private AI endpoints could therefore admit a granted password-only staff account contrary to the new Mail Engine policy.

## Source mitigation

`NativeMailService::staffAllowed()` now requires a current registered passkey as well as verified email, non-owner identity, no customer profile and an unrevoked `kmj_mail_staff` grant. This propagates to existing internal mail, sender alias/outbound queue and AI routes. The owner may grant a staff record before enrollment, but it does not permit mail access until the user has a passkey. Passkey removal denies access at the next authorization check; no customer can use a staff grant to cross the identity boundary.

The tests cover passkey-absent denial, passkey enrollment, live passkey removal with a surviving grant and existing staff mail, external sending and private AI flows. No credentials or real emails are used in these tests.

## Gates still required

- Exact-head PostgreSQL/Laravel and frontend CI and independent review
- Align and verify canonical Mail Engine JMAP/SMTP/IMAP staff credential provisioning separately
- Complete service-authenticated, product-scoped mail adapter with idempotency and delivery receipts
- Staging account and protocol testing, restore/rollback, signed owner-approved Elite-only cutover

Do not infer production acceptance from a source-only test or existing Postfix health.
