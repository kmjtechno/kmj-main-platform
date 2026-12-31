<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this file, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Off until exact-head tests, secure activation and production signing gates pass.
    'kmj_unverified_account_cleanup' => [
        // Disabled until an independently reviewed backup and live readiness approval.
        'enabled' => (bool) env('KMJ_UNVERIFIED_ACCOUNT_CLEANUP_ENABLED', false),
    ],

    // Opt-in only after independent recipient inbox acceptance and signed release.
    'kmj_transactional_mail' => [
        'enabled' => (bool) env('KMJ_TRANSACTIONAL_NOTIFICATIONS_ENABLED', false),
        'send_payment_receipts' => (bool) env('KMJ_TRANSACTIONAL_PAYMENT_RECEIPTS_ENABLED', false),
        // RFC3339 UTC cutover time: fail closed when blank or invalid.
        'not_before' => env('KMJ_TRANSACTIONAL_NOT_BEFORE', ''),
    ],

    // Internal product-scoped service-to-service admission; strictly OFF until
    // separate independent review, sender acceptance and owner activation.
    // No implicit default client, product scope or secret derived from APP_KEY.
    'kmj_product_mail_service' => [
        'enabled' => (bool) env('KMJ_PRODUCT_MAIL_SERVICE_ENABLED', false),
        'client_id' => env('KMJ_PRODUCT_MAIL_SERVICE_CLIENT_ID', ''),
        'secret_hex' => env('KMJ_PRODUCT_MAIL_SERVICE_SECRET_HEX', ''),
        'product_ids' => array_filter(explode(',', (string) env('KMJ_PRODUCT_MAIL_ALLOWED_PRODUCT_IDS', ''))),
        // Explicit tenant scope, never inferred from a signed user-chosen UUID.
        'organization_ids' => array_filter(explode(',', (string) env('KMJ_PRODUCT_MAIL_ALLOWED_ORGANIZATION_IDS', ''))),
    ],

    // Self-addressed workforce mail samples only; Gmail OAuth and mass-send are not configured.
    // Native KMJ external correspondence requires independent owner activation.
    // DO NOT switch on until the current Elite Postfix, sender DNS/DKIM and
    // one real recipient inbox acceptance have been reviewed. Default OFF.
    'kmj_native_external_mail' => [
        'enabled' => (bool) env('KMJ_NATIVE_EXTERNAL_MAIL_ENABLED', false),
        // Separate, explicit opt-in: previously enabled sendmail submissions
        // MUST NOT silently change transport during a production release.
        // Owner-reviewed modes: loopback_smtp (legacy only) or native_smtps
        // (requires independently signed native public release plus actual
        // external inbox proof). No automatic switch or fallback.
        'transport' => env('KMJ_NATIVE_EXTERNAL_MAIL_TRANSPORT', 'disabled'),
    ],

    'kmj_workforce_mail' => [
        'preview_enabled' => (bool) env('KMJ_WORKFORCE_MAIL_PREVIEW_ENABLED', false),
    ],

    'kmj_reseller_review' => [
        'grant_enabled' => (bool) env('KMJ_RESELLER_REVIEW_GRANT_ENABLED', false),
    ],

    // Default OFF until signed native SDK acceptance and owner rollout approval.
    'kmj_customer_device_transfer' => [
        'enabled' => (bool) env('KMJ_CUSTOMER_DEVICE_TRANSFER_ENABLED', false),
    ],

    'kmj_developer_licensing' => [
        'enabled' => (bool) env('KMJ_DEVELOPER_LICENSING_ENABLED', false),
    ],

    'kmj_sandbox_licensing' => [
        'secret' => env('KMJ_SANDBOX_LICENSE_SECRET'),
        'validation_engine' => env('KMJ_SANDBOX_LICENSE_VALIDATION_ENGINE', 'php'),
        'rust_verifier_binary' => env('KMJ_SANDBOX_RUST_VERIFIER_BINARY', ''),
        'rust_verifier_timeout' => (float) env('KMJ_SANDBOX_RUST_VERIFIER_TIMEOUT', 5),
    ],

    'codebridge_oauth' => [
        'link_secret' => env('CODEBRIDGE_OAUTH_LINK_SECRET'),
    ],

    // Server-only installation token. Never sent to Inertia or the browser.
    'codebridge_stage' => [
        'github_token' => env('KMJ_CODEBRIDGE_STAGE_GITHUB_TOKEN', ''),
    ],

    'google_signin' => [
        // Sign-in only (openid, email, profile). The button stays hidden until both values are set.
        'client_id' => env('GOOGLE_OAUTH_CLIENT_ID', ''),
        'client_secret' => env('GOOGLE_OAUTH_CLIENT_SECRET', ''),
    ],

    // Owner-approved on 27 Nov 2026; set to false to stop new signup trials.
    'kmj_signup_trial' => [
        'enabled' => (bool) env('KMJ_CLOUDOS_SIGNUP_TRIAL', true),
    ],

    'codebridge_gateway' => [
        // Private upstream is operator-approved (usually same-host loopback).
        // An unconfigured upstream must fail closed, never send device/MCP
        // credentials to an unrelated legacy third-party deployment.
        'url' => env('CODEBRIDGE_GATEWAY_URL', ''),
        // Separate public HTTPS origin handed to newly paired outbound agents.
        // No implicit fallback: the operator must verify the public agent routes.
        'agent_public_url' => env('CODEBRIDGE_AGENT_PUBLIC_URL', ''),
    ],

    // Loopback-only Kristi AI daemon on KMJ-elite; fails closed when token is blank.
    // Never exposed to Inertia or browser JavaScript.
    'kristi_daemon' => [
        'url' => env('KRISTI_DAEMON_URL', 'http://127.0.0.1:18744'),
        'token' => env('KRISTI_DAEMON_TOKEN', ''),
    ],

];
