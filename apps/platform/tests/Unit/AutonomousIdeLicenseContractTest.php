<?php

namespace Tests\Unit;

use App\Services\Commerce\KmjProductCatalog;
use App\Services\Licensing\AutonomousIdeLicenseContract;
use App\Services\Licensing\OmniDeskLicenseContract;
use App\Services\Licensing\ProductLicenseProfileRegistry;
use PHPUnit\Framework\TestCase;

final class AutonomousIdeLicenseContractTest extends TestCase
{
    public function test_ide_cannot_borrow_another_product_signing_identity(): void
    {
        self::assertSame('KSLP-v1', AutonomousIdeLicenseContract::PROTOCOL_VERSION);
        self::assertSame('kmj.autonomous-ide.license.v1', AutonomousIdeLicenseContract::CONTRACT_VERSION);
        self::assertSame('KMJ_AUTONOMOUS_CLOUD_IDE', AutonomousIdeLicenseContract::PRODUCT_ID);
        self::assertSame(KmjProductCatalog::AUTONOMOUS_IDE_SLUG, AutonomousIdeLicenseContract::PRODUCT_SLUG);
        self::assertSame(ProductLicenseProfileRegistry::AUTONOMOUS_IDE_CAPABILITY, AutonomousIdeLicenseContract::CAPABILITY);
        self::assertSame('Ed25519', AutonomousIdeLicenseContract::SIGNING_ALGORITHM);
        self::assertSame('/api/v1/licensing/autonomous-ide/keys', AutonomousIdeLicenseContract::KEYS_ENDPOINT);
        self::assertNotSame(OmniDeskLicenseContract::PRODUCT_ID, AutonomousIdeLicenseContract::PRODUCT_ID);
        self::assertNotSame(OmniDeskLicenseContract::KEYS_ENDPOINT, AutonomousIdeLicenseContract::KEYS_ENDPOINT);
    }
}
