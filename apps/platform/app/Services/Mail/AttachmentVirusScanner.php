<?php

declare(strict_types=1);

namespace App\Services\Mail;

interface AttachmentVirusScanner
{
    /** @return 'clean'|'infected'|'unavailable'|'invalid' */
    public function scan(string $bytes): string;
}
