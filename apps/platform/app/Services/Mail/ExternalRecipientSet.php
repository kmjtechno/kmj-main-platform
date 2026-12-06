<?php

declare(strict_types=1);

namespace App\Services\Mail;

use Illuminate\Validation\ValidationException;

/**
 * Canonical, bounded outbound recipient set. Bcc is sender-private metadata,
 * never a visible recipient header or data for another mailbox.
 *
 * This value object does not authorize delivery or select a transport.
 */
final readonly class ExternalRecipientSet
{
    public const MAX_RECIPIENTS = 5;

    /**
     * @param  list<string>  $cc
     * @param  list<string>  $bcc
     */
    private function __construct(
        public string $to,
        public array $cc,
        public array $bcc,
    ) {}

    public static function normalizeAddress(string $raw): string
    {
        $email = strtolower(trim($raw));
        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || preg_match('/[\x00-\x20\x7F<>,;"]/', $email) === 1
            || preg_match('/[\x00-\x1F\x7F]/', $raw) === 1) {
            throw ValidationException::withMessages(['recipient_email' => 'Enter one valid email address without display names or separators.']);
        }

        return $email;
    }

    /**
     * @param  array<mixed>  $cc
     * @param  array<mixed>  $bcc
     */
    public static function fromAddresses(string $to, array $cc = [], array $bcc = []): self
    {
        if (! array_is_list($cc) || ! array_is_list($bcc)
            || 1 + count($cc) + count($bcc) > self::MAX_RECIPIENTS) {
            throw ValidationException::withMessages(['recipients' => 'Choose no more than five distinct external recipients.']);
        }

        $primary = self::normalizeAddress($to);
        $seen = [$primary => true];

        return new self($primary, self::normalizeList($cc, $seen), self::normalizeList($bcc, $seen));
    }

    /**
     * @param  list<mixed>  $values
     * @param  array<string, bool>  $seen
     * @return list<string>
     */
    private static function normalizeList(array $values, array &$seen): array
    {
        $result = [];
        foreach ($values as $value) {
            if (! is_string($value)) {
                throw ValidationException::withMessages(['recipients' => 'Every recipient must be a single email address.']);
            }
            $email = self::normalizeAddress($value);
            if (isset($seen[$email])) {
                throw ValidationException::withMessages(['recipients' => 'A recipient can appear only once across To, Cc and Bcc.']);
            }
            $seen[$email] = true;
            $result[] = $email;
        }

        return $result;
    }

    /** A canonical sender-private payload; null preserves legacy rows. */
    public function storedExtras(): ?string
    {
        if ($this->cc === [] && $this->bcc === []) {
            return null;
        }

        return json_encode(['cc' => $this->cc, 'bcc' => $this->bcc], JSON_THROW_ON_ERROR);
    }

    public static function fromStored(string $to, ?string $extras): self
    {
        if ($extras === null) {
            return self::fromAddresses($to);
        }

        if (strlen($extras) > 4096) {
            throw ValidationException::withMessages(['recipients' => 'Stored recipient metadata is invalid.']);
        }
        $decoded = json_decode($extras, true, 8, JSON_THROW_ON_ERROR);
        if (! is_array($decoded) || array_keys($decoded) !== ['cc', 'bcc']
            || ! is_array($decoded['cc']) || ! is_array($decoded['bcc'])) {
            throw ValidationException::withMessages(['recipients' => 'Stored recipient metadata is invalid.']);
        }

        $set = self::fromAddresses($to, $decoded['cc'], $decoded['bcc']);
        if ($set->storedExtras() !== $extras) {
            throw ValidationException::withMessages(['recipients' => 'Stored recipient metadata is not canonical.']);
        }

        return $set;
    }

    public function deliveryCount(): int
    {
        return 1 + count($this->cc) + count($this->bcc);
    }

    /** @return array{to:string,cc:list<string>} */
    public function visibleRecipients(): array
    {
        return ['to' => $this->to, 'cc' => $this->cc];
    }

    /** @return array{to:string,cc:list<string>,bcc:list<string>} */
    public function senderPrivateRecipients(): array
    {
        return ['to' => $this->to, 'cc' => $this->cc, 'bcc' => $this->bcc];
    }
}
