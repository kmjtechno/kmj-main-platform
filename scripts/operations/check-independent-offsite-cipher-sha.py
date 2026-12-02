#!/usr/bin/env python3
"""Verify downloaded ciphertext against an independently supplied local SHA-256.

Offline identity check only: does not decrypt, contact network or claim restore.
Never displays the expected digest, path, content or customer data.
"""
from __future__ import annotations

import hashlib
import hmac
import os
from pathlib import Path
import re
import stat
import sys

DIGEST = re.compile(r"[a-f0-9]{64}\\Z")


def fingerprint(info):
    return (info.st_dev, info.st_ino, info.st_mode, info.st_uid,
            info.st_gid, info.st_nlink, info.st_size,
            info.st_mtime_ns, info.st_ctime_ns)


def verify(path: Path, expected: str) -> bool:
    if not DIGEST.fullmatch(expected):
        return False
    try:
        before_path = os.lstat(path)
        if (not stat.S_ISREG(before_path.st_mode) or
                before_path.st_nlink != 1 or before_path.st_size <= 0):
            return False
        fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_CLOEXEC)
        with os.fdopen(fd, "rb") as stream:
            opened = os.fstat(stream.fileno())
            if fingerprint(before_path) != fingerprint(opened):
                return False
            digest = hashlib.sha256()
            for chunk in iter(lambda: stream.read(1024 * 1024), b""):
                digest.update(chunk)
            after = os.fstat(stream.fileno())
            if fingerprint(after) != fingerprint(opened):
                return False
        at_path = os.lstat(path)
        if fingerprint(at_path) != fingerprint(opened):
            return False
        return hmac.compare_digest(digest.hexdigest(), expected)
    except (OSError, ValueError, TypeError):
        return False


def main(argv: list[str]) -> int:
    if len(argv) != 3:
        print("REMOTE_CIPHER_SHA256=BLOCKED", file=sys.stderr)
        return 2
    passed = verify(Path(argv[1]), argv[2])
    print("REMOTE_CIPHER_SHA256=" + ("PASS" if passed else "FAIL"))
    return 0 if passed else 2


if __name__ == "__main__":
    raise SystemExit(main(sys.argv))
