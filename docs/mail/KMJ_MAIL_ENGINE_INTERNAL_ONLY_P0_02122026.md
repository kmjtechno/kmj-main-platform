# KMJ Mail Engine - internal-only P0 access contract (02/12/2026 IST)

Status: **proposed source changes only**. Not a deployed Mail Engine integration, not a passed security audit, and not evidence of mail delivery.

## Boundary

- **Super Admin:** Only the existing, explicitly configured Platform Owner who has a verified email, an enrolled passkey, and no customer profile receives `mail.admin`, `mail.recover`, `mailbox.manage`, `mailbox.read`, and `mailbox.send`.
- **Staff:** Verified platform users with an enrolled passkey, no customer profile, and an active, owner-approved `mail_staff_grants` row may only read/send internal staff mailbox messages. No mailbox administration or backup access.
- **External customer:** Main Platform customer sessions and customer identities MUST NOT authenticate to the Mail Engine, staff mail UI, JMAP/IMAP/SMTP mailbox APIs, or management endpoints, even with an accidentally created staff-grant row. Customers can receive transactional emails sent by internal services.
- **Internal product service:** Send using a server-to-server identity with a dedicated audience, authorized sender and recipient policies, not a copied customer token or browser-supplied SMTP credential.

This change provides `MailEngineAccessPolicy` and the backing grant table for application-side authorization. It deliberately does **not** expose mail, provisioning, admin or send endpoints, store credentials, migrate live mail, or modify Postfix/OpenDKIM.

## Mandatory next implementation steps

1. Use this policy from every new staff web route, API controller and mailbox credential broker. Apply authorization to the underlying Mail Core as well; an application route guard alone cannot prevent direct JMAP/IMAP/SMTP access.
2. Provide only an audited, Super Admin guarded grant/revoke workflow. Require re-authentication and passkey confirmation before sensitive actions; do not accept a client-supplied `granted_by`.
3. Implement a product-scoped, server-to-server mail outbox with template approval, idempotency, bounded retries, backpressure, recipient/sender validation and verified delivery event telemetry.
4. In an independent isolated environment, test real Community edition SMTP STARTTLS, IMAP TLS and JMAP against two synthetic staff accounts, external relay denial and protocol credential rejection for customer identities.
5. Prove PostgreSQL plus blob backup/restore, signed rollback, SPF/DKIM/DMARC/PTR alignment and external deliverability under approved staging identities.
6. Keep existing live mail service authoritative until exact combined-head CI is green, independent review is complete and the owner approves the signed Elite-only changeover.

## Security review must cover

- Grant table integrity and no customer/staff role confusion.
- Revocation propagation from Main Platform to mail protocols and long-lived sessions.
- Service authentication, secret custody, TLS, external relay abuse and replay-resistant send requests.
- Audit visibility without leaking bodies, credentials or personal mail content.
- Legal review of Community license obligations and no access to proprietary Enterprise-only features.

No CI/security/approval bypass; no additional paid services; all production reporting uses IST and ddmmyyyy.
