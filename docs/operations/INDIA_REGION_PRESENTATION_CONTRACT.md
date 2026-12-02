# India region presentation contract — Main Platform

**Owner instruction:** In all KMJ Main Platform customer, developer, reseller and
owner-visible surfaces, dates and times are Indian.

| Data | Human-visible value |
| --- | --- |
| Region | India (`en-IN`) |
| Time zone | `Asia/Kolkata`, always labelled IST |
| Date (normal) | `DD/MM/YYYY` (e.g. `01/12/2026`) |
| Date (compact) | `DDMMYYYY` (e.g. `01122026`) |
| Clock | 24-hour `HH:mm:ss IST` |
| Currency | INR / ₹ with Indian digit-grouping when a price is INR |

Use the common JavaScript
`resources/js/lib/format-ist-date-time.ts` functions
(`formatIstDate`, `formatIstCompactDate`, `formatIstClock`,
`formatIstStamp`, and `formatIstDateTime`).
Shared constants are in `resources/js/lib/india-region.mjs`. For any
server-generated human text, use `App\Support\IndiaDateDisplay`.
Do not use browser-default `toLocaleDateString` /
`toLocaleTimeString` or a new unreviewed `Intl.DateTimeFormat` instance
inside product pages.

**Critical separation:** ISO-8601, explicit-offset, Unix epoch, database
timestamps, JWT/KSLP/signing expiry, webhooks, audit/cryptographic receipts,
payment settlement values, external API payloads and backup filenames with
machine-coded `Z` timestamps must retain their existing protocol format and
actual instant. Laravel `app.timezone=UTC` is deliberate for those canonical
machine instants. This is not a customer-visible UTC preference. Do not perform
a global database timestamp rewrite or reinterpret a previously stored instant
as local time. Time-zone-free legacy database datetimes are treated as UTC
before being displayed in IST; ambiguous user-supplied inputs fail closed.

For an India civil-day business rule, derive the calendar day in
`Asia/Kolkata` explicitly, then convert the boundary to UTC before an indexed
database query. A date-only form field is a *calendar date* and should not
be sent to an instant API without a documented conversion rule. The timezone
is constant +05:30 and has no present-day DST.

When implementing new pages or emails, verify both UTC->IST midnight rollover
and 31 December->1 January rollover, invalid input fallback, owner/tenant
authorization, and unchanged signed-lease/commerce timestamps. The standard
is not a production release approval. Only the protected, exact-SHA release
path may publish the code.

Existing live release files, old archived reports and externally signed
machine receipts are not retroactively edited. New UI and user-facing reports
should use the Indian presentation standard.
