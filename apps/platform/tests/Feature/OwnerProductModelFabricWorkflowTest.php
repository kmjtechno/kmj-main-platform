<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AiModelEvidence;
use App\Models\AiModelRequest;
use App\Models\AiProvider;
use App\Models\User;
use App\Services\AiProviders\EndpointGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use KMJ\MainPlatform\Catalog\Models\Product;
use Tests\TestCase;

final class OwnerProductModelFabricWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private string $organizationId;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->owner = User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_owner' => true,
            'platform_owner_granted_at' => now(),
        ]);
        DB::table('passkeys')->insert([
            'user_id' => $this->owner->id,
            'name' => 'ModelFabric product-owner passkey',
            'credential_id' => 'mf-owner-'.Str::uuid(),
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->organizationId = (string) Str::uuid();
        DB::table('organizations')->insert([
            'id' => $this->organizationId,
            'name' => 'ModelFabric Product Studio',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        config([
            'product_studio.modelfabric.enabled' => true,
            'product_studio.modelfabric.organization_id' => $this->organizationId,
            'product_studio.text.enabled' => true,
            'product_studio.text.api_key' => 'LEGACY-MUST-NOT-BE-USED',
            'product_studio.text.model' => 'paid-model',
        ]);
        $this->app->instance(EndpointGuard::class, new EndpointGuard(fn (): array => ['93.184.216.34']));
        $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_owner_ai_button_does_not_claim_route_from_uuid_without_current_free_model_evidence(): void
    {
        Http::preventStrayRequests();
        $this->get('/operator/products')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('generation.modelfabric_enabled', true)
            ->where('generation.text_configured', false)
            ->where('generation.image_configured', false));

        $this->registerFreeRoute();
        $this->get('/operator/products')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('generation.text_configured', true));

        // Even current free chat evidence is not enough for structured drafts:
        // the real gateway only admits the fixed OpenRouter :free endpoint.
        $provider = AiProvider::query()->where('organization_id', $this->organizationId)->sole();
        $provider->update(['preset' => 'groq', 'base_url' => 'https://api.groq.com/openai/v1']);
        $this->get('/operator/products')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('generation.text_configured', false));
        $provider->update(['preset' => 'openrouter', 'base_url' => 'https://openrouter.ai/api/v1']);
        $this->get('/operator/products')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('generation.text_configured', true));

        // A previously admitted route that loses independent pricing proof
        // must immediately disable the button without sending a model request.
        AiModelEvidence::query()->where('organization_id', $this->organizationId)
            ->update(['expires_at' => now()->subMinute()]);
        $this->get('/operator/products')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('generation.text_configured', false));

        Http::assertNothingSent();
        $this->assertDatabaseCount('ai_model_requests', 0);
    }

    public function test_cloud_generation_requires_new_explicit_public_facts_consent(): void
    {
        Http::fake();
        $this->postJson('/operator/products/draft', [
            'name' => 'KMJ Product', 'category' => 'developer',
        ])->assertStatus(422)->assertJsonPath('code', 'PUBLIC_CLOUD_CONSENT_REQUIRED');

        $this->postJson('/operator/products/from-brief', [
            'brief' => 'Proposed projector-calibration product for integrators.',
            'request_id' => (string) Str::uuid(),
        ])->assertStatus(422)->assertJsonPath('code', 'PUBLIC_CLOUD_CONSENT_REQUIRED');
        Http::assertNothingSent();
        $this->assertDatabaseCount('ai_model_requests', 0);
        self::assertSame(0, Product::query()->count());
    }

    public function test_invalid_model_fabric_organization_never_calls_legacy_provider(): void
    {
        config(['product_studio.modelfabric.organization_id' => 'not-a-uuid']);
        Http::fake();

        $this->postJson('/operator/products/draft', [
            'name' => 'KMJ Product', 'category' => 'developer',
            'public_facts_confirmed' => true,
        ])->assertStatus(503)->assertJsonPath('code', 'GENERATION_UNAVAILABLE');

        Http::assertNothingSent();
        $this->assertDatabaseCount('ai_model_requests', 0);
    }

    public function test_model_fabric_returns_unsaved_owner_review_with_no_commercial_flags(): void
    {
        $this->registerFreeRoute();
        $this->fakeFreeRoute([
            'id' => 'gen-abcdefghijklmno',
            'choices' => [[
                'finish_reason' => 'stop',
                'message' => ['content' => json_encode([
                    'suggested_name' => 'KMJ Calibration Studio',
                    'summary' => 'Planned calibration software for integrators.',
                    'headline' => 'Proposed integrator calibration workspace',
                    'description' => 'A proposed desktop calibration workflow.',
                    'features' => ['Planned camera alignment'],
                    'faqs' => [['question' => 'Is it released?', 'answer' => 'Availability is unverified.']],
                    'photo_prompt' => 'Illustrative professional camera and projector alignment, no logos.',
                    'banner_prompt' => 'Wide scene of a projection room with negative space, no text.',
                    'purchase_enabled' => true,
                    'licensing_enabled' => true,
                    'is_public' => true,
                ], JSON_THROW_ON_ERROR)],
            ]],
        ]);

        $this->postJson('/operator/products/draft', [
            'name' => 'KMJ Calibration Studio', 'category' => 'industrial',
            'context' => 'Proposed alignment workflow for integrators, no published claims.',
            'public_facts_confirmed' => true,
        ])->assertOk()->assertJsonPath('provider', 'model-fabric')
            ->assertJsonPath('saved', false)
            ->assertJsonPath('draft.suggested_name', 'KMJ Calibration Studio')
            ->assertJsonMissingPath('draft.purchase_enabled')
            ->assertJsonMissingPath('draft.licensing_enabled')
            ->assertJsonMissingPath('draft.is_public');

        Http::assertSentCount(4);
        Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/chat/completions')
            && ($request->data()['response_format']['type'] ?? null) === 'json_schema'
            && ($request->data()['provider']['allow_fallbacks'] ?? null) === false
            && ($request->data()['provider']['max_price']['prompt'] ?? null) === 0);
        self::assertSame(0, Product::query()->count());
        self::assertSame(1, AiModelRequest::query()->where('outcome', 'ok')->count());
    }

    public function test_from_brief_saves_private_review_only_once_with_model_fabric_receipt(): void
    {
        $this->registerFreeRoute();
        $this->fakeFreeRoute([
            'id' => 'gen-abcdefghijklmno',
            'choices' => [[
                'finish_reason' => 'stop',
                'message' => ['content' => json_encode([
                    'name' => 'KMJ Calibration Studio',
                    'category' => 'industrial',
                    'offering_type' => 'product',
                    'summary' => 'Proposed camera-assisted projector calibration software.',
                    'headline' => 'Proposed camera-assisted projector alignment workflow',
                    'description' => str_repeat('Proposed camera-assisted workflow for integrators. ', 4),
                    'features' => ['Proposed camera alignment assistance'],
                    'faqs' => [['question' => 'Is this generally available?', 'answer' => 'The release state is not confirmed.']],
                    'photo_prompt' => 'Professional projector and camera calibration workspace.',
                    'banner_prompt' => 'Wide cinematic projection-room scene with negative space.',
                ], JSON_THROW_ON_ERROR)],
            ]],
        ]);
        $request = [
            'brief' => 'KMJ Calibration Studio is proposed camera-assisted projector calibration software for integrators.',
            'request_id' => (string) Str::uuid(),
            'public_facts_confirmed' => true,
        ];
        $created = $this->postJson('/operator/products/from-brief', $request)
            ->assertCreated()
            ->assertJsonPath('generation_mode', 'model-fabric')
            ->assertJsonPath('product.is_public', false)
            ->assertJsonPath('product.purchase_enabled', false)
            ->assertJsonPath('product.licensing_enabled', false);
        $this->postJson('/operator/products/from-brief', $request)
            ->assertOk()->assertJsonPath('product.id', $created->json('product.id'));
        Http::assertSentCount(4);
        self::assertSame(1, Product::query()->count());
    }

    public function test_nonzero_model_fabric_receipt_never_saves_product_or_retries(): void
    {
        $this->registerFreeRoute();
        $this->fakeFreeRoute([
            'usage' => ['cost' => '1e-9999'],
            'choices' => [['finish_reason' => 'stop', 'message' => ['content' => '{}']]],
        ]);
        $this->postJson('/operator/products/from-brief', [
            'brief' => 'Proposed interactive wall projection software for integrators.',
            'request_id' => (string) Str::uuid(),
            'public_facts_confirmed' => true,
        ])->assertStatus(503)->assertJsonPath('code', 'RESPONSE_COST_REPORTED_NONZERO');
        Http::assertSentCount(3);
        self::assertSame(1, AiModelRequest::query()->where('outcome', 'failed')->count());
        self::assertSame(0, Product::query()->count());
    }

    public function test_legacy_direct_image_inference_is_disabled_when_model_fabric_is_selected(): void
    {
        config([
            'product_studio.image.enabled' => true,
            'product_studio.image.free_account_attested' => true,
            'product_studio.image.account_id' => str_repeat('a', 32),
            'product_studio.image.api_token' => 'old-direct-image-key',
        ]);
        Http::fake();
        $this->postJson('/operator/products/media', [
            'variant' => 'photo', 'prompt' => 'Illustrative projector and camera alignment scene',
        ])->assertStatus(503)->assertJsonPath('code', 'ARTWORK_UNAVAILABLE');
        Http::assertNothingSent();
    }

    private function registerFreeRoute(): void
    {
        $provider = AiProvider::query()->create([
            'organization_id' => $this->organizationId,
            'name' => 'Verified OpenRouter',
            'preset' => 'openrouter',
            'kind' => 'openai-compatible',
            'base_url' => 'https://openrouter.ai/api/v1',
            'api_key' => 'test-key-only',
            'key_last4' => 'only',
            'enabled' => true, 'free_only' => true, 'health' => 'ok',
            'models_checked_at' => now(),
            'models_cache' => ['vendor/draft:free'],
        ]);
        AiModelEvidence::query()->create([
            'organization_id' => $this->organizationId,
            'ai_provider_id' => $provider->id,
            'model_id' => 'vendor/draft:free',
            'price_evidence_url' => 'https://example.com/free',
            'price_evidence_note' => 'Free-account test',
            'verified_at' => now(), 'expires_at' => now()->addDay(),
            'data_handling' => 'unknown', 'capabilities' => ['chat'],
            'cost_class' => 'free',
        ]);
    }

    /** @param array<string, mixed> $completion */
    private function fakeFreeRoute(array $completion): void
    {
        $account = [
            'is_free_tier' => true,
            'is_management_key' => false, 'is_provisioning_key' => false,
            'free_model_daily_requests' => ['limit' => 50, 'used' => 1, 'remaining' => 49],
        ];
        foreach ([
            'usage', 'usage_daily', 'usage_weekly', 'usage_monthly',
            'byok_usage', 'byok_usage_daily', 'byok_usage_weekly', 'byok_usage_monthly',
        ] as $key) {
            $account[$key] = 0;
        }
        Http::fake([
            'openrouter.ai/api/v1/key' => Http::response(['data' => $account]),
            'openrouter.ai/api/v1/models*' => Http::response(['data' => [[
                'id' => 'vendor/draft:free',
                'pricing' => ['prompt' => '0', 'completion' => '0'],
            ]]]),
            'openrouter.ai/api/v1/chat/completions' => Http::response($completion),
            'openrouter.ai/api/v1/generation*' => Http::response(['data' => [
                'id' => 'gen-abcdefghijklmno',
                'total_cost' => '0',
                'usage' => '0',
                'is_byok' => false,
            ]]),
        ]);
    }
}
