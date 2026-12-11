<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** رسالة رمز استعادة كلمة المرور */
class ResetCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $code, public string $name, public int $minutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "رمز استعادة كلمة المرور: {$this->code}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.reset-code');
    }
}
