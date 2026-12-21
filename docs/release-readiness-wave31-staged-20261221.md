# Release Readiness Wave 31 Staged Queue (2026-12-21)

- Base `main` HEAD (frozen): `54eb663e241ebf209dd354015be7720c8b5b5d39`
- Live production pointer: `platform-3b0736e621a4` (unchanged)
- Merge freeze policy: strictly observed; zero merges to `main` until freeze lifts
- Staged queue through Wave 30: 120 PRs (`#1557`-`#1676`)
- Wave 31 staged additions (6 isolated PRs):
  - `InvoiceRefundCapGuardCard` (billing)
  - `ReleaseEnvParityGuardCard` (release)
  - `TcpSocketBacklogGuardCard` (ops)
  - `CookieSameSiteGuardCard` (security)
  - `KristiAlertNoiseCard` (kristi)
  - Wave 31 staged queue documentation
