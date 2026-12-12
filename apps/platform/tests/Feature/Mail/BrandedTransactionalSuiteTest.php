<?php

namespace Tests\Feature\Mail;

use App\Events\DomainOutboxPublished;
use App\Models\DomainOutboxMessage;
use App\Models\User;
use App\Notifications\BrandedCustomerNotification;
use App\Services\Events\LaravelEventOutboxPublisher;
use App\Services\Events\OutboxDispatcher;
use App\Services\Mail\BrandedCustomerMail;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;
use KMJ\MainPlatform\Catalog\Models\Product;
use KMJ\MainPlatform\Commerce\Services\CommercialOrderService;
use KMJ\MainPlatform\Organizations\Services\OrganizationCreator;
use Tests\TestCase;

final class BrandedTransactionalSuiteTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array<string, mixed>> */
    private function fixtures(): array
    {
        $order = ['order' => 'order-test-2026-11', 'product' => 'KMJ CloudOS'];

        return [
            'welcome' => [],
            'order_received' => [...$order, 'state' => 'requested'],
            'order_confirmed' => [...$order, 'state' => 'confirmed'],
            'payment_receipt' => [
                ...$order, 'state' => 'confirmed', 'amount_minor' => 129900,
                'currency' => 'INR', 'reference' => 'provider-confirmation-test',
            ],
            'payment_failed' => [...$order, 'state' => 'failed'],
            'order_cancelled' => [...$order, 'state' => 'cancelled'],
            'license_issued' => [
                'state' => 'active', 'product' => 'KMJ OmniDesk', 'license_reference' => 'example-license-ref',
            ],
            'renewal_confirmed' => [
                'state' => 'renewed', 'product' => 'KMJ CloudOS', 'renewal_date' => '2027-11-22',
            ],
            'security_alert' => [],
            'support_update' => ['case' => 'CASE-100', 'status' => 'In progress'],
        ];
    }

    public function test_all_ten_email_variants_render_branded_responsive_html_and_plain_text(): void
    {
        foreach ($this->fixtures() as $kind => $context) {
            $message = BrandedCustomerMail::compose($kind, 'Asha', $context);
            self::assertSame([
                'html' => 'emails.kmj-transactional',
                'text' => 'emails.kmj-transactional-text',
            ], $message->view, $kind);
            self::assertNotEmpty($message->subject);

            $html = view('emails.kmj-transactional', $message->viewData)->render();
            $text = view('emails.kmj-transactional-text', $message->viewData)->render();

            self::assertStringContainsString('https://kmjtechno.com/assets/brand/mail/signature-red/header.jpg', $html, $kind);
            self::assertStringContainsString('https://kmjtechno.com/assets/brand/mail/signature-red/footer.jpg', $html, $kind);
            self::assertStringContainsString('INNOVATE | BUILD | SCALE', $html, $kind);
            self::assertStringContainsString('INNOVATE | BUILD | SCALE', $text, $kind);
            self::assertStringContainsString('Asha', $html, $kind);
            self::assertStringContainsString('Asha', $text, $kind);
            self::assertStringContainsString('viewport', $html, $kind);
            self::assertStringNotContainsString('<script', $html, $kind);
            self::assertStringNotContainsString('Unsubscribe', $html, $kind);
            self::assertStringContainsString('info@kmjtechno.com', $text, $kind);
        }
    }

    public function test_untrusted_content_is_escaped_and_links_are_first_party_only(): void
    {
        $data = [
            'state' => 'requested',
            'order' => '<script>alert("order")</script>',
            'product' => '<img src=x onerror=alert(1)>',
            'actionUrl' => 'https://attacker.example/token',
        ];

        $message = BrandedCustomerMail::compose('order_received', '<b>Customer</b>', $data);
        $html = view('emails.kmj-transactional', $message->viewData)->render();

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringNotContainsString('<img src=x onerror', $html);
        self::assertStringContainsString('&lt;img src=x', $html);
        self::assertStringNotContainsString('attacker.example', $html);
        self::assertStringContainsString('/dashboard', $html);
    }

    public function test_cannot_claim_confirmed_payment_without_authoritative_state_and_amount(): void
    {
        foreach ([
            ['state' => 'requested', 'order' => 'a', 'product' => 'b', 'amount_minor' => 100, 'currency' => 'INR', 'reference' => 'c'],
            ['state' => 'confirmed', 'order' => 'a', 'product' => 'b', 'amount_minor' => 0, 'currency' => 'INR', 'reference' => 'c'],
            ['state' => 'confirmed', 'order' => 'a', 'product' => 'b', 'amount_minor' => 100, 'currency' => 'rupees', 'reference' => 'c'],
        ] as $bad) {
            try {
                BrandedCustomerMail::compose('payment_receipt', 'Asha', $bad);
                self::fail('Expected fail-closed payment receipt validation.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_disabled_delivery_never_sends_welcome_or_order_notifications(): void
    {
        Notification::fake();
        config()->set('services.kmj_transactional_mail.enabled', false);
        $user = User::factory()->create();

        Event::dispatch(new Verified($user));
        Event::dispatch(new DomainOutboxPublished(new DomainOutboxMessage([
            'event_type' => 'commerce.order.requested',
            'aggregate_type' => 'commercial_order',
            'aggregate_id' => 'absent',
        ])));

        Notification::assertNothingSent();
    }

    public function test_verified_user_receives_welcome_when_owner_flag_and_real_mailer_config_enabled(): void
    {
        $this->enableTestDelivery();
        Notification::fake();
        $user = User::factory()->create();

        Event::dispatch(new Verified($user));

        Notification::assertSentTo(
            $user,
            BrandedCustomerNotification::class,
            fn (BrandedCustomerNotification $notice): bool => $notice->kind === 'welcome',
        );
    }

    public function test_committed_order_outbox_publishes_one_status_notice_and_replay_sends_nothing(): void
    {
        $this->enableTestDelivery();
        Notification::fake();
        $user = User::factory()->create();
        $organization = app(OrganizationCreator::class)->create('Mail QA Organization', $user->id);
        $product = Product::query()->create([
            'slug' => 'mail-test-product',
            'name' => 'KMJ Mail Test Product',
            'status' => 'preview',
        ]);
        $order = app(CommercialOrderService::class)->request(
            $organization->getKey(), $product->getKey(), $user->id, 'order-mail-once-test',
        );
        $message = DomainOutboxMessage::query()
            ->where('event_type', 'commerce.order.requested')
            ->where('aggregate_id', (string) $order->getKey())
            ->firstOrFail();

        $dispatcher = app(OutboxDispatcher::class);
        $publisher = app(LaravelEventOutboxPublisher::class);

        self::assertTrue($dispatcher->publishOne((string) $message->getKey(), $publisher));
        self::assertFalse($dispatcher->publishOne((string) $message->getKey(), $publisher));

        Notification::assertSentTo(
            $user,
            BrandedCustomerNotification::class,
            fn (BrandedCustomerNotification $notice): bool => $notice->kind === 'order_received'
                && $notice->context['order'] === (string) $order->getKey()
                && $notice->context['state'] === 'requested',
        );
        self::assertSame(1, $message->fresh()->attempts);
    }

    public function test_product_mail_rejects_cross_organization_or_mismatched_commerce_events(): void
    {
        $this->enableTestDelivery();
        Notification::fake();

        $user = User::factory()->create(['email_verified_at' => now()]);
        $organization = app(OrganizationCreator::class)->create('Mail Boundary QA', $user->id);
        $product = Product::query()->create([
            'slug' => 'mail-boundary-product',
            'name' => 'KMJ Mail Boundary Product',
            'status' => 'preview',
        ]);
        $order = app(CommercialOrderService::class)->request(
            $organization->getKey(), $product->getKey(), $user->id, 'mail-product-boundary-request',
        );
        $stored = DomainOutboxMessage::query()
            ->where('event_type', 'commerce.order.requested')
            ->where('aggregate_id', (string) $order->getKey())
            ->firstOrFail();
        $base = [
            'id' => (string) $stored->getKey(),
            'event_type' => $stored->event_type,
            'aggregate_type' => $stored->aggregate_type,
            'aggregate_id' => $stored->aggregate_id,
            'organization_id' => $stored->organization_id,
            'idempotency_key' => $stored->getAttribute('idempotency_key'),
            'occurred_at' => $stored->occurred_at,
            'payload' => $stored->getAttribute('payload'),
        ];

        // Even an otherwise correct in-memory event cannot publish mail.
        Event::dispatch(new DomainOutboxPublished(new DomainOutboxMessage($base)));
        Notification::assertNothingSent();

        foreach ([
            ['organization_id' => 'a-different-organization'],
            ['organization_id' => null],
            ['payload' => ['product_id' => (string) $product->getKey(), 'status' => 'confirmed']],
            ['payload' => ['product_id' => 'other-product', 'status' => 'requested']],
            ['payload' => null],
            ['idempotency_key' => 'forged-idempotency-key'],
            ['occurred_at' => now()->addHour()],
        ] as $invalid) {
            $forged = new DomainOutboxMessage([...$base, ...$invalid]);
            $forged->exists = true; // Pretend the mutated object was saved; DB still differs.
            Event::dispatch(new DomainOutboxPublished($forged));
            Notification::assertNothingSent();
        }

        $dispatcher = app(OutboxDispatcher::class);
        self::assertTrue($dispatcher->publishOne((string) $stored->getKey(), app(LaravelEventOutboxPublisher::class)));
        Notification::assertSentTo(
            $user,
            BrandedCustomerNotification::class,
            fn (BrandedCustomerNotification $notice): bool => $notice->kind === 'order_received'
                && $notice->context['product'] === 'KMJ Mail Boundary Product',
        );
        Notification::assertCount(1);

        // A published event replay cannot queue a duplicate notice.
        Event::dispatch(new DomainOutboxPublished($stored->fresh()));
        Notification::assertCount(1);
    }

    public function test_confirmed_product_mail_rejects_mismatched_payment_event_evidence(): void
    {
        $this->enableTestDelivery();
        Notification::fake();

        $user = User::factory()->create(['email_verified_at' => now()]);
        $organization = app(OrganizationCreator::class)->create('Mail Payment QA', $user->id);
        $product = Product::query()->create([
            'slug' => 'mail-evidence-product',
            'name' => 'KMJ Mail Evidence Product',
            'status' => 'preview',
        ]);
        $service = app(CommercialOrderService::class);
        $order = $service->request(
            $organization->getKey(), $product->getKey(), $user->id, 'mail-payment-evidence-request',
        );
        $order = $service->confirm((string) $order->getKey(), $user->id, 'INR', 129900, 'mail-evidence-ref');
        $stored = DomainOutboxMessage::query()
            ->where('event_type', 'commerce.order.confirmed')
            ->where('aggregate_id', (string) $order->getKey())
            ->firstOrFail();
        $base = [
            'id' => (string) $stored->getKey(),
            'event_type' => $stored->event_type,
            'aggregate_type' => $stored->aggregate_type,
            'aggregate_id' => $stored->aggregate_id,
            'organization_id' => $stored->organization_id,
            'idempotency_key' => $stored->getAttribute('idempotency_key'),
            'occurred_at' => $stored->occurred_at,
            'payload' => $stored->getAttribute('payload'),
        ];
        self::assertIsArray($base['payload']);
        Event::dispatch(new DomainOutboxPublished(new DomainOutboxMessage($base)));
        Notification::assertNothingSent();

        foreach ([
            ['amount_minor' => 999999],
            ['currency' => 'USD'],
            ['confirmation_reference' => 'forged-reference'],
        ] as $invalid) {
            $forged = new DomainOutboxMessage([
                ...$base,
                'payload' => [...$base['payload'], ...$invalid],
            ]);
            $forged->exists = true;
            Event::dispatch(new DomainOutboxPublished($forged));
            Notification::assertNothingSent();
        }

        self::assertTrue(app(OutboxDispatcher::class)->publishOne(
            (string) $stored->getKey(), app(LaravelEventOutboxPublisher::class),
        ));
        Notification::assertSentTo(
            $user,
            BrandedCustomerNotification::class,
            fn (BrandedCustomerNotification $notice): bool => $notice->kind === 'order_confirmed'
                && $notice->context['state'] === 'confirmed',
        );
        Notification::assertCount(1);
        Event::dispatch(new DomainOutboxPublished($stored->fresh()));
        Notification::assertCount(1);
    }

    public function test_sandbox_confirmation_never_queues_customer_payment_mail(): void
    {
        $this->enableTestDelivery();
        config()->set('services.kmj_transactional_mail.send_payment_receipts', true);
        Notification::fake();

        $user = User::factory()->create(['email_verified_at' => now()]);
        $organization = app(OrganizationCreator::class)->create('Sandbox Mail QA', $user->id);
        $product = Product::query()->create([
            'slug' => 'mail-sandbox-order',
            'name' => 'Sandbox Mail Product',
            'status' => 'preview',
        ]);
        $service = app(CommercialOrderService::class);
        $order = $service->request($organization->getKey(), $product->getKey(), $user->id, 'sandbox-mail-order');
        $service->confirm((string) $order->getKey(), $user->id, 'INR', 129900, 'razorpay:pay_SANDBOXMAIL');

        $stored = DomainOutboxMessage::query()
            ->where('event_type', 'commerce.order.confirmed')
            ->where('aggregate_id', (string) $order->getKey())
            ->firstOrFail();

        self::assertTrue(app(OutboxDispatcher::class)->publishOne(
            (string) $stored->getKey(), app(LaravelEventOutboxPublisher::class),
        ));
        Notification::assertNothingSent();
    }

    private function enableTestDelivery(): void
    {
        // Notification::fake prevents a real send. Config is test-only.
        config()->set('services.kmj_transactional_mail.enabled', true);
        config()->set('services.kmj_transactional_mail.send_payment_receipts', false);
        config()->set('services.kmj_transactional_mail.not_before', now()->subDay()->utc()->format('Y-m-d\\TH:i:s\\Z'));
        config()->set('mail.default', 'sendmail');
        config()->set('mail.from.address', 'info@kmjtechno.com');
    }
}
