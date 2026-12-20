#!/usr/bin/env python3
"""Collector 5: public-qa receipt = HTTP smoke of fixed public routes on the staged origin.

Each fixed route must answer one final HTTP 200 with exactly one x-kmj-deploy-sha equal
to the approved SHA, with no redirects and no shell. This is an HTTP smoke, NOT a
browser or viewport test; it does not claim visual QA. No authentication, no
production touch, no deploy.

  --check <sha> <expected-release> | --write <sha> <expected-release>
"""
import hashlib
import os
import re
import socket
import subprocess
import sys
import time
from pathlib import Path

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE))
import release_admission_receipts as ra  # noqa: E402
import elite_collect_staging_origin_receipt as common  # noqa: E402

ORIGIN = "https://staging.kmjtechno.com"
ROUTES = ("/", "/products", "/login", "/contact-sales")


def probe_route(route):
    if route not in ROUTES:
        raise ValueError("invalid route")
    sales = route == "/contact-sales"
    sink = ["--max-filesize", "262144"] if sales else ["--output", "/dev/null"]
    out = subprocess.run(
        ["/usr/bin/curl", "--disable", "--proto", "=https", "--silent", "--show-error",
         "--connect-timeout", "5", "--max-time", "18", "--max-redirs", "0",
         "--dump-header", "-", *sink, "--write-out", "KMJ_HTTP_STATUS=%{http_code}", ORIGIN + route],
        cwd="/", env={"PATH": "/usr/bin:/bin", "LANG": "C"}, stdout=subprocess.PIPE,
        stderr=subprocess.DEVNULL, check=True, timeout=23).stdout
    m = re.search(rb"KMJ_HTTP_STATUS=(\d{3})\Z", out)
    if not m or len(out) > 327680:
        raise ValueError("missing status or oversized response")
    headers = out[:m.start()]
    if sales:
        # Keep response bytes, session values and form fields out of receipts and logs.
        head, sep, body = headers.partition(b"\r\n\r\n")
        headers = head + sep
        page = re.sub(rb"<!--.*?-->", b"", body, flags=re.S)
        form = re.search(rb'<form\s+method="post"\s+action="(?:https://staging\.kmjtechno\.com)?/contact-sales"[^>]*>(.*?)</form>', page, re.S)
        if not sep or len(body) > 262144 or not form or not all(
                b'name="' + key + b'"' in form[1] for key in
                (b"_token", b"reference", b"product", b"email", b"details", b"consent")):
            raise ValueError("missing sales enquiry form")
    if len(headers) > 65536:
        raise ValueError("oversized headers")
    return m.group(1).decode("ascii"), headers.decode("utf-8")


def make_receipt(sha, expected, now, fetch=probe_route):
    digest = hashlib.sha256()
    for route in ROUTES:
        status, headers = fetch(route)
        common.readback.check_readback(sha, headers, status)
        digest.update(route.encode() + b"\0" + headers.encode("utf-8") + b"\0")
    return {"schema": ra.RECEIPT_SCHEMA, "kind": "public-qa", "host": ra.HOST,
            "approvedSha": sha, "expectedCurrentRelease": expected, "capturedAt": int(now),
            "result": "pass", "artifactSha256": digest.hexdigest()}


def main(argv):
    if len(argv) != 4 or argv[1] not in ("--check", "--write"):
        print("usage: --check|--write <40-hex-sha> <platform-12hex>")
        return 2
    sha, expected = argv[2], argv[3]
    if not ra.SHA_RE.fullmatch(sha) or not ra.RELEASE_RE.fullmatch(expected):
        print("PUBLIC_QA_RECEIPT=BLOCKED_INPUT")
        return 2
    if argv[1] == "--write" and (os.geteuid() != 0
                                 or socket.gethostname().split(".")[0] != "KMJ-elite"):
        print("PUBLIC_QA_RECEIPT=BLOCKED_OPERATOR_HOST")
        return 2
    try:
        receipt = make_receipt(sha, expected, time.time())
        if argv[1] == "--write":
            common.write_receipt(receipt)
    except (OSError, ValueError, subprocess.SubprocessError, UnicodeError) as exc:
        print("PUBLIC_QA_RECEIPT=FAIL REASON=" + type(exc).__name__)
        return 1
    print("PUBLIC_QA_RECEIPT=PASS WRITTEN=" + ("YES" if argv[1] == "--write" else "NO"))
    print("BROWSER_VIEWPORT_QA=NOT_VERIFIED PRODUCTION_RELEASE=NOT_ATTEMPTED ADMISSION_WRITTEN=NO")
    return 0


if __name__ == "__main__":
    raise SystemExit(main(sys.argv))
