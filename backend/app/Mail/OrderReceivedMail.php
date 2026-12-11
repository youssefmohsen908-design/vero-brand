<?php

namespace App\Mail;

use App\Support\MailSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderReceivedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public \App\Models\Order $order)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(MailSettings::fromAddress(), MailSettings::fromName()),
            subject: __('mail.order_received_subject', ['number' => $this->order->order_number]),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.order-received', with: ['order' => $this->order]);
    }
}
