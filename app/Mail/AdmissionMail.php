<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Pemberitahuan PPDB. Hanya membawa teks jadi, karena dikirim setelah konteks sekolah selesai. */
class AdmissionMail extends Mailable
{
    public function __construct(
        public string $schoolName,
        public string $heading,
        public string $body,
        public string $registrationNumber,
        public ?string $note = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->heading} - {$this->schoolName}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.admission', with: ['text' => $this->body, 'url' => route('admission.index')]);
    }
}
