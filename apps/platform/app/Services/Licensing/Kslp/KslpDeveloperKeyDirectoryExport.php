<?php

declare(strict_types=1);

namespace App\Services\Licensing\Kslp;

use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class KslpDeveloperKeyDirectoryExport
{
    public const MAX_ROWS = 1000;

    /**
     * The route must establish current license.manage capability for the
     * exact organization and application before calling this read-only export.
     */
    public function download(string $organizationId, string $productId): StreamedResponse
    {
        $rows = DB::table('kslp_license_keys as k')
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
            ->where('k.licensed_product_id', $productId)
            ->orderByDesc('k.created_at')
            ->orderBy('k.id')
            ->limit(self::MAX_ROWS + 1)
            ->get([
                'k.id', 'k.display_prefix', 'p.product_code', 'l.customer_id',
                'l.plan', 'l.status', 'k.created_at', 'l.starts_at', 'l.expires_at',
                'k.first_activated_at', 'k.revoked_at as key_revoked_at',
                'l.revoked_at as license_revoked_at',
            ]);

        // Do not silently deliver an apparently complete but truncated file.
        abort_if($rows->count() > self::MAX_ROWS, 409, 'Export exceeds the 1000-record safety limit.');

        return response()->streamDownload(static function () use ($rows): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                throw new \RuntimeException('Unable to open export stream.');
            }

            try {
                fputcsv($stream, [
                    'key_id', 'masked_key', 'application', 'customer_reference',
                    'plan', 'record_status', 'created_at', 'starts_at', 'expires_at',
                    'first_activated_at', 'key_revoked_at', 'license_revoked_at',
                ], ',', '"', '');

                foreach ($rows as $record) {
                    $row = (array) $record;
                    // Never include a digest, plaintext secret or device identifier.
                    // A malformed historical prefix is not a safe masked value.
                    $prefix = (string) $row['display_prefix'];
                    $masked = preg_match('/\AKMJ1-[A-Za-z0-9_-]{7}\z/D', $prefix) === 1
                        ? $prefix.'******'
                        : 'Unavailable';

                    $fields = [
                        $row['id'], $masked, $row['product_code'], $row['customer_id'],
                        $row['plan'], $row['status'], $row['created_at'],
                        $row['starts_at'], $row['expires_at'], $row['first_activated_at'],
                        $row['key_revoked_at'], $row['license_revoked_at'],
                    ];
                    fputcsv($stream, array_map(self::safeCell(...), $fields), ',', '"', '');
                }
            } finally {
                fclose($stream);
            }
        }, 'kmj-license-directory.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private static function safeCell(mixed $value): string
    {
        $text = (string) ($value ?? '');

        // Neutralize spreadsheet formulas, including leading control/space.
        return preg_match('/\A[\x00-\x20]*[=+\-@]|\A[\t\r\n]/', $text) === 1
            ? "'".$text
            : $text;
    }
}
