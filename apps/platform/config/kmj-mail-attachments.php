<?php

declare(strict_types=1);

return [
    // Opt-in only after actual isolated ClamAV and private storage acceptance.
    // This gate enables intake, not MIME submission or recipient downloads.
    'intake_enabled' => (bool) env('KMJ_MAIL_ATTACHMENT_INTAKE_ENABLED', false),
    // Separate, default-off native loopback MIME delivery qualification.
    'external_delivery_enabled' => (bool) env('KMJ_MAIL_ATTACHMENT_EXTERNAL_DELIVERY_ENABLED', false),
];
