<?php

namespace Tests\Feature;

use App\Models\AiModelEvidence;
use App\Models\AiProvider;
use App\Models\User;
use App\Services\AiProviders\EndpointGuard;
use App\Services\AiProviders\ModelFabricDeviceConsent;
use App\Services\AiProviders\ModelFabricDeviceCredential;
use App\Services\AiProviders\ModelFabricDeviceIdentity;
use App\Services\Licensing\CodeBridge\CodeBridgeCustomerDeviceDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class CodeBridgeDevicePairingHttpTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_enrollment_probe_reports_validation_only_when_api_enabled_without_creating_pairing(): void
    {
        config()->set('codebridge.enabled', false);
        $this->postJson('/api/codebridge/v1/device-enrollments', [])->assertStatus(503);
        self::assertDatabaseCount('codebridge_device_pairings', 0);

        config()->set('codebridge.enabled', true);
        $this->postJson('/api/codebridge/v1/device-enrollments', [])->assertStatus(422);
        self::assertDatabaseCount('codebridge_device_pairings', 0);
        self::assertDatabaseCount('codebridge_device_credentials', 0);
    }

    public function test_fresh_device_can_create_approve_redeem_once_without_manual_agent_token(): void
    {
        config()->set('codebridge.enabled', true);
        config()->set('services.codebridge_gateway.url', 'http://127.0.0.1:18787');
        config()->set('app.url', 'https://gateway.example');
        config()->set('services.codebridge_gateway.agent_public_url', 'https://gateway.example');
        $user = User::factory()->create();
        [$tenant] = $this->fixture($user);

        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $created = $this->postJson('/api/codebridge/v1/device-enrollments', [
            'product' => 'KMJ_CODEBRIDGE',
            'device' => ['id' => 'vps1', 'name' => 'VPS 1', 'platform' => 'linux', 'arch' => 'x64'],
            'project' => ['id' => 'project1', 'name' => 'App'],
            'requested_permissions' => ['read', 'write', 'execute'],
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ])->assertCreated()->json();

        self::assertArrayHasKey('device_code', $created);
        self::assertArrayHasKey('user_code', $created);
        self::assertStringNotContainsString($created['device_code'], json_encode(DB::table('codebridge_device_pairings')->first()));

        $this->postJson('/api/codebridge/v1/device-enrollments/token', [
            'product' => 'KMJ_CODEBRIDGE',
            'device_code' => $created['device_code'],
            'code_verifier' => $verifier,
            'device_id' => 'vps1',
        ])->assertStatus(428);

        $this->actingAs($user)
            ->get('/codebridge/pair?code='.urlencode($created['user_code']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('services/codebridge-pair')
                ->where('pairing.device_name', 'VPS 1')
                ->where('pairing.project_id', 'project1'));

        $this->actingAs($user)
            ->post('/codebridge/pair', ['code' => $created['user_code'], 'tenant_id' => $tenant])
            ->assertRedirect();

        // An issued but not yet redeemed approval is not a connected device.
        $approvedDirectory = app(CodeBridgeCustomerDeviceDirectory::class)->forTenant($tenant, time());
        self::assertCount(1, $approvedDirectory);
        self::assertSame('approved_unredeemed', $approvedDirectory[0]['pairing_state']);
        self::assertNull($approvedDirectory[0]['registered_at']);
        self::assertSame('not_verified', $approvedDirectory[0]['connection_status']);

        // A changed origin must fail closed without consuming the one-time
        // credential. Restoring the audited first-party origin allows retry.
        config()->set('services.codebridge_gateway.agent_public_url', 'https://wrong.example');
        $this->postJson('/api/codebridge/v1/device-enrollments/token', [
            'product' => 'KMJ_CODEBRIDGE',
            'device_code' => $created['device_code'],
            'code_verifier' => $verifier,
            'device_id' => 'vps1',
        ])->assertStatus(400)->assertJson(['error' => 'CODEBRIDGE_GATEWAY_UNAVAILABLE']);
        self::assertSame('approved', DB::table('codebridge_device_pairings')->value('status'));
        config()->set('services.codebridge_gateway.agent_public_url', 'https://gateway.example');

        $redeemed = $this->postJson('/api/codebridge/v1/device-enrollments/token', [
            'product' => 'KMJ_CODEBRIDGE',
            'device_code' => $created['device_code'],
            'code_verifier' => $verifier,
            'device_id' => 'vps1',
        ])->assertOk()->json();

        self::assertSame('https://gateway.example', $redeemed['gateway']);
        self::assertSame('vps1', $redeemed['agent']['id']);
        self::assertSame($tenant, $redeemed['agent']['tenant']);
        self::assertGreaterThanOrEqual(32, strlen($redeemed['agent']['token']));
        self::assertSame([['id' => 'project1']], $redeemed['projects']);
        self::assertNull(DB::table('codebridge_device_pairings')->value('credential_ciphertext'));
        self::assertDatabaseHas('codebridge_device_pairings', ['status' => 'consumed']);
        self::assertDatabaseHas('codebridge_device_credentials', ['tenant_id' => $tenant, 'device_id' => 'vps1']);

        // Automatic coding provisioning may only narrow an existing verified
        // pairing. This read-only prerequisite cannot create a ModelFabric token.
        $identity = app(ModelFabricDeviceIdentity::class);
        $credential = $redeemed['agent']['token'];
        self::assertTrue($identity->matches($credential, $tenant, 'vps1', 'project1'));
        self::assertFalse($identity->matches($credential, (string) Str::uuid(), 'vps1', 'project1'));
        self::assertFalse($identity->matches($credential, $tenant, 'other-device', 'project1'));
        self::assertFalse($identity->matches($credential, $tenant, 'vps1', 'other-project'));
        self::assertFalse($identity->matches(Str::random(64), $tenant, 'vps1', 'project1'));
        DB::table('codebridge_device_pairings')->update(['requested_permissions' => json_encode(['read', 'write'])]);
        self::assertFalse($identity->matches($credential, $tenant, 'vps1', 'project1'));
        DB::table('codebridge_device_pairings')->update(['requested_permissions' => json_encode(['read', 'write', 'execute'])]);
        DB::table('codebridge_device_credentials')->update(['revoked_at' => now()]);
        self::assertFalse($identity->matches($credential, $tenant, 'vps1', 'project1'));
        DB::table('codebridge_device_credentials')->update(['revoked_at' => null]);
        $consents = app(ModelFabricDeviceConsent::class);
        $digest = hash('sha256', 'reviewed exact source policy');
        self::assertFalse($consents->matches($credential, $tenant, 'vps1', 'project1', $digest));
        foreach ([[$user, false], [User::factory()->create(), true]] as [$actor, $confirmed]) {
            try {
                $consents->approve($actor, $tenant, 'vps1', 'project1', $digest, 30, $confirmed);
                self::fail('Unconfirmed or foreign consent must be denied.');
            } catch (\DomainException $e) {
                self::assertSame('MODELFABRIC_CONSENT_DENIED', $e->getMessage());
            }
        }
        self::assertDatabaseCount('ai_model_device_consents', 0);
        $grant = $consents->approve($user, $tenant, 'vps1', 'project1', $digest, 30, true);
        try {
            $consents->approve($user, $tenant, 'vps1', 'project1', $digest, 30, true);
            self::fail('An active grant must not be silently replaced.');
        } catch (\DomainException $e) {
            self::assertSame('MODELFABRIC_CONSENT_ALREADY_ACTIVE', $e->getMessage());
        }
        self::assertDatabaseCount('ai_model_device_consents', 1);
        DB::table('ai_model_device_consents')->where('id', $grant)->update(['expires_at' => now()->subSecond()]);
        self::assertFalse($consents->matches($credential, $tenant, 'vps1', 'project1', $digest));
        DB::table('ai_model_device_consents')->where('id', $grant)->update(['expires_at' => now()->addDays(30)]);
        self::assertTrue($consents->matches($credential, $tenant, 'vps1', 'project1', $digest));
        $verifiedAt = $user->email_verified_at;
        DB::table('users')->where('id', $user->id)->update(['email_verified_at' => null]);
        self::assertFalse($consents->matches($credential, $tenant, 'vps1', 'project1', $digest));
        DB::table('users')->where('id', $user->id)->update(['email_verified_at' => $verifiedAt]);
        self::assertTrue($consents->matches($credential, $tenant, 'vps1', 'project1', $digest));
        self::assertFalse($consents->matches($credential, $tenant, 'vps1', 'project1', hash('sha256', 'other policy')));
        self::assertFalse($consents->matches($credential, $tenant, 'vps1', 'other-project', $digest));
        self::assertFalse($consents->matches(Str::random(64), $tenant, 'vps1', 'project1', $digest));
        DB::table('kslp_activations')->update(['deactivated_at' => now()]);
        self::assertFalse($consents->matches($credential, $tenant, 'vps1', 'project1', $digest));
        DB::table('kslp_activations')->update(['deactivated_at' => null]);
        $consents->revoke($user, $tenant, $grant);
        self::assertFalse($consents->matches($credential, $tenant, 'vps1', 'project1', $digest));
        self::assertDatabaseCount('ai_model_tokens', 0);

        // The customer dashboard may show only this tenant's registered
        // devices, and must never imply a live heartbeat from enrollment.
        $directory = app(CodeBridgeCustomerDeviceDirectory::class);
        $devices = $directory->forTenant($tenant, time());
        self::assertCount(1, $devices);
        self::assertSame('vps1', $devices[0]['id']);
        self::assertSame('VPS 1', $devices[0]['name']);
        self::assertSame([['id' => 'project1', 'name' => 'App']], $devices[0]['projects']);
        self::assertSame('registered', $devices[0]['registration']);
        self::assertSame('redeemed', $devices[0]['pairing_state']);
        self::assertSame('not_verified', $devices[0]['connection_status']);
        self::assertArrayNotHasKey('token', $devices[0]);
        self::assertArrayNotHasKey('token_hash', $devices[0]);
        self::assertSame([], $directory->forTenant((string) Str::uuid(), time()));

        $this->withToken($redeemed['agent']['token'])
            ->postJson('/api/codebridge/v1/device-credentials/introspect')
            ->assertOk()
            ->assertJson([
                'active' => true,
                'device_id' => 'vps1',
                'tenant_id' => $tenant,
                'projects' => ['project1'],
            ]);

        $this->postJson('/api/codebridge/v1/device-enrollments/token', [
            'product' => 'KMJ_CODEBRIDGE',
            'device_code' => $created['device_code'],
            'code_verifier' => $verifier,
            'device_id' => 'vps1',
        ])->assertStatus(410);
    }

    public function test_scoped_modelfabric_credential_requires_current_paired_device_and_exact_owner_consent(): void
    {
        config()->set('codebridge.enabled', true);
        config()->set('services.codebridge_gateway.url', 'http://127.0.0.1:18787');
        config()->set('app.url', 'https://gateway.example');
        config()->set('services.codebridge_gateway.agent_public_url', 'https://gateway.example');
        $owner = User::factory()->create();
        [$tenant] = $this->fixture($owner);
        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $created = $this->postJson('/api/codebridge/v1/device-enrollments', [
            'product' => 'KMJ_CODEBRIDGE',
            'device' => ['id' => 'vps1', 'name' => 'VPS 1', 'platform' => 'linux', 'arch' => 'x64'],
            'project' => ['id' => 'project1', 'name' => 'App'],
            'requested_permissions' => ['read', 'write', 'execute'],
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ])->assertCreated()->json();
        $this->actingAs($owner)->post('/codebridge/pair', [
            'code' => $created['user_code'], 'tenant_id' => $tenant,
        ])->assertRedirect();
        $redeemed = $this->postJson('/api/codebridge/v1/device-enrollments/token', [
            'product' => 'KMJ_CODEBRIDGE',
            'device_code' => $created['device_code'],
            'code_verifier' => $verifier,
            'device_id' => 'vps1',
        ])->assertOk()->json();

        $deviceCredential = $redeemed['agent']['token'];
        $digest = hash('sha256', 'independently reviewed scope');
        $issuer = app(ModelFabricDeviceCredential::class);
        $consents = app(ModelFabricDeviceConsent::class);
        config()->set([
            'codebridge.modelfabric_device_credential_enabled' => false,
            'codebridge.modelfabric_device_credential_tenant' => $tenant,
            'codebridge.modelfabric_device_credential_device' => 'vps1',
            'codebridge.modelfabric_device_credential_project' => 'project1',
            'codebridge.modelfabric_device_credential_scope_sha256' => $digest,
        ]);
        self::assertNull($issuer->issue($deviceCredential));
        config()->set('codebridge.modelfabric_device_credential_enabled', true);
        self::assertNull($issuer->issue($deviceCredential));
        $exchange = fn (string $url = 'https://kmjtechno.com/api/modelfabric/v1/device-credential', ?string $credential = null, ?string $expectedScope = null, string $body = ''): TestResponse => $this->call('POST', $url, [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.($credential ?? $deviceCredential),
            'HTTP_X_MODELFABRIC_SCOPE_DIGEST' => $expectedScope ?? $digest,
        ], $body);
        $exchange()->assertStatus(503)->assertJsonMissingPath('token');
        config()->set('codebridge.modelfabric_device_exchange_enabled', true);
        $exchange()->assertUnauthorized()->assertJsonMissingPath('token');
        $grant = $consents->approve($owner, $tenant, 'vps1', 'project1', $digest, 1, true);
        self::assertNull($issuer->issue(Str::random(64)));
        $exchange(credential: Str::random(64))->assertUnauthorized()->assertJsonMissingPath('token');
        $exchange(expectedScope: hash('sha256', 'wrong scope'))->assertUnauthorized()->assertJsonMissingPath('token');
        $exchange('http://kmjtechno.com/api/modelfabric/v1/device-credential')->assertBadRequest()->assertJsonMissingPath('token');
        $exchange('https://other.example/api/modelfabric/v1/device-credential')->assertBadRequest()->assertJsonMissingPath('token');
        $exchange('https://kmjtechno.com/api/modelfabric/v1/device-credential?scope=other')->assertBadRequest()->assertJsonMissingPath('token');
        $exchange(body: '{"project":"other-project"}')->assertBadRequest()->assertJsonMissingPath('token');
        self::assertDatabaseCount('ai_model_tokens', 0);

        $response = $exchange()->assertCreated()
            ->assertJsonPath('scope', 'device-bound-provisioning')
            ->assertJsonPath('inference_authorized', false);
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $issued = $response->json();
        self::assertNotNull($issued);
        $exchange()->assertUnauthorized()->assertJsonMissingPath('token');
        $plain = $issued['token'];
        self::assertStringStartsWith(ModelFabricDeviceCredential::PREFIX, $plain);
        self::assertSame($digest, $issued['scope_digest']);
        self::assertGreaterThan(time(), $issued['expires_at_epoch']);
        self::assertLessThanOrEqual(time() + 120, $issued['expires_at_epoch']);
        self::assertNotNull($issuer->verify($deviceCredential, $plain));
        self::assertNull($issuer->issue($deviceCredential));
        self::assertNull($issuer->verify(Str::random(64), $plain));
        self::assertDatabaseCount('ai_model_tokens', 1);
        self::assertDatabaseCount('ai_model_device_token_bindings', 1);
        self::assertStringNotContainsString($plain, json_encode(DB::table('ai_model_tokens')->get()));
        self::assertStringNotContainsString($deviceCredential, json_encode(DB::table('ai_model_device_token_bindings')->get()));
        // The internal credential is not accepted by the legacy bearer API.
        $this->withToken($plain)->getJson('/api/modelfabric/v1/models')->assertUnauthorized();

        config()->set('codebridge.modelfabric_device_credential_project', 'other-project');
        self::assertNull($issuer->verify($deviceCredential, $plain));
        config()->set('codebridge.modelfabric_device_credential_project', 'project1');
        config()->set('codebridge.modelfabric_device_credential_scope_sha256', hash('sha256', 'changed scope'));
        self::assertNull($issuer->verify($deviceCredential, $plain));
        config()->set('codebridge.modelfabric_device_credential_scope_sha256', $digest);

        $rotated = Str::random(64);
        DB::table('codebridge_device_credentials')->update(['token_hash' => hash('sha256', $rotated)]);
        self::assertNull($issuer->verify($deviceCredential, $plain));
        self::assertNull($issuer->verify($rotated, $plain));
        DB::table('codebridge_device_credentials')->update(['token_hash' => hash('sha256', $deviceCredential)]);
        self::assertNotNull($issuer->verify($deviceCredential, $plain));
        DB::table('ai_model_tokens')->update(['expires_at' => now()->subSecond()]);
        self::assertNull($issuer->verify($deviceCredential, $plain));
        $next = $issuer->issue($deviceCredential);
        self::assertNotNull($next);
        self::assertNotSame($plain, $next['token']);
        DB::table('ai_model_tokens')->where('token_hash', hash('sha256', $next['token']))->update(['revoked_at' => now()]);
        self::assertNull($issuer->verify($deviceCredential, $next['token']));
        $last = $issuer->issue($deviceCredential);
        self::assertNotNull($last);
        $consents->revoke($owner, $tenant, $grant);
        self::assertNull($issuer->verify($deviceCredential, $last['token']));
        self::assertNull($issuer->issue($deviceCredential));
        $consents->approve($owner, $tenant, 'vps1', 'project1', $digest, 1, true);
        self::assertNull($issuer->verify($deviceCredential, $last['token']));
        self::assertDatabaseCount('ai_model_tokens', 3);
    }

    public function test_first_party_origin_mismatch_and_userinfo_never_issues_device_grant(): void
    {
        config()->set('codebridge.enabled', true);
        config()->set('app.url', 'https://kmjtechno.com');
        $user = User::factory()->create();
        [$tenant] = $this->fixture($user);

        foreach ([
            'https://gateway.example',
            'https://user:password@kmjtechno.com',
            'https://kmjtechno.com:444',
            'http://kmjtechno.com',
        ] as $candidate) {
            config()->set('services.codebridge_gateway.agent_public_url', $candidate);
            $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
            $created = $this->postJson('/api/codebridge/v1/device-enrollments', [
                'product' => 'KMJ_CODEBRIDGE',
                'device' => ['id' => 'home-office', 'name' => 'Home Office', 'platform' => 'win32', 'arch' => 'x64'],
                'project' => ['id' => 'calibration', 'name' => 'Calibration Pro'],
                'requested_permissions' => ['read', 'write', 'execute'],
                'code_challenge' => $challenge,
                'code_challenge_method' => 'S256',
            ])->assertCreated()->json();

            $this->actingAs($user)->post('/codebridge/pair', [
                'code' => $created['user_code'],
                'tenant_id' => $tenant,
            ])->assertRedirect()->assertSessionHasErrors([
                'code' => 'CODEBRIDGE_GATEWAY_UNAVAILABLE',
            ]);
        }

        self::assertDatabaseCount('codebridge_device_credentials', 0);
        self::assertDatabaseCount('kslp_activations', 0);
        self::assertDatabaseCount('codebridge_device_pairings', 4);
        self::assertSame(4, DB::table('codebridge_device_pairings')->where('status', 'pending')->count());
    }

    public function test_gateway_origin_missing_fails_before_device_registration(): void
    {
        config()->set('codebridge.enabled', true);
        config()->set('services.codebridge_gateway.agent_public_url', '');
        $user = User::factory()->create();
        [$tenant] = $this->fixture($user);
        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $created = $this->postJson('/api/codebridge/v1/device-enrollments', [
            'product' => 'KMJ_CODEBRIDGE',
            'device' => ['id' => 'home-office', 'name' => 'Home Office', 'platform' => 'win32', 'arch' => 'x64'],
            'project' => ['id' => 'calibration', 'name' => 'Calibration Pro'],
            'requested_permissions' => ['read', 'write', 'execute'],
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ])->assertCreated()->json();

        $this->actingAs($user)
            ->post('/codebridge/pair', ['code' => $created['user_code'], 'tenant_id' => $tenant])
            ->assertRedirect()
            ->assertSessionHasErrors(['code' => 'CODEBRIDGE_GATEWAY_UNAVAILABLE']);

        self::assertSame(0, DB::table('codebridge_device_credentials')->count());
        self::assertSame(0, DB::table('kslp_activations')->count());
        self::assertSame('pending', DB::table('codebridge_device_pairings')->value('status'));
        self::assertNull(DB::table('codebridge_device_pairings')->value('credential_ciphertext'));
    }

    public function test_existing_device_error_shows_recovery_without_repeat_approval(): void
    {
        config()->set('codebridge.enabled', true);
        config()->set('app.url', 'https://gateway.example');
        config()->set('services.codebridge_gateway.agent_public_url', 'https://gateway.example');
        $user = User::factory()->create();
        [$tenant] = $this->fixture($user);

        $newPairing = function (): array {
            $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

            return $this->postJson('/api/codebridge/v1/device-enrollments', [
                'product' => 'KMJ_CODEBRIDGE',
                'device' => ['id' => 'vps1', 'name' => 'Existing VPS', 'platform' => 'win32', 'arch' => 'x64'],
                'project' => ['id' => 'project1', 'name' => 'App'],
                'requested_permissions' => ['read', 'write', 'execute'],
                'code_challenge' => $challenge,
                'code_challenge_method' => 'S256',
            ])->assertCreated()->json();
        };

        $first = $newPairing();
        $this->actingAs($user)->post('/codebridge/pair', [
            'code' => $first['user_code'],
            'tenant_id' => $tenant,
        ])->assertRedirect();
        self::assertSame(1, DB::table('codebridge_device_credentials')->count());

        $second = $newPairing();
        $uri = '/codebridge/pair?code='.urlencode($second['user_code']);
        $this->actingAs($user)
            ->from($uri)
            ->post('/codebridge/pair', ['code' => $second['user_code'], 'tenant_id' => $tenant])
            ->assertRedirect($uri)
            ->assertSessionHasErrors('code');

        $this->actingAs($user)
            ->get($uri)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('services/codebridge-pair')
                ->where('pairing.device_name', 'Existing VPS')
                ->where('pairingProblem', 'CODEBRIDGE_DEVICE_ALREADY_ENROLLED'));

        // Repeated approval must never revoke, overwrite or replace the token hash.
        self::assertSame(1, DB::table('codebridge_device_credentials')->whereNull('revoked_at')->count());
    }

    public function test_expired_device_credential_can_be_repaired_only_with_new_owner_approval(): void
    {
        config()->set('codebridge.enabled', true);
        config()->set('app.url', 'https://gateway.example');
        config()->set('services.codebridge_gateway.agent_public_url', 'https://gateway.example');
        $user = User::factory()->create();
        [$tenant] = $this->fixture($user);

        $newPairing = function (): array {
            $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
            $created = $this->postJson('/api/codebridge/v1/device-enrollments', [
                'product' => 'KMJ_CODEBRIDGE',
                'device' => ['id' => 'home-office-p520', 'name' => 'Home Office P520', 'platform' => 'win32', 'arch' => 'x64'],
                'project' => ['id' => 'calibration-pro', 'name' => 'Calibration Pro'],
                'requested_permissions' => ['read', 'write', 'execute'],
                'code_challenge' => $challenge,
                'code_challenge_method' => 'S256',
            ])->assertCreated()->json();

            return [$created, $verifier];
        };

        [$first, $firstVerifier] = $newPairing();
        $this->actingAs($user)->post('/codebridge/pair', [
            'code' => $first['user_code'],
            'tenant_id' => $tenant,
        ])->assertRedirect();
        $initial = $this->postJson('/api/codebridge/v1/device-enrollments/token', [
            'product' => 'KMJ_CODEBRIDGE',
            'device_code' => $first['device_code'],
            'code_verifier' => $firstVerifier,
            'device_id' => 'home-office-p520',
        ])->assertOk()->json();

        $oldActivation = DB::table('codebridge_device_credentials')->value('activation_id');
        $oldHash = DB::table('codebridge_device_credentials')->value('token_hash');
        $this->withToken($initial['agent']['token'])
            ->postJson('/api/codebridge/v1/device-credentials/introspect')
            ->assertOk();

        // Emulate expiry without revocation, e.g. the old device lease ended.
        // Gateway authorization must be absent and the old credential stay inert.
        DB::table('codebridge_device_credentials')->update(['expires_at_epoch' => time() - 1]);
        $this->withToken($initial['agent']['token'])
            ->postJson('/api/codebridge/v1/device-credentials/introspect')
            ->assertUnauthorized()
            ->assertJson(['active' => false]);

        [$second, $secondVerifier] = $newPairing();
        self::assertSame($oldHash, DB::table('codebridge_device_credentials')->value('token_hash'));
        self::assertSame($oldActivation, DB::table('codebridge_device_credentials')->value('activation_id'));

        // Creating a pairing request is not approval; only the owner can
        // authorize replacement and verifier-bound credential redemption.
        $this->postJson('/api/codebridge/v1/device-enrollments/token', [
            'product' => 'KMJ_CODEBRIDGE',
            'device_code' => $second['device_code'],
            'code_verifier' => $secondVerifier,
            'device_id' => 'home-office-p520',
        ])->assertStatus(428);

        $this->actingAs($user)->post('/codebridge/pair', [
            'code' => $second['user_code'],
            'tenant_id' => $tenant,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $newGrant = $this->postJson('/api/codebridge/v1/device-enrollments/token', [
            'product' => 'KMJ_CODEBRIDGE',
            'device_code' => $second['device_code'],
            'code_verifier' => $secondVerifier,
            'device_id' => 'home-office-p520',
        ])->assertOk()->json();
        self::assertSame('home-office-p520', $newGrant['agent']['id']);
        self::assertSame([['id' => 'calibration-pro']], $newGrant['projects']);
        self::assertNotSame($initial['agent']['token'], $newGrant['agent']['token']);

        self::assertSame(1, DB::table('codebridge_device_credentials')->count());
        self::assertDatabaseHas('kslp_activations', ['id' => $oldActivation]);
        self::assertNotNull(DB::table('kslp_activations')->where('id', $oldActivation)->value('deactivated_at'));
        self::assertSame(1, DB::table('codebridge_device_credentials')->whereNull('revoked_at')
            ->where('expires_at_epoch', '>', time())->count());

        $this->withToken($initial['agent']['token'])
            ->postJson('/api/codebridge/v1/device-credentials/introspect')
            ->assertUnauthorized();
        $this->withToken($newGrant['agent']['token'])
            ->postJson('/api/codebridge/v1/device-credentials/introspect')
            ->assertOk()
            ->assertJson(['active' => true, 'device_id' => 'home-office-p520']);
    }

    public function test_pairing_rejects_wrong_verifier_and_expired_code(): void
    {
        config()->set('codebridge.enabled', true);
        config()->set('app.url', 'https://gateway.example');
        config()->set('services.codebridge_gateway.agent_public_url', 'https://gateway.example');
        $user = User::factory()->create();
        [$tenant] = $this->fixture($user);
        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $created = $this->postJson('/api/codebridge/v1/device-enrollments', [
            'product' => 'KMJ_CODEBRIDGE',
            'device' => ['id' => 'vps2', 'name' => 'VPS 2', 'platform' => 'linux', 'arch' => 'arm64'],
            'project' => ['id' => 'project1', 'name' => 'App'],
            'requested_permissions' => ['read'],
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ])->assertCreated()->json();

        $this->actingAs($user)->post('/codebridge/pair', [
            'code' => $created['user_code'],
            'tenant_id' => $tenant,
        ])->assertRedirect();

        $this->postJson('/api/codebridge/v1/device-enrollments/token', [
            'product' => 'KMJ_CODEBRIDGE',
            'device_code' => $created['device_code'],
            'code_verifier' => str_repeat('x', 43),
            'device_id' => 'vps2',
        ])->assertStatus(400);

        DB::table('codebridge_device_pairings')->update(['expires_at' => now()->subSecond()]);
        $this->postJson('/api/codebridge/v1/device-enrollments/token', [
            'product' => 'KMJ_CODEBRIDGE',
            'device_code' => $created['device_code'],
            'code_verifier' => $verifier,
            'device_id' => 'vps2',
        ])->assertStatus(410);
    }

    /** @return array{string,string} */
    public function test_expired_unredeemed_approval_is_shown_as_orphan_frees_its_seat_and_allows_repairing(): void
    {
        $this->gatewayConfig();
        $user = User::factory()->create();
        [$tenant] = $this->fixture($user);
        DB::table('plans')->where('code', 'codebridge.professional')->update(['limits' => json_encode(['devices' => 1])]);

        [$first, $firstVerifier] = $this->pairAndApprove($user, $tenant, 'elite1', 'platform');
        $orphanActivation = (string) DB::table('codebridge_device_credentials')->where('device_id', 'elite1')->value('activation_id');

        // Still inside the one-time window: honest "approved, not redeemed", and the seat is held.
        $directory = app(CodeBridgeCustomerDeviceDirectory::class);
        self::assertSame('approved_unredeemed', $directory->forTenant($tenant, time())[0]['pairing_state']);

        // The window passes without any agent redeeming the code.
        DB::table('codebridge_device_pairings')->update(['expires_at' => gmdate('Y-m-d H:i:s', time() - 60)]);
        self::assertSame('approval_expired', $directory->forTenant($tenant, time())[0]['pairing_state']);
        $this->redeem($first['device_code'], $firstVerifier, 'elite1')
            ->assertStatus(410)->assertJson(['error' => 'CODEBRIDGE_PAIRING_EXPIRED']);

        // The orphan no longer holds the only seat: a different device can be paired.
        [$other, $otherVerifier] = $this->pairAndApprove($user, $tenant, 'desk1', 'app');
        $this->redeem($other['device_code'], $otherVerifier, 'desk1')->assertOk();

        // The orphaned device itself can be paired again; the dead grant is voided, not reused.
        DB::table('plans')->where('code', 'codebridge.professional')->update(['limits' => json_encode(['devices' => 2])]);
        [$again, $againVerifier] = $this->pairAndApprove($user, $tenant, 'elite1', 'platform');
        self::assertDatabaseHas('codebridge_device_pairings', ['activation_id' => $orphanActivation, 'status' => 'expired', 'credential_ciphertext' => null]);
        self::assertNotNull(DB::table('kslp_activations')->where('id', $orphanActivation)->value('deactivated_at'));
        $redeemed = $this->redeem($again['device_code'], $againVerifier, 'elite1')->assertOk()->json();
        $this->withToken($redeemed['agent']['token'])
            ->postJson('/api/codebridge/v1/device-credentials/introspect')
            ->assertOk()->assertJson(['active' => true, 'device_id' => 'elite1']);
        $states = collect($directory->forTenant($tenant, time()))->pluck('pairing_state', 'id')->all();
        self::assertSame(['desk1' => 'redeemed', 'elite1' => 'redeemed'], $states);
    }

    public function test_unexpired_unredeemed_approval_still_blocks_repairing_and_holds_its_seat(): void
    {
        $this->gatewayConfig();
        $user = User::factory()->create();
        [$tenant] = $this->fixture($user);
        DB::table('plans')->where('code', 'codebridge.professional')->update(['limits' => json_encode(['devices' => 1])]);
        $this->pairAndApprove($user, $tenant, 'elite1', 'platform');
        $credential = DB::table('codebridge_device_credentials')->where('device_id', 'elite1')->first();

        // A second approval for the same device inside the window is refused, and so is a new device.
        foreach ([['elite1', 'platform'], ['desk1', 'app']] as [$device, $project]) {
            $created = $this->createPairing($device, $project)[0];
            $this->actingAs($user)->post('/codebridge/pair', ['code' => $created['user_code'], 'tenant_id' => $tenant]);
            self::assertSame('pending', DB::table('codebridge_device_pairings')
                ->where('device_code_hash', hash('sha256', $created['device_code']))->value('status'));
        }
        self::assertEquals($credential, DB::table('codebridge_device_credentials')->where('device_id', 'elite1')->first());
        self::assertSame(1, DB::table('codebridge_device_credentials')->count());
    }

    private function gatewayConfig(): void
    {
        config()->set('codebridge.enabled', true);
        config()->set('services.codebridge_gateway.url', 'http://127.0.0.1:18787');
        config()->set('app.url', 'https://gateway.example');
        config()->set('services.codebridge_gateway.agent_public_url', 'https://gateway.example');
    }

    /** @return array{0: array<string, mixed>, 1: string} */
    private function createPairing(string $device, string $project): array
    {
        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $created = $this->postJson('/api/codebridge/v1/device-enrollments', [
            'product' => 'KMJ_CODEBRIDGE',
            'device' => ['id' => $device, 'name' => strtoupper($device), 'platform' => 'linux', 'arch' => 'x64'],
            'project' => ['id' => $project, 'name' => $project],
            'requested_permissions' => ['read'],
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ])->assertCreated()->json();

        return [$created, $verifier];
    }

    /** @return array{0: array<string, mixed>, 1: string} */
    private function pairAndApprove(User $user, string $tenant, string $device, string $project): array
    {
        [$created, $verifier] = $this->createPairing($device, $project);
        $this->actingAs($user)
            ->post('/codebridge/pair', ['code' => $created['user_code'], 'tenant_id' => $tenant])
            ->assertRedirect();
        self::assertSame('approved', DB::table('codebridge_device_pairings')
            ->where('device_code_hash', hash('sha256', $created['device_code']))->value('status'));

        return [$created, $verifier];
    }

    private function redeem(string $deviceCode, string $verifier, string $device): TestResponse
    {
        return $this->postJson('/api/codebridge/v1/device-enrollments/token', [
            'product' => 'KMJ_CODEBRIDGE',
            'device_code' => $deviceCode,
            'code_verifier' => $verifier,
            'device_id' => $device,
        ]);
    }

    public function test_native_device_pilot_admits_only_reviewed_body_and_dispatches_once_per_consent(): void
    {
        $pilot = $this->nativeDevicePilotFixture();
        $this->fakeNativeDeviceProvider();
        $this->nativeDeviceRequest($pilot)->assertStatus(503);
        Http::assertNothingSent();
        config()->set('codebridge.modelfabric_native_device_pilot_enabled', true);
        $this->nativeDeviceRequest($pilot, raw: $pilot['body'].' ')->assertForbidden();
        $this->nativeDeviceRequest($pilot, scoped: 'kmjmd_'.Str::random(48))->assertForbidden();
        $this->nativeDeviceRequest($pilot, url: 'http://kmjtechno.com/api/modelfabric/v1/device-chat/completions')->assertBadRequest();
        Http::assertNothingSent();
        $this->nativeDeviceRequest($pilot)->assertOk()
            ->assertJsonPath('choices.0.message.content', 'synthetic patch')
            ->assertJsonPath('modelfabric.device_bound', true)
            ->assertJsonPath('modelfabric.exact_body_scope', true)
            ->assertJsonPath('modelfabric.billing_verified', false);
        Http::assertSentCount(5);
        Http::assertSent(fn ($request): bool => $request->method() === 'POST'
            && $request['messages'][0]['content'] === 'synthetic reviewed source'
            && $request['provider']['allow_fallbacks'] === false
            && $request['provider']['max_price']['prompt'] === 0
            && $request['provider']['max_price']['completion'] === 0
            && $request['usage']['include'] === true);
        $this->nativeDeviceRequest($pilot)->assertForbidden();
        DB::table('ai_model_tokens')->update(['expires_at' => now()->subSecond()]);
        $renewed = app(ModelFabricDeviceCredential::class)->issue($pilot['credential']);
        self::assertNotNull($renewed);
        $this->nativeDeviceRequest($pilot, scoped: $renewed['token'])->assertForbidden();
        Http::assertSentCount(5);
    }

    public function test_native_device_pilot_revocation_during_provider_recheck_never_posts_source(): void
    {
        $pilot = $this->nativeDevicePilotFixture();
        config()->set('codebridge.modelfabric_native_device_pilot_enabled', true);
        $checks = 0;
        $this->fakeNativeDeviceProvider(function () use (&$checks, $pilot): void {
            if (++$checks === 2) {
                DB::table('ai_model_device_consents')->where('id', $pilot['consent'])
                    ->update(['revoked_at' => now(), 'updated_at' => now()]);
            }
        });
        $this->nativeDeviceRequest($pilot)->assertStatus(503);
        self::assertSame(2, $checks);
        Http::assertNotSent(fn ($request): bool => $request->method() === 'POST');
        self::assertNotNull(DB::table('ai_model_device_consents')->where('id', $pilot['consent'])->value('native_dispatch_started_at'));
        $this->nativeDeviceRequest($pilot)->assertForbidden();
        Http::assertSentCount(4);
    }

    public function test_native_device_pilot_unknown_quota_spends_the_fence_without_dispatch(): void
    {
        $pilot = $this->nativeDevicePilotFixture();
        config()->set('codebridge.modelfabric_native_device_pilot_enabled', true);
        Http::fake(['https://openrouter.ai/api/v1/key' => Http::response(['data' => ['is_free_tier' => true]])]);
        $this->nativeDeviceRequest($pilot)->assertStatus(503);
        $this->nativeDeviceRequest($pilot)->assertForbidden();
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($request): bool => $request->method() === 'POST');
    }

    /** @return array{body: string, credential: string, scoped: string, consent: string} */
    private function nativeDevicePilotFixture(): array
    {
        config()->set('codebridge.enabled', true);
        config()->set('services.codebridge_gateway.url', 'http://127.0.0.1:18787');
        config()->set('app.url', 'https://gateway.example');
        config()->set('services.codebridge_gateway.agent_public_url', 'https://gateway.example');
        $owner = User::factory()->create();
        [$tenant] = $this->fixture($owner);
        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $created = $this->postJson('/api/codebridge/v1/device-enrollments', [
            'product' => 'KMJ_CODEBRIDGE',
            'device' => ['id' => 'vps1', 'name' => 'VPS 1', 'platform' => 'linux', 'arch' => 'x64'],
            'project' => ['id' => 'project1', 'name' => 'App'],
            'requested_permissions' => ['read', 'write', 'execute'],
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ])->assertCreated()->json();
        $this->actingAs($owner)->post('/codebridge/pair', [
            'code' => $created['user_code'], 'tenant_id' => $tenant,
        ])->assertRedirect();
        $redeemed = $this->postJson('/api/codebridge/v1/device-enrollments/token', [
            'product' => 'KMJ_CODEBRIDGE',
            'device_code' => $created['device_code'],
            'code_verifier' => $verifier,
            'device_id' => 'vps1',
        ])->assertOk()->json();
        $credential = $redeemed['agent']['token'];

        $body = json_encode([
            'model' => 'modelfabric-auto',
            'messages' => [['role' => 'user', 'content' => 'synthetic reviewed source']],
            'max_tokens' => 1024,
            'stream' => false,
        ], JSON_THROW_ON_ERROR);
        $head = str_repeat('a', 40);
        $hash = hash('sha256', $body);
        $scope = hash('sha256', implode("\n", ['kmj-native-device-pilot-v1', $tenant, 'vps1', 'project1', $head, $hash]));
        config()->set([
            'codebridge.modelfabric_device_credential_enabled' => true,
            'codebridge.modelfabric_device_credential_tenant' => $tenant,
            'codebridge.modelfabric_device_credential_device' => 'vps1',
            'codebridge.modelfabric_device_credential_project' => 'project1',
            'codebridge.modelfabric_device_credential_scope_sha256' => $scope,
            'codebridge.modelfabric_native_device_pilot_enabled' => false,
            'codebridge.modelfabric_native_device_pilot_head' => $head,
            'codebridge.modelfabric_native_device_pilot_body_sha256' => $hash,
        ]);
        $consent = app(ModelFabricDeviceConsent::class)->approve($owner, $tenant, 'vps1', 'project1', $scope, 1, true);
        $issued = app(ModelFabricDeviceCredential::class)->issue($credential, $scope);
        self::assertNotNull($issued);
        $this->app->instance(EndpointGuard::class, new EndpointGuard(fn (): array => ['93.184.216.34']));
        Cache::flush();
        $provider = AiProvider::query()->create([
            'organization_id' => $tenant,
            'name' => 'OpenRouter',
            'preset' => 'openrouter',
            'kind' => 'openai-compatible',
            'base_url' => 'https://openrouter.ai/api/v1',
            'api_key' => 'synthetic-provider-key',
            'key_last4' => '-key',
            'enabled' => true,
            'free_only' => true,
            'health' => 'ok',
            'health_checked_at' => now(),
            'models_cache' => ['vendor/model:free'],
            'models_checked_at' => now(),
        ]);
        AiModelEvidence::query()->create([
            'organization_id' => $tenant,
            'ai_provider_id' => $provider->id,
            'model_id' => 'vendor/model:free',
            'price_evidence_url' => 'https://example.com/pricing',
            'price_evidence_note' => 'Synthetic zero-price fixture.',
            'verified_at' => now(),
            'expires_at' => now()->addDays(1),
            'data_handling' => 'no-training-documented',
            'capabilities' => ['chat', 'code'],
        ]);

        return ['body' => $body, 'credential' => $credential, 'scoped' => $issued['token'], 'consent' => $consent];
    }

    /** @param array{body: string, credential: string, scoped: string, consent: string} $pilot */
    private function nativeDeviceRequest(array $pilot, ?string $raw = null, ?string $scoped = null, string $url = 'https://kmjtechno.com/api/modelfabric/v1/device-chat/completions'): TestResponse
    {
        return $this->call('POST', $url, [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$pilot['credential'],
            'HTTP_X_MODELFABRIC_SCOPED_TOKEN' => $scoped ?? $pilot['scoped'],
        ], $raw ?? $pilot['body']);
    }

    private function fakeNativeDeviceProvider(?\Closure $beforeKey = null): void
    {
        $account = array_fill_keys(['usage', 'usage_daily', 'usage_weekly', 'usage_monthly', 'byok_usage', 'byok_usage_daily', 'byok_usage_weekly', 'byok_usage_monthly'], 0);
        Http::fake([
            'https://openrouter.ai/api/v1/key' => function () use ($account, $beforeKey) {
                if ($beforeKey !== null) {
                    $beforeKey();
                }

                return Http::response(['data' => $account + [
                    'is_free_tier' => true,
                    'is_management_key' => false,
                    'is_provisioning_key' => false,
                    'free_model_daily_requests' => ['limit' => 50, 'used' => 45, 'remaining' => 5],
                ]]);
            },
            'https://openrouter.ai/api/v1/models*' => Http::response(['data' => [['id' => 'vendor/model:free', 'pricing' => ['prompt' => '0', 'completion' => '0', 'request' => '0']]]]),
            'https://openrouter.ai/api/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'synthetic patch'], 'finish_reason' => 'stop']],
                'usage' => ['cost' => 0],
            ]),
        ]);
    }

    private function fixture(User $user): array
    {
        $tenant = (string) Str::uuid();
        $license = (string) Str::uuid();
        $now = now();
        DB::table('organizations')->insert(['id' => $tenant, 'name' => 'KMJ Test Org', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('organization_memberships')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $tenant, 'user_id' => $user->id,
            'role' => 'owner', 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('kslp_licenses')->insert([
            'id' => $license, 'customer_id' => $tenant, 'product' => 'KMJ_CODEBRIDGE', 'plan' => 'professional',
            'status' => 'active', 'sequence' => 1, 'starts_at' => $now->copy()->subMinute(), 'expires_at' => $now->copy()->addYear(),
            'grace_until' => $now->copy()->addYear()->addDays(2), 'created_at' => $now, 'updated_at' => $now,
        ]);
        $product = (string) Str::uuid();
        DB::table('products')->insert([
            'id' => $product, 'slug' => 'codebridge', 'name' => 'CodeBridge', 'status' => 'active',
            'lifecycle' => 'available', 'is_public' => false, 'sort_order' => 100,
            'purchase_enabled' => false, 'licensing_enabled' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('plans')->insert([
            'id' => (string) Str::uuid(), 'product_id' => $product, 'code' => 'codebridge.professional',
            'name' => 'CodeBridge Professional', 'pricing_model' => 'license', 'status' => 'active', 'trial_days' => 0,
            'features' => json_encode(['read' => true, 'write' => true, 'execute' => true]),
            'limits' => json_encode(['devices' => 5]), 'created_at' => $now, 'updated_at' => $now,
        ]);

        return [$tenant, $license];
    }
}
