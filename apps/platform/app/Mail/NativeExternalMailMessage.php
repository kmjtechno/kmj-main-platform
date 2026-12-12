<?php

declare(strict_types=1);

namespace App\Mail;

use App\Services\Mail\ExternalRecipientSet;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Original KMJ-branded plain text + escaped HTML.
 * All sender and recipient identities are derived from the server policy.
 */
final class NativeExternalMailMessage extends Mailable
{
    /** @param  list<array{name:string,mime:string,bytes:string}>  $verifiedFiles */
    public function __construct(
        public readonly string $heading,
        public readonly string $messageBody,
        public readonly string $senderAddress,
        private readonly ?ExternalRecipientSet $recipientSet = null,
        private readonly array $verifiedFiles = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address($this->senderAddress, 'KMJ TECHNO'),
            to: $this->recipientSet === null ? [] : [new Address($this->recipientSet->to)],
            cc: array_map(static fn (string $email): Address => new Address($email), $this->recipientSet->cc ?? []),
            bcc: array_map(static fn (string $email): Address => new Address($email), $this->recipientSet->bcc ?? []),
            subject: $this->heading,
        );
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return array_map(static fn (array $file): Attachment => Attachment::fromData(
            static fn (): string => $file['bytes'], $file['name'],
        )->withMime($file['mime']), $this->verifiedFiles);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.kmj-native-outgoing',
            text: 'emails.kmj-native-outgoing-text',
            with: [
                'heading' => $this->heading,
                'body' => $this->messageBody,
                'senderAddress' => $this->senderAddress,
            ],
        );
    }
}
