# KMJ Mail Engine — product-scoped service outbox ingress (02122026 IST)

**State:** SOURCE ONLY. Default OFF. Exact-head CI, independent review, isolated protocol validation, operator activation and signed release still required.

## Boundary

`POST /api/kmj-mail/v1/outbox/submit` uses independent HMAC authentication and never accepts a platform browser session, customer access token, sender email, recipient email, body, payment claims or tenant-selected mail credentials. The JSON request contains exactly these five fields: `outbox_id`, `organization_id`, `product_id`, `event_type`, `idempotency_key`. The referenced event must already exist in the authoritative commerce outbox. Signed input cannot create or modify an order, product, payment, customer, mail sender or outbox payload.

The feature is disabled unless **all** server-only configuration is deliberately provided:

- `KMJ_PRODUCT_MAIL_SERVICE_ENABLED=false` (off by default)
- `KMJ_PRODUCT_MAIL_SERVICE_CLIENT_ID` — exact server-provisioned product worker ID
- `KMJ_PRODUCT_MAIL_SERVICE_SECRET_HEX` — 32 random bytes encoded as lowercase hex, independent from the platform app key and mailbox credentials
- `KMJ_PRODUCT_MAIL_ALLOWED_PRODUCT_IDS` — comma-separated exact allowed persisted product UUIDs; no wildcard
- `KMJ_PRODUCT_MAIL_ALLOWED_ORGANIZATION_IDS` — comma-separated exact authorized organization UUIDs for this client credential; mandatory and nonempty; max 100; never wildcard. Provisioning a client for another tenant requires independent operator review and scoped secret rotation.
- Independently gated `KMJ_TRANSACTIONAL_NOTIFICATIONS_ENABLED`, `KMJ_TRANSACTIONAL_NOT_BEFORE` and production mail readiness

Canonical HMAC material (UTF-8, newline separated) is: `kmj-product-mail-outbox-v1`, `POST`, `/api/kmj-mail/v1/outbox/submit`, client ID, 10-digit Unix timestamp, lowercase SHA-256 of the **exact raw** request body. HMAC-SHA256 output is lowercase hex. Supply `X-KMJ-Mail-Service-Client`, `X-KMJ-Mail-Service-Timestamp`, `X-KMJ-Mail-Service-Signature`. Time skew is ±300 s. Sign only from a trusted back-end; no browser secrets. A sender must not put secrets in URLs, logs or git.

## Verify and publish

Rate-limited, max 2048 raw bytes, explicit operator-provisioned tenant UUID allowlist (not solely trusting a valid request HMAC), exact event/tenant/product scope and idempotency key. Re-read the current persisted order, product and verified requester. Check current order status and authoritative requested/confirmed payment facts; reject changed outbox status or mismatched scope. The existing DB-locked `OutboxDispatcher::publishOne` is the only allowed publisher, so duplicate calls cannot enqueue twice. A published event is reported as `already_published`; new publish returns `outbox_published`. Either response means **outbox publication only**, not SMTP acceptance, delivery, mailbox access or an entitlement change.

Live Postfix/OpenDKIM, MX/DNS, staff account credentials and existing mailboxes are not changed. Source tests must prove disabled-by-default, missing/invalid signatures, stale timestamps, tampered body, wrong organization/product, unverified customer, duplicate replay, no arbitrary recipient and real outbox-only publication.

## Remaining release gates

Two-account loopback Community SMTP STARTTLS, IMAP TLS and JMAP; authenticated service identity provisioning with independently managed secret rotation; recipient inbox proof, SPF/DKIM/DMARC and PTR; isolated backup/restore and rollback; exact-head CI, independent review and owner-signed Elite-only cutover. No production activation or fabricated enterprise-license functionality.
