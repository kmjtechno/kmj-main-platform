<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Licensing\Kslp\CloudOSPaidSignerReadiness;
use Illuminate\Console\Command;
use Throwable;

final class InspectCloudOSPaidSignerReadiness extends Command
{
    protected $signature = 'licenses:inspect-cloudos-paid-signer';

    protected $description = 'Redacted read-only CloudOS paid signer registry and profile inventory; no signing or issuance';

    public function handle(CloudOSPaidSignerReadiness $readiness): int
    {
        try {
            $snapshot = $readiness->snapshot();
        } catch (Throwable) {
            $this->line('CLOUDOS_PAID_SIGNER_INVENTORY=UNAVAILABLE');

            return self::FAILURE;
        }

        $this->line((string) json_encode($snapshot, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $this->line('SIGNER_POSSESSION_PROVEN=NO NATIVE_CLIENT_PROVEN=NO PRODUCTION_ISSUANCE_AUTHORIZED=NO');

        return $snapshot['schema_ready'] ? self::SUCCESS : self::FAILURE;
    }
}
