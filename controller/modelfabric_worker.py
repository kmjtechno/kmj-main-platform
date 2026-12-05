"""Private-source ModelFabric-only worker adapter: no direct-provider fallback.

The existing Main Platform gateway controls verified-zero price, privacy, quota and
single-use native admission. This client never trusts a model name from a caller,
does not retry a POST, and cannot send code without an owner-enabled scoped token.
"""
from __future__ import annotations

import hashlib
import json
import os
import re
from typing import Any

import httpx

from controller.model_router import NoFreeRouteAvailable


class ModelFabricOnlyClient:
    # Match the hard-coded canonical digest in ModelFabricApiController.
    BASE = "https://kmjtechno.com/api/modelfabric/v1"
    CHAT_URL = BASE + "/chat/completions"
    MODELS_URL = BASE + "/models"
    # Ticket issuance is read-only; a catalog route alone cannot establish
    # readiness for native private-source coding.
    PREFLIGHT_DIGEST = hashlib.sha256(
        b"KMJ-MODELFABRIC-NATIVE-READONLY-PREFLIGHT-v1"
    ).hexdigest()

    def __init__(self, transport: httpx.AsyncBaseTransport | None = None) -> None:
        self._transport = transport

    @staticmethod
    def _token() -> str:
        approved = os.getenv("KMJ_MODELFABRIC_PRIVATE_SOURCE_APPROVED", "").lower()
        token = os.getenv("KMJ_MODELFABRIC_TOKEN", "").strip()
        if approved != "true" or not token:
            raise NoFreeRouteAvailable("MODELFABRIC_OWNER_CONSENT_OR_TOKEN_MISSING")
        if any(ch.isspace() for ch in token) or len(token) > 128:
            raise NoFreeRouteAvailable("MODELFABRIC_TOKEN_INVALID")
        return token

    @staticmethod
    def _headers(token: str) -> dict[str, str]:
        return {
            "Authorization": "Bearer " + token,
            "X-ModelFabric-Policy": "strict-free-cloud",
            "Accept": "application/json",
            "Content-Type": "application/json",
        }

    @staticmethod
    def _check_plan(payload: Any, digest: str | None = None) -> dict[str, Any]:
        if not isinstance(payload, dict):
            raise NoFreeRouteAvailable("MODELFABRIC_PLAN_INVALID")
        plan = payload.get("modelfabric")
        if not isinstance(plan, dict) or plan.get("policy") != "strict-free-cloud" \
                or plan.get("scope") != "private-source-coding" \
                or plan.get("status") != "ROUTE_AVAILABLE" \
                or not isinstance(plan.get("free_routes"), int) \
                or plan["free_routes"] < 1:
            raise NoFreeRouteAvailable("NO_CONFIDENTIAL_FREE_ROUTE_AVAILABLE")
        if digest is not None:
            ticket = plan.get("native_admission")
            if not isinstance(ticket, dict) \
                    or ticket.get("source") != "kmj_native_provider_admission" \
                    or ticket.get("request_digest") != digest \
                    or not isinstance(ticket.get("requests_remaining"), int) \
                    or ticket["requests_remaining"] < 1 \
                    or not isinstance(ticket.get("ticket"), str) \
                    or re.fullmatch(r"[A-Za-z0-9]{64}", ticket["ticket"]) is None:
                raise NoFreeRouteAvailable("MODELFABRIC_NATIVE_ADMISSION_UNAVAILABLE")
            return ticket
        return plan

    def _client(self) -> httpx.AsyncClient:
        return httpx.AsyncClient(
            transport=self._transport, timeout=20, follow_redirects=False,
            trust_env=False,
        )

    async def status(self) -> dict[str, Any]:
        configured = False
        healthy = False
        try:
            token = self._token()
            configured = True
            async with self._client() as client:
                # A planning-only free route can exist with no usable native
                # admission (for example, exhausted provider quota). Never
                # report worker readiness from the catalog alone.
                response = await client.get(
                    self.MODELS_URL,
                    headers={**self._headers(token),
                             "X-ModelFabric-Request-Digest": self.PREFLIGHT_DIGEST},
                )
                if response.status_code != 200:
                    raise NoFreeRouteAvailable("MODELFABRIC_PREFLIGHT_DENIED")
                self._check_plan(response.json(), self.PREFLIGHT_DIGEST)
                healthy = True
        except (NoFreeRouteAvailable, httpx.HTTPError, ValueError, KeyError, TypeError):
            pass
        return {
            "configured_providers": ["modelfabric"] if configured else [],
            "reachable_providers": ["modelfabric"] if healthy else [],
            "provider_errors": {} if healthy else {"modelfabric": "NO_APPROVED_FREE_ROUTE"},
            "eligible_verified_zero": int(healthy),
            "eligible_public_verified_zero": 0,
            "eligible_confidential_verified_zero": int(healthy),
            "paid_fallback": "PROHIBITED",
            "local_llm": "PROHIBITED",
        }

    async def complete(
        self,
        messages: list[dict[str, str]],
        route: str = "coding",
        temperature: float = 0.1,
        data_classification: str = "confidential",
    ) -> dict[str, Any]:
        # There is no public/source downgrade and no direct provider fallback.
        if route != "coding" or data_classification != "confidential":
            raise NoFreeRouteAvailable("MODELFABRIC_PRIVATE_CODE_ONLY")
        token = self._token()
        if not isinstance(messages, list) or not 1 <= len(messages) <= 64 \
                or any(not isinstance(message, dict)
                       or set(message) != {"role", "content"}
                       or message["role"] not in ("system", "user", "assistant")
                       or not isinstance(message["content"], str)
                       for message in messages) \
                or sum(len(message["content"].encode("utf-8")) for message in messages) > 200000:
            raise NoFreeRouteAvailable("MODELFABRIC_REQUEST_INVALID")

        # The PHP native ticket binds the exact UTF-8 JSON bytes and bearer to
        # this canonical URL; post content=body_bytes, never json= which may
        # serialize it differently.
        body = json.dumps(
            {"model": "modelfabric-auto", "messages": messages,
             "max_tokens": 4096, "stream": False},
            separators=(",", ":"), ensure_ascii=False,
        ).encode("utf-8")
        digest = hashlib.sha256(
            self.CHAT_URL.encode("utf-8") + b"\n" + token.encode("utf-8") + b"\n" + body
        ).hexdigest()
        try:
            async with self._client() as client:
                headers = self._headers(token)
                response = await client.get(
                    self.MODELS_URL,
                    headers={**headers, "X-ModelFabric-Request-Digest": digest},
                )
                if response.status_code != 200:
                    raise NoFreeRouteAvailable("MODELFABRIC_PREFLIGHT_DENIED")
                admission = self._check_plan(response.json(), digest)

                response = await client.post(
                    self.CHAT_URL,
                    headers={**headers, "X-ModelFabric-Admission-Ticket": admission["ticket"]},
                    content=body,
                )
                if response.status_code != 200:
                    raise NoFreeRouteAvailable("MODELFABRIC_COMPLETION_DENIED")
                payload = response.json()
        except (httpx.HTTPError, ValueError, KeyError, TypeError) as error:
            raise NoFreeRouteAvailable("MODELFABRIC_REQUEST_FAILED") from None
        # Never log the body/token/upstream error or silently accept a partial
        # output as a complete code patch.
        try:
            item = payload["choices"][0]
            content = item["message"]["content"]
            policy = payload["modelfabric"]["policy"]
        except (KeyError, TypeError, IndexError):
            raise NoFreeRouteAvailable("MODELFABRIC_RESPONSE_INVALID") from None
        if not isinstance(content, str) or not content.strip() \
                or item.get("finish_reason") != "stop" \
                or policy != "strict-free-cloud":
            raise NoFreeRouteAvailable("MODELFABRIC_RESPONSE_INCOMPLETE")

        return {
            "model": "modelfabric-auto",
            "provider": "modelfabric",
            "verification": "server-native-strict-free-cloud-admission",
            "response": payload,
        }
