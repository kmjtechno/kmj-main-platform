"""Isolated, no-network worker tests for ModelFabric private-source admission."""
import asyncio
import hashlib
import json
import os
import unittest
from unittest.mock import AsyncMock, Mock, patch

import httpx

from controller.modelfabric_worker import ModelFabricOnlyClient
from controller.model_router import NoFreeRouteAvailable


class ModelFabricOnlyWorkerTests(unittest.TestCase):
    def _env(self):
        return patch.dict(os.environ, {
            "KMJ_MODELFABRIC_TOKEN": "test-scoped-private-source-token",
            "KMJ_MODELFABRIC_PRIVATE_SOURCE_APPROVED": "true",
            "KMJ_MODELFABRIC_ONLY": "true",
        }, clear=True)

    def _messages(self):
        return [{"role": "system", "content": "Safe coding task"},
                {"role": "user", "content": "Review synthetic fixture only"}]

    def test_missing_token_or_owner_consent_makes_zero_requests(self):
        calls = []
        def handler(request):
            calls.append(request.method)
            raise AssertionError("No network allowed")
        client = ModelFabricOnlyClient(httpx.MockTransport(handler))
        with patch.dict(os.environ, {}, clear=True):
            with self.assertRaises(NoFreeRouteAvailable):
                asyncio.run(client.complete(self._messages()))
            state = asyncio.run(client.status())
        self.assertEqual(calls, [])
        self.assertEqual(state["eligible_confidential_verified_zero"], 0)

    def test_exact_digest_single_use_ticket_and_no_direct_provider(self):
        seen = []
        def handler(request):
            seen.append(request)
            self.assertTrue(str(request.url).startswith(ModelFabricOnlyClient.BASE))
            self.assertEqual(request.headers["X-ModelFabric-Policy"], "strict-free-cloud")
            self.assertEqual(request.headers["authorization"], "Bearer test-scoped-private-source-token")
            if request.method == "GET":
                digest = request.headers["X-ModelFabric-Request-Digest"]
                return httpx.Response(200, json={"modelfabric": {
                    "policy": "strict-free-cloud", "scope": "private-source-coding",
                    "status": "ROUTE_AVAILABLE", "free_routes": 1,
                    "native_admission": {
                        "source": "kmj_native_provider_admission",
                        "request_digest": digest,
                        "requests_remaining": 3, "ticket": "A" * 64,
                    },
                }})
            self.assertEqual(request.method, "POST")
            self.assertEqual(request.headers["X-ModelFabric-Admission-Ticket"], "A" * 64)
            body = bytes(request.content)
            digest = hashlib.sha256(
                ModelFabricOnlyClient.CHAT_URL.encode()
                + b"\n" + b"test-scoped-private-source-token" + b"\n" + body
            ).hexdigest()
            self.assertEqual(seen[0].headers["X-ModelFabric-Request-Digest"], digest)
            data = json.loads(body)
            self.assertEqual(set(data), {"model", "messages", "max_tokens", "stream"})
            self.assertEqual(data["model"], "modelfabric-auto")
            self.assertEqual(data["max_tokens"], 4096)
            self.assertNotIn("temperature", data)
            return httpx.Response(200, json={
                "choices": [{"message": {"content": "synthetic patch"}, "finish_reason": "stop"}],
                "modelfabric": {"policy": "strict-free-cloud", "provider": "verified-zero"},
            })
        with self._env():
            result = asyncio.run(ModelFabricOnlyClient(httpx.MockTransport(handler)).complete(self._messages()))
        self.assertEqual([request.method for request in seen], ["GET", "POST"])
        self.assertEqual(result["provider"], "modelfabric")
        self.assertEqual(result["response"]["choices"][0]["message"]["content"], "synthetic patch")

    def test_readonly_status_rejects_catalog_only_route_without_native_ticket(self):
        seen = []
        def handler(request):
            seen.append(request)
            self.assertEqual(request.method, "GET")
            self.assertEqual(
                request.headers["X-ModelFabric-Request-Digest"],
                ModelFabricOnlyClient.PREFLIGHT_DIGEST,
            )
            return httpx.Response(200, json={"modelfabric": {
                "policy": "strict-free-cloud", "scope": "private-source-coding",
                "status": "ROUTE_AVAILABLE", "free_routes": 1,
                "native_admission": None,
            }})
        with self._env():
            status = asyncio.run(ModelFabricOnlyClient(httpx.MockTransport(handler)).status())
        self.assertEqual(status["eligible_confidential_verified_zero"], 0)
        self.assertEqual([request.method for request in seen], ["GET"])

    def test_readonly_native_ticket_status_never_posts_source(self):
        seen = []
        def handler(request):
            seen.append(request)
            self.assertEqual(request.method, "GET")
            self.assertEqual(bytes(request.content), b"")
            digest = request.headers["X-ModelFabric-Request-Digest"]
            self.assertEqual(digest, ModelFabricOnlyClient.PREFLIGHT_DIGEST)
            return httpx.Response(200, json={"modelfabric": {
                "policy": "strict-free-cloud", "scope": "private-source-coding",
                "status": "ROUTE_AVAILABLE", "free_routes": 1,
                "native_admission": {
                    "source": "kmj_native_provider_admission",
                    "request_digest": digest,
                    "requests_remaining": 1, "ticket": "B" * 64,
                },
            }})
        with self._env():
            status = asyncio.run(ModelFabricOnlyClient(httpx.MockTransport(handler)).status())
        self.assertEqual(status["eligible_confidential_verified_zero"], 1)
        self.assertEqual([request.method for request in seen], ["GET"])

    def test_missing_or_mismatched_admission_never_posts_source(self):
        for admission in [None, {"ticket": "A" * 64, "request_digest": "f" * 64,
                                "source": "kmj_native_provider_admission", "requests_remaining": 3},
                          {"ticket": "A" * 64, "request_digest": None,
                           "source": "kmj_native_provider_admission", "requests_remaining": 0}]:
            calls = []
            def handler(request):
                calls.append(request.method)
                payload = {"policy": "strict-free-cloud", "scope": "private-source-coding",
                           "status": "ROUTE_AVAILABLE", "free_routes": 1}
                if admission is not None:
                    payload["native_admission"] = admission
                return httpx.Response(200, json={"modelfabric": payload})
            with self._env():
                with self.assertRaises(NoFreeRouteAvailable):
                    asyncio.run(ModelFabricOnlyClient(httpx.MockTransport(handler)).complete(self._messages()))
            self.assertEqual(calls, ["GET"])

    def test_boolean_or_noninteger_quota_never_admits_private_source(self):
        # Python bool subclasses int: True must never pass as one free route
        # or one remaining single-use native-admission request.
        invalid_pairs = (
            (True, 1), (False, 1), (1, True), (1, False),
            ("1", 1), (1, "1"), (1.0, 1), (1, 1.0),
        )
        for free_routes, remaining in invalid_pairs:
            seen = []
            def handler(request):
                seen.append(request.method)
                self.assertEqual(request.method, "GET")
                digest = request.headers["X-ModelFabric-Request-Digest"]
                return httpx.Response(200, json={"modelfabric": {
                    "policy": "strict-free-cloud",
                    "scope": "private-source-coding",
                    "status": "ROUTE_AVAILABLE",
                    "free_routes": free_routes,
                    "native_admission": {
                        "source": "kmj_native_provider_admission",
                        "request_digest": digest,
                        "requests_remaining": remaining,
                        "ticket": "C" * 64,
                    },
                }})
            with self.subTest(free_routes=free_routes, remaining=remaining), self._env():
                client = ModelFabricOnlyClient(httpx.MockTransport(handler))
                state = asyncio.run(client.status())
                self.assertEqual(state["eligible_confidential_verified_zero"], 0)
                with self.assertRaises(NoFreeRouteAvailable):
                    asyncio.run(client.complete(self._messages()))
            self.assertEqual(seen, ["GET", "GET"])

    def test_no_free_route_or_wrong_scope_does_not_post(self):
        for policy in [
            {"status": "NO_FREE_ROUTE_AVAILABLE", "scope": "private-source-coding",
             "policy": "strict-free-cloud", "free_routes": 0},
            {"status": "ROUTE_AVAILABLE", "scope": "general-chat",
             "policy": "strict-free-cloud", "free_routes": 1},
            {"status": "ROUTE_AVAILABLE", "scope": "private-source-coding",
             "policy": "default", "free_routes": 1},
        ]:
            calls = []
            def handler(request):
                calls.append(request.method)
                return httpx.Response(200, json={"modelfabric": policy})
            with self._env():
                with self.assertRaises(NoFreeRouteAvailable):
                    asyncio.run(ModelFabricOnlyClient(httpx.MockTransport(handler)).complete(self._messages()))
            self.assertEqual(calls, ["GET"])

    def test_source_never_downgrades_to_public_or_chat(self):
        with self._env():
            client = ModelFabricOnlyClient(httpx.MockTransport(lambda req: (_ for _ in ()).throw(AssertionError("network"))))
            for route, classification in [("chat", "confidential"), ("coding", "public")]:
                with self.assertRaises(NoFreeRouteAvailable):
                    asyncio.run(client.complete(self._messages(), route=route, data_classification=classification))

    def test_worker_uses_only_modelfabric_when_flag_enabled(self):
        from controller.persistent_worker import propose_patch
        with self._env(), patch("controller.persistent_worker.ModelFabricOnlyClient") as model, \
                patch("controller.model_router.FreeCloudRouter") as old, \
                patch("controller.persistent_worker.run", return_value=Mock(returncode=0, stdout="", stderr="")):
            patch_text = "diff --git a/docs/a.md b/docs/a.md\n--- a/docs/a.md\n+++ b/docs/a.md\n@@ -1 +1 @@\n-a\n+b\n"
            payload = {"summary": "Synthetic", "patch": patch_text, "tests": []}
            model.return_value.complete = AsyncMock(return_value={
                "response": {"choices": [{"message": {"content": json.dumps(payload)}}]},
            })
            response, _ = asyncio.run(propose_patch(
                {"number": 1, "title": "Synthetic test", "body": "Fixture"},
                "FILE docs/a.md\na\nEND FILE", ["docs/a.md"],
            ))
            self.assertEqual(response["patch"], patch_text)
            old.assert_not_called()
            model.return_value.complete.assert_awaited_once()
