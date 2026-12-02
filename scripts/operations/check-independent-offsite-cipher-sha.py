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

DIGEST = re.compile(r"[a-f0-9]{64}\Z")


def fingerprint(info):
    return (info.st_dev, info.st_ino, info.st_mode, info.st_uid,
            info.st_gid, info.st_nlink, info.st_size,
            info.st_mtime_ns, info.st_ctime_ns)



def _open_parent_without_symlinks(path: Path) -> int:
    """Anchor each parent component; O_NOFOLLOW on the leaf is insufficient."""
    if not path.is_absolute() or ".." in path.parts or path.name in ("", ".", ".."):
        raise ValueError("UNSAFE_CIPHER_PATH")
    flags = os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW | os.O_CLOEXEC
    fd = os.open("/", flags)
    try:
        for component in path.parts[1:-1]:
            child = os.open(component, flags, dir_fd=fd)
            os.close(fd)
            fd = child
        return fd
    except BaseException:
        os.close(fd)
        raise


def verify(path: Path, expected: str) -> bool:
    if not DIGEST.fullmatch(expected):
        return False
    try:
        parent_fd = _open_parent_without_symlinks(path)
        try:
            before_path = os.stat(path.name, dir_fd=parent_fd, follow_symlinks=False)
            if (not stat.S_ISREG(before_path.st_mode) or
                    before_path.st_nlink != 1 or before_path.st_size <= 0):
                return False
            # A regular pathname can be replaced with a FIFO between stat
            # and open. Nonblocking open prevents hanging before fstat can
            # reject the substituted inode; regular files are unaffected.
            fd = os.open(path.name, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK
                         | os.O_CLOEXEC, dir_fd=parent_fd)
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

            # Reopen the *full* pathname after hashing: a renamed/symlinked
            # ancestor must not let the attestation refer to a different file.
            check_parent = _open_parent_without_symlinks(path)
            try:
                current_parent = os.fstat(check_parent)
                original_parent = os.fstat(parent_fd)
                if (current_parent.st_dev, current_parent.st_ino) != (
                        original_parent.st_dev, original_parent.st_ino):
                    return False
                at_path = os.stat(path.name, dir_fd=check_parent,
                                  follow_symlinks=False)
                if fingerprint(at_path) != fingerprint(opened):
                    return False
            finally:
                os.close(check_parent)
            return hmac.compare_digest(digest.hexdigest(), expected)
        finally:
            os.close(parent_fd)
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
