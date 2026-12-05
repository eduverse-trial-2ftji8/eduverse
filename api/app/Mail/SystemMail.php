<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * One mailable for every transactional message.
 *
 * The view name and the payload are chosen by NotificationMailer, which also
 * picks the locale so an Arabic user receives an Arabic email and an English
 * user receives an English one.
 */
class SystemMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $subjectLine,
        public string $viewName,
        public array $payload = [],
        public string $mailLocale = 'ar',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(
                (string) config('eduverse.mail.from_address', config('mail.from.address')),
                (string) config('eduverse.mail.from_name', config('mail.from.name')),
            ),
            subject: $this->subjectLine,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.'.$this->viewName,
            with: array_merge($this->payload, [
                'locale' => $this->mailLocale,
                'dir' => $this->mailLocale === 'ar' ? 'rtl' : 'ltr',
                'appName' => config('app.name', 'EDUVERSE'),
            ]),
        );
    }
}
