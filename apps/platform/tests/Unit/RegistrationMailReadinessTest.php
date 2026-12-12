<?php

namespace Tests\Unit;

use App\Services\Mail\RegistrationMailReadiness;
use Tests\TestCase;

final class RegistrationMailReadinessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('mail.from.address', 'no-reply@kmjtechno.com');
    }

    public function test_log_and_array_mailers_are_not_external_delivery(): void
    {
        foreach (['log', 'array'] as $name) {
            config()->set('mail.default', $name);
            self::assertFalse(app(RegistrationMailReadiness::class)->canAttemptDelivery());
        }
    }

    public function test_failover_to_log_is_not_counted_as_successful_external_delivery(): void
    {
        config()->set('mail.default', 'failover');
        config()->set('mail.mailers.failover', ['transport' => 'failover', 'mailers' => ['smtp', 'log']]);
        config()->set('mail.mailers.smtp', ['transport' => 'smtp', 'host' => 'smtp.example.net', 'port' => 587]);

        self::assertFalse(app(RegistrationMailReadiness::class)->canAttemptDelivery());
    }

    public function test_usable_smtp_configuration_is_eligible_but_not_proof_of_delivery(): void
    {
        config()->set('mail.default', 'smtp');
        config()->set('mail.mailers.smtp', ['transport' => 'smtp', 'host' => 'smtp.example.net', 'port' => 587]);

        self::assertTrue(app(RegistrationMailReadiness::class)->canAttemptDelivery());
    }

    public function test_example_localhost_smtp_is_not_accepted_as_a_production_delivery_provider(): void
    {
        config()->set('mail.default', 'smtp');
        config()->set('mail.mailers.smtp', ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 2525]);

        self::assertFalse(app(RegistrationMailReadiness::class)->canAttemptDelivery());
    }

    public function test_invalid_smtp_port_fails_closed(): void
    {
        config()->set('mail.default', 'smtp');

        foreach ([0, -1, 65536] as $port) {
            config()->set('mail.mailers.smtp', [
                'transport' => 'smtp', 'host' => '127.0.0.1', 'port' => $port,
            ]);
            self::assertFalse(app(RegistrationMailReadiness::class)->canAttemptDelivery());
        }
    }

    public function test_malformed_smtp_ports_and_wildcard_hosts_cannot_enable_registration(): void
    {
        config()->set('mail.default', 'smtp');
        config()->set('mail.mailers.smtp', [
            'transport' => 'smtp', 'host' => 'smtp.example.net', 'port' => 587,
        ]);

        $readiness = app(RegistrationMailReadiness::class);
        self::assertTrue($readiness->canAttemptDelivery());

        foreach (['587junk', '587.0', '1e3', ''] as $malformed) {
            config()->set('mail.mailers.smtp.port', $malformed);
            self::assertFalse($readiness->canAttemptDelivery());
        }

        config()->set('mail.mailers.smtp.port', '587');
        self::assertTrue($readiness->canAttemptDelivery());

        foreach (['0.0.0.0', '::', '[::]'] as $wildcard) {
            config()->set('mail.mailers.smtp.host', $wildcard);
            self::assertFalse($readiness->canAttemptDelivery());
        }
    }

    public function test_ipv6_loopback_requires_a_real_listener_and_never_proves_inbox_delivery(): void
    {
        $errorCode = 0;
        $errorMessage = '';
        $listener = @stream_socket_server('tcp://[::1]:0', $errorCode, $errorMessage);

        if ($listener === false) {
            $this->markTestSkipped('IPv6 loopback is unavailable on this isolated test runner.');
        }

        $address = stream_socket_get_name($listener, false);
        self::assertIsString($address);
        $port = (int) preg_replace('/^.*:/', '', $address);

        config()->set('mail.default', 'smtp');
        config()->set('mail.mailers.smtp', [
            'transport' => 'smtp', 'host' => '::1', 'port' => $port,
        ]);

        try {
            self::assertTrue(app(RegistrationMailReadiness::class)->canAttemptDelivery());
            config()->set('mail.mailers.smtp.host', '[::1]');
            self::assertTrue(app(RegistrationMailReadiness::class)->canAttemptDelivery());
        } finally {
            fclose($listener);
        }

        self::assertFalse(app(RegistrationMailReadiness::class)->canAttemptDelivery());
    }

    public function test_local_relay_must_accept_a_loopback_connection(): void
    {
        $listener = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);

        self::assertIsResource($listener);

        $address = stream_socket_get_name($listener, false);
        self::assertIsString($address);

        $port = (int) preg_replace('/^.*:/', '', $address);
        self::assertGreaterThan(0, $port);

        config()->set('mail.default', 'smtp');
        config()->set('mail.mailers.smtp', [
            'transport' => 'smtp', 'host' => '127.0.0.1', 'port' => $port,
        ]);

        try {
            self::assertTrue(app(RegistrationMailReadiness::class)->canAttemptDelivery());
        } finally {
            fclose($listener);
        }

        self::assertFalse(app(RegistrationMailReadiness::class)->canAttemptDelivery());
    }

    public function test_example_sender_and_missing_mailers_are_rejected(): void
    {
        config()->set('mail.default', 'smtp');
        config()->set('mail.mailers.smtp', ['transport' => 'smtp', 'host' => 'smtp.example.net', 'port' => 587]);
        config()->set('mail.from.address', 'hello@example.com');
        self::assertFalse(app(RegistrationMailReadiness::class)->canAttemptDelivery());

        config()->set('mail.from.address', 'no-reply@kmjtechno.com');
        config()->set('mail.default', 'missing');
        self::assertFalse(app(RegistrationMailReadiness::class)->canAttemptDelivery());
    }

    public function test_temporary_free_smtp_requires_credentials_approval_and_matching_sender(): void
    {
        config()->set('mail.default', 'kmj_brevo');
        config()->set('mail.mailers.kmj_brevo', [
            'transport' => 'smtp',
            'scheme' => 'smtps',
            'host' => 'smtp-relay.brevo.com',
            'port' => 465,
            'username' => null,
            'password' => null,
            'kmj_requires_credentials' => true,
            'kmj_required_sender_domain' => 'kmjtechno.com',
            'kmj_activation_confirmed' => false,
        ]);

        $service = app(RegistrationMailReadiness::class);
        self::assertFalse($service->canAttemptDelivery());

        config()->set('mail.mailers.kmj_brevo.kmj_activation_confirmed', true);
        self::assertFalse($service->canAttemptDelivery());

        config()->set('mail.mailers.kmj_brevo.username', 'relay@smtp-brevo.com');
        config()->set('mail.mailers.kmj_brevo.password', 'test-only-not-a-real-secret');
        self::assertTrue($service->canAttemptDelivery());

        config()->set('mail.from.address', 'no-reply@unapproved.example');
        self::assertFalse($service->canAttemptDelivery());

        config()->set('mail.from.address', 'no-reply@kmjtechno.com');
        config()->set('mail.mailers.kmj_brevo.scheme', 'smtp');
        self::assertFalse($service->canAttemptDelivery());
    }

    public function test_native_kmj_mail_requires_exact_host_smtps_credentials_and_owner_activation(): void
    {
        config()->set('mail.default', 'kmj_native_mail');
        config()->set('mail.mailers.kmj_native_mail', [
            'transport' => 'smtp',
            'scheme' => 'smtps',
            'host' => 'mail.kmjtechno.com',
            'port' => 465,
            'timeout' => 10,
            'local_domain' => 'kmjtechno.com',
            'verify_peer' => true,
            'url' => null,
            'username' => null,
            'password' => null,
            'kmj_requires_credentials' => true,
            'kmj_required_host' => 'mail.kmjtechno.com',
            'kmj_required_sender_domain' => 'kmjtechno.com',
            'kmj_requires_external_delivery_proof' => true,
            'kmj_external_delivery_verified' => false,
            'kmj_activation_confirmed' => false,
        ]);

        $readiness = app(RegistrationMailReadiness::class);
        self::assertFalse($readiness->canAttemptDelivery());
        config()->set('mail.mailers.kmj_native_mail.kmj_activation_confirmed', true);
        self::assertFalse($readiness->canAttemptDelivery());

        config()->set('mail.mailers.kmj_native_mail.username', 'info@kmjtechno.com');
        config()->set('mail.mailers.kmj_native_mail.password', 'fixture-only-native-credential');
        self::assertFalse($readiness->canAttemptDelivery());
        config()->set('mail.mailers.kmj_native_mail.kmj_external_delivery_verified', true);
        self::assertTrue($readiness->canAttemptDelivery());

        config()->set('mail.mailers.kmj_native_mail.host', '127.0.0.1');
        self::assertFalse($readiness->canAttemptDelivery());
        config()->set('mail.mailers.kmj_native_mail.host', 'mail.kmjtechno.com');
        config()->set('mail.mailers.kmj_native_mail.scheme', 'smtp');
        self::assertFalse($readiness->canAttemptDelivery());
        config()->set('mail.mailers.kmj_native_mail.scheme', 'smtps');
        config()->set('mail.mailers.kmj_native_mail.port', 587);
        self::assertFalse($readiness->canAttemptDelivery());
        config()->set('mail.mailers.kmj_native_mail.port', 465);
        config()->set('mail.from.address', 'no-reply@another.example');
        self::assertFalse($readiness->canAttemptDelivery());
        config()->set('mail.from.address', 'no-reply@kmjtechno.com');
        self::assertTrue($readiness->canAttemptDelivery());
    }

    public function test_native_profile_rejects_tls_overrides_and_fallback_wrappers(): void
    {
        config()->set('mail.default', 'kmj_native_mail');
        $valid = config('mail.mailers.kmj_native_mail');
        $valid['username'] = 'info@kmjtechno.com';
        $valid['password'] = 'fixture-only-native-credential';
        $valid['kmj_activation_confirmed'] = true;
        $valid['kmj_external_delivery_verified'] = true;
        config()->set('mail.mailers.kmj_native_mail', $valid);
        $readiness = app(RegistrationMailReadiness::class);
        self::assertTrue($readiness->canAttemptDelivery());

        foreach ([
            'verify_peer' => false,
            'verify_peer_name' => false,
            'url' => 'smtp://example.invalid:25',
            'scheme' => 'smtp',
            'port' => '465',
            'timeout' => 0,
            'username' => 'other@example.invalid',
            'kmj_requires_credentials' => false,
            'kmj_requires_external_delivery_proof' => false,
        ] as $key => $value) {
            config()->set('mail.mailers.kmj_native_mail', array_replace($valid, [$key => $value]));
            self::assertFalse($readiness->canAttemptDelivery(), $key);
        }

        config()->set('mail.mailers.kmj_native_mail', $valid);
        config()->set('mail.mailers.smtp', ['transport' => 'smtp', 'host' => 'smtp.example.invalid', 'port' => 587]);
        foreach (['failover', 'roundrobin'] as $transport) {
            config()->set('mail.default', 'wrapped');
            config()->set('mail.mailers.wrapped', ['transport' => $transport, 'mailers' => ['smtp', 'kmj_native_mail']]);
            self::assertFalse($readiness->canAttemptDelivery());
        }
    }

    public function test_circular_failover_references_are_rejected(): void
    {
        config()->set('mail.default', 'loop');
        config()->set('mail.mailers.loop', ['transport' => 'failover', 'mailers' => ['loop']]);

        self::assertFalse(app(RegistrationMailReadiness::class)->canAttemptDelivery());
    }
}
