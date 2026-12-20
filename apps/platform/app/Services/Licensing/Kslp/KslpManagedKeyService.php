<?php

declare(strict_types=1);

namespace App\Services\Licensing\Kslp;

use DomainException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class KslpManagedKeyService
{
    public const DEFAULT_VALIDITY_DAYS = 365;

    public const KNOWN_PRODUCTS = [
        'KMJ_OMNIDESK',
        'KMJ_CODEBRIDGE',
        'KMJ_CINECORE',
        'KMJ_CALIBRATION_STUDIO',
        'KMJ_CLOUDOS',
        'KMJ_AUTONOMOUS_IDE',
    ];

    public function __construct(
        private readonly KslpKeyRegistry $registry,
    ) {}

    public static function normalizeProductId(string $input): string
    {
        $clean = strtoupper(trim($input));
        $clean = (string) preg_replace('/[^A-Z0-9]+/', '_', $clean);
        $clean = trim($clean, '_');

        if ($clean === '') {
            throw new DomainException('KSLP_INVALID_PRODUCT_ID');
        }

        if (! str_starts_with($clean, 'KMJ_')) {
            $clean = 'KMJ_'.$clean;
        }

        if (preg_match('/\A[A-Z][A-Z0-9_]{2,63}\z/D', $clean) !== 1) {
            throw new DomainException('KSLP_INVALID_PRODUCT_ID');
        }

        return $clean;
    }

    /**
     * Generate a fresh Ed25519 keypair, encrypt the private key at rest,
     * and publish the public key into kslp_signing_keys.
     * Never returns or logs private key material.
     *
     * @return array<string, mixed>
     */
    public function generateAndPublish(
        string $productId,
        bool $rotateExisting = false,
        int $validDays = self::DEFAULT_VALIDITY_DAYS,
    ): array {
        $productId = self::normalizeProductId($productId);
        if ($validDays < 30 || $validDays > 1095) {
            throw new DomainException('KSLP_INVALID_KEY_WINDOW');
        }

        $keypair = sodium_crypto_sign_keypair();
        $secretKey = sodium_crypto_sign_secretkey($keypair);
        $publicKey = sodium_crypto_sign_publickey($keypair);

        try {
            $publicKeyB64Url = rtrim(strtr(base64_encode($publicKey), '+/', '-_'), '=');
            $encryptedPrivateKey = Crypt::encryptString(base64_encode($secretKey));
        } finally {
            sodium_memzero($secretKey);
            sodium_memzero($keypair);
        }

        $kid = strtolower(str_replace('_', '-', $productId))
            .'-'.gmdate('YmdHis')
            .'-'.bin2hex(random_bytes(4));
        $notAfter = now()->utc()->addDays($validDays);

        DB::transaction(function () use ($kid, $productId, $publicKeyB64Url, $encryptedPrivateKey, $notAfter, $rotateExisting): void {
            if ($rotateExisting) {
                DB::table('kslp_signing_keys')
                    ->where('purpose', 'license')
                    ->where('product_id', $productId)
                    ->where('status', 'active')
                    ->whereNull('revoked_at')
                    ->update([
                        'status' => 'retiring',
                        'updated_at' => now(),
                    ]);
            }

            $this->registry->publish(
                $kid,
                'license',
                $publicKeyB64Url,
                'active',
                $productId,
                $notAfter,
            );

            DB::table('kslp_signing_keys')
                ->where('kid', $kid)
                ->update([
                    'encrypted_private_key' => $encryptedPrivateKey,
                    'updated_at' => now(),
                ]);
        }, 3);

        $row = DB::table('kslp_signing_keys')
            ->where('kid', $kid)
            ->first(['kid', 'purpose', 'product_id', 'public_key', 'status', 'not_before', 'not_after', 'revoked_at']);

        return [
            'kid' => (string) $row->kid,
            'purpose' => (string) $row->purpose,
            'product_id' => (string) $row->product_id,
            'public_key' => (string) $row->public_key,
            'status' => (string) $row->status,
            'not_before' => $row->not_before,
            'not_after' => $row->not_after,
            'revoked_at' => $row->revoked_at,
            'has_managed_private_key' => true,
        ];
    }

    /**
     * List non-secret signing key metadata for Super-Admin UI.
     * Explicitly never selects encrypted_private_key bytes.
     *
     * @return list<array<string, mixed>>
     */
    public function listPublicKeys(?string $productId = null): array
    {
        if (! Schema::hasTable('kslp_signing_keys')) {
            return [];
        }

        $hasEncryptedColumn = Schema::hasColumn('kslp_signing_keys', 'encrypted_private_key');
        $query = DB::table('kslp_signing_keys')
            ->where('purpose', 'license')
            ->when($productId !== null && $productId !== '', fn ($q) => $q->where('product_id', self::normalizeProductId($productId)))
            ->orderByDesc('created_at')
            ->limit(100);

        $columns = ['kid', 'purpose', 'product_id', 'public_key', 'status', 'not_before', 'not_after', 'revoked_at', 'created_at'];
        if ($hasEncryptedColumn) {
            $columns[] = DB::raw('CASE WHEN encrypted_private_key IS NOT NULL THEN 1 ELSE 0 END as has_managed_private_key');
        }

        return array_values($query->get($columns)->map(static fn ($row): array => [
            'kid' => (string) $row->kid,
            'purpose' => (string) $row->purpose,
            'product_id' => $row->product_id === null ? null : (string) $row->product_id,
            'public_key' => (string) $row->public_key,
            'status' => (string) $row->status,
            'not_before' => $row->not_before,
            'not_after' => $row->not_after,
            'revoked_at' => $row->revoked_at,
            'has_managed_private_key' => $hasEncryptedColumn ? ((int) $row->has_managed_private_key === 1) : false,
        ])->values()->all());
    }

    public function hasActiveKey(string $productId): bool
    {
        if (! Schema::hasTable('kslp_signing_keys')) {
            return false;
        }

        $productId = self::normalizeProductId($productId);

        return DB::table('kslp_signing_keys')
            ->where('purpose', 'license')
            ->where('product_id', $productId)
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->where('not_before', '<=', now())
            ->where(fn ($q) => $q->whereNull('not_after')->orWhere('not_after', '>', now()))
            ->exists();
    }

    public function activeSignerForProduct(string $productId): ?DatabaseProductSigner
    {
        try {
            if (! Schema::hasTable('kslp_signing_keys') || ! Schema::hasColumn('kslp_signing_keys', 'encrypted_private_key')) {
                return null;
            }

            $productId = self::normalizeProductId($productId);
            $row = DB::table('kslp_signing_keys')
                ->where('purpose', 'license')
                ->where('product_id', $productId)
                ->where('status', 'active')
                ->whereNull('revoked_at')
                ->whereNotNull('encrypted_private_key')
                ->where('not_before', '<=', now())
                ->where(fn ($q) => $q->whereNull('not_after')->orWhere('not_after', '>', now()))
                ->orderByDesc('created_at')
                ->first(['kid', 'encrypted_private_key']);

            if ($row === null || ! is_string($row->encrypted_private_key) || $row->encrypted_private_key === '') {
                return null;
            }

            return new DatabaseProductSigner((string) $row->kid, $row->encrypted_private_key);
        } catch (Throwable) {
            return null;
        }
    }
}
