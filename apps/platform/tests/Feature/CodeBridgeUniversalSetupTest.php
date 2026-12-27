<?php

namespace Tests\Feature;

use Tests\TestCase;

class CodeBridgeUniversalSetupTest extends TestCase
{
    public function test_universal_windows_ai_setup_script_is_served_with_canonical_mcp_endpoint_and_safe_headers(): void
    {
        $response = $this->get('/install-ai-universal.ps1');

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertSee('https://kmjtechno.com/mcp', false)
            ->assertSee('KMJ CodeBridge - Universal AI Auto-Setup (Windows)', false)
            ->assertSee('OpenAI Codex', false)
            ->assertSee('Antigravity', false)
            ->assertSee('Cursor', false)
            ->assertSee('VS Code', false);
    }

    public function test_universal_unix_ai_setup_script_is_served_with_canonical_mcp_endpoint_and_safe_headers(): void
    {
        $response = $this->get('/install-ai-universal.sh');

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertSee('#!/usr/bin/env bash', false)
            ->assertSee('https://kmjtechno.com/mcp', false)
            ->assertSee('KMJ CodeBridge - Universal AI Auto-Setup (macOS / Linux)', false);
    }
}
