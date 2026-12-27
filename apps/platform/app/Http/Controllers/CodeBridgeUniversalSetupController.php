<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

class CodeBridgeUniversalSetupController extends Controller
{
    public function windows(): Response
    {
        $script = <<<'POWERSHELL'
$ErrorActionPreference = 'Stop'

$endpoint = 'https://kmjtechno.com/mcp'
$serverName = 'kmj-codebridge'
$configured = [System.Collections.Generic.List[string]]::new()
$skipped = [System.Collections.Generic.List[string]]::new()

Write-Host ''
Write-Host 'KMJ CodeBridge - Universal AI Auto-Setup (Windows)' -ForegroundColor Cyan
Write-Host "Remote MCP endpoint: $endpoint (OAuth sign-in, no API keys stored)" -ForegroundColor DarkGray
Write-Host ''

function Merge-JsonMcpConfig {
    param(
        [Parameter(Mandatory = $true)][string]$FilePath,
        [Parameter(Mandatory = $true)][string]$RootKey,
        [Parameter(Mandatory = $true)][hashtable]$Entry
    )

    $parent = Split-Path -Parent $FilePath
    if (-not (Test-Path -LiteralPath $parent)) {
        New-Item -ItemType Directory -Path $parent -Force | Out-Null
    }

    $data = @{}
    if (Test-Path -LiteralPath $FilePath) {
        $raw = Get-Content -LiteralPath $FilePath -Raw -ErrorAction SilentlyContinue
        if (-not [string]::IsNullOrWhiteSpace($raw)) {
            $parsed = $raw | ConvertFrom-Json -AsHashtable
            if ($parsed -is [hashtable]) {
                $data = $parsed
            }
        }
    }

    if (-not $data.ContainsKey($RootKey) -or -not ($data[$RootKey] -is [hashtable])) {
        $data[$RootKey] = @{}
    }

    $data[$RootKey][$serverName] = $Entry
    $json = $data | ConvertTo-Json -Depth 12
    Set-Content -LiteralPath $FilePath -Value $json -Encoding UTF8
}

# 1. OpenAI Codex CLI / IDE
$codexCmd = Get-Command codex -ErrorAction SilentlyContinue
if ($codexCmd) {
    try {
        & codex mcp add $serverName --url $endpoint | Out-Null
        $configured.Add('OpenAI Codex CLI / IDE')
    } catch {
        $skipped.Add('OpenAI Codex CLI (run: codex mcp add kmj-codebridge --url https://kmjtechno.com/mcp)')
    }
} else {
    $codexDir = Join-Path $HOME '.codex'
    if (Test-Path -LiteralPath $codexDir) {
        $codexConfig = Join-Path $codexDir 'config.toml'
        $existingToml = if (Test-Path -LiteralPath $codexConfig) { Get-Content -LiteralPath $codexConfig -Raw } else { '' }
        if ($existingToml -notmatch '\[mcp_servers\.kmj-codebridge\]') {
            $block = "`r`n[mcp_servers.kmj-codebridge]`r`nurl = `"$endpoint`"`r`n"
            Add-Content -LiteralPath $codexConfig -Value $block -Encoding UTF8
        }
        $configured.Add('OpenAI Codex (~/.codex/config.toml)')
    }
}

# 2. Claude Code CLI
$claudeCmd = Get-Command claude -ErrorAction SilentlyContinue
if ($claudeCmd) {
    try {
        & claude mcp add --transport http $serverName $endpoint | Out-Null
        $configured.Add('Claude Code CLI')
    } catch {
        $skipped.Add('Claude Code CLI (run: claude mcp add --transport http kmj-codebridge https://kmjtechno.com/mcp)')
    }
}

# 3. Cursor
$cursorDir = Join-Path $HOME '.cursor'
if (Test-Path -LiteralPath $cursorDir) {
    try {
        Merge-JsonMcpConfig -FilePath (Join-Path $cursorDir 'mcp.json') -RootKey 'mcpServers' -Entry @{
            url = $endpoint
        }
        $configured.Add('Cursor (~/.cursor/mcp.json)')
    } catch {
        $skipped.Add('Cursor (existing mcp.json could not be parsed safely)')
    }
}

# 4. VS Code & VS Code Insiders (GitHub Copilot Agent Mode)
if ($env:APPDATA) {
    $vsCodeUser = Join-Path $env:APPDATA 'Code\User'
    if (Test-Path -LiteralPath $vsCodeUser) {
        try {
            Merge-JsonMcpConfig -FilePath (Join-Path $vsCodeUser 'mcp.json') -RootKey 'servers' -Entry @{
                type = 'http'
                url  = $endpoint
            }
            $configured.Add('VS Code / GitHub Copilot')
        } catch {
            $skipped.Add('VS Code (existing mcp.json could not be parsed safely)')
        }
    }

    $vsCodeInsidersUser = Join-Path $env:APPDATA 'Code - Insiders\User'
    if (Test-Path -LiteralPath $vsCodeInsidersUser) {
        try {
            Merge-JsonMcpConfig -FilePath (Join-Path $vsCodeInsidersUser 'mcp.json') -RootKey 'servers' -Entry @{
                type = 'http'
                url  = $endpoint
            }
            $configured.Add('VS Code Insiders')
        } catch {
            $skipped.Add('VS Code Insiders (existing mcp.json could not be parsed safely)')
        }
    }
}

# 5. Windsurf
$windsurfDir = Join-Path $HOME '.codeium\windsurf'
if (Test-Path -LiteralPath $windsurfDir) {
    try {
        Merge-JsonMcpConfig -FilePath (Join-Path $windsurfDir 'mcp_config.json') -RootKey 'mcpServers' -Entry @{
            serverUrl = $endpoint
        }
        $configured.Add('Windsurf (~/.codeium/windsurf/mcp_config.json)')
    } catch {
        $skipped.Add('Windsurf (existing mcp_config.json could not be parsed safely)')
    }
}

# 6. Gemini CLI & Antigravity
$antigravityDir = Join-Path $HOME '.gemini\antigravity'
if (Test-Path -LiteralPath $antigravityDir) {
    try {
        Merge-JsonMcpConfig -FilePath (Join-Path $antigravityDir 'mcp_config.json') -RootKey 'mcpServers' -Entry @{
            serverUrl = $endpoint
        }
        $configured.Add('Antigravity (~/.gemini/antigravity/mcp_config.json)')
    } catch {
        $skipped.Add('Antigravity (existing mcp_config.json could not be parsed safely)')
    }
}

$geminiDir = Join-Path $HOME '.gemini'
if (Test-Path -LiteralPath $geminiDir) {
    try {
        Merge-JsonMcpConfig -FilePath (Join-Path $geminiDir 'settings.json') -RootKey 'mcpServers' -Entry @{
            httpUrl = $endpoint
        }
        $configured.Add('Gemini CLI (~/.gemini/settings.json)')
    } catch {
        $skipped.Add('Gemini CLI (existing settings.json could not be parsed safely)')
    }
}

try {
    Set-Clipboard -Value $endpoint -ErrorAction SilentlyContinue
} catch {
}

if ($configured.Count -gt 0) {
    Write-Host 'Configured AI apps:' -ForegroundColor Green
    foreach ($item in $configured) {
        Write-Host "  [OK] $item" -ForegroundColor Green
    }
} else {
    Write-Host 'No supported local AI IDE/CLI configs were found yet.' -ForegroundColor Yellow
    Write-Host "Open your AI app Settings -> Connectors / MCP Servers and paste: $endpoint" -ForegroundColor Yellow
}

if ($skipped.Count -gt 0) {
    Write-Host ''
    Write-Host 'Needs manual check:' -ForegroundColor Yellow
    foreach ($item in $skipped) {
        Write-Host "  [!] $item" -ForegroundColor Yellow
    }
}

Write-Host ''
Write-Host 'Next step:' -ForegroundColor Cyan
Write-Host '  1. Restart your AI app once (or run: codex mcp login kmj-codebridge for Codex CLI).'
Write-Host '  2. Approve KMJ sign-in when your browser opens.'
Write-Host "  3. For Web AI apps (ChatGPT / Gemini / Claude Web), paste $endpoint in Settings -> Connectors (already copied to clipboard)."
Write-Host ''
POWERSHELL;

        return response($script."\r\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="KMJ-CodeBridge-Universal-AI-Setup.ps1"',
            'Cache-Control' => 'public, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function unix(): Response
    {
        $script = <<<'BASH'
#!/usr/bin/env bash
set -euo pipefail

ENDPOINT="https://kmjtechno.com/mcp"
SERVER_NAME="kmj-codebridge"
CONFIGURED=()

echo ""
echo "KMJ CodeBridge - Universal AI Auto-Setup (macOS / Linux)"
echo "Remote MCP endpoint: ${ENDPOINT} (OAuth sign-in, no API keys stored)"
echo ""

merge_json() {
    local file="$1"
    local root_key="$2"
    local entry_json="$3"
    if ! command -v python3 >/dev/null 2>&1; then
        return 1
    fi
    python3 - "$file" "$root_key" "$SERVER_NAME" "$entry_json" <<'PYEOF'
import json, os, sys
file_path, root_key, server_name, entry_json = sys.argv[1:5]
os.makedirs(os.path.dirname(file_path), exist_ok=True)
data = {}
if os.path.exists(file_path):
    try:
        with open(file_path, "r", encoding="utf-8") as fh:
            raw = fh.read().strip()
            if raw:
                parsed = json.loads(raw)
                if isinstance(parsed, dict):
                    data = parsed
    except Exception:
        sys.exit(1)
if not isinstance(data.get(root_key), dict):
    data[root_key] = {}
data[root_key][server_name] = json.loads(entry_json)
with open(file_path, "w", encoding="utf-8") as fh:
    json.dump(data, fh, indent=2)
    fh.write("\n")
PYEOF
}

if command -v codex >/dev/null 2>&1; then
    if codex mcp add "$SERVER_NAME" --url "$ENDPOINT" >/dev/null 2>&1; then
        CONFIGURED+=("OpenAI Codex CLI / IDE")
    fi
elif [ -d "$HOME/.codex" ]; then
    CODEX_CFG="$HOME/.codex/config.toml"
    if ! grep -q '^\[mcp_servers\.kmj-codebridge\]' "$CODEX_CFG" 2>/dev/null; then
        printf '\n[mcp_servers.kmj-codebridge]\nurl = "%s"\n' "$ENDPOINT" >> "$CODEX_CFG"
    fi
    CONFIGURED+=("OpenAI Codex (~/.codex/config.toml)")
fi

if command -v claude >/dev/null 2>&1; then
    if claude mcp add --transport http "$SERVER_NAME" "$ENDPOINT" >/dev/null 2>&1; then
        CONFIGURED+=("Claude Code CLI")
    fi
fi

if [ -d "$HOME/.cursor" ]; then
    if merge_json "$HOME/.cursor/mcp.json" "mcpServers" "{\"url\":\"${ENDPOINT}\"}"; then
        CONFIGURED+=("Cursor (~/.cursor/mcp.json)")
    fi
fi

if [ -d "$HOME/.codeium/windsurf" ]; then
    if merge_json "$HOME/.codeium/windsurf/mcp_config.json" "mcpServers" "{\"serverUrl\":\"${ENDPOINT}\"}"; then
        CONFIGURED+=("Windsurf (~/.codeium/windsurf/mcp_config.json)")
    fi
fi

if [ -d "$HOME/.gemini/antigravity" ]; then
    if merge_json "$HOME/.gemini/antigravity/mcp_config.json" "mcpServers" "{\"serverUrl\":\"${ENDPOINT}\"}"; then
        CONFIGURED+=("Antigravity (~/.gemini/antigravity/mcp_config.json)")
    fi
fi

if [ -d "$HOME/.gemini" ]; then
    if merge_json "$HOME/.gemini/settings.json" "mcpServers" "{\"httpUrl\":\"${ENDPOINT}\"}"; then
        CONFIGURED+=("Gemini CLI (~/.gemini/settings.json)")
    fi
fi

if [ "${#CONFIGURED[@]}" -gt 0 ]; then
    echo "Configured AI apps:"
    for item in "${CONFIGURED[@]}"; do
        echo "  [OK] $item"
    done
else
    echo "No local AI IDE/CLI configs found yet."
    echo "Paste ${ENDPOINT} in your AI app's Settings -> Connectors / MCP Servers."
fi

echo ""
echo "Next step:"
echo "  1. Restart your AI app once (or run: codex mcp login kmj-codebridge for Codex CLI)."
echo "  2. Approve KMJ sign-in when your browser opens."
echo "  3. For Web AI apps (ChatGPT / Gemini / Claude Web), paste ${ENDPOINT} in Settings -> Connectors."
echo ""
BASH;

        return response($script."\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="kmj-codebridge-universal-ai-setup.sh"',
            'Cache-Control' => 'public, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
