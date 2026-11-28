<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The plain text mails about the health evaluation and the follow-up discount (texts approved 28-11-2026). */
class HealthEvaluationMail extends Mailable
{
    public function __construct(
        public string $kind,
        public string $name,
        public string $horseName,
        public string $endDate,
        public string $deadline,
        public string $discountUntil,
        public string $discountPrice,
        public string $regularPrice,
    ) {}

    public function subjectLine(): string
    {
        $horse = $this->horseName;

        return match ($this->kind) {
            'open' => "Hoe nu verder met de gezondheid van {$horse}?",
            'reminder_5' => "Wat heeft {$horse} na EquiBoost nodig?",
            'reminder_6' => "Belangrijk: morgen sluit de gezondheidsevaluatie van {$horse}",
            'reminder_7' => "Vandaag sluit de gezondheidsevaluatie van {$horse}",
            'discount_5' => "Geef het herstelproces van {$horse} de tijd die nodig is",
            'discount_6' => "Nog één dag 20% korting op het vervolgtraject van {$horse}",
            'discount_7' => "Laatste dag: 20% korting op het vervolgtraject van {$horse}",
        };
    }

    /** The short push text that goes with the mail. */
    public function pushBody(): string
    {
        return str_starts_with($this->kind, 'discount')
            ? 'Bekijk je persoonlijke advies en het vervolgtraject in de app.'
            : 'Je vindt de gezondheidsevaluatie op het startscherm van de app.';
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine());
    }

    public function content(): Content
    {
        return new Content(text: 'mail.health-evaluation-text');
    }
}
