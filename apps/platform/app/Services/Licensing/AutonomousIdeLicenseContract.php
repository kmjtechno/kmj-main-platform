<?php

namespace App\Services\Licensing;

use App\Services\Commerce\KmjProductCatalog;

/**
 * Canonical identity of the KMJ Autonomous Cloud IDE licensing audience.
 *
 * Main Platform remains the only entitlement/signing authority. These
 * constants do not enable issuance or activate a product by themselves.
 */
final class AutonomousIdeLicenseContract
{
    public const PROTOCOL_VERSION = 'KSLP-v1';

    public const CONTRACT_VERSION = 'kmj.autonomous-ide.license.v1';

    public const PRODUCT_ID = 'KMJ_AUTONOMOUS_CLOUD_IDE';

    public const PRODUCT_SLUG = KmjProductCatalog::AUTONOMOUS_IDE_SLUG;

    public const CAPABILITY = ProductLicenseProfileRegistry::AUTONOMOUS_IDE_CAPABILITY;

    public const SIGNING_ALGORITHM = 'Ed25519';

    public const KEYS_ENDPOINT = '/api/v1/licensing/autonomous-ide/keys';

    private function __construct() {}
}
