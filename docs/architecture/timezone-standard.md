# KMJ TECHNO Timezone Architecture Standard

KMJ TECHNO operates from India with an international customer base. Every surface follows a strict **Store UTC, Display Local, IST for Founder/India GST** contract.

## 1. Canonical Layer Rules

| Layer | Required Timezone | Rules |
|---|---|---|
| **Database, Laravel Core, APIs, Queues, Webhooks, Logs, Signed Receipts, Mail Headers** | **UTC** (`config('app.timezone') === 'UTC'`) | Persist all instants as UTC (`timestamptz` / ISO-8601 `Z`). Never change `APP_TIMEZONE` away from `UTC`. |
| **International Customer-Facing UI** | **Viewer IANA timezone** (fallback: `UTC`) | Use `formatUserDateTime()` from `resources/js/lib/format-user-date-time.ts`. Reject timezone-less strings and always include a short timezone label (`UTC`, `IST`, `EST`, `GMT`). |
| **Cross-Border Receipts, Audit Trails & Transaction Emails** | **UTC** (optionally paired with local time) | Use `formatUtcDateTime()` for unambiguous legal/support timestamps. |
| **Founder / Super Admin Console & India GST Tax Documents** | **IST** (`Asia/Kolkata`) | Use `IndiaDateDisplay` (PHP) or `formatIstDateTime()` (TS) with `DDMMYYYY HH:mm:ss IST`. Display-only — never persist formatted IST strings. |

## 2. Permitted `Asia/Kolkata` Backend Exceptions

Only India-specific business and regulatory rules may compute calendar dates in `Asia/Kolkata`:

- **Indian payment gateway settlement reconciliation** (`SandboxSettlementReader.php` for Razorpay/Cashfree INR settlement days).
- **India GST / INR billing terms** (`CloudOSPaidTerm.php` — must remain scoped strictly to `INR` + `plus_gst`; future global/non-INR plans must calculate terms in `UTC`).
- **Owner desk follow-up scheduling** (`SalesEnquiryController.php`).
- **Audit CLI display metadata** (`UnverifiedCustomerAuditCommand.php` `display_timezone` label).

## 3. Guardrails for Future PRs

1. Never pass timezone-less wall-clock strings across API boundaries; emit explicit ISO-8601 `Z` (or offset) instants.
2. Never use `now('Asia/Kolkata')` for token expiry, cryptographic signatures, rate limits, queue scheduling, or international billing renewals.
3. Keep `config/app.php` `'timezone' => 'UTC'` immutable; keep `'presentation.timezone' => 'Asia/Kolkata'` strictly for Indian operator/GST presentation.
