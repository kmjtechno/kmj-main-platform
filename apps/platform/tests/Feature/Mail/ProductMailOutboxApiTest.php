<?php

declare(strict_types=1);

namespace Tests\Feature\Mail;

use App\Models\DomainOutboxMessage;
use App\Models\User;
use App\Notifications\BrandedCustomerNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use KMJ\MainPlatform\Catalog\Models\Product;
use KMJ\MainPlatform\Commerce\Services\CommercialOrderService;
use KMJ\MainPlatform\Organizations\Services\OrganizationCreator;
use Tests\TestCase;

final class ProductMailOutboxApiTest extends TestCase
{
    use RefreshDatabase;

    private const URI = '/api/kmj-mail/v1/outbox/submit';

    private const CLIENT = 'kmj-test-product-worker';

    private const SECRET = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    /** @return array{outbox_id:string,organization_id:string,product_id:string,event_type:string,idempotency_key:string} */
    private function fixture(): array
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $org = app(OrganizationCreator::class)->create('Signed Mail Product QA', $user->id);
        $product = Product::query()->create([
            'slug' => 'signed-mail-product-qa',
            'name' => 'KMJ Signed Mail Product',
            'status' => 'preview',
        ]);
        $order = app(CommercialOrderService::class)->request(
            $org->getKey(), $product->getKey(), $user->id, 'signed-mail-order-request',
        );
        $event = DomainOutboxMessage::query()
            ->where('event_type', 'commerce.order.requested')
            ->where('aggregate_id', (string) $order->getKey())
            ->firstOrFail();

        return [
            'outbox_id' => (string) $event->getKey(),
            'organization_id' => (string) $org->getKey(),
            'product_id' => (string) $product->getKey(),
            'event_type' => 'commerce.order.requested',
            'idempotency_key' => (string) $event->getAttribute('idempotency_key'),
        ];
    }

    private function enableFor(string $productId, string $organizationId): void
    {
        config()->set('services.kmj_product_mail_service.enabled', true);
        config()->set('services.kmj_product_mail_service.client_id', self::CLIENT);
        config()->set('services.kmj_product_mail_service.secret_hex', self::SECRET);
        config()->set('services.kmj_product_mail_service.product_ids', [$productId]);
        config()->set('services.kmj_product_mail_service.organization_ids', [$organizationId]);
        config()->set('services.kmj_transactional_mail.enabled', true);
        config()->set('services.kmj_transactional_mail.not_before', now()->subDay()->utc()->format('Y-m-d\TH:i:s\Z'));
        config()->set('mail.default', 'sendmail');
        config()->set('mail.from.address', 'info@kmjtechno.com');
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $signedData
     */
    private function signedRequest(array $data, ?array $signedData = null, ?int $timestamp = null, bool $badSignature = false): TestResponse
    {
        $raw = json_encode($data, JSON_THROW_ON_ERROR);
        $signedRaw = json_encode($signedData ?? $data, JSON_THROW_ON_ERROR);
        $time = (string) ($timestamp ?? now()->getTimestamp());
        $material = implode("\n", [
            'kmj-product-mail-outbox-v1', 'POST', self::URI,
            self::CLIENT, $time, hash('sha256', $signedRaw),
        ]);
        $signature = hash_hmac('sha256', $material, hex2bin(self::SECRET));

        return $this->call('POST', self::URI, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_KMJ_MAIL_SERVICE_CLIENT' => self::CLIENT,
            'HTTP_X_KMJ_MAIL_SERVICE_TIMESTAMP' => $time,
            'HTTP_X_KMJ_MAIL_SERVICE_SIGNATURE' => $badSignature ? str_repeat('0', 64) : $signature,
        ], $raw);
    }

    public function test_duplicate_signed_json_members_are_rejected_before_publish(): void
    {
        Notification::fake();
        $payload = $this->fixture();
        $this->enableFor($payload['product_id'], $payload['organization_id']);
        $canonical = json_encode($payload, JSON_THROW_ON_ERROR);
        foreach (['"organization_id":"wrong",', '"organization\u005fid":"wrong",',
            '"extra":{"recipient_email":"invalid@example.test"},"extra":null,'] as $prefix) {
            $raw = '{'.$prefix.substr($canonical, 1);
            $time = (string) now()->getTimestamp();
            $signature = hash_hmac('sha256', implode("\n", [
                'kmj-product-mail-outbox-v1', 'POST', self::URI,
                self::CLIENT, $time, hash('sha256', $raw),
            ]), hex2bin(self::SECRET));
            $this->call('POST', self::URI, [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_KMJ_MAIL_SERVICE_CLIENT' => self::CLIENT,
                'HTTP_X_KMJ_MAIL_SERVICE_TIMESTAMP' => $time,
                'HTTP_X_KMJ_MAIL_SERVICE_SIGNATURE' => $signature,
            ], $raw)->assertUnprocessable();
        }
        $this->assertDatabaseHas('outbox_messages', [
            'id' => $payload['outbox_id'], 'published_at' => null,
        ]);
        Notification::assertNothingSent();
        $this->signedRequest($payload)->assertStatus(202);
        Notification::assertCount(1);
    }

    public function test_product_service_defaults_off_and_cannot_publish_event(): void
    {
        Notification::fake();
        $payload = $this->fixture();
        $this->signedRequest($payload)->assertNotFound();
        $this->assertDatabaseHas('outbox_messages', [
            'id' => $payload['outbox_id'], 'published_at' => null,
        ]);
        Notification::assertNothingSent();
    }

    public function test_signature_timestamp_and_raw_body_are_bound_before_mail_lookup(): void
    {
        Notification::fake();
        $payload = $this->fixture();
        $this->enableFor($payload['product_id'], $payload['organization_id']);

        $this->signedRequest($payload, badSignature: true)->assertUnauthorized();
        $this->signedRequest($payload, timestamp: now()->subMinutes(10)->getTimestamp())->assertUnauthorized();
        $this->signedRequest(
            [...$payload, 'organization_id' => 'different-tenant'],
            signedData: $payload,
        )->assertUnauthorized();

        $this->assertDatabaseHas('outbox_messages', [
            'id' => $payload['outbox_id'], 'published_at' => null,
        ]);
        Notification::assertNothingSent();
    }

    public function test_authoritative_persisted_order_event_publishes_once_without_delivery_claim(): void
    {
        Notification::fake();
        $payload = $this->fixture();
        $this->enableFor($payload['product_id'], $payload['organization_id']);

        $this->signedRequest($payload)->assertStatus(202)
            ->assertJsonPath('state', 'outbox_published')
            ->assertJsonPath('recipient_delivered', false);
        $this->signedRequest($payload)->assertOk()
            ->assertJsonPath('state', 'already_published')
            ->assertJsonPath('recipient_delivered', false);
        $this->assertDatabaseHas('outbox_messages', [
            'id' => $payload['outbox_id'], 'attempts' => 1,
        ]);

        Notification::assertCount(1);
        Notification::assertSentTimes(BrandedCustomerNotification::class, 1);
    }

    public function test_wrong_organization_product_event_and_idempotency_are_rejected_without_publish(): void
    {
        Notification::fake();
        $payload = $this->fixture();
        $this->enableFor($payload['product_id'], $payload['organization_id']);

        foreach ([
            [...$payload, 'organization_id' => '54d68683-60da-42a3-985a-3139b8c73768'],
            [...$payload, 'product_id' => '74d68683-60da-42a3-985a-3139b8c73768'],
            [...$payload, 'event_type' => 'commerce.order.confirmed'],
            [...$payload, 'idempotency_key' => 'forged-unique-message-key'],
        ] as $modified) {
            $this->signedRequest($modified)->assertStatus(
                $modified['product_id'] === $payload['product_id']
                    && $modified['organization_id'] === $payload['organization_id'] ? 404 : 403,
            );
        }

        $this->assertDatabaseHas('outbox_messages', [
            'id' => $payload['outbox_id'], 'published_at' => null,
        ]);
        Notification::assertNothingSent();
    }

    public function test_valid_signature_cannot_publish_another_organization_for_same_allowed_product(): void
    {
        Notification::fake();
        $payload = $this->fixture();
        $this->enableFor($payload['product_id'], $payload['organization_id']);

        $other = User::factory()->create(['email_verified_at' => now()]);
        $otherOrg = app(OrganizationCreator::class)->create('Other Tenant Mail QA', $other->id);
        $otherOrder = app(CommercialOrderService::class)->request(
            $otherOrg->getKey(), $payload['product_id'], $other->id, 'other-tenant-same-product-request',
        );
        $otherEvent = DomainOutboxMessage::query()
            ->where('event_type', 'commerce.order.requested')
            ->where('aggregate_id', (string) $otherOrder->getKey())
            ->firstOrFail();

        $otherPayload = [
            'outbox_id' => (string) $otherEvent->getKey(),
            'organization_id' => (string) $otherOrg->getKey(),
            'product_id' => $payload['product_id'],
            'event_type' => 'commerce.order.requested',
            'idempotency_key' => (string) $otherEvent->getAttribute('idempotency_key'),
        ];

        // Even a correctly signed request against a real saved order in the
        // same product cannot cross the explicitly assigned tenant boundary.
        $this->signedRequest($otherPayload)->assertForbidden();
        $this->assertDatabaseHas('outbox_messages', [
            'id' => $otherPayload['outbox_id'], 'published_at' => null,
        ]);
        Notification::assertNothingSent();

        // Misconfiguration is not a reason to silently drop tenant scoping.
        config()->set('services.kmj_product_mail_service.organization_ids', []);
        $this->signedRequest($payload)->assertStatus(503);
        config()->set('services.kmj_product_mail_service.organization_ids', ['*']);
        $this->signedRequest($payload)->assertStatus(503);
        $this->assertDatabaseHas('outbox_messages', [
            'id' => $payload['outbox_id'], 'published_at' => null,
        ]);
    }

    public function test_invalid_product_scope_and_normalized_cutover_fail_closed(): void
    {
        Notification::fake();
        $payload = $this->fixture();
        $this->enableFor($payload['product_id'], $payload['organization_id']);

        config()->set('services.kmj_product_mail_service.product_ids', []);
        $this->signedRequest($payload)->assertStatus(503);
        config()->set('services.kmj_product_mail_service.product_ids', [$payload['product_id'], '*']);
        $this->signedRequest($payload)->assertStatus(503);
        config()->set('services.kmj_product_mail_service.product_ids', ['not-a-product-uuid']);
        $this->signedRequest($payload)->assertStatus(503);
        config()->set('services.kmj_product_mail_service.product_ids', array_fill(0, 101, $payload['product_id']));
        $this->signedRequest($payload)->assertStatus(503);
        config()->set('services.kmj_product_mail_service.product_ids', [$payload['product_id']]);
        config()->set('services.kmj_transactional_mail.not_before', '2020-02-30T00:00:00Z');
        $this->signedRequest($payload)->assertStatus(503);
        config()->set('services.kmj_transactional_mail.not_before', '2026-02-29T00:00:00Z');
        $this->signedRequest($payload)->assertStatus(503);
        $this->assertDatabaseHas('outbox_messages', [
            'id' => $payload['outbox_id'], 'published_at' => null,
        ]);
        Notification::assertNothingSent();
    }

    public function test_mail_disabled_or_future_cutover_cannot_consume_outbox(): void
    {
        Notification::fake();
        $payload = $this->fixture();
        $this->enableFor($payload['product_id'], $payload['organization_id']);
        config()->set('services.kmj_transactional_mail.enabled', false);
        $this->signedRequest($payload)->assertStatus(503);
        config()->set('services.kmj_transactional_mail.enabled', true);
        config()->set('services.kmj_transactional_mail.not_before', now()->addHour()->utc()->format('Y-m-d\TH:i:s\Z'));
        $this->signedRequest($payload)->assertStatus(503);
        $this->assertDatabaseHas('outbox_messages', [
            'id' => $payload['outbox_id'], 'published_at' => null,
        ]);
        Notification::assertNothingSent();
    }

    public function test_browser_style_email_sender_or_unrequested_fields_are_never_accepted(): void
    {
        Notification::fake();
        $payload = $this->fixture();
        $this->enableFor($payload['product_id'], $payload['organization_id']);

        $this->signedRequest([...$payload, 'recipient_email' => 'attacker@example.com'])
            ->assertUnprocessable();
        $this->signedRequest([...$payload, 'smtp_password' => 'not-allowed'])
            ->assertUnprocessable();
        $this->signedRequest([...$payload, 'event_type' => 'license.issued'])
            ->assertUnprocessable();

        $this->assertDatabaseHas('outbox_messages', [
            'id' => $payload['outbox_id'], 'published_at' => null,
        ]);
        Notification::assertNothingSent();
    }
}
