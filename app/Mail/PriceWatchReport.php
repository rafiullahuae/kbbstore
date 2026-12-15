<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Prices Updates: the products whose supplier price, stock or seller changed since the previous report.
 * To the owner, so it lives with the back office's mail views (admin/mail/). Every value is printed escaped;
 * every link was checked against its platform's own host before it reached this mail (Scanners::safeLink).
 */
class PriceWatchReport extends Mailable
{
    /** @param list<array<string, mixed>> $rows */
    public function __construct(public array $rows, public bool $test = false) {}

    public function envelope(): Envelope
    {
        $n = count($this->rows);

        return new Envelope(subject: ($this->test ? '[Test] ' : '').'Prices Updates: '.($n === 0 ? 'no changes' : $n.' product'.($n === 1 ? '' : 's').' changed'));
    }

    public function content(): Content
    {
        return new Content(view: 'admin.mail.price-watch-report', text: 'admin.mail.price-watch-report-text', with: ['rows' => $this->rows, 'test' => $this->test]);
    }
}
