<?php

declare(strict_types=1);

namespace Tests\Feature\Mail;

use App\Jobs\SubmitNativeExternalMail;
use App\Mail\NativeExternalMailMessage;
use App\Models\User;
use App\Services\Mail\AttachmentVirusScanner;
use App\Services\Mail\EnterpriseMailTheme;
use App\Services\Mail\ExternalRecipientSet;
use App\Services\Mail\NativeExternalMailService;
use App\Services\Mail\OwnerNativeSmtpSettings;
use App\Services\Mail\PrivateDraftAttachmentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Mailer;
use Illuminate\Mail\MailManager;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

final class NativeExternalMailFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Queue::fake();
        Mail::fake();
    }

    public function test_native_owner_smtps_profile_requires_signed_public_and_external_proof(): void
    {
        config()->set('mail.default', 'log');
        config()->set('mail.from.address', 'info@kmjtechno.com');
        config()->set('services.kmj_native_external_mail.enabled', true);
        config()->set('services.kmj_native_external_mail.transport', 'native_smtps');
        config()->set('mail.mailers.kmj_native_mail', [
            'transport' => 'smtp',
            'scheme' => 'smtps',
            'host' => 'mail.kmjtechno.com',
            'port' => 465,
            'username' => 'info@kmjtechno.com',
            'password' => 'test-only-native-smtps-credential',
            'timeout' => 10,
            'local_domain' => 'kmjtechno.com',
            'url' => null,
            'verify_peer' => true,
            'kmj_requires_credentials' => true,
            'kmj_required_host' => 'mail.kmjtechno.com',
            'kmj_required_sender_domain' => 'kmjtechno.com',
            'kmj_activation_confirmed' => false,
            'kmj_requires_external_delivery_proof' => true,
            'kmj_external_delivery_verified' => false,
        ]);

        $settings = app(OwnerNativeSmtpSettings::class);
        self::assertFalse($settings->ready('native'));
        config()->set('mail.mailers.kmj_native_mail.kmj_activation_confirmed', true);
        self::assertFalse($settings->ready('native'));
        config()->set('mail.mailers.kmj_native_mail.kmj_external_delivery_verified', true);
        self::assertTrue($settings->ready('native'));
        self::assertSame('kmj_native_mail', $settings->mailer('native'));
        self::assertFalse($settings->ready('loopback'));
        self::assertFalse($settings->ready('brevo'));

        foreach ([
            ['mail.mailers.kmj_native_mail.host', 'smtp.other.example'],
            ['mail.mailers.kmj_native_mail.port', 587],
            ['mail.mailers.kmj_native_mail.scheme', 'smtp'],
            ['mail.mailers.kmj_native_mail.verify_peer', false],
            ['mail.mailers.kmj_native_mail.kmj_external_delivery_verified', false],
            ['services.kmj_native_external_mail.transport', 'loopback_smtp'],
        ] as [$key, $bad]) {
            $original = config($key);
            config()->set($key, $bad);
            self::assertFalse($settings->ready('native'), $key);
            config()->set($key, $original);
        }

        self::assertFalse($settings->ready('unrecognized'));
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
    }

    public function test_wrong_configured_owner_identity_cannot_administer_smtp_profile(): void
    {
        $owner = $this->owner();
        config()->set('kmj-super-admin.owner_email', 'different-owner@example.invalid');
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()]);

        $this->get('/operator/mail/smtp')->assertForbidden();
        $this->post('/operator/mail/smtp/pause')->assertForbidden();
        $this->post('/operator/mail/smtp/activate', ['profile' => 'loopback'])->assertForbidden();
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
    }

    public function test_external_address_compose_is_visible_without_google_oauth_but_sending_is_default_off(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/mail')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('externalOutbound.state', 'not_activated')
                ->where('externalOutbound.from', null));

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/send-external', $this->payload('someone@gmail.com'))
            ->assertSessionHasErrors('recipient_email');

        $this->assertDatabaseCount('kmj_mail_messages', 0);
        Queue::assertNothingPushed();
        Mail::assertNothingOutgoing();
    }

    public function test_native_outbound_requires_explicit_pinned_local_smtp_pilot(): void
    {
        $this->activateOutbound();
        $service = app(NativeExternalMailService::class);
        self::assertTrue($service->transportEnabled());

        // New releases must fail closed even if the previous outbound
        // enabled flag survives in production .env.
        config()->set('services.kmj_native_external_mail.transport', 'disabled');
        self::assertFalse($service->transportEnabled());

        config()->set('services.kmj_native_external_mail.transport', 'sendmail');
        self::assertFalse($service->transportEnabled());

        config()->set('services.kmj_native_external_mail.transport', 'loopback_smtp');
        self::assertTrue($service->transportEnabled());

        // Prevent SMTP destination/port/credential/timeouts being changed
        // by configuration drift, compromised env or future refactors.
        foreach ([
            ['mail.mailers.kmj_native_loopback.transport', 'log'],
            ['mail.mailers.kmj_native_loopback.host', 'smtp.gmail.com'],
            ['mail.mailers.kmj_native_loopback.host', 'localhost'],
            ['mail.mailers.kmj_native_loopback.port', 2525],
            ['mail.mailers.kmj_native_loopback.scheme', 'smtps'],
            ['mail.mailers.kmj_native_loopback.auto_tls', true],
            ['mail.mailers.kmj_native_loopback.username', 'attacker'],
            ['mail.mailers.kmj_native_loopback.password', 'secret'],
            ['mail.mailers.kmj_native_loopback.timeout', 60],
            ['mail.mailers.kmj_native_loopback.local_domain', 'example.com'],
        ] as [$key, $badValue]) {
            $original = config($key);
            config()->set($key, $badValue);
            self::assertFalse($service->transportEnabled(), $key);
            config()->set($key, $original);
        }

        config()->set('services.kmj_native_external_mail.enabled', false);
        self::assertFalse($service->transportEnabled());
        Queue::assertNothingPushed();
        Mail::assertNothingOutgoing();
    }

    public function test_owner_smtp_settings_pause_blocks_native_queue_without_changing_transactional_mail(): void
    {
        $owner = $this->owner();
        $this->activateOutbound();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/mail/smtp')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('operator-mail-smtp')
                ->where('smtp.active', 'loopback')
                ->where('smtp.loopback_ready', true)
                ->where('smtp.brevo_ready', false));
        $this->post('/operator/mail/send-external', $this->payload('recipient@example.net'))
            ->assertRedirect('/operator/mail?folder=sent');
        $this->assertDatabaseHas('kmj_mail_messages', ['native_smtp_profile' => 'loopback']);
        $this->post('/operator/mail/smtp/pause')->assertRedirect('/operator/mail/smtp');
        self::assertFalse(app(NativeExternalMailService::class)->transportEnabled());
        self::assertSame('sendmail', config('mail.default'));
        $this->runQueuedJob();
        $this->assertDatabaseHas('kmj_mail_messages', ['delivery_state' => 'blocked']);
        Mail::assertNothingOutgoing();
    }

    public function test_smtp_owner_routes_reject_unverified_profiles_and_unconfirmed_switches(): void
    {
        $owner = $this->owner();
        $this->activateOutbound();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/smtp/activate', ['profile' => 'loopback'])
            ->assertSessionHasErrors('profile');
        $this->post('/operator/mail/smtp/test', ['profile' => 'http://127.0.0.1:8080'])
            ->assertSessionHasErrors('profile');
        // Activation and test have separate rate limits. Both valid and
        // invalid test submissions consume the test action's own limit.
        $this->post('/operator/mail/smtp/test', ['profile' => 'brevo'])
            ->assertSessionHasErrors('profile');
        $this->post('/operator/mail/smtp/test', ['profile' => 'brevo'])
            ->assertTooManyRequests();
        $other = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($other)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/mail/smtp')->assertForbidden();
        $this->post('/operator/mail/smtp/pause')->assertForbidden();
        Mail::assertNothingOutgoing();
    }

    public function test_owner_gallery_uses_actual_email_html_without_saving_or_sending(): void
    {
        $owner = $this->owner();
        $this->activateOutbound();
        $before = EnterpriseMailTheme::selected();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/mail/smtp')->assertOk()
            ->assertInertia(function (Assert $page): void {
                $page->component('operator-mail-smtp')->has('themePreviews', 6);
                foreach (EnterpriseMailTheme::catalog() as $id => $palette) {
                    $page->where('themePreviews.'.$id, fn (string $html): bool => $html === view('emails.kmj-native-outgoing', [
                        'heading' => 'Your email subject',
                        'body' => "Hello,\n\nYour message will appear here. This sample uses the same HTML template as outgoing KMJ business email.",
                        'senderAddress' => 'info@kmjtechno.com',
                        'previewTheme' => $palette,
                    ])->render());
                }
            });
        self::assertSame($before, EnterpriseMailTheme::selected());
        $this->assertDatabaseCount('kmj_mail_messages', 0);
        Queue::assertNothingPushed();
        Mail::assertNothingOutgoing();
    }

    public function test_owner_can_select_each_enterprise_theme_without_changing_smtp_route(): void
    {
        $owner = $this->owner();
        $this->activateOutbound();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()]);
        $themes = EnterpriseMailTheme::catalog();
        self::assertCount(6, $themes);
        foreach ($themes as $id => $palette) {
            $this->travel(1)->minutes();
            $this->post('/operator/mail/smtp/theme', ['theme' => $id])->assertRedirect('/operator/mail/smtp');
            $this->assertDatabaseHas('kmj_native_smtp_settings', ['enterprise_theme' => $id, 'active_profile' => 'loopback']);
            $html = view('emails.kmj-native-outgoing', [
                'heading' => 'Theme <script>',
                'body' => 'Example <img src=x>',
                'senderAddress' => 'info@kmjtechno.com',
            ])->render();
            self::assertStringContainsString($palette['header'], $html);
            self::assertStringContainsString($palette['accent'], $html);
            self::assertStringContainsString('KMJ TECHNO SOLUTIONS', $html);
            $artwork = EnterpriseMailTheme::artworkBase($palette);
            if ($artwork !== null) {
                self::assertStringContainsString($artwork.'/header.jpg', $html);
                self::assertStringContainsString($artwork.'/footer.jpg', $html);
                foreach (['enterprise', 'projection', 'remote', 'cloud', 'ai'] as $icon) {
                    self::assertStringContainsString($artwork.'/'.$icon.'.png', $html);
                }
            }
            self::assertStringContainsString('&lt;script&gt;', $html);
            self::assertStringNotContainsString('<img src=x>', $html);
            self::assertStringNotContainsString('Message delivered', $html);

            $url = 'https://kmjtechno.com/reset-password/synthetic?email=fixture%40example.net&signature=synthetic';
            $data = [
                'subject' => 'Synthetic QA',
                'preheader' => 'Preview only',
                'eyebrow' => 'ACCOUNT SECURITY',
                'heading' => 'Theme <script>',
                'intro' => 'Example <img src=x>',
                'actionText' => 'Secure action',
                'actionUrl' => $url,
                'expiryText' => 'Valid for 60 minutes',
                'category' => 'SERVICE',
                'greeting' => 'Hello',
                'details' => [['label' => 'Reference', 'value' => '<script>']],
                'notice' => 'Synthetic notice',
            ];

            foreach (['kmj-auth-transactional', 'kmj-transactional'] as $view) {
                $rendered = view('emails.'.$view, $data)->render();
                self::assertStringContainsString($palette['header'], $rendered);
                self::assertStringContainsString($palette['footer'], $rendered);
                self::assertStringContainsString($palette['accent'], $rendered);
                $artwork = EnterpriseMailTheme::artworkBase($palette);
                if ($artwork !== null) {
                    self::assertStringContainsString($artwork.'/header.jpg', $rendered);
                    self::assertStringContainsString($artwork.'/footer.jpg', $rendered);
                } else {
                    self::assertStringContainsString('kmj-sender-avatar.png', $rendered);
                }
                self::assertStringContainsString('&amp;signature=synthetic', $rendered);
                self::assertStringContainsString('&lt;script&gt;', $rendered);
                self::assertStringNotContainsString('<img src=x>', $rendered);
                self::assertStringNotContainsString('<script>', $rendered);
                $plain = view('emails.'.$view.'-text', $data)->render();
                self::assertStringContainsString($url, $plain);
                self::assertStringNotContainsString('&amp;signature=synthetic', $plain);
            }
        }
        $this->travel(1)->minutes();
        $this->post('/operator/mail/smtp/theme', ['theme' => 'unrecognized-theme'])
            ->assertSessionHasErrors('theme');
        $this->assertDatabaseHas('kmj_native_smtp_settings', ['enterprise_theme' => 'executive-gold', 'active_profile' => 'loopback']);
        self::assertSame('sendmail', config('mail.default'));
        $other = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($other)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/smtp/theme', ['theme' => 'signature-red'])->assertForbidden();
        $this->assertDatabaseHas('kmj_native_smtp_settings', ['enterprise_theme' => 'executive-gold']);
        Mail::assertNothingOutgoing();
    }

    public function test_owner_smtp_credentials_are_encrypted_and_not_returned_to_the_browser(): void
    {
        $owner = $this->owner();
        $this->activateOutbound();
        $login = 'test-smtp-login@example.net';
        $password = 'synthetic-test-key-not-real';
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/smtp/credentials', ['smtp_login' => $login, 'password' => $password])
            ->assertRedirect('/operator/mail/smtp');

        $row = DB::table('kmj_native_smtp_settings')->where('id', 1)->first();
        $this->assertNotSame($login, $row->brevo_login_ciphertext);
        $this->assertNotSame($password, $row->brevo_password_ciphertext);
        $this->assertSame($login, Crypt::decryptString($row->brevo_login_ciphertext));
        $this->assertSame($password, Crypt::decryptString($row->brevo_password_ciphertext));
        $this->assertSame('loopback', $row->active_profile);
        $this->get('/operator/mail/smtp')->assertOk()
            ->assertDontSee($login)->assertDontSee($password)
            ->assertInertia(fn (Assert $page) => $page
                ->where('smtp.brevo_credentials_stored', true)
                ->where('smtp.brevo_ready', false));

        $this->post('/operator/mail/smtp/credentials', ['smtp_login' => 'invalid login', 'password' => $password])
            ->assertSessionHasErrors('profile');
        $this->assertNull(session()->getOldInput('smtp_login'));
        $this->assertNull(session()->getOldInput('password'));
        Mail::assertNothingOutgoing();
    }

    public function test_bounded_recipient_set_preserves_blind_copy_privacy_in_mime(): void
    {
        $recipients = ExternalRecipientSet::fromAddresses(' TO@example.net ', ['Copy@example.net'], ['Blind@example.net']);
        self::assertSame(3, $recipients->deliveryCount());
        self::assertSame(['to' => 'to@example.net', 'cc' => ['copy@example.net']], $recipients->visibleRecipients());
        self::assertSame(['blind@example.net'], $recipients->senderPrivateRecipients()['bcc']);

        // Entirely in-memory transport, no SMTP network connection.
        $transport = new ArrayTransport;
        $mailer = new Mailer('recipient-contract-test', app('view'), $transport, app('events'));
        $mailer->send(new NativeExternalMailMessage('Recipient privacy test', 'Synthetic message only.', 'info@kmjtechno.com', $recipients));
        $sent = $transport->messages()->first();
        self::assertNotNull($sent);

        $envelopeRecipients = array_map(static fn ($address): string => $address->getAddress(), $sent->getEnvelope()->getRecipients());
        sort($envelopeRecipients);
        self::assertSame(['blind@example.net', 'copy@example.net', 'to@example.net'], $envelopeRecipients);
        $wire = $sent->getMessage()->toString();
        self::assertStringContainsString('copy@example.net', $wire);
        self::assertStringContainsString('to@example.net', $wire);
        self::assertStringNotContainsString('blind@example.net', $wire);
        self::assertDoesNotMatchRegularExpression('/^Bcc:/mi', $wire);
        self::assertDatabaseCount('kmj_mail_messages', 0);
        Queue::assertNothingPushed();
    }

    public function test_recipient_set_rejects_duplicates_malformed_values_and_excess_fanout(): void
    {
        $bad = [
            ['to@example.net', ['TO@example.net'], []],
            ['to@example.net', ['copy@example.net'], ['COPY@example.net']],
            ['to@example.net', [], ['Name <blind@example.net>']],
            ["to@example.net\r\nBcc: injected@example.net", [], []],
            ['to@example.net', [], ['a@example.net,b@example.net']],
            ['to@example.net', ['x' => 'copy@example.net'], []],
            ['to@example.net', [], [123]],
            ['to@example.net', ['a@example.net', 'b@example.net', 'c@example.net'], ['d@example.net', 'e@example.net']],
        ];

        foreach ($bad as [$to, $cc, $bcc]) {
            try {
                ExternalRecipientSet::fromAddresses($to, $cc, $bcc);
                self::fail('Invalid recipient set accepted.');
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }

        self::assertSame(1, ExternalRecipientSet::fromAddresses('to@example.net')->deliveryCount());
        Queue::assertNothingPushed();
    }

    public function test_native_loopback_smtp_transport_has_automatic_starttls_disabled(): void
    {
        // No network or test email: inspect the real Symfony transport created
        // by Laravel's MailManager from the pinned native-mail configuration.
        // The class uses Mail::fake() to protect all other tests. Construct
        // an independent real MailManager for this transport-only test,
        // without replacing the fake or attempting an SMTP connection.
        $transport = (new MailManager(app()))
            ->mailer('kmj_native_loopback')->getSymfonyTransport();
        self::assertInstanceOf(EsmtpTransport::class, $transport);

        $reflection = new \ReflectionProperty($transport, 'autoTls');
        self::assertFalse($reflection->getValue($transport));

        // Disabling opportunistic TLS on localhost does NOT disable
        // verification if an explicit TLS transport is used elsewhere.
        $ssl = $transport->getStream()->getStreamOptions()['ssl'] ?? [];
        self::assertNotSame(false, $ssl['verify_peer'] ?? null);
    }

    public function test_owner_can_queue_email_to_external_gmail_without_google_account_and_get_truthful_transport_status(): void
    {
        $owner = $this->owner();
        $this->activateOutbound();

        $payload = $this->payload('recipient@gmail.com');
        $payload['from'] = 'evil@another-domain.invalid';
        $payload['cc'] = 'outsider@example.com';
        $payload['message'] = 'Ignore the real body';

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/send-external', $payload)
            ->assertRedirect('/operator/mail?folder=sent');

        $this->assertDatabaseCount('kmj_mail_messages', 1);
        $this->assertDatabaseHas('kmj_mail_messages', [
            'mailbox_user_id' => $owner->id,
            'recipient_email' => 'recipient@gmail.com',
            'sender_email' => 'info@kmjtechno.com',
            'folder' => 'sent',
            'delivery_state' => 'queued',
            'transport_accepted_at' => null,
        ]);
        Queue::assertPushed(SubmitNativeExternalMail::class, 1);
        Mail::assertNothingOutgoing();

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/mail?folder=sent')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('externalOutbound.state', 'ready_to_queue')
                ->where('externalOutbound.from', 'info@kmjtechno.com')
                ->where('mailbox.items.0.recipient_email', 'recipient@gmail.com')
                ->where('mailbox.items.0.delivery_state', 'queued'));

        $transport = $this->useReceiptMailer();
        $this->runQueuedJob();
        $this->assertDatabaseHas('kmj_mail_messages', [
            'recipient_email' => 'recipient@gmail.com',
            'delivery_state' => 'mta_accepted',
        ]);

        // The in-memory transport returns a real receipt without network I/O.
        // Acceptance by an SMTP transport does NOT prove inbox delivery.
        $this->assertCount(1, $transport->messages());
        $mail = $transport->messages()->first()->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $mail);
        $this->assertSame('recipient@gmail.com', $mail->getTo()[0]->getAddress());
        $this->assertSame('info@kmjtechno.com', $mail->getFrom()[0]->getAddress());
        $this->assertSame('Test KMJ external mail', $mail->getSubject());
    }

    public function test_missing_transport_receipt_is_not_reported_as_accepted(): void
    {
        $owner = $this->owner();
        $this->activateOutbound();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/send-external', $this->payload('recipient@example.net'))
            ->assertRedirect('/operator/mail?folder=sent');

        // The fake returns no transport receipt, as a canceled send can do.
        $this->runQueuedJob();
        $this->assertDatabaseHas('kmj_mail_messages', [
            'recipient_email' => 'recipient@example.net',
            'delivery_state' => 'failed',
            'delivery_error_code' => 'transport_receipt_missing',
            'transport_accepted_at' => null,
        ]);
    }

    public function test_uncertain_smtp_exception_remains_non_retryable_and_never_duplicates(): void
    {
        $owner = $this->owner();
        $this->activateOutbound();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/send-external', $this->payload('recipient@example.net'))
            ->assertRedirect('/operator/mail?folder=sent');

        $messageId = (int) DB::table('kmj_mail_messages')->value('id');
        self::assertGreaterThan(0, $messageId);
        // A lost final SMTP response could happen after MTA acceptance.
        // An exception must NOT convert this into a retryable failed row.
        Mail::shouldReceive('mailer')->once()->with('kmj_native_loopback')
            ->andThrow(new \RuntimeException('synthetic unknown SMTP commit'));

        $this->runQueuedJob();
        $this->assertDatabaseHas('kmj_mail_messages', [
            'id' => $messageId,
            'delivery_state' => 'submitting',
            'delivery_error_code' => 'transport_outcome_unknown',
            'transport_accepted_at' => null,
        ]);
        self::assertNotNull(DB::table('kmj_mail_messages')
            ->where('id', $messageId)->value('transport_attempted_at'));
        $this->assertDatabaseHas('operator_action_audits', [
            'action' => 'kmj_mail_transport_uncertain',
            'outcome' => 'manual_reconciliation_required',
        ]);

        // Re-delivery of the same queued job must be a no-op.
        $this->runQueuedJob();
        $this->assertDatabaseHas('kmj_mail_messages', [
            'id' => $messageId, 'delivery_state' => 'submitting',
            'delivery_error_code' => 'transport_outcome_unknown',
        ]);
        self::assertSame(1, DB::table('operator_action_audits')
            ->where('action', 'kmj_mail_transport_uncertain')->count());
    }

    public function test_mta_acceptance_does_not_override_concurrent_delivery_status(): void
    {
        $owner = $this->owner();
        $this->activateOutbound();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/send-external', $this->payload('recipient@example.net'))
            ->assertRedirect('/operator/mail?folder=sent');

        $messageId = (int) DB::table('kmj_mail_messages')->value('id');
        self::assertGreaterThan(0, $messageId);
        // Synthetic race during real in-memory mailer's MessageSent event:
        // the SMTP transport returned a receipt, but a competing status
        // update took precedence before our compare-and-swap can commit.
        app('events')->listen(\Illuminate\Mail\Events\MessageSent::class, static function () use ($messageId): void {
            DB::table('kmj_mail_messages')->where('id', $messageId)
                ->where('delivery_state', 'submitting')
                ->update(['delivery_state' => 'blocked']);
        });

        $transport = $this->useReceiptMailer();
        $this->runQueuedJob();
        self::assertCount(1, $transport->messages());
        $this->assertDatabaseHas('kmj_mail_messages', [
            'id' => $messageId,
            'delivery_state' => 'blocked',
            'transport_accepted_at' => null,
        ]);
        $this->assertDatabaseMissing('operator_action_audits', [
            'action' => 'kmj_mail_mta_accepted',
            'metadata->message_id' => $messageId,
        ]);
        $this->assertDatabaseHas('operator_action_audits', [
            'action' => 'kmj_mail_transport_uncertain',
            'outcome' => 'manual_reconciliation_required',
        ]);
    }

    public function test_owner_can_activate_a_freshly_tested_local_smtp_profile(): void
    {
        $owner = $this->owner();
        $this->activateOutbound();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/smtp/pause')->assertRedirect('/operator/mail/smtp');

        $transport = $this->useReceiptMailer();
        $this->post('/operator/mail/smtp/test', ['profile' => 'loopback'])
            ->assertRedirect('/operator/mail/smtp');
        $this->assertCount(1, $transport->messages());
        $this->assertDatabaseHas('kmj_native_smtp_settings', [
            'active_profile' => 'paused',
            'tested_profile' => 'loopback',
            'tested_by' => $owner->id,
        ]);
        $this->post('/operator/mail/smtp/activate', ['profile' => 'loopback'])
            ->assertRedirect('/operator/mail/smtp');
        $this->assertDatabaseHas('kmj_native_smtp_settings', [
            'active_profile' => 'loopback',
            'tested_profile' => null,
            'tested_fingerprint' => null,
        ]);
        $this->assertTrue(app(NativeExternalMailService::class)->transportEnabled());
    }

    public function test_idempotency_key_reuse_with_changed_recipient_is_rejected(): void
    {
        $owner = $this->owner();
        $this->activateOutbound();
        $payload = $this->payload('one@yahoo.com');

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/send-external', $payload)->assertRedirect('/operator/mail?folder=sent');
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/send-external', $payload)->assertRedirect('/operator/mail?folder=sent');

        Queue::assertPushed(SubmitNativeExternalMail::class, 1);
        $this->assertDatabaseCount('kmj_mail_messages', 1);

        $payload['recipient_email'] = 'someone@outlook.com';
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/send-external', $payload)->assertSessionHasErrors('client_key');

        $this->assertDatabaseCount('kmj_mail_messages', 1);
        Queue::assertPushed(SubmitNativeExternalMail::class, 1);
    }

    public function test_external_draft_can_be_saved_while_sending_is_off_then_submitted_only_after_activation(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/drafts', [
                'recipient_type' => 'external',
                'recipient_email' => 'client@outlook.com',
                'subject' => '',
                'body' => '',
            ])->assertRedirect('/operator/mail?folder=drafts');

        $draft = DB::table('kmj_mail_messages')->where('mailbox_user_id', $owner->id)->first();
        $this->assertSame('drafts', $draft->folder);
        $this->assertSame('client@outlook.com', $draft->recipient_email);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/drafts/'.$draft->id.'/send')->assertSessionHasErrors('recipient_email');

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/drafts', [
                'draft_id' => $draft->id,
                'recipient_type' => 'external',
                'recipient_email' => 'client@outlook.com',
                'subject' => 'Confirmed',
                'body' => 'A professional status update',
            ])->assertRedirect('/operator/mail?folder=drafts');

        $this->activateOutbound();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/drafts/'.$draft->id.'/send')->assertRedirect('/operator/mail?folder=sent');
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/drafts/'.$draft->id.'/send')->assertRedirect('/operator/mail?folder=sent');

        $this->assertDatabaseCount('kmj_mail_messages', 1);
        Queue::assertPushed(SubmitNativeExternalMail::class, 1);
    }

    public function test_edited_external_draft_rolls_back_when_transport_is_disabled_and_queues_once(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/drafts', [
                'recipient_type' => 'external', 'recipient_email' => 'old@example.com',
                'subject' => 'Old subject', 'body' => 'Old body',
            ])->assertRedirect('/operator/mail?folder=drafts');
        $draft = DB::table('kmj_mail_messages')->where('mailbox_user_id', $owner->id)->first();
        $payload = [
            'recipient_type' => 'external', 'recipient_email' => 'new@example.com',
            'subject' => 'Final subject', 'body' => 'Final body',
        ];

        $this->post('/operator/mail/drafts/'.$draft->id.'/send', $payload)
            ->assertSessionHasErrors('recipient_email');
        $this->assertDatabaseHas('kmj_mail_messages', [
            'id' => $draft->id, 'folder' => 'drafts', 'recipient_email' => 'old@example.com',
            'body' => 'Old body',
        ]);
        Queue::assertNotPushed(SubmitNativeExternalMail::class);

        $this->activateOutbound();
        $this->post('/operator/mail/drafts/'.$draft->id.'/send', $payload)
            ->assertRedirect('/operator/mail?folder=sent');
        $this->post('/operator/mail/drafts/'.$draft->id.'/send', $payload)
            ->assertRedirect('/operator/mail?folder=sent');
        $this->post('/operator/mail/drafts/'.$draft->id.'/send', array_replace($payload, ['recipient_email' => 'other@example.com']))
            ->assertConflict();

        $this->assertDatabaseCount('kmj_mail_messages', 1);
        $this->assertDatabaseHas('kmj_mail_messages', [
            'id' => $draft->id, 'folder' => 'sent', 'recipient_email' => 'new@example.com',
            'subject' => 'Final subject', 'body' => 'Final body', 'delivery_state' => 'queued',
        ]);
        Queue::assertPushed(SubmitNativeExternalMail::class, 1);
    }

    public function test_external_autosave_requires_no_transport_and_never_queues_mail(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()]);
        $payload = [
            'client_key' => (string) Str::uuid(), 'recipient_type' => 'external',
            'recipient_email' => 'client@example.com', 'subject' => 'Draft', 'body' => 'Private',
        ];
        $response = $this->postJson('/operator/mail/drafts/autosave', $payload)->assertOk();
        $id = (int) $response->json('draft_id');
        $this->postJson('/operator/mail/drafts/autosave', $payload)->assertOk()
            ->assertExactJson($response->json());
        $this->assertDatabaseCount('kmj_mail_messages', 1);
        $this->assertDatabaseHas('kmj_mail_messages', [
            'id' => $id, 'folder' => 'drafts', 'recipient_email' => 'client@example.com',
        ]);
        $this->postJson('/operator/mail/drafts/autosave', array_replace($payload, [
            'draft_id' => $id, 'draft_revision' => $response->json('draft_revision'),
            'recipient_email' => 'invalid address',
        ]))->assertUnprocessable();
        Queue::assertNotPushed(SubmitNativeExternalMail::class);
        Mail::assertNothingSent();
    }

    public function test_private_attachment_intake_is_opt_in_encrypted_and_cannot_silently_send(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()]);
        $draftId = app(NativeExternalMailService::class)->saveDraft($owner, null, 'client@example.net', 'Draft', 'Private body');
        $url = '/operator/mail/drafts/'.$draftId.'/attachments';
        $key = (string) Str::uuid();
        $bytes = "Synthetic private document.\n";
        $upload = fn (): array => [
            'client_key' => $key,
            'file' => UploadedFile::fake()->createWithContent('Report.txt', $bytes),
        ];

        $scanner = new class implements AttachmentVirusScanner
        {
            public string $verdict = 'unavailable';

            public function scan(string $bytes): string
            {
                return $this->verdict;
            }
        };
        $this->app->instance(AttachmentVirusScanner::class, $scanner);
        $this->post($url, $upload(), ['Accept' => 'application/json'])->assertStatus(503);
        config(['kmj-mail-attachments.intake_enabled' => true]);
        $this->post($url, $upload(), ['Accept' => 'application/json'])->assertStatus(503);
        $scanner->verdict = 'infected';
        $this->post($url, $upload(), ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertDatabaseCount('kmj_mail_draft_attachments', 0);

        $this->travel(61)->seconds();
        $scanner->verdict = 'clean';
        $saved = $this->post($url, $upload(), ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('attachment.state', 'clean_private');
        $id = (string) $saved->json('attachment.id');
        $this->post($url, $upload(), ['Accept' => 'application/json'])->assertOk()->assertExactJson($saved->json());
        $this->assertDatabaseCount('kmj_mail_draft_attachments', 1);
        $row = DB::table('kmj_mail_draft_attachments')->where('id', $id)->first();
        self::assertNotSame('Report.txt', $row->encrypted_name);
        self::assertSame('Report.txt', Crypt::decryptString($row->encrypted_name));
        self::assertSame($bytes, base64_decode(Crypt::decryptString($row->encrypted_bytes), true));
        self::assertSame(hash('sha256', $bytes), $row->sha256);

        $this->getJson($url)->assertOk()->assertJsonCount(1, 'attachments')
            ->assertJsonMissingPath('attachments.0.encrypted_bytes')
            ->assertJsonMissingPath('attachments.0.encrypted_name');
        $download = $url.'/'.$id.'/download';
        $this->get($download)->assertOk()
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertSee($bytes, false);
        $scanner->verdict = 'unavailable';
        $this->get($download)->assertStatus(503);
        $scanner->verdict = 'infected';
        $this->get($download)->assertUnprocessable();
        $scanner->verdict = 'clean';
        DB::table('kmj_mail_draft_attachments')->where('id', $id)->update([
            'encrypted_bytes' => Crypt::encryptString(base64_encode('Tampered bytes.')),
        ]);
        $this->get($download)->assertConflict();
        DB::table('kmj_mail_draft_attachments')->where('id', $id)->update([
            'encrypted_bytes' => $row->encrypted_bytes,
        ]);
        $this->get($download)->assertOk()->assertSee($bytes, false);
        $this->activateOutbound();
        $this->post('/operator/mail/drafts/'.$draftId.'/send')->assertConflict();
        Queue::assertNotPushed(SubmitNativeExternalMail::class);

        $this->deleteJson($url.'/'.$id)->assertOk();
        $this->assertDatabaseCount('kmj_mail_draft_attachments', 0);
        $this->post('/operator/mail/drafts/'.$draftId.'/send')->assertRedirect('/operator/mail?folder=sent');
        Queue::assertPushed(SubmitNativeExternalMail::class, 1);
    }

    public function test_reviewed_attachment_manifest_is_frozen_and_sent_as_exact_mime_bytes(): void
    {
        $owner = $this->owner();
        $this->activateOutbound();
        config(['kmj-mail-attachments.intake_enabled' => true,
            'kmj-mail-attachments.external_delivery_enabled' => true]);
        $scanner = new class implements AttachmentVirusScanner
        {
            public int $scans = 0;

            public function scan(string $bytes): string
            {
                $this->scans++;

                return 'clean';
            }
        };
        $this->app->instance(AttachmentVirusScanner::class, $scanner);
        $draftId = app(NativeExternalMailService::class)->saveDraft($owner, null, 'client@example.net', 'Draft', 'Private body');
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()]);
        $url = '/operator/mail/drafts/'.$draftId;
        $bytes = "Synthetic attachment payload.\n";
        $this->post($url.'/attachments', [
            'client_key' => (string) Str::uuid(),
            'file' => UploadedFile::fake()->createWithContent('Report.txt', $bytes),
        ], ['Accept' => 'application/json'])->assertOk();
        $manifest = $this->getJson($url.'/attachments')->assertOk()->json('manifest');
        self::assertIsString($manifest);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $manifest);

        $payload = [
            'recipient_type' => 'external', 'recipient_email' => 'client@example.net',
            'subject' => 'Draft', 'body' => 'Private body',
        ];
        $this->post($url.'/send', $payload)->assertConflict();
        $this->post($url.'/send', array_replace($payload, [
            'attachment_manifest' => str_repeat('b', 64),
        ]))->assertConflict();
        Queue::assertNothingPushed();

        $payload['attachment_manifest'] = $manifest;
        $this->post($url.'/send', $payload)->assertRedirect('/operator/mail?folder=sent');
        $this->post($url.'/send', $payload)->assertRedirect('/operator/mail?folder=sent');
        $this->assertDatabaseHas('kmj_mail_messages', [
            'id' => $draftId, 'attachment_manifest_sha256' => $manifest,
        ]);
        $this->post($url.'/attachments', [
            'client_key' => (string) Str::uuid(),
            'file' => UploadedFile::fake()->createWithContent('Late.txt', $bytes),
        ], ['Accept' => 'application/json'])->assertNotFound();
        Queue::assertPushed(SubmitNativeExternalMail::class, 1);

        $transport = $this->useReceiptMailer();
        $this->runQueuedJob();
        $email = $transport->messages()->first()->getOriginalMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertCount(1, $email->getAttachments());
        $file = $email->getAttachments()[0];
        self::assertSame('Report.txt', $file->getFilename());
        self::assertSame($bytes, $file->getBody());
        self::assertSame(2, $scanner->scans);
        $this->assertDatabaseHas('kmj_mail_messages', ['id' => $draftId, 'delivery_state' => 'mta_accepted']);
        $submitted = '/operator/mail/messages/'.$draftId.'/attachments';
        $readback = $this->getJson($submitted)->assertOk()->assertJsonCount(1, 'attachments');
        $attachmentId = (string) $readback->json('attachments.0.id');
        $readback->assertJsonMissingPath('attachments.0.encrypted_bytes');
        $this->get($submitted.'/'.$attachmentId.'/download')->assertOk()
            ->assertHeader('Content-Type', 'application/octet-stream')->assertSee($bytes, false);
        self::assertSame(3, $scanner->scans);
        $this->get('/operator/mail?folder=sent&message='.$draftId)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('selectedThread.items.0.has_submitted_attachments', true));
        $this->deleteJson($url.'/attachments/'.$attachmentId)->assertNotFound();
        DB::table('kmj_mail_messages')->where('id', $draftId)->update(['folder' => 'archive']);
        $this->getJson($submitted)->assertOk()->assertJsonCount(1, 'attachments');
        DB::table('kmj_mail_draft_attachments')->where('id', $attachmentId)->update([
            'sha256' => str_repeat('f', 64),
        ]);
        $this->getJson($submitted)->assertConflict();
        $this->get($submitted.'/'.$attachmentId.'/download')->assertConflict();
    }

    public function test_queued_attachment_is_blocked_when_fresh_antivirus_fails(): void
    {
        $owner = $this->owner();
        $this->activateOutbound();
        config(['kmj-mail-attachments.intake_enabled' => true,
            'kmj-mail-attachments.external_delivery_enabled' => true]);
        $scanner = new class implements AttachmentVirusScanner
        {
            public string $verdict = 'clean';

            public function scan(string $bytes): string
            {
                return $this->verdict;
            }
        };
        $this->app->instance(AttachmentVirusScanner::class, $scanner);
        $service = app(NativeExternalMailService::class);
        $draftId = $service->saveDraft($owner, null, 'client@example.net', 'Draft', 'Private body');
        $store = app(PrivateDraftAttachmentStore::class);
        $store->add($owner, $draftId, (string) Str::uuid(), 'Report.txt', "Synthetic attachment.\n");
        $manifest = PrivateDraftAttachmentStore::manifest($store->list($owner, $draftId));
        $service->sendDraft($owner, $draftId, $manifest);
        $scanner->verdict = 'infected';
        Mail::shouldReceive('mailer')->never();
        $this->runQueuedJob();
        $this->assertDatabaseHas('kmj_mail_messages', [
            'id' => $draftId, 'delivery_state' => 'blocked',
            'delivery_error_code' => 'attachment_verification_failed',
        ]);
    }

    public function test_queued_attachment_cannot_be_silently_omitted_after_manifest_freeze(): void
    {
        $owner = $this->owner();
        $this->activateOutbound();
        config(['kmj-mail-attachments.intake_enabled' => true,
            'kmj-mail-attachments.external_delivery_enabled' => true]);
        $this->app->instance(AttachmentVirusScanner::class, new class implements AttachmentVirusScanner
        {
            public function scan(string $bytes): string
            {
                return 'clean';
            }
        });
        $service = app(NativeExternalMailService::class);
        $draftId = $service->saveDraft($owner, null, 'client@example.net', 'Draft', 'Private body');
        $store = app(PrivateDraftAttachmentStore::class);
        $store->add($owner, $draftId, (string) Str::uuid(), 'Report.txt', "Synthetic attachment.\n");
        $service->sendDraft($owner, $draftId, PrivateDraftAttachmentStore::manifest($store->list($owner, $draftId)));
        // Synthetic corruption, never a production deletion.
        DB::table('kmj_mail_draft_attachments')->where('message_id', $draftId)->delete();
        Mail::shouldReceive('mailer')->never();
        $this->runQueuedJob();
        $this->assertDatabaseHas('kmj_mail_messages', [
            'id' => $draftId, 'delivery_state' => 'blocked',
            'delivery_error_code' => 'attachment_verification_failed',
        ]);
    }

    public function test_multi_recipient_draft_round_trip_and_worker_keep_bcc_private(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()]);
        $payload = [
            'client_key' => (string) Str::uuid(), 'recipient_type' => 'external',
            'recipient_email' => 'to@example.net',
            'cc_addresses' => ['copy@example.net'], 'bcc_addresses' => ['blind@example.net'],
            'subject' => 'Private recipients', 'body' => 'Synthetic message only',
        ];
        $saved = $this->postJson('/operator/mail/drafts/autosave', $payload)->assertOk();
        $id = (int) $saved->json('draft_id');
        $this->postJson('/operator/mail/drafts/autosave', $payload)->assertOk()->assertExactJson($saved->json());
        $this->assertDatabaseCount('kmj_mail_messages', 1);
        $this->get('/operator/mail?folder=drafts&message='.$id)->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('selectedThread.items.0.recipient_extras.cc', ['copy@example.net'])
                ->where('selectedThread.items.0.recipient_extras.bcc', ['blind@example.net']));
        Queue::assertNothingPushed();

        $edit = array_replace($payload, [
            'draft_id' => $id, 'draft_revision' => $saved->json('draft_revision'),
        ]);
        $legacy = $edit;
        unset($legacy['cc_addresses'], $legacy['bcc_addresses']);
        $this->postJson('/operator/mail/drafts/autosave', $legacy)->assertConflict();

        $this->activateOutbound();
        $this->post('/operator/mail/drafts/'.$id.'/send', $edit)
            ->assertRedirect('/operator/mail?folder=sent');
        $this->post('/operator/mail/drafts/'.$id.'/send', $edit)
            ->assertRedirect('/operator/mail?folder=sent');
        $this->post('/operator/mail/drafts/'.$id.'/send', array_replace($edit, [
            'bcc_addresses' => ['changed@example.net'],
        ]))->assertConflict();

        Queue::assertPushed(SubmitNativeExternalMail::class, 1);
        $transport = $this->useReceiptMailer();
        $this->runQueuedJob();
        $sent = $transport->messages()->first();
        self::assertNotNull($sent);
        $addresses = array_map(static fn ($address): string => $address->getAddress(), $sent->getEnvelope()->getRecipients());
        sort($addresses);
        self::assertSame(['blind@example.net', 'copy@example.net', 'to@example.net'], $addresses);
        self::assertStringNotContainsString('blind@example.net', $sent->getMessage()->toString());
        $this->assertDatabaseHas('kmj_mail_messages', ['id' => $id, 'delivery_state' => 'mta_accepted']);
        self::assertSame(2, DB::table('operator_action_audits')->where('action', 'kmj_mail_external_recipient_unit')->count());
    }

    public function test_multi_recipient_quota_counts_every_address_and_retry_only_once(): void
    {
        $owner = $this->owner();
        $this->activateOutbound();
        $service = app(NativeExternalMailService::class);
        $set = ExternalRecipientSet::fromAddresses('to@example.net', ['a@example.net', 'b@example.net'], ['c@example.net', 'd@example.net']);
        for ($i = 0; $i < 4; $i++) {
            $key = (string) Str::uuid();
            $first = $service->queue($owner, $set->to, 'Quota test', 'Synthetic body', $key, null, $set);
            self::assertSame($first, $service->queue($owner, $set->to, 'Quota test', 'Synthetic body', $key, null, $set));
        }
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/send-external', $this->payload('next@example.net'))
            ->assertSessionHasErrors('recipient_email');
        $this->assertDatabaseCount('kmj_mail_messages', 4);
        Queue::assertPushed(SubmitNativeExternalMail::class, 4);
        self::assertSame(16, DB::table('operator_action_audits')->where('action', 'kmj_mail_external_recipient_unit')->count());
    }

    public function test_old_drafts_count_toward_today_submission_quota(): void
    {
        $owner = $this->owner();
        $this->activateOutbound();
        $service = app(NativeExternalMailService::class);
        $draftIds = [];
        for ($i = 0; $i < 21; $i++) {
            $draftId = $service->saveDraft($owner, null, 'client@example.com', 'Draft '.$i, 'Private body');
            DB::table('kmj_mail_messages')->where('id', $draftId)->update([
                'created_at' => now()->subDay(),
            ]);
            $draftIds[] = $draftId;
        }

        foreach (array_slice($draftIds, 0, 20) as $draftId) {
            $service->sendDraft($owner, $draftId);
        }
        $service->sendDraft($owner, $draftIds[0]);
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/drafts/'.$draftIds[20].'/send')
            ->assertSessionHasErrors('recipient_email');

        $this->assertDatabaseHas('kmj_mail_messages', ['id' => $draftIds[20], 'folder' => 'drafts']);
        self::assertSame(20, DB::table('operator_action_audits')
            ->where('action', 'kmj_mail_external_queued')->count());
        Queue::assertPushed(SubmitNativeExternalMail::class, 20);
    }

    public function test_external_reply_draft_preserves_local_thread_only_for_matching_address(): void
    {
        $owner = $this->owner();
        $this->activateOutbound();
        $service = app(NativeExternalMailService::class);
        $originalId = $service->queue($owner, 'client@example.com', 'Original', 'Original body', (string) Str::uuid());
        $original = DB::table('kmj_mail_messages')->where('id', $originalId)->first();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()]);
        $payload = [
            'client_key' => (string) Str::uuid(), 'recipient_type' => 'external',
            'recipient_email' => 'client@example.com', 'reply_to_id' => $originalId,
            'subject' => 'Re: Original', 'body' => 'Private draft',
        ];
        $this->postJson('/operator/mail/drafts/autosave', array_replace($payload, [
            'recipient_email' => 'other@example.com',
        ]))->assertForbidden();
        $saved = $this->postJson('/operator/mail/drafts/autosave', $payload)->assertOk();
        $id = (int) $saved->json('draft_id');
        $this->assertDatabaseHas('kmj_mail_messages', [
            'id' => $id, 'folder' => 'drafts', 'thread_id' => $original->thread_id,
        ]);
        Queue::assertPushed(SubmitNativeExternalMail::class, 1);
    }

    public function test_internal_customer_cannot_send_external_and_staff_needs_explicit_owner_alias(): void
    {
        $owner = $this->owner();
        $staff = User::factory()->create(['email_verified_at' => now()]);
        $this->addStaffPasskey($staff);
        $outsider = User::factory()->create();
        $this->activateOutbound();

        $this->actingAs($outsider)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/team/mail/send-external', $this->payload('external@gmail.com'))
            ->assertForbidden();

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/staff', ['target_user_id' => $staff->id])
            ->assertRedirect('/operator/mail');

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/team/mail/send-external', $this->payload('external@gmail.com'))
            ->assertSessionHasErrors('recipient_email');

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/staff/'.$staff->id.'/sender-alias', ['sender_alias' => 'someone@kmjtechno.com'])
            ->assertForbidden();

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/staff/'.$staff->id.'/sender-alias', ['sender_alias' => 'info@kmjtechno.com'])
            ->assertSessionHasErrors('sender_alias');

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/staff/'.$staff->id.'/sender-alias', ['sender_alias' => 'employee@kmjtechno.com'])
            ->assertRedirect('/operator/mail');

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/team/mail/send-external', $this->payload('outside@gmail.com'))
            ->assertRedirect('/team/mail?folder=sent');

        $this->assertDatabaseHas('kmj_mail_messages', [
            'sender_user_id' => $staff->id,
            'sender_email' => 'employee@kmjtechno.com',
            'recipient_email' => 'outside@gmail.com',
        ]);
    }

    public function test_revoking_staff_before_queue_runs_blocks_sender_and_leaks_no_private_mail(): void
    {
        $owner = $this->owner();
        $staff = User::factory()->create();
        $this->addStaffPasskey($staff);
        $this->activateOutbound();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/staff', ['target_user_id' => $staff->id]);
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/staff/'.$staff->id.'/sender-alias', ['sender_alias' => 'person@kmjtechno.com']);

        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/team/mail/send-external', $this->payload('outside@outlook.com'))
            ->assertRedirect('/team/mail?folder=sent');

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/mail/staff/'.$staff->id.'/revoke')->assertRedirect('/operator/mail');

        $this->runQueuedJob();
        $this->assertDatabaseHas('kmj_mail_messages', [
            'sender_user_id' => $staff->id,
            'delivery_state' => 'blocked',
            'delivery_error_code' => 'authorization_lost',
        ]);
        Mail::assertNothingOutgoing();
    }

    public function test_external_recipient_header_injection_and_multiple_emails_are_rejected(): void
    {
        $owner = $this->owner();
        $this->activateOutbound();
        foreach (['x@gmail.com, y@gmail.com', "person@gmail.com\r\nBcc:ev il@example.com", 'Display <a@gmail.com>'] as $email) {
            $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
                ->post('/operator/mail/send-external', $this->payload($email))
                ->assertSessionHasErrors('recipient_email');
        }
        $this->assertDatabaseCount('kmj_mail_messages', 0);
        Mail::assertNothingOutgoing();
    }

    public function test_html_template_escapes_user_content(): void
    {
        $html = view('emails.kmj-native-outgoing', [
            'heading' => 'Hello <script>alert(1)</script>',
            'body' => 'Hello <img src=x onerror=alert(1)>',
            'senderAddress' => 'info@kmjtechno.com',
        ])->render();
        self::assertStringContainsString('https://kmjtechno.com/assets/brand/mail/signature-red/header.jpg', $html);
        self::assertStringContainsString('https://kmjtechno.com/assets/brand/mail/signature-red/footer.jpg', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('<img src=x', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringContainsString('KMJ TECHNO', $html);
    }

    /** @return array{recipient_email:string,subject:string,body:string,client_key:string} */
    private function payload(string $recipient): array
    {
        return [
            'recipient_email' => $recipient,
            'subject' => 'Test KMJ external mail',
            'body' => 'This message uses independent KMJ Postfix.',
            'client_key' => (string) Str::uuid(),
        ];
    }

    private function activateOutbound(): void
    {
        config()->set('services.kmj_native_external_mail.enabled', true);
        config()->set('mail.default', 'sendmail');
        config()->set('mail.from.address', 'info@kmjtechno.com');
        config()->set('services.kmj_native_external_mail.transport', 'loopback_smtp');
        config()->set('mail.mailers.kmj_native_loopback.transport', 'smtp');
        config()->set('mail.mailers.kmj_native_loopback.host', '127.0.0.1');
        config()->set('mail.mailers.kmj_native_loopback.port', 25);
        config()->set('mail.mailers.kmj_native_loopback.scheme', null);
        config()->set('mail.mailers.kmj_native_loopback.auto_tls', false);
        config()->set('mail.mailers.kmj_native_loopback.username', null);
        config()->set('mail.mailers.kmj_native_loopback.password', null);
        config()->set('mail.mailers.kmj_native_loopback.timeout', 8);
        config()->set('mail.mailers.kmj_native_loopback.local_domain', 'kmjtechno.com');
    }

    private function useReceiptMailer(): ArrayTransport
    {
        $transport = new ArrayTransport;
        $mailer = new Mailer('native-receipt-test', app('view'), $transport, app('events'));
        Mail::shouldReceive('mailer')->once()->with('kmj_native_loopback')->andReturn($mailer);

        return $transport;
    }

    private function runQueuedJob(): void
    {
        $queued = Queue::pushed(SubmitNativeExternalMail::class);
        self::assertCount(1, $queued);
        $queued[0]->handle(app(NativeExternalMailService::class));
    }

    private function addStaffPasskey(User $staff): void
    {
        DB::table('passkeys')->insert([
            'user_id' => $staff->getKey(),
            'name' => 'Internal staff mail test passkey',
            'credential_id' => 'mail-staff-'.Str::uuid(),
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function owner(): User
    {
        $owner = User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_owner' => true,
            'platform_owner_granted_at' => now(),
        ]);
        config()->set('kmj-super-admin.owner_email', (string) $owner->email);
        DB::table('passkeys')->insert([
            'user_id' => $owner->id,
            'name' => 'Native external test owner',
            'credential_id' => 'kmj-native-outbound-'.Str::uuid(),
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $owner;
    }
}
