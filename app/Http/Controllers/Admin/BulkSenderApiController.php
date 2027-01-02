<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Mail\BulkSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/**
 * Growth & Marketing -> Marketing Emails -> Sender (routes/bulk-sender-admin.php,
 * capability marketing.email.sender: the owner only -- it holds a server
 * password). The password goes in and never comes back out.
 */
final class BulkSenderApiController extends Controller
{
    public function __construct(private BulkSender $bulk) {}

    public function show(): JsonResponse
    {
        return response()->json($this->payload());
    }

    public function save(Request $request): JsonResponse
    {
        [$ok, $message] = $this->bulk->save((array) $request->only(BulkSender::KEYS));

        return response()->json(['ok' => $ok, 'message' => $message] + $this->payload(), $ok ? 200 : 422);
    }

    public function forgetPassword(): JsonResponse
    {
        $this->bulk->forgetPassword();

        return response()->json(['ok' => true, 'message' => 'Password removed and the sender switched off.'] + $this->payload());
    }

    public function test(): JsonResponse
    {
        $result = $this->bulk->testConnection();
        $this->bulk->forget();

        return response()->json($result + $this->payload(), $result['ok'] ? 200 : 422);
    }

    public function testEmail(Request $request): JsonResponse
    {
        $to = strtolower(trim((string) $request->input('to', '')));

        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return response()->json(['ok' => false, 'message' => 'Type the address to send the test to.'], 422);
        }
        if (! $this->bulk->complete()) {
            return response()->json(['ok' => false, 'message' => 'Fill in first: '.implode(', ', $this->bulk->missing()).'.'], 422);
        }

        $began = hrtime(true);

        try {
            Mail::mailer($this->bulk->configure())->to($to)->send(new \App\Mail\BulkSenderTestMail($this->bulk->host()));
        } catch (\Throwable $e) {
            $msg = str_replace((string) ($this->bulk->raw()['password'] ?? "\0"), '••••', $e->getMessage());

            return response()->json(['ok' => false, 'message' => 'The server refused it: '.mb_substr(trim((string) preg_replace('/\s+/', ' ', $msg)), 0, 300)], 422);
        }

        return response()->json(['ok' => true, 'message' => 'Sent to '.$to.' in '.(int) ((hrtime(true) - $began) / 1e6).' ms. Check it arrived in the inbox, not spam.']);
    }

    public function dns(): JsonResponse
    {
        return response()->json($this->bulk->dnsReport());
    }

    private function payload(): array
    {
        $presets = [];
        foreach (BulkSender::PRESETS as $key => $p) {
            $presets[] = ['key' => $key, 'label' => $p['label'], 'host' => $p['host'], 'port' => $p['port'], 'enc' => $p['enc'], 'user' => $p['user']];
        }

        return [
            'sender' => $this->bulk->forAdmin(),
            'presets' => $presets,
            'regions' => BulkSender::SES_REGIONS,
            'limits' => ['rate_max' => BulkSender::RATE_MAX, 'cap_max' => BulkSender::CAP_MAX],
            'store_from' => (function () {
                try {
                    return app(\App\Services\Mail\MailSettings::class)->fromAddress();
                } catch (\Throwable) {
                    return '';
                }
            })(),
        ];
    }
}
