<?php

declare(strict_types=1);

return [
    // Deliberately disabled until owner-reviewed client proof integration,
    // signed qualification and protected deployment are independently verified.
    'enabled' => env('KMJ_OMNIDESK_DESKTOP_LINK_ENABLED', false),
];
