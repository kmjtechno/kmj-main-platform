<?php

declare(strict_types=1);

namespace App\Services\Mail;

use finfo;

/**
 * Inspect actual bytes, never trust browser MIME or a client pathname.
 * The initial conservative document/image policy excludes executable content,
 * SVG, HTML, archives and office containers until those formats are qualified.
 */
final class MailAttachmentPolicy
{
    public const MAX_FILES = 3;

    public const MAX_TOTAL_BYTES = 16 * 1024 * 1024;

    /**
     * @return array{name:string,mime:string,bytes:int,sha256:string}|null
     */
    public function inspect(string $name, string $content): ?array
    {
        $size = strlen($content);
        if ($size === 0 || $size > MailAttachmentScanner::MAX_BYTES
            || strlen($name) > 180 || trim($name) !== $name
            || preg_match('/\A[\p{L}\p{N}][\p{L}\p{N}\p{M} _().-]*\z/uD', $name) !== 1
            || str_ends_with($name, '.')) {
            return null;
        }

        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $allowed = match ($extension) {
            'pdf' => ['application/pdf'],
            'png' => ['image/png'],
            'jpg', 'jpeg' => ['image/jpeg'],
            'txt' => ['text/plain'],
            'csv' => ['text/plain', 'text/csv'],
            default => [],
        };
        if ($allowed === []) {
            return null;
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($content);
        if (! is_string($mime) || ! in_array($mime, $allowed, true)) {
            return null;
        }

        return [
            'name' => $name,
            'mime' => $mime,
            'bytes' => $size,
            'sha256' => hash('sha256', $content),
        ];
    }

    public function permitsBatch(int $count, int $bytes): bool
    {
        return $count >= 1 && $count <= self::MAX_FILES
            && $bytes >= $count && $bytes <= self::MAX_TOTAL_BYTES;
    }
}
