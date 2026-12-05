<?php

namespace Tests\Feature;

use App\Services\Licensing\Kslp\KslpActivationProof;
use App\Services\Licensing\Kslp\KslpLicenseControlPlane;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class KslpActivationProofTest extends TestCase
{
    use RefreshDatabase;

    private function identity(): array
    {
        $kp = sodium_crypto_sign_keypair();
        $sk = sodium_crypto_sign_secretkey($kp);
        $pk = sodium_crypto_sign_publickey($kp);
        $id = 'ed25519:'.rtrim(strtr(base64_encode($pk), '+/', '-_'), '=');

        return [$id, $sk];
    }

    public function test_challenge_proves_server_private_key_and_is_single_use(): void
    {
        $c = app(KslpLicenseControlPlane::class);
        $l = $c->issue('proof-customer', 'professional', 'owner');
        [$id,$sk] = $this->identity();
        $p = app(KslpActivationProof::class);
        $ch = $p->challenge($l['id'], $id);
        $msg = 'KSLP-ACTIVATE-v1|'.$l['id'].'|'.$ch['nonce'];
        $sig = rtrim(strtr(base64_encode(sodium_crypto_sign_detached($msg, $sk)), '+/', '-_'), '=');
        $p->consume($ch['challenge_id'], $l['id'], $id, $ch['nonce'], $sig);
        try {
            $p->consume($ch['challenge_id'], $l['id'], $id, $ch['nonce'], $sig);
            self::fail();
        } catch (\DomainException $e) {
            self::assertSame('KSLP_REPLAY', $e->getMessage());
        }
    }

    /** A noncanonical encoding of the same Ed25519 key cannot identify a new device. */
    public function test_noncanonical_device_identity_is_rejected_without_challenge_write(): void
    {
        $license = app(KslpLicenseControlPlane::class)->issue('canonical-identity', 'professional', 'owner');
        [$identity] = $this->identity();

        $originalKey = substr($identity, 8);
        $alias = $this->nonCanonicalAlias($originalKey);
        self::assertSame(
            base64_decode(strtr($originalKey, '-_', '+/'), true),
            base64_decode(strtr($alias, '-_', '+/'), true),
        );

        try {
            app(KslpActivationProof::class)->challenge($license['id'], 'ed25519:'.$alias);
            self::fail('Noncanonical identity must not create a challenge.');
        } catch (\DomainException $error) {
            self::assertSame('KSLP_ACTIVATION_PROOF_INVALID', $error->getMessage());
        }

        $this->assertDatabaseCount('kslp_activation_challenges', 0);
    }

    /** Canonical proof is valid after alias nonce and signature attempts fail. */
    public function test_noncanonical_nonce_and_signature_aliases_do_not_consume_challenge(): void
    {
        $license = app(KslpLicenseControlPlane::class)->issue('canonical-proof', 'professional', 'owner');
        [$identity, $secret] = $this->identity();
        $proof = app(KslpActivationProof::class);
        $challenge = $proof->challenge($license['id'], $identity);

        $aliasNonce = $this->nonCanonicalAlias($challenge['nonce']);
        $aliasedMessage = 'KSLP-ACTIVATE-v1|'.$license['id'].'|'.$aliasNonce;
        $aliasedSignature = rtrim(strtr(base64_encode(
            sodium_crypto_sign_detached($aliasedMessage, $secret),
        ), '+/', '-_'), '=');
        try {
            $proof->consume(
                $challenge['challenge_id'], $license['id'], $identity,
                $aliasNonce, $aliasedSignature,
            );
            self::fail('Noncanonical nonce must not consume a challenge.');
        } catch (\DomainException $error) {
            self::assertSame('KSLP_ACTIVATION_PROOF_INVALID', $error->getMessage());
        }

        $message = 'KSLP-ACTIVATE-v1|'.$license['id'].'|'.$challenge['nonce'];
        $signature = rtrim(strtr(base64_encode(
            sodium_crypto_sign_detached($message, $secret),
        ), '+/', '-_'), '=');
        try {
            $proof->consume(
                $challenge['challenge_id'], $license['id'], $identity,
                $challenge['nonce'], $this->nonCanonicalAlias($signature),
            );
            self::fail('Noncanonical signature must not consume a challenge.');
        } catch (\DomainException $error) {
            self::assertSame('KSLP_ACTIVATION_PROOF_INVALID', $error->getMessage());
        }

        self::assertNull(DB::table('kslp_activation_challenges')
            ->where('id', $challenge['challenge_id'])->value('used_at'));
        $proof->consume(
            $challenge['challenge_id'], $license['id'], $identity,
            $challenge['nonce'], $signature,
        );
        self::assertNotNull(DB::table('kslp_activation_challenges')
            ->where('id', $challenge['challenge_id'])->value('used_at'));
    }

    /** Mutate only unused Base64 pad bits; the decoded key/proof stays equal. */
    private function nonCanonicalAlias(string $value): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';
        $index = strpos($alphabet, substr($value, -1));
        if ($index === false || $index % 4 !== 0) {
            throw new \LogicException('Expected a canonical Ed25519 Base64URL test fixture.');
        }

        return substr($value, 0, -1).$alphabet[$index + 1];
    }

    public function test_wrong_server_private_key_is_rejected(): void
    {
        $c = app(KslpLicenseControlPlane::class);
        $l = $c->issue('proof-customer-2', 'professional', 'owner');
        [$id,$sk] = $this->identity();
        [, $wrong] = $this->identity();
        $p = app(KslpActivationProof::class);
        $ch = $p->challenge($l['id'], $id);
        $msg = 'KSLP-ACTIVATE-v1|'.$l['id'].'|'.$ch['nonce'];
        $sig = rtrim(strtr(base64_encode(sodium_crypto_sign_detached($msg, $wrong)), '+/', '-_'), '=');
        $this->expectExceptionMessage('KSLP_ACTIVATION_PROOF_INVALID');
        $p->consume($ch['challenge_id'], $l['id'], $id, $ch['nonce'], $sig);
    }
}
