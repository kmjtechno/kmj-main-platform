# AGENTS.md — KMJ TECHNO Main Platform

Command-first engineering instructions for AI coding agents (GitHub Copilot, Codex, Gemini CLI, Jules, Claude Code, Cursor) working on `kmjtechno/kmj-main-platform`.

## Quick Commands

- **PHP / Laravel tests**: `php artisan test` (inside `apps/platform`)
- **Frontend build / typecheck**: `npm ci && npm run build` (inside `apps/platform`)
- **UI smoke check**: Run the repository's `ui-smoke.yml` / `platform-ci.yml` gates on PRs
- **Production release**: Never deploy directly from chat. Merge green PRs to `main`, then use the owner-approved `kmj-fast-release` CLI on `KMJ-elite`:
  - `kmj-fast-release --project main-platform --action status`
  - `kmj-fast-release --project main-platform --action prepare --sha <40-char-main-SHA> --confirm OWNER_APPROVES_PINNED_FAST_RELEASE`

## Non-Negotiable Standing Constraints

1. **Zero Additional Cost (`ADDITIONAL_COST=ZERO`)**: Never introduce paid SaaS dependencies, metered API keys, or unguarded polling crons (`*/5`, `*/15`) on hosted runners.
2. **Security First (`SECURITY_BYPASS=NO`)**:
   - Never commit secrets, tokens, `.env` files, or internal host IPs.
   - Never expose persistent `self-hosted` runners to untrusted public pull requests.
   - Preserve `live_charging_enabled=false` unless explicitly authorized by the owner.
3. **India Locale Contract**: Preserve `Asia/Kolkata` (IST) timezone and `DD/MM/YYYY` (`ISO, DMY`) date formatting across PHP, PostgreSQL, and UI.
4. **Public SEO & GEO Standards**:
   - Serve `/llms.txt` and `/sitemap.xml` from `apps/platform/public/` as static/SSR responses (HTTP 200).
   - Keep rankable product marketing, docs, and comparison pages in subfolders (`/products/...`, `/compare/...`), not scattered subdomains.
   - Use active JSON-LD schemas (`SoftwareApplication`, `Organization`, `Product`, `BreadcrumbList`, `WebSite`); do not rely on deprecated `FAQPage` rich results.
5. **CI Hygiene**:
   - Every push/PR workflow must define a `concurrency:` group (`cancel-in-progress: true` for non-deploy CI) and explicit `timeout-minutes`.
   - Never merge red or pending CI.

## Escalation Rule

If a test fails repeatedly, a protected release gate blocks execution, or a change touches billing/security boundaries, stop and ask the owner for explicit approval rather than weakening checks.
