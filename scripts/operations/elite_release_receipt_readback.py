#!/usr/bin/env python3
"""Owner-local, fixed read-only diagnostic; not an approval or admission gate."""
import json
import os
import re
import socket
import subprocess
import sys
import time
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import elite_collect_staging_origin_receipt as staging
import main_platform_autopublish_gate as gate
import release_admission_receipts as ra
import release_receipt_store as store

KINDS = tuple(k for k in ra.KIND_TO_FLAG if k != "authenticated-qa")


def fast_stage_probe():
    """A bounded observation for the short Supervisor RPC deadline.

    A timeout is UNKNOWN stage evidence; it never authorizes activation.
    The original long-running collector probe remains unchanged.
    """
    out = subprocess.run(
        ["/usr/bin/curl", "--proto", "=https", "--silent", "--show-error",
         "--connect-timeout", "1", "--max-time", "1", "--max-redirs", "0",
         "--dump-header", "-", "--output", "/dev/null",
         "--write-out", "KMJ_HTTP_STATUS=%{http_code}", staging.URL],
        cwd="/", env={"PATH": "/usr/bin:/bin", "LANG": "C"},
        stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, text=True,
        check=False, timeout=1.25).stdout
    if len(out) > 65536:
        raise ValueError("bounded stage headers")
    marker = re.search(r"KMJ_HTTP_STATUS=(\\d{3})\\Z", out)
    if marker is None:
        raise ValueError("missing stage status")
    return marker.group(1), out[:marker.start()]


def receipt_status(kind, receipt, sha, predecessor, now):
    result = {"status": "MISSING_OR_UNTRUSTED", "ageSeconds": None}
    if not isinstance(receipt, dict):
        return result
    if receipt.get("kind") != kind:
        return {"status": "RECEIPT_KIND_MISMATCH", "ageSeconds": None}
    problem = ra.receipt_problem(receipt, sha, predecessor, now)
    captured = receipt.get("capturedAt")
    age = now - captured if type(captured) is int else None
    # Never return unbounded attacker-controlled integers or raw receipts.
    if age is not None and not -ra.MAX_FUTURE_SKEW_SECONDS <= age <= 31 * 86400:
        age = None
    return {"status": problem or "FRESH_PASS", "ageSeconds": age}


def observed_stage(fetch):
    try:
        status, headers = fetch()
        if len(headers) > 65536:
            return None
        blocks = re.split(r"\r?\n\r?\n", headers.strip())
        final = [b for b in blocks if re.match(r"^HTTP/\S+\s+\d{3}", b)]
        if not final:
            return None
        values = [value.strip() for line in final[-1].splitlines()[1:]
                  for name, sep, value in [line.partition(":")]
                  if sep and name.strip().lower() == "x-kmj-deploy-sha"]
        if len(values) != 1:
            return None
        return staging.readback.check_readback(values[0], headers, status)
    except (OSError, ValueError, subprocess.SubprocessError):
        return None


def snapshot(approval, live, directory, now, uid=0, fetch=staging.probe,
             admission=None):
    result = {"schema": "kmj.elite.release-receipt-readback.v1",
              "mode": "READ_ONLY", "approvalStatus": "UNTRUSTED",
              "approvedSha": None, "expectedCurrentRelease": None,
              "liveRelease": live if isinstance(live, str) and ra.RELEASE_RE.fullmatch(live) else None,
              "stagingSha": observed_stage(fetch),
              "admissionStatus": "NOT_CHECKED", "receipts": {},
              "ownerQa": "SEPARATE_OWNER_STEP_REQUIRED",
              "activationAuthorized": False}
    if not isinstance(approval, dict) or set(approval) != gate.APPROVAL_KEYS:
        return result
    sha, prev = approval.get("approvedSha"), approval.get("expectedCurrentRelease")
    if (not isinstance(sha, str) or not ra.SHA_RE.fullmatch(sha)
            or not isinstance(prev, str) or not ra.RELEASE_RE.fullmatch(prev)):
        return result
    result.update(approvedSha=sha, expectedCurrentRelease=prev)
    if approval.get("backupVerified") is not True or approval.get("rollbackVerified") is not True:
        result["approvalStatus"] = "APPROVAL_FLAGS_INCOMPLETE"
    elif live != prev:
        result["approvalStatus"] = ("APPROVED_RELEASE_ALREADY_LIVE"
                                    if live == "platform-" + sha[:12] else "PREDECESSOR_MISMATCH")
    else:
        result["approvalStatus"] = "PREDECESSOR_MATCH"
    if isinstance(admission, dict):
        required = gate.ELITE_LOCAL_ADMISSION_KEYS
        if set(admission) != required or admission.get("schema") != ra.ADMISSION_SCHEMA:
            result["admissionStatus"] = "SCHEMA_MISMATCH"
        elif (admission.get("approvedSha") != sha or admission.get("expectedCurrentRelease") != prev
              or admission.get("stagingSha") != sha):
            result["admissionStatus"] = "IDENTITY_MISMATCH"
        elif (admission.get("standingOwnerAuthorization") is not True
              or any(admission.get(flag) is not True for flag in gate.ELITE_LOCAL_ACCEPTANCE_KEYS)):
            result["admissionStatus"] = "FLAGS_INCOMPLETE"
        else:
            result["admissionStatus"] = "EXACT_FIELDS_ONLY"
    else:
        result["admissionStatus"] = "MISSING_OR_UNTRUSTED"
    for kind in KINDS:
        data = store.read_protected(Path(directory) / f"{kind}-{sha[:12]}.json", uid)
        result["receipts"][kind] = receipt_status(kind, data, sha, prev, now)
    return result


def main():
    if len(sys.argv) != 1 or os.geteuid() != 0 or socket.gethostname().split(".")[0] != "KMJ-elite":
        print("KMJ_RECEIPT_READBACK=BLOCKED_SCOPE")
        return 2
    approval = gate.protected_json(gate.APPROVAL)
    sha = approval.get("approvedSha") if isinstance(approval, dict) else None
    admission = (gate.protected_json(gate.ADMISSION_DIR / ("main-platform-autopublish-" + sha[:12] + ".json"))
                 if isinstance(sha, str) and ra.SHA_RE.fullmatch(sha) else None)
    try:
        live = gate.live_release()
        result = snapshot(approval, live, staging.RECEIPT_DIR, int(time.time()),
                          admission=admission, fetch=fast_stage_probe)
        if gate.protected_json(gate.APPROVAL) != approval or gate.live_release() != live:
            print("KMJ_RECEIPT_READBACK=BLOCKED_IDENTITY_DRIFT")
            return 2
    except (OSError, ValueError, TypeError, subprocess.SubprocessError):
        print("KMJ_RECEIPT_READBACK=BLOCKED_READBACK")
        return 2
    print(json.dumps(result, sort_keys=True, separators=(",", ":")))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
