<?php

namespace App\Mail;

use App\Support\ProtocolEvaluation;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The plain text mails about the health evaluation and the follow-up discount. */
class HealthEvaluationMail extends Mailable
{
    public int $discountPercent = ProtocolEvaluation::FOLLOW_UP_DISCOUNT_PERCENT;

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
            'reminder_6' => "Heb je de gezondheidsevaluatie van {$horse} al ingevuld?",
            'reminder_7' => "Je gezondheidsevaluatie voor {$horse} staat klaar",
            'discount_5' => "Geef het herstelproces van {$horse} de tijd die nodig is",
            'discount_6' => "Nog één dag {$this->discountPercent}% korting op het vervolgtraject van {$horse}",
            'discount_7' => "Laatste dag: {$this->discountPercent}% korting op het vervolgtraject van {$horse}",
        };
    }

    /** The short push text that goes with the mail. */
    public function pushBody(): string
    {
        return str_starts_with($this->kind, 'discount')
            ? "Je vervolgkorting geldt tot en met {$this->discountUntil}. Bekijk je advies in de app."
            : "Vul de gezondheidsevaluatie uiterlijk {$this->deadline} in via het startscherm.";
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
