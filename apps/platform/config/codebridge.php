<?php

return [
    // Single-tenant, read-only signed receipt pilot. No commercial activation.
    'hosted_metering_pilot_enabled' => (bool) env('CODEBRIDGE_HOSTED_METERING_PILOT_ENABLED', false),
    'hosted_metering_pilot_tenant' => env('CODEBRIDGE_HOSTED_METERING_PILOT_TENANT', ''),
    'hosted_metering_pilot_token_hash' => env('CODEBRIDGE_HOSTED_METERING_PILOT_TOKEN_HASH', ''),
    'enabled' => (bool) env('CODEBRIDGE_LICENSE_API_ENABLED', false),

    // Internal-only, explicit one-device ModelFabric provisioning pilot. No HTTP
    // route or inference authorization is enabled by these settings.
    'modelfabric_device_credential_enabled' => (bool) env('CODEBRIDGE_MODELFABRIC_DEVICE_CREDENTIAL_ENABLED', false),
    'modelfabric_device_credential_tenant' => env('CODEBRIDGE_MODELFABRIC_DEVICE_CREDENTIAL_TENANT', ''),
    'modelfabric_device_credential_device' => env('CODEBRIDGE_MODELFABRIC_DEVICE_CREDENTIAL_DEVICE', ''),
    'modelfabric_device_credential_project' => env('CODEBRIDGE_MODELFABRIC_DEVICE_CREDENTIAL_PROJECT', ''),
    'modelfabric_device_credential_scope_sha256' => env('CODEBRIDGE_MODELFABRIC_DEVICE_CREDENTIAL_SCOPE_SHA256', ''),
    // Separate kill switch for the protected credential-only HTTP exchange.
    'modelfabric_device_exchange_enabled' => (bool) env('CODEBRIDGE_MODELFABRIC_DEVICE_EXCHANGE_ENABLED', false),
    // Exact one-shot owner-reviewed native pilot; no arbitrary prompt scope.
    'modelfabric_native_device_pilot_enabled' => (bool) env('CODEBRIDGE_MODELFABRIC_NATIVE_DEVICE_PILOT_ENABLED', false),
    'modelfabric_native_device_pilot_head' => env('CODEBRIDGE_MODELFABRIC_NATIVE_DEVICE_PILOT_HEAD', ''),
    'modelfabric_native_device_pilot_body_sha256' => env('CODEBRIDGE_MODELFABRIC_NATIVE_DEVICE_PILOT_BODY_SHA256', ''),
    // Dedicated Elite-local renewal broker; no key in PHP-FPM and no fallback.
    'renewal_broker_enabled' => (bool) env('CODEBRIDGE_RENEWAL_BROKER_ENABLED', false),
    // Private Elite loopback reader only. Never pass this token to the browser.
    'dashboard_presence_enabled' => (bool) env('CODEBRIDGE_DASHBOARD_PRESENCE_ENABLED', false),
    'dashboard_presence_token' => env('CODEBRIDGE_DASHBOARD_PRESENCE_TOKEN', ''),
    // Fail closed: the workspace may queue approved named tool requests only after an operator
    // turns this on AND a device agent that consumes them is deployed. Default off.
    'workspace_jobs_enabled' => (bool) env('CODEBRIDGE_WORKSPACE_JOBS_ENABLED', false),
];
