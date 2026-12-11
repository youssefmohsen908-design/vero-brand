<?php

namespace App\Mail;

use App\Support\MailSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AccountCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $code, public string $purpose)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(MailSettings::fromAddress(), MailSettings::fromName()),
            subject: __('mail.code_subject_' . $this->purpose),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.account-code', with: [
            'code' => $this->code,
            'purpose' => $this->purpose,
            'minutes' => (int) config('vero.email_code_minutes', 15),
        ]);
    }
}
