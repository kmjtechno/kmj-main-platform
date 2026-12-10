<?php

declare(strict_types=1);

namespace App\Services\Mail;

/**
 * Exact configuration contract shared by registration and owner submission.
 * Readiness is not a live TLS probe, signed release, or delivery receipt.
 */
final class NativeSmtpProfile
{
    public static function ready(mixed $mail, mixed $from): bool
    {
        if (! is_array($mail)) {
            return false;
        }

        $required = [
            'transport' => 'smtp',
            'scheme' => 'smtps',
            'host' => 'mail.kmjtechno.com',
            'port' => 465,
            'timeout' => 10,
            'local_domain' => 'kmjtechno.com',
            'verify_peer' => true,
            'kmj_requires_credentials' => true,
            'kmj_required_host' => 'mail.kmjtechno.com',
            'kmj_required_sender_domain' => 'kmjtechno.com',
            'kmj_activation_confirmed' => true,
            'kmj_requires_external_delivery_proof' => true,
            'kmj_external_delivery_verified' => true,
        ];

        foreach ($required as $key => $value) {
            if (($mail[$key] ?? null) !== $value) {
                return false;
            }
        }

        // No DSN, alternate host, TLS overrides or fallback configuration.
        if (array_diff(array_keys($mail), [...array_keys($required), 'username', 'password', 'url']) !== []
            || ($mail['url'] ?? null) !== null) {
            return false;
        }

        $password = $mail['password'] ?? null;

        return self::domainAddress($mail['username'] ?? null)
            && self::domainAddress($from)
            && is_string($password)
            && strlen($password) >= 15 && strlen($password) <= 4096
            && preg_match('/[\x00-\x1f\x7f]/', $password) === 0;
    }

    private static function domainAddress(mixed $address): bool
    {
        return is_string($address)
            && filter_var($address, FILTER_VALIDATE_EMAIL) !== false
            && str_ends_with(strtolower($address), '@kmjtechno.com');
    }
}
