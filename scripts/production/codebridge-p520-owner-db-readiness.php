<?php

declare(strict_types=1);

/**
 * Read-only P520 database admission. It verifies *record existence and scope*,
 * not that the device knows the matching bearer token or has received a lease.
 * Match the canonical internal owner product/plan rule and exercise the
 * broker's column reads without exposing any catalog or identity values.
 *
 * @param  array{tenant:string, license_id:string}|null  $binding
 * @return array{credential:string, owner_binding:string}
 */
function codebridgeP520DatabaseReadiness(PDO $db, ?array $binding, int $now): array
{
    $unknown = ['credential' => 'NOT_READY', 'owner_binding' => 'NOT_READY'];
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        // Only disposable CI fixture databases use SQLite. The Elite doctor
        // itself separately requires the authenticated local PostgreSQL DSN.
    } elseif ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'pgsql') {
        return $unknown;
    }
    $sql = "SELECT c.tenant_id, c.license_id, p.features, p.limits FROM codebridge_device_credentials c
        JOIN kslp_activations a ON a.id = c.activation_id
           AND a.license_id = c.license_id
           AND a.deactivated_at IS NULL
           AND a.server_identity = c.server_identity
        JOIN kslp_licenses l ON l.id = c.license_id
           AND l.customer_id = c.tenant_id
           AND l.product = 'KMJ_CODEBRIDGE'
           AND l.status = 'active'
           AND l.plan = 'owner'
           AND l.revoked_at IS NULL
           AND l.starts_at <= ?
           AND l.expires_at > ?
        JOIN plans p ON p.code = 'codebridge.owner'
           AND p.status = 'active'
           AND p.pricing_model = 'internal'
        JOIN products pr ON pr.id = p.product_id
           AND pr.slug = 'kmj-codebridge'
           AND pr.status IN ('sandbox', 'active')
           AND pr.licensing_enabled = TRUE
        WHERE c.device_id = ?
           AND c.revoked_at IS NULL
           AND c.expires_at_epoch > ?";
    $q = $db->prepare($sql);
    $q->execute([
        gmdate('Y-m-d H:i:s', $now),
        gmdate('Y-m-d H:i:s', $now),
        'kmj-kmj-calibration-studio-desktop-5fvjmet',
        $now,
    ]);
    $rows = $q->fetchAll(PDO::FETCH_ASSOC);
    if (count($rows) !== 1) {
        return $unknown;
    }
    $row = $rows[0];
    $ownerMatched = $binding !== null
        && isset($binding['tenant'], $binding['license_id'])
        && is_string($binding['tenant']) && is_string($binding['license_id'])
        && hash_equals($row['tenant_id'], $binding['tenant'])
        && hash_equals($row['license_id'], $binding['license_id']);

    return [
        'credential' => 'ACTIVE_DB_RECORD_PASS',
        'owner_binding' => $ownerMatched ? 'EXACT_OWNER_RECORD_PASS' : 'NOT_READY',
    ];
}
