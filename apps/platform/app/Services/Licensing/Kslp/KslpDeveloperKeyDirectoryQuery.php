<?php

declare(strict_types=1);

namespace App\Services\Licensing\Kslp;

use Illuminate\Support\Facades\DB;

/**
 * Read-only, tenant-and-product-scoped license-key metadata browser.
 *
 * This does not issue, activate, revoke or reconstruct a key. Never select
 * key_digest, plaintext secrets, activation identities or device fingerprints.
 * Authorization is enforced by the route before this trusted query is called.
 */
final class KslpDeveloperKeyDirectoryQuery
{
    public const PAGE_SIZE = 25;

    public const MAX_PAGE = 40;

    /** @return array{page: int, page_size: int, has_more: bool, records: list<array<string, string|null>>} */
    public function browse(string $organizationId, string $productId, ?string $customer, int $page): array
    {
        if ($page < 1 || $page > self::MAX_PAGE) {
            throw new \InvalidArgumentException('KSLP_DIRECTORY_PAGE_INVALID');
        }

        $query = DB::table('kslp_license_keys as k')
            ->join('kslp_licensed_products as p', function ($join): void {
                $join->on('p.id', '=', 'k.licensed_product_id')
                    ->on('p.organization_id', '=', 'k.organization_id');
            })
            ->join('kslp_licenses as l', function ($join): void {
                $join->on('l.id', '=', 'k.license_id')
                    ->on('l.issuer_organization_id', '=', 'k.organization_id')
                    ->on('l.product', '=', 'p.product_code');
            })
            ->where('k.organization_id', $organizationId)
            ->where('k.licensed_product_id', $productId);

        // An exact customer reference is deliberately not a wildcard search:
        // neither '%' nor '_' can expand the requested tenant-scoped match.
        if ($customer !== null) {
            $query->where('l.customer_id', $customer);
        }

        $rows = $query->orderByDesc('k.created_at')
            ->orderByDesc('k.id')
            ->offset(($page - 1) * self::PAGE_SIZE)
            ->limit(self::PAGE_SIZE + 1)
            ->get([
                'k.id', 'k.display_prefix', 'l.customer_id', 'l.plan',
                'l.status', 'l.starts_at', 'l.expires_at', 'k.first_activated_at',
                'k.revoked_at as key_revoked_at', 'l.revoked_at as license_revoked_at',
            ]);

        $records = [];
        foreach ($rows->take(self::PAGE_SIZE) as $row) {
            $prefix = (string) $row->display_prefix;
            $records[] = [
                'key_id' => (string) $row->id,
                'masked_key' => preg_match('/\AKMJ1-[A-Za-z0-9_-]{7}\z/D', $prefix) === 1
                    ? $prefix.'******' : 'Unavailable',
                'customer_reference' => (string) $row->customer_id,
                'plan' => (string) $row->plan,
                'status' => (string) $row->status,
                'starts_at' => $row->starts_at === null ? null : (string) $row->starts_at,
                'expires_at' => $row->expires_at === null ? null : (string) $row->expires_at,
                'first_activated_at' => $row->first_activated_at === null ? null : (string) $row->first_activated_at,
                'key_revoked_at' => $row->key_revoked_at === null ? null : (string) $row->key_revoked_at,
                'license_revoked_at' => $row->license_revoked_at === null ? null : (string) $row->license_revoked_at,
            ];
        }

        return [
            'page' => $page,
            'page_size' => self::PAGE_SIZE,
            'has_more' => $page < self::MAX_PAGE && $rows->count() > self::PAGE_SIZE,
            'records' => $records,
        ];
    }
}
