# Safe Actionable Disabled Mail Transport Reason & Owner Setup Contract

- **Scope:** Expose clear, sanitized, non-secret reason codes when external mail transport is disabled in production or staging, paired with an owner-only setup workflow.
- **Stage Isolation:** Staging and non-production environments remain strictly isolated (`log`/`array` transports never count as external delivery and never send external mail).

## 1. Sanitized Disabled Reason Codes

| Code | Meaning | Safe Actionable Next Step (Owner Only) |
| :--- | :--- | :--- |
| `TRANSPORT_STAGE_ISOLATED` | Running in staging/local with external send blocked by policy. | Keep disabled; verify mail behavior via isolated staging tests only. |
| `TRANSPORT_LOG_ONLY_PRODUCTION` | Production mailer is configured as `log` or `array`. | Configure verified native SMTPS credentials and complete owner activation check. |
| `TRANSPORT_SMTPS_CREDENTIALS_MISSING` | Required SMTPS host, port, or encrypted credential vault entry is absent. | Enter credentials through the owner-only encrypted setup form (never in chat or logs). |
| `TRANSPORT_OWNER_ACTIVATION_PENDING` | Credentials exist but owner-verified delivery proof has not been recorded. | Run the bounded owner delivery verification probe and confirm receipt. |

## 2. Security & Privacy Invariants

1. **Zero Secret Leakage:** Reason payloads never include passwords, tokens, raw SMTP transcripts, or signed verification URLs (aligned with `mail doctor` regression tests).
2. **Fail-Closed Public Signups:** While any disabled reason is active in production, public signup and password-reset endpoints never claim an email was delivered.
3. **Owner-Only Setup Boundary:** Setup routes require verified passkey owner authentication and recent password/step-up confirmation; guests and standard customers receive a generic unavailable notice.
