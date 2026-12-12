<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Mailer
    |--------------------------------------------------------------------------
    |
    | This option controls the default mailer that is used to send all email
    | messages unless another mailer is explicitly specified when sending
    | the message. All additional mailers can be configured within the
    | "mailers" array. Examples of each type of mailer are provided.
    |
    */

    'default' => env('MAIL_MAILER', 'log'),

    /*
    |--------------------------------------------------------------------------
    | Mailer Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure all of the mailers used by your application plus
    | their respective settings. Several examples have been configured for
    | you and you are free to add your own as your application requires.
    |
    | Laravel supports a variety of mail "transport" drivers that can be used
    | when delivering an email. You may specify which one you're using for
    | your mailers below. You may also add additional mailers if needed.
    |
    | Supported: "smtp", "sendmail", "mailgun", "ses", "ses-v2",
    |            "postmark", "resend", "log", "array",
    |            "failover", "roundrobin"
    |
    */

    'mailers' => [

        /*
         * Temporary zero-subscription-cost outbound adapter.
         * Do not select this mailer in production until Brevo Free, the sender
         * domain and an authorized real-inbox delivery are independently tested.
         *
         * SMTPS port 465 uses implicit TLS (no downgrade to plaintext).
         * Credentials are loaded only from the server secret environment.
         * This is replaceable by KMJ Mail's own localhost SMTP transport.
         */
        'kmj_brevo' => [
            'transport' => 'smtp',
            'scheme' => 'smtps',
            'host' => 'smtp-relay.brevo.com',
            'port' => 465,
            'username' => env('KMJ_BREVO_SMTP_LOGIN'),
            'password' => env('KMJ_BREVO_SMTP_KEY'),
            'timeout' => 10,
            'local_domain' => env('MAIL_EHLO_DOMAIN', 'kmjtechno.com'),
            'kmj_requires_credentials' => true,
            'kmj_required_sender_domain' => 'kmjtechno.com',
            'kmj_activation_confirmed' => env('KMJ_BREVO_ACTIVATED', false),
        ],

        /*
         * Optional isolated BillionMail SMTP submission. Disabled until the
         * owner verifies DNS, TLS, authenticated relay and real-inbox delivery.
         * Never installs BillionMail or changes MX / Cloudflare Email Routing.
         *
         * SMTPS/465 uses implicit TLS. Do not send production credentials over
         * port 25 or an unverified STARTTLS endpoint.
         */
        /*
         * KMJ-owned native mail engine, separate from legacy Postfix and
         * temporary Brevo. NEVER enable before the exact owner-signed native
         * public SMTP handoff, independent external inbox delivery and TLS QA.
         * SMTPS verifies the public mail hostname on port 465; no fallback
         * to Postfix, Brevo or a log-only transport is configured here.
         */
        'kmj_native_mail' => [
            'transport' => 'smtp',
            'scheme' => 'smtps',
            'host' => 'mail.kmjtechno.com',
            'port' => 465,
            'username' => env('KMJ_NATIVE_MAIL_SMTP_LOGIN'),
            'password' => env('KMJ_NATIVE_MAIL_SMTP_PASSWORD'),
            'timeout' => 10,
            'local_domain' => 'kmjtechno.com',
            'kmj_requires_credentials' => true,
            'kmj_required_sender_domain' => 'kmjtechno.com',
            'kmj_required_host' => 'mail.kmjtechno.com',
            'kmj_requires_external_delivery_proof' => true,
            'kmj_external_delivery_verified' => env('KMJ_NATIVE_MAIL_EXTERNAL_DELIVERY_VERIFIED', false),
            'kmj_activation_confirmed' => env('KMJ_NATIVE_MAIL_ACTIVATED', false),
            'verify_peer' => true,
            'url' => null,
        ],

        'kmj_billionmail' => [
            'transport' => 'smtp',
            'scheme' => 'smtps',
            'host' => env('KMJ_BILLIONMAIL_SMTP_HOST', '127.0.0.1'),
            'port' => 465,
            'username' => env('KMJ_BILLIONMAIL_SMTP_LOGIN'),
            'password' => env('KMJ_BILLIONMAIL_SMTP_PASSWORD'),
            'timeout' => 10,
            'local_domain' => env('MAIL_EHLO_DOMAIN', 'kmjtechno.com'),
            'kmj_requires_credentials' => true,
            'kmj_required_sender_domain' => 'kmjtechno.com',
            'kmj_activation_confirmed' => env('KMJ_BILLIONMAIL_ACTIVATED', false),
        ],

        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'postmark' => [
            'transport' => 'postmark',
            // 'message_stream_id' => env('POSTMARK_MESSAGE_STREAM_ID'),
            // 'client' => [
            //     'timeout' => 5,
            // ],
        ],

        'resend' => [
            'transport' => 'resend',
        ],

        // KMJ Mail only: fixed IPv4 loopback Postfix submission, NO
        // sendmail/postdrop child process or setgid privilege transition.
        // No env-supplied peer, TCP port, credentials or URL is allowed.
        // Enable only after the owner has verified local SMTP listener and
        // Postfix relay restrictions. Does not affect transactional mail.
        'kmj_native_loopback' => [
            'transport' => 'smtp',
            'scheme' => null,
            'host' => '127.0.0.1',
            'port' => 25,
            // Symfony automatically upgrades SMTP with STARTTLS when Postfix
            // advertises it. Local-only port 25 is uncredentialed and pinned
            // to IPv4 loopback, so do not negotiate the host's externally
            // mismatched TLS certificate inside this private hop.
            // Never copy auto_tls=false to internet SMTP or credential mailers.
            'auto_tls' => false,
            'username' => null,
            'password' => null,
            'timeout' => 8,
            'local_domain' => 'kmjtechno.com',
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => [
                'smtp',
                'log',
            ],
            'retry_after' => 60,
        ],

        'roundrobin' => [
            'transport' => 'roundrobin',
            'mailers' => [
                'ses',
                'postmark',
            ],
            'retry_after' => 60,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address
    |--------------------------------------------------------------------------
    |
    | You may wish for all emails sent by your application to be sent from
    | the same address. Here you may specify a name and address that is
    | used globally for all emails that are sent by your application.
    |
    */

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
        'name' => env('MAIL_FROM_NAME', env('APP_NAME', 'KMJ TECHNO')),
    ],

];
