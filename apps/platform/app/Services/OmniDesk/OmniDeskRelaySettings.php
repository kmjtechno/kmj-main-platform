<?php

declare(strict_types=1);

namespace App\Services\OmniDesk;

use App\Models\OperatorActionAudit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

final class OmniDeskRelaySettings
{
    private const TABLE = 'omnidesk_relay_settings';

    /**
     * Public configuration only. Main Platform publishes no peer identity,
     * session keys, auth tokens, credentials, signaling or media traffic.
     *
     * @return array{version: int, relay_enabled: bool, relay_url: ?string, relay_lite_mode: bool}
     */
    public function publicSnapshot(): array
    {
        $row = $this->read();
        $url = $row['relay_url'] ?? null;
        $enabled = $row !== null && $row['relay_enabled']
            && is_string($url) && self::isApprovedRelayUrl($url);

        // A missing migration or unconfigured owner setting must NEVER
        // silently turn on the relay or point clients at a fallback.
        return [
            'version' => 1,
            'relay_enabled' => $enabled,
            'relay_url' => $enabled ? $url : null,
            'relay_lite_mode' => $enabled && $row['relay_lite_mode'],
        ];
    }

    /** @return array{storage_ready: bool, relay_enabled: bool, relay_url: string, relay_lite_mode: bool, endpoint_verified: bool} */
    public function ownerSnapshot(): array
    {
        $ready = Schema::hasTable(self::TABLE);
        $row = $ready ? $this->read() : null;

        return [
            'storage_ready' => $ready,
            'relay_enabled' => $ready && ($row['relay_enabled'] ?? false),
            'relay_url' => $row['relay_url'] ?? '',
            'relay_lite_mode' => $ready && ($row['relay_lite_mode'] ?? false),
            // Publishing metadata is not an end-to-end relay health check.
            'endpoint_verified' => false,
        ];
    }

    /** @param array{relay_url: ?string, relay_enabled: bool, relay_lite_mode: bool} $settings */
    public function save(User $actor, array $settings): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            throw new InvalidArgumentException('OmniDesk relay settings migration has not been applied.');
        }

        $url = $settings['relay_url'] ?? null;
        if ($url === '') {
            $url = null;
        }
        if ($url !== null && ! self::isApprovedRelayUrl($url)) {
            throw new InvalidArgumentException('Use a KMJ-controlled, HTTPS-grade WSS relay endpoint ending in /relay.');
        }
        if ($settings['relay_enabled'] && $url === null) {
            throw new InvalidArgumentException('Configure a KMJ-controlled WSS endpoint before enabling the relay.');
        }

        DB::transaction(static function () use ($actor, $settings, $url): void {
            DB::table(self::TABLE)->upsert([[
                'id' => 1,
                'relay_enabled' => $settings['relay_enabled'],
                'relay_url' => $url,
                'relay_lite_mode' => $settings['relay_lite_mode'],
                'updated_by' => (string) $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]], ['id'], ['relay_enabled', 'relay_url', 'relay_lite_mode', 'updated_by', 'updated_at']);

            OperatorActionAudit::query()->create([
                'actor_user_id' => $actor->getKey(),
                'action' => 'omnidesk.relay_settings_saved',
                'outcome' => $settings['relay_enabled'] ? 'configured_unverified' : 'disabled',
                'metadata' => [
                    'relay_enabled' => $settings['relay_enabled'],
                    'relay_lite_mode' => $settings['relay_lite_mode'],
                    'endpoint_verified' => false,
                    // Never place hostnames or future credentials in audit metadata.
                ],
            ]);
        });
    }

    /**
     * Only the KMJ-owned DNS domains are valid configuration destinations.
     * Public DNS/IP health, certificate and physical WAN verification remain
     * separate release gates; a syntactically valid URL proves none of them.
     */
    public static function isApprovedRelayUrl(string $url): bool
    {
        if ($url === '' || strlen($url) > 255 || trim($url) !== $url
            || preg_match('/[\x00-\x20\x7F]/', $url)) {
            return false;
        }
        $parts = parse_url($url);
        if (! is_array($parts)
            || ($parts['scheme'] ?? null) !== 'wss'
            || ! is_string($parts['host'] ?? null)
            || ($parts['path'] ?? null) !== '/relay'
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['port']) || isset($parts['query']) || isset($parts['fragment'])) {
            return false;
        }
        $host = strtolower($parts['host']);
        if ($parts['host'] !== $host || strlen($host) > 253
            || ! preg_match('/^[a-z0-9.-]+$/D', $host)
            || str_contains($host, '..')
            || ! (str_ends_with($host, '.kmjtechno.com')
                || str_ends_with($host, '.kmjtechno-net.workers.dev'))) {
            return false;
        }
        foreach (explode('.', $host) as $label) {
            if ($label === '' || strlen($label) > 63
                || ! preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/D', $label)) {
                return false;
            }
        }

        return true;
    }

    /** @return null|array{relay_enabled: bool, relay_url: ?string, relay_lite_mode: bool} */
    private function read(): ?array
    {
        if (! Schema::hasTable(self::TABLE)) {
            return null;
        }

        $row = DB::table(self::TABLE)->where('id', 1)->first();
        if ($row === null) {
            return null;
        }

        // DB query rows are stdClass with dynamic columns. Project the
        // exact contract into a typed, fail-closed value before using it.
        $values = (array) $row;

        return [
            'relay_enabled' => (bool) ($values['relay_enabled'] ?? false),
            'relay_url' => is_string($values['relay_url'] ?? null) ? $values['relay_url'] : null,
            'relay_lite_mode' => (bool) ($values['relay_lite_mode'] ?? false),
        ];
    }
}
