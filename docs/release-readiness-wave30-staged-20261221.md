# Release Readiness Wave 30 Staged Queue (2026-12-21)

- Base `main` HEAD (frozen): `54eb663e241ebf209dd354015be7720c8b5b5d39`
- Live production pointer: `platform-3b0736e621a4` (unchanged)
- Merge freeze policy: strictly observed; zero merges to `main` until freeze lifts
- Verified green staged queue through Wave 29: 113/114 PRs green (`#1669` formatting fixed & re-running CI)
- Wave 30 staged additions (6 isolated PRs):
  - `InvoiceVatIdGuardCard` (billing)
  - `ReleaseSourcemapGuardCard` (release)
  - `NtpClockSkewGuardCard` (ops)
  - `CorsOriginGuardCard` (security)
  - `KristiOncallHandoffCard` (kristi)
  - Wave 30 staged queue documentation
