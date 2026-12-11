<?php

namespace App\Mail;

use App\Support\MailSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class NewDeviceMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $lockUrl, public string $device, public string $ip, public string $time)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(MailSettings::fromAddress(), MailSettings::fromName()),
            subject: __('mail.new_device_subject'),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.new-device', with: [
            'lockUrl' => $this->lockUrl, 'device' => $this->device, 'ip' => $this->ip, 'time' => $this->time,
        ]);
    }
}
