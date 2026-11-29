import importlib.util
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

P = Path(__file__).resolve().parents[1] / "scripts/operations/repair-elite-a892-inline-inertia-views-20261129.py"
spec = importlib.util.spec_from_file_location("inline_views", P)
m = importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)


class InlineViewsTest(unittest.TestCase):
    def test_warm_uses_private_mount_and_accepts_four_files(self):
        names = sorted(["a"*32+".blade.php", "b"*32+".blade.php",
                        "c"*32+".php", "d"*32+".php"])
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            for name in names:
                (root/name).write_text("fixture")
            result = ("\n".join("GENERATED="+n for n in names)+"\nCOMPILE_OK\n").encode()
            with patch.object(m, "command", return_value=result) as cmd:
                self.assertEqual(m.warm(root), names)
                self.assertIn("--mount", cmd.call_args.args[0])
                self.assertIn("private", cmd.call_args.args[0])

    def test_reject_missing_or_duplicate_generated_file(self):
        with tempfile.TemporaryDirectory() as tmp:
            with patch.object(m, "command", return_value=b"COMPILE_OK\n"):
                with self.assertRaisesRegex(ValueError, "GENERATED_NAMES"):
                    m.warm(Path(tmp))

    def test_exact_component_and_immutable_public_acceptance_contract(self):
        self.assertIn("Inertia\\View\\Components\\Head::class", m.PHP_COMPILE)
        self.assertIn("Inertia\\View\\Components\\App::class", m.PHP_COMPILE)
        self.assertIn("newInstanceWithoutConstructor", m.PHP_COMPILE)
        self.assertIn("hash('xxh128', $contents)", m.PHP_COMPILE)
        self.assertIn("isExpired($source)", m.PHP_COMPILE)
        self.assertIn("mount --bind", m.NAMESPACE)
        source = P.read_text()
        self.assertIn('public_http()', source)
        self.assertIn('exchange(VIEWS, next_views)', source)
        self.assertIn('replace_seal(current, old_seal)', source)
        self.assertIn('"/usr/bin/findmnt"', source)


if __name__ == "__main__":
    unittest.main()
