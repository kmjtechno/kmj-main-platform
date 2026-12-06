#!/usr/bin/env python3
"""Guard external action references on protected staging release paths."""
from pathlib import Path
import re
import unittest

ROOT = Path(__file__).resolve().parents[2]
WORKFLOWS = (
    '.github/workflows/staging-promotion-gate.yml',
    '.github/workflows/locked-ui-responsive-qa.yml',
    '.github/workflows/disposable-postgres-release-gate.yml',
    '.github/workflows/staging-vps-deploy-fixed.yml',
    '.github/workflows/kmj-root-stage-source-only.yml',
    '.github/workflows/elite-owner-activation-broker.yml',
    '.github/workflows/elite-stage-root-preparation-qa.yml',
    '.github/workflows/staging-explicit-sha-approval-contract.yml',
)
ACTION = re.compile(r'^\s*(?:-\s*)?uses:\s*([^\s#]+)', re.MULTILINE)
PINNED = re.compile(r'\A[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+@[a-f0-9]{40}\Z')


class ReleaseActionPinsTest(unittest.TestCase):
    def test_external_actions_are_immutable_in_all_protected_release_workflows(self):
        for workflow in WORKFLOWS:
            with self.subTest(workflow=workflow):
                source = (ROOT / workflow).read_text(encoding='utf-8')
                references = ACTION.findall(source)
                external = [ref for ref in references if not ref.startswith('./')]
                self.assertGreater(len(external), 0, 'No external actions found; check parser and file')
                for ref in external:
                    self.assertRegex(ref, PINNED, f'{workflow}: unpinned external action {ref}')


if __name__ == '__main__':
    unittest.main()
