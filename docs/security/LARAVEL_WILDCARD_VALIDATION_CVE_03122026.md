# 03122026 IST — Laravel wildcard validation security update

**Status:** SOURCE ONLY; not deployed. Never suppress Composer audit or allow an unverified security waiver.

Main Platform CI reported `GHSA-cq3g-fj94-c8p3` / `CVE-2026-142611`, an empty-array-key wildcard validation bypass in the locked `laravel/framework v13.42.0`. The official Laravel advisory states `13.43.0` is patched. Its tagged commit is `72aa7e151062e218704d8660f407e6070040d8bc` (official GitHub `v13.43.0` tag).

This candidate changes only the Laravel framework version within the existing 13.x series, raises the explicit `composer.json` minimum to `^13.43.0` and updates the resolved `composer.lock` package metadata and Composer content hash. No new third-party package, payment, mail sending or production config is enabled.

The regression test rejects null/missing name values below an empty-string array key with `items.*.name` rules, and retains acceptance for a valid item. The prior vulnerable version skipped the wildcard validation for that key.

**Required gates:** Fresh Composer install from lock, `composer audit --no-dev --locked`, Laravel Pint/PHPStan/Feature tests, PostgreSQL rollback checks, independent code review, staging acceptance, and a protected signed Elite-only release. The update must not be declared deployed, secure in production or mail-delivery verified without evidence.

Sources: https://github.com/laravel/framework/security/advisories/GHSA-cq3g-fj94-c8p3 and https://github.com/laravel/framework/releases/tag/v13.43.0.
