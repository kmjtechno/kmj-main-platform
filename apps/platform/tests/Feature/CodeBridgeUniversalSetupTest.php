<?php

use Tests\TestCase;

uses(TestCase::class);

test('universal windows ai setup script is served with canonical mcp endpoint and safe headers', function () {
    $response = $this->get('/install-ai-universal.ps1');

    $response->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertSee('https://kmjtechno.com/mcp', false)
        ->assertSee('KMJ CodeBridge - Universal AI Auto-Setup (Windows)', false)
        ->assertSee('OpenAI Codex', false)
        ->assertSee('Antigravity', false)
        ->assertSee('Cursor', false)
        ->assertSee('VS Code', false);
});

test('universal unix ai setup script is served with canonical mcp endpoint and safe headers', function () {
    $response = $this->get('/install-ai-universal.sh');

    $response->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertSee('#!/usr/bin/env bash', false)
        ->assertSee('https://kmjtechno.com/mcp', false)
        ->assertSee('KMJ CodeBridge - Universal AI Auto-Setup (macOS / Linux)', false);
});
