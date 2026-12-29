# Main Platform roadmap audit and release criteria

29 December 2026 IST · Source baseline 15249a37278c · Review branch based on da5ef80adf10

The 24-hour target is a planning window. Release requires candidate-specific evidence. This public summary excludes private fleet inventory, operational details and recovery records.

## What the review found

The [master blueprint](../../KMJ_TECHNO_MAIN_PLATFORM_MASTER_ROADMAP_BLUEPRINT_V1_0.md) defines identity, organizations, catalog, commerce, entitlements and licensing as separate responsibilities. The [earlier audit](2026-11-24-roadmap-status.md) is historical. This review sampled source, routes and tests. Indexed search misses are provisional.

| Area | Baseline observation | Remaining evidence |
|---|---|---|
| Staff | Organization membership, staff mailbox grants and platform finance authority are distinct. Financial actions are owner-scoped. | End-to-end internal employment lifecycle and delegated roles |
| Billing | A plan price snapshot and order ledger exist. No dedicated invoice issuer located in the reviewed PHP paths. | Invoice, corrections and reconciliation |
| Refunds | Separate record and access-revocation routes supersede the November design snapshot. | Provider-side sandbox replay and refund evidence |
| Sales | SalesEnquiryController renders operator-sales. Avoid replaying the old standalone desk migration. | Authenticated workspace review and quote conversion |
| Mail | A staff grant policy exists. Composer changes landed after the audit baseline. | Fresh role and mailbox regression tests |
| Licensing | Issuer subscriptions and renewal challenges cover part of the lifecycle. | Customer plan and entitlement continuity across products |
| Support | Search results included AI admission tickets. Customer case management remains unconfirmed. | Assignment and tenant isolation |
| HR and federation | Payroll and attendance are proposed extensions. Enterprise federation is conditional under section 11.2. | Confirm scope separately |
| Operations | Source checks cannot certify deployment. | Restore, rollback, device acceptance and candidate QA |

## Delivery sequence

Start the five independent reviews together where capacity permits. Use separate worktrees and coordinate shared migrations. Keep financial, signing and production actions behind owner approval.

| Work item | Depends on | Acceptance work |
|---|---|---|
| staff · Staff lifecycle | Independent | Build a scoped staff directory, invite, activate, expire, suspend and revoke flow. Keep customer roles separate. Test revoked sessions, cross-team denial and actor history. Preserve owner-only financial access until explicitly delegated. |
| billing · Billing and invoices | Independent | Implement immutable invoice references, line totals in minor units, currency and buyer-only PDF access. Test duplicate creation, credit notes, partial refunds and balanced ledger entries. |
| payments · Payments and refunds | Independent | Verify sandbox webhook deduplication, late delivery, currency mismatch, reconciliation and separate access revocation. Test full refund reissue denial. No actual charges or refunds. |
| mail · Mailbox separation | Independent | Check the latest composer with mailbox-only staff, verified passkeys and revoked access. Deny cross-inbox access and engine settings. Preserve owner controls. No outbound messages. |
| recovery · Recovery and release evidence | Independent | Inspect candidate readiness, isolated restore, rollback and upload continuity. Require fresh candidate-specific receipts and public QA. No production changes. |
| sales · Sales and CRM | billing | Verify operator-sales shell and stale edit denial. Link synthetic enquiry, accepted quote, order and invoice with one conversion record. |
| licenses · Subscriptions and licensing | billing, payments | Verify trial, renewal, failed collection, grace, suspension, recovery and cancellation against per-product entitlements, device limits and transfer. Test replay. |
| support · Support and delegation | staff | Implement case assignment, escalation and closure history. Verify scoped order context and tenant isolation. |
| workforce · Workforce administration | staff | Define departments, attendance, leave, payroll and payslip access with separate salary permissions. Confirm scope before storing HR data. Assess enterprise federation requirements. |
| automation · Automation and audit | payments | Verify idempotent outbox retry, audit redaction and free-only provider failover. Simulate crash after delivery without external effects. |
| products · Catalog and device release | licenses | Check SKU changes, plan versions, installer provenance, two-device enrollment, update and rollback. Record any physical acceptance still missing. |
| growth · Discovery and growth | sales | Verify translated routes, redirects, canonical metadata, visible offers and structured data. Report missing conversion data as unknown. |
| integration · Integrated acceptance | support, workforce, automation, products, growth, mail, recovery | Run independent review, migration and rollback tests, authenticated desktop/mobile QA and full regression on a single candidate. Record each failure with reproduction steps. |
| release · Production readiness decision | integration | Record candidate revision, test evidence, unresolved risks and rollback owner. Require all applicable gates and separate approval for deployment. No automatic activation. |

## Evidence format

For every item record the commit, test command or manual scenario, expected and actual outcomes, reviewer and outstanding blocker. Use synthetic fixtures. Track private receipts separately. Never infer completion from queue state or a route alone.
