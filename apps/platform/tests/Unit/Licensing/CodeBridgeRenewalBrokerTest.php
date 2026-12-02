<?php

declare(strict_types=1);

namespace Tests\Unit\Licensing;

use App\Services\Licensing\CodeBridge\CodeBridgeRenewalBroker;
use DomainException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CodeBridgeRenewalBrokerTest extends TestCase
{
    /** @return array<string, mixed> */
    private function request(): array
    {
        return [
            'credential' => str_repeat('a', 48),
            'request' => [
                'product' => 'KMJ_CODEBRIDGE',
                'tenant' => 'tenant-a',
                'device' => 'device-a',
                'sequence' => -1,
            ],
        ];
    }

    public function test_only_the_existing_authenticated_renewal_operation_is_forwarded(): void
    {
        $input = $this->request();
        $reply = CodeBridgeRenewalBroker::handle(json_encode($input, JSON_THROW_ON_ERROR)."\n", function (string $credential, array $request) use ($input): string {
            self::assertSame($input['credential'], $credential);
            self::assertSame($input['request'], $request);

            return 'header.payload.signature';
        });

        self::assertSame(['status' => 'ok', 'token' => 'header.payload.signature'], json_decode($reply, true, 8, JSON_THROW_ON_ERROR));
    }

    public function test_invalid_frames_cannot_reach_the_issuer(): void
    {
        $input = $this->request();
        $wrongProduct = $input;
        $wrongProduct['request']['product'] = 'KMJ_CLOUDOS';
        $rawSign = $input;
        $rawSign['message'] = 'raw-message';
        $extraClaim = $input;
        $extraClaim['request']['limits'] = ['concurrent_jobs' => 16];
        $badSequence = $input;
        $badSequence['request']['sequence'] = '-1';

        foreach ([$wrongProduct, $rawSign, $extraClaim, $badSequence] as $invalid) {
            $reply = CodeBridgeRenewalBroker::handle(json_encode($invalid, JSON_THROW_ON_ERROR)."\n", function (): string {
                self::fail('Invalid request reached issuer');
            });
            self::assertSame("{\"status\":\"denied\"}\n", $reply);
        }
        self::assertSame("{\"status\":\"denied\"}\n", CodeBridgeRenewalBroker::handle(str_repeat('x', 8193), function (): string {
            self::fail('Oversized request reached issuer');
        }));
    }

    public function test_errors_never_echo_credentials_or_exception_messages(): void
    {
        $frame = json_encode($this->request(), JSON_THROW_ON_ERROR)."\n";
        self::assertSame("{\"status\":\"denied\"}\n", CodeBridgeRenewalBroker::handle($frame, function (): string {
            throw new DomainException('private credential');
        }));
        self::assertSame("{\"status\":\"unavailable\"}\n", CodeBridgeRenewalBroker::handle($frame, function (): string {
            throw new RuntimeException('private key path');
        }));
    }
}
