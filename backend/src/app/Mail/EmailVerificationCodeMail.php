<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class EmailVerificationCodeMail extends Mailable
{
    public function __construct(
        public readonly string $name,
        public readonly string $code,
        public readonly int $minutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Kode verifikasi Paiminstore');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.code',
            text: 'emails.code-text',
            with: [
                'title' => 'Kode verifikasi Paiminstore',
                'intro' => 'Masukkan kode ini di aplikasi untuk memverifikasi email kamu:',
                'ignore' => 'Kalau kamu tidak mendaftar di Paiminstore, abaikan email ini.',
            ],
        );
    }
}
