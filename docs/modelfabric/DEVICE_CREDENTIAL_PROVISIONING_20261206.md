# ModelFabric device credential provisioning — internal source slice

The existing Main Platform device enrollment, active CodeBridge license,
redeemed pairing, exact tenant/device/project permission and durable
ModelFabric source-scope consent are authoritative. Device pairing alone
never approves private-source transfer.

The new internal issuer is disabled by default. Protected server
configuration selects one tenant, device, project and independently reviewed
source-policy SHA-256. The caller cannot supply a scope override. The issuer
checks the original device credential, the active consent and the approver's
current authority, then takes a transaction lock on that consent before
creating an at-most-120-second credential. An existing unexpired credential
is not silently replaced after an uncertain response.

Only the token hash and a domain-separated original-credential binding are
persisted. The plaintext is returned once to the trusted internal caller.
Verification requires both the scoped credential and the original device
credential; changed scope, credential rotation, expiry, revocation, changed
activation and replacement of the consent deny the old binding. The schema
rollback revokes bound tokens before dropping the binding table.

The dedicated credential prefix is not accepted by the existing general
ModelFabric bearer middleware, including after rollback to an older runtime.
The separately gated machine-only exchange at the fixed first-party HTTPS
origin accepts the original enrolled device credential as bearer authentication
and the expected reviewed digest in `X-ModelFabric-Scope-Digest`. It accepts
no body, URL query, browser origin or caller-selected scope. The no-store
response is credential-only and explicitly sets `inference_authorized` false.
No redirect or browser exchange is supported. The exchange is disabled by
default and is **not** an inference authorization mechanism.

## Remaining integration gates

- Independently reviewed, owner-authorized exact source recipe and protected
  consent setup, including actual source filtering on the enrolled worker.
- Independently qualify the first-party exchange and implement client in-memory
  custody, rotation/expiry handling and bounded failure reconciliation. Never expose
  a credential through a browser, chat, logs, command-line or project files.
- Device-aware dispatcher: validate the current exact binding at ticket
  issuance and consumption, revalidate revocation immediately before
  provider dispatch, and enforce native request digest, verified zero price,
  free quota and no paid/local fallback. Do not convert device credentials
  into unrestricted general-purpose tokens.
- Exact CI, independent review, migration/rollback rehearsal, owner-approved
  activation, and real leased coding task with independent QA.

No production setting, token, device permission, database or inference was
changed by this source-only candidate.
