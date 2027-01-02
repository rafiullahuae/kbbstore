<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\HtmlString;

/** Marketing Emails -> Sender -> "Send a test email": a short real message through the bulk server. */
final class BulkSenderTestMail extends Mailable
{
    public function __construct(private string $server) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Test from your marketing sender');
    }

    public function content(): Content
    {
        $server = e($this->server);

        return new Content(
            htmlString: '<div style="font-family:Arial,sans-serif;font-size:15px;line-height:1.6;color:#2a2228;max-width:520px;margin:24px auto">'
                .'<p>Hello,</p><p>This test went out through <b>'.$server.'</b>, the server your marketing campaigns will use.</p>'
                .'<p>If it reached your inbox (not spam), the sender is ready.</p></div>',
            text: 'emails.marketing.campaign-text',
            with: ['plain' => new HtmlString("Hello,\n\nThis test went out through {$server}, the server your marketing campaigns will use.\n\nIf it reached your inbox (not spam), the sender is ready.")],
        );
    }
}
