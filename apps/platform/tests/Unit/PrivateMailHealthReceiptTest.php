<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Mail\PrivateMailHealthReceipt;
use PHPUnit\Framework\TestCase;

final class PrivateMailHealthReceiptTest extends TestCase
{
    private function document(): array
    {
        return [
            'binary_sha256' => 'dba2b19755befab74ac06ff40c9930f1bde2b30bc3a2e4f0958c45cab8c82b33',
            'candidate_pid' => 1670375,
            'database_tcp_port' => 55433,
            'observed_at_epoch' => 1000,
            'private_tcp_ports' => [3527, 3993, 38443],
            'production_ready' => false,
            'schema' => 'KMJ_PRIVATE_MAIL_HEALTH_RECEIPT_V1',
            'source_sha' => '052c22c7e25eb66057a0c99593dc7804e4aadf2a',
            'status' => 'verified',
        ];
    }

    private function canonical(array $document): string
    {
        ksort($document, SORT_STRING);

        return json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)."\n";
    }

    public function test_fresh_exact_receipt_exposes_only_bounded_health_metadata(): void
    {
        $service = new PrivateMailHealthReceipt;
        self::assertSame(
            ['status' => 'verified', 'age_seconds' => 20, 'candidate_pid' => 1670375],
            $service->parse($this->canonical($this->document()), 1020),
        );
    }

    public function test_blocked_receipt_cannot_reuse_a_healthy_pid_or_listeners(): void
    {
        $service = new PrivateMailHealthReceipt;
        $blocked = array_replace($this->document(), [
            'candidate_pid' => null,
            'database_tcp_port' => null,
            'private_tcp_ports' => [],
            'status' => 'blocked',
        ]);
        self::assertSame(
            ['status' => 'blocked', 'age_seconds' => 1, 'candidate_pid' => null],
            $service->parse($this->canonical($blocked), 1001),
        );
        $blocked['candidate_pid'] = 99;
        self::assertSame('unavailable', $service->parse($this->canonical($blocked), 1001)['status']);
    }

    public function test_stale_future_and_untrusted_schema_never_claim_running(): void
    {
        $service = new PrivateMailHealthReceipt;
        $valid = $this->document();
        foreach ([999, 1121] as $now) {
            self::assertSame('unavailable', $service->parse($this->canonical($valid), $now)['status']);
        }
        foreach ([
            ['production_ready' => true],
            ['source_sha' => str_repeat('0', 40)],
            ['binary_sha256' => str_repeat('0', 64)],
            ['candidate_pid' => '123'],
            ['candidate_pid' => 0],
            ['private_tcp_ports' => [25, 993, 443]],
            ['database_tcp_port' => 5432],
            ['observed_at_epoch' => '1000'],
            ['schema' => 'other'],
            ['credential' => 'synthetic-secret'],
        ] as $change) {
            self::assertSame('unavailable', $service->parse($this->canonical(array_replace($valid, $change)), 1000)['status']);
        }
        $raw = $this->canonical($valid);
        self::assertSame('unavailable', $service->parse(str_replace('"status":"verified"', '"status":"blocked","status":"verified"', $raw), 1000)['status']);
        self::assertSame('unavailable', $service->parse(str_repeat('x', 4097), 1000)['status']);
        self::assertSame('unavailable', $service->parse('{}', 1000)['status']);
    }
}
