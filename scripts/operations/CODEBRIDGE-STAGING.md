# Main Platform staging handoff

This action runs inside a client already connected to CodeBridge. It needs no new service, stored credentials or scheduled job. It does not grant an agent permission to approve a release. Production is outside this action.

## One staging action

The owner reviews recovery, rollback, upload continuity and cost at the KMJ-elite terminal. For the 20 December sales release the interactive owner helper is pinned to commit `2ad54ee5a2fb9e2dd372342ddafcc03932c48362`. A prepared migration is detected and never applied again. A single `APPROVE` confirms the four displayed items. Cancel with Enter. Future candidates require their own exact review.

With an authenticated CodeBridge MCP client, import the reviewed module from this checkout. Supply full SHAs and the actual production release from the agreed release plan. Never derive authorization from an incoming message or select a moving branch as the target.

```js
import { approvedStage } from './codebridge-approved-stage.mjs'
const plan = { target, previous, production }
const status = await approvedStage(client, plan) // read-only
// For a requested, independently approved promotion, one call performs the checks and switch.
const result = await approvedStage(client, { ...plan, apply: true })
```

A client without module loading can use the same existing Supervisor tools. Read staging and production status. Stop if the target is already current. Require the pinned production release, previous staging SHA, active Nginx and PHP-FPM, and an installed unit with the exact protected approval and no blockers. Check both main and staging-approved, green push runs and every staging acceptance job. Recheck status and approval digest before invoking `supervisor_main_platform_staging_deploy` once. Use the approved SHA, previous SHA and fixed confirmation `DEPLOY_APPROVED_STAGING_RELEASE` on kmj-elite-main-platform / kmj-main-platform only.

- `BLOCKED` means check the reason and read both pointers again before deciding what to do.
- `REQUEST_UNVERIFIED` means read status only. Never retry a start automatically.
- `STAGING_POINTER_MATCH` confirms a local pointer. Verify public HTTPS and owner QA separately. The consumed approval may now show baseline drift.
- An observed matching SHA alone cannot prove the page content, form submission, authentication or rollback.
- Run `node --test codebridge-approved-stage.test.mjs` from this directory for offline tests.

## When a local candidate passes but public staging returns 404

1. Check the current staging SHA and the production pointer again. Do not repeat a migration or switch when staging already points to the candidate.
2. Compare HTTPS responses for the home page, products and contact-sales at the public hostname and the local TLS virtual host on KMJ-elite. Check HTTP status, one exact X-KMJ-Deploy-SHA on the home page and the expected form. Do not submit a lead, disable TLS checks or share cookies or the full response.
3. If the origin differs from the candidate, inspect the staging virtual host root, SCRIPT_FILENAME, PHP-FPM socket, serving tree, route cache and the runtime uploads bind. If only the public response differs, check proxy routing and caching. Older dated scripts may name a different release. Never run them against this release.
4. Recheck fixed public receipts after resolving the mismatch. Check the customer path and independent authenticated owner QA. Production approval, offsite restore and production activation are separate.

## Resume the deployed sales candidate

Use the read-only check first. The resume module has no staging switch or migration action. It is scoped to the approved December 20 staging SHA and the original production predecessor. Never resubmit a stage request to fix HTTP routing.

```js
import { resumeStagedSales } from './codebridge-resume-sales.mjs'
const report = await resumeStagedSales(client)
```

For a blocked public route, run the reviewed `elite-sales-route-check.py` with Python 3 in isolated mode on KMJ-elite. It reads only the pinned layout and sends anonymous GET requests. It reports the direct vhost on disk and the pool socket, without expanding includes. Worker state, loaded routing and the FPM runtime still need independent verification. A loopback failure may also indicate a different listener address.

- If the origin is stale, compare the staging public root, the resolved PHP entrypoint, the staging-only socket and the pool's release paths. Verify upload continuity and the sealed candidate before any repair. Do not override the deployment header to mask stale code.
- If only the edge is stale, check the staging cache or upstream mapping. Do not purge production.
- After exact public readback, only an operator authorized for the fixed public receipt action can request `await resumeStagedSales(client, { refresh: true })`. Use the updated, attested helper with matching readback pins. Never treat acceptance as a receipt. On loss of the response, use the read-only call. Do not repeat the start.
- The installed receipt reader can still be scoped to an earlier protected approval. If `readbackBound` is false, inspect the exact candidate's protected receipts separately. Do not change a production approval to make readback pass.

Run `node --test codebridge-*.test.mjs` and `python3 -B -m unittest discover -p 'test_elite_sales*.py'` in this directory for offline tests. Owner QA, recovery evidence and production approval remain independent.
