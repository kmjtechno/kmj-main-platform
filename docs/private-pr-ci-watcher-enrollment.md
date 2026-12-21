# Private PR-Head CI Watcher Enrollment & Safe Repair Contract

## Purpose

Eliminate passive CI waiting during parallel KMJ Main Platform engineering without compromising branch protection, exact-SHA verification, or zero-cost constraints (`ADDITIONAL_COST=ZERO`, `SECURITY_BYPASS=NO`).

## Current Runtime Baseline

- **Local Gate Worker:** Configured and active on the enrolled host.
- **GitHub PR-Head Watcher (`githubCiWatch`) & Isolated Repair Worker (`repair`):** Disabled by default on Main Platform until independently reviewed enrollment is completed.
- **Limitation Addressed:** Legacy local-push watcher tracks only the locally checked-out push SHA and does not monitor synthetic PR merge refs or remote feature-branch PR heads created through the server-side GitHub bridge.

## Security & Isolation Invariants

1. **Metadata-Only Observation:** The watcher reads only GitHub check-run and workflow-run metadata for allowlisted repositories (`kmjtechno/kmj-main-platform`) bound to the exact current PR `head.sha`.
2. **Protected Credential Reuse:** Uses only the existing server-side GitHub credential inside the protected environment; never exposes tokens in logs, receipts, or chat payloads, and never provisions paid runners or metered services.
3. **No Dirty Checkout Mutation:** Never modifies the stale production working tree on the host and never reuses CodeBridge development-only enrollment scripts for Main Platform.
4. **No Auto-Merge / No Bypass:** A green exact-head receipt unlocks merge eligibility only; merges still require exact-head verification and configured branch protection rules.
5. **Bounded Repair Scope:** Any opted-in repair lane runs strictly inside a detached, disposable worktree pinned to the exact PR head SHA and only for allowlisted deterministic checks (e.g., formatter or lint fixes).

## Enrollment Checklist (Owner-Controlled)

1. Verify `kmjtechno/kmj-main-platform` is in the gateway repository allowlist.
2. Configure the metadata-only PR-head polling interval (bounded to stay well within free GitHub API rate limits).
3. Emit structured SHA-bound receipts (`head_sha`, `checks_total`, `checks_passed`, `verdict`, `verified_complete`) to the local coordination bridge.
4. Keep `repair` opt-in and restricted to isolated detached worktrees with explicit SHA-256 preconditions.
5. Validate real runtime telemetry via worker runtime status before marking automated PR-head watching live.
