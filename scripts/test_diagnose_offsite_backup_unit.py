import os
import stat
import subprocess
import tempfile
import unittest
from pathlib import Path

SCRIPT = Path(__file__).parent / "operations" / "diagnose-offsite-backup-unit-20261029.sh"


def run(log: str, args=(), *, invocation="a" * 32, status="255", stale_log="",
        result="exit-code", load="loaded", active="failed", sub="failed",
        exited="123456", next_exited=None):
    """Run with stubbed systemctl/journalctl/id; stale log must never be classified."""
    with tempfile.TemporaryDirectory() as tmp:
        bin_dir = Path(tmp)
        stubs = {
            "systemctl": (
                '#!/bin/sh\ncase "$*" in '
                f'*InvocationID*) echo "{invocation}";; '
                f'*ExecMainStatus*) echo "{status}";; '
                f'*Result*) echo "{result}";; '
                f'*LoadState*) echo "{load}";; '
                f'*ActiveState*) echo "{active}";; '
                f'*SubState*) echo "{sub}";; '
                f'*ExecMainExitTimestampMonotonic*) echo "{exited}";; '
                '*) echo ;; esac\n'
            ),
            "journalctl": (
                '#!/bin/sh\n'
                f'case " $* " in *"_SYSTEMD_INVOCATION_ID={invocation}"*)\n'
                f"cat <<'CURRENT'\n{log}\nCURRENT\n"
                ';; *)\n'
                f"cat <<'STALE'\n{stale_log}\nSTALE\n"
                ';; esac\n'
            ),
            "id": "#!/bin/sh\necho 0\n",
        }
        if next_exited is not None:
            # Change the exit timestamp on the second metadata snapshot.
            old = f'*ExecMainExitTimestampMonotonic*) echo "{exited}";; '
            new = (
                '*ExecMainExitTimestampMonotonic*) '
                f'if [ -f "{bin_dir}/seen" ]; then echo "{next_exited}"; '
                f'else touch "{bin_dir}/seen"; echo "{exited}"; fi;; '
            )
            stubs["systemctl"] = stubs["systemctl"].replace(old, new)
        for name, body in stubs.items():
            path = bin_dir / name
            path.write_text(body)
            path.chmod(path.stat().st_mode | stat.S_IEXEC)
        env = dict(os.environ, PATH=f"{bin_dir}:{os.environ['PATH']}")
        return subprocess.run(
            ["bash", str(SCRIPT), *args], env=env, capture_output=True, text=True, check=False
        )


class DiagnoseOffsiteBackupUnit(unittest.TestCase):
    def test_classifies_ssh_auth_and_never_prints_journal_content(self):
        out = run(
            "sftp://user:hunter2@host.example/x\ntoken=abc123SECRET\n"
            "AGE-SECRET-KEY-1QQQQ\nuser@host: Permission denied (publickey)."
        )
        self.assertIn("failure_class=SSH_AUTH_KEY_REJECTED", out.stdout)
        for leaked in ("hunter2", "abc123SECRET", "AGE-SECRET-KEY", "host.example",
                       "Permission denied"):
            self.assertNotIn(leaked, out.stdout)
        self.assertIn("raw_output_suppressed=yes", out.stdout)
        self.assertIn("mutations=NONE", out.stdout)

    def test_rejects_any_argument(self):
        for args in (("other.service",), ("--unit", "x"), ("/tmp/receipt",)):
            result = run("x", args)
            self.assertEqual(result.returncode, 2)
            self.assertIn("BLOCKED=NO_ARGUMENTS_ACCEPTED", result.stdout)
            self.assertNotIn("failure_class", result.stdout)

    def test_does_not_read_executable_contents(self):
        code = SCRIPT.read_text()
        self.assertNotIn("exec_interpreter", code)
        self.assertNotRegex(code, r"\bhead\b[^\n]*\"\$exec_path\"")
        self.assertNotRegex(code, r"\bcat\b[^\n]*\$exec_path")

    def test_other_classes(self):
        cases = {
            "Host key verification failed.": "SSH_HOSTKEY",
            "ssh: connect to host x port 22: Connection timed out": "NETWORK_OR_REMOTE_DOWN",
            "Failed to copy: storageQuotaExceeded": "DISK_OR_REMOTE_QUOTA",
            "oauth2: invalid_grant": "REMOTE_AUTH_TOKEN",
            "something odd happened": "UNKNOWN_EXIT_255_NEEDS_LOG",
        }
        for line, expected in cases.items():
            with self.subTest(expected=expected):
                self.assertIn(f"failure_class={expected}", run(line).stdout)

    def test_old_invocation_errors_do_not_contaminate_current_failure(self):
        result = run(
            "latest invocation: non-specific failure",
            stale_log="old invocation: Permission denied (publickey).",
        )
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertIn("journal_scope=EXACT_INVOCATION", result.stdout)
        self.assertIn("failure_class=UNKNOWN_EXIT_255_NEEDS_LOG", result.stdout)
        self.assertNotIn("SSH_AUTH_KEY_REJECTED", result.stdout)

    def test_missing_or_invalid_invocation_fails_closed(self):
        for invocation in ("", "invalid", "0" * 31, "z" * 32):
            with self.subTest(invocation=invocation):
                result = run(
                    "Permission denied (publickey).", invocation=invocation,
                    stale_log="Permission denied (publickey).",
                )
                self.assertEqual(result.returncode, 0, result.stderr)
                self.assertIn("journal_scope=UNAVAILABLE", result.stdout)
                self.assertIn("failure_class=UNKNOWN_EXIT_255_NEEDS_LOG", result.stdout)

    def test_non_255_exit_does_not_classify_old_or_current_journal(self):
        result = run(
            "Permission denied (publickey).", status="0", result="success",
            active="inactive", sub="dead", stale_log="Permission denied (publickey).",
        )
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertIn("journal_scope=UNAVAILABLE", result.stdout)
        self.assertIn("failure_class=NOT_EXIT_255", result.stdout)
        self.assertNotIn("SSH_AUTH_KEY_REJECTED", result.stdout)

    def test_non_255_failed_exit_does_not_claim_exit_255(self):
        result = run("Permission denied (publickey).", status="1")
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertIn("journal_scope=UNAVAILABLE", result.stdout)
        self.assertIn("failure_class=NOT_EXIT_255", result.stdout)
        self.assertNotIn("SSH_AUTH_KEY_REJECTED", result.stdout)
        self.assertIn("mutations=NONE", result.stdout)

    def test_unproven_completion_stays_unknown(self):
        cases = [
            {"exited": "0"},
            {"exited": "unknown"},
            {"load": "not-found"},
            {"active": "active", "sub": "running"},
            {"active": "activating", "sub": "start"},
        ]
        for overrides in cases:
            with self.subTest(overrides=overrides):
                args = {"status": "0", "result": "success", "active": "inactive",
                        "sub": "dead", **overrides}
                out = run("Permission denied (publickey).", **args)
                self.assertEqual(out.returncode, 0, out.stderr)
                self.assertIn("failure_class=UNKNOWN_EXIT_255_NEEDS_LOG", out.stdout)
                self.assertIn("journal_scope=UNAVAILABLE", out.stdout)
                self.assertNotIn("SSH_AUTH_KEY_REJECTED", out.stdout)

    def test_changing_snapshot_discards_classification(self):
        for status in ("0", "255"):
            out = run("Permission denied (publickey).", status=status, next_exited="123457")
            self.assertEqual(out.returncode, 0, out.stderr)
            self.assertIn("failure_class=UNKNOWN_EXIT_255_NEEDS_LOG", out.stdout)
            self.assertIn("journal_scope=UNAVAILABLE", out.stdout)

    def test_zero_invocation_id_is_not_a_journal_identity(self):
        out = run("Permission denied (publickey).", invocation="0" * 32)
        self.assertIn("journal_scope=UNAVAILABLE", out.stdout)
        self.assertIn("failure_class=UNKNOWN_EXIT_255_NEEDS_LOG", out.stdout)

    def test_script_is_read_only(self):
        code = "\n".join(
            line for line in SCRIPT.read_text().splitlines()
            if not line.lstrip().startswith("#")
        )
        forbidden = [
            r"\bsystemctl\s+(start|stop|restart|reload|enable|disable|kill|daemon-reload)",
            r"(^|[;&|\s])rm\s", r"\brclone\s+(copy|sync|delete|move|purge)",
            r"(^|[;&|(]\s*)(ssh|sftp|scp|curl|wget|nc)\s", r"\bchmod\b", r"\bchown\b",
            r"\bcat\s+/etc", r"\bmv\s", r"\bsed\s+-i",
        ]
        import re
        for pattern in forbidden:
            self.assertIsNone(re.search(pattern, code), pattern)


    def test_sensitive_systemd_metadata_never_read_or_printed(self):
        code = SCRIPT.read_text()
        for forbidden in (
            "kv exec_path", "kv working_directory", "kv run_as_user",
            "show ExecStart", "show EnvironmentFiles", "show WorkingDirectory",
            "show User", "ssh_file:", "getent passwd",
        ):
            with self.subTest(forbidden=forbidden):
                self.assertNotIn(forbidden, code)
        self.assertIn("kv metadata_paths_exposed no", code)
        result = run("nothing special", active="/root/private_key.pem", sub="")
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertNotIn("/root/private_key.pem", result.stdout)
        self.assertIn("active_state=unknown/", result.stdout)

    def test_systemd_show_properties_fixed_allowlist(self):
        import re
        code = SCRIPT.read_text()
        queried = set(re.findall(r"\bshow(?:_enum)?\s+([A-Za-z]+)", code))
        self.assertEqual(
            queried,
            {"LoadState", "ActiveState", "SubState", "Result", "ExecMainStatus",
             "InvocationID", "ExecMainExitTimestampMonotonic"},
        )


if __name__ == "__main__":
    unittest.main()
