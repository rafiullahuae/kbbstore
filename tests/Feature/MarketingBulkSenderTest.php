<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Services\Mail\BulkSender;
use App\Services\Mail\MailConfigurator;
use App\Services\Marketing\CampaignSender;
use App\Services\Marketing\SendLimits;
use App\Services\SettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\MarketingFixtures as F;

/*
 * Growth & Marketing -> Marketing Emails -> Sender (the owner, 2 January 2027):
 *
 *   "we need proper seperate email sender system which will work with our
 *    marketing emails campaigns ... seperately from google work space, bcz we
 *    want to send bulk emails, so we will connect another email server."
 *
 * THE DEFECT IT ENDS. Every campaign left through the store mailer (Google
 * Workspace), capped at 6 a minute and 1,500 a day, with Google's From on
 * every message -- and a bulk send sharing a reputation with order email.
 *
 * MUTATIONS:
 *   - CampaignSender back on MailConfigurator::MAILER      -> "through the bulk server" red.
 *   - CampaignMail ignoring $fromAddress                    -> the From assertion red.
 *   - SendLimits without the bulk() branches                -> the limits test red.
 *   - BulkSender::forAdmin() returning the password         -> "never returns the password" red.
 *   - the marketing.email.sender rules removed              -> "owner only" red.
 */

/** The bulk sender, with an array transport so nothing leaves the test. */
class BsArraySender extends BulkSender
{
    public function mailerConfig(): array
    {
        // The real config, with the wire swapped for an array: From and Reply-To as shipped.
        return ['transport' => 'array'] + array_intersect_key(parent::mailerConfig(), ['from' => 1, 'reply_to' => 1]);
    }
}

beforeEach(function () {
    $s = app(SettingsService::class);
    $s->set('mail_address_dubai', 'Office 1, Dubai');
    $s->set('mail_transport', 'gmail');
    $s->set('mail_gmail_username', 'info@kbeautybliss.com');
    app(App\Services\Mail\MailCredentials::class)->put('gmail_password', 'abcdefghijklmnop');
    SettingsService::forgetMemo();
    app()->bind(BulkSender::class, BsArraySender::class);
    app('mail.manager');
    config(['mail.mailers.'.MailConfigurator::MAILER => ['transport' => 'array']]);
    app('mail.manager')->purge(MailConfigurator::MAILER);
});

function bsConnect(bool $on = true): void
{
    [$ok, $why] = app(BulkSender::class)->save([
        'enabled' => $on, 'preset' => 'brevo', 'username' => 'apikey-user', 'password' => 'S3cret-Key-123',
        'from_name' => 'K-Beauty Bliss', 'from_email' => 'news@mail.kbeautybliss.com', 'reply_to' => 'care@kbeautybliss.com',
        'rate' => 300, 'cap' => 50000,
    ]);
    expect($ok)->toBeTrue($why);
}

function bsSendOne(): void
{
    F::product('Zero Pore Pad', 79, ['brand_id' => F::brand('Medicube')->id, 'total_sales' => 50]);
    F::order(F::customer('aisha@example.com', ['first_name' => 'Aisha']), [['Medicube', 10000]]);
    $id = F::campaign('best-sellers', F::group('All '.uniqid(), []));
    [$ok, $why] = app(CampaignSender::class)->start($id);
    expect($ok)->toBeTrue($why);
    for ($i = 0; $i < 4; $i++) {
        app(CampaignSender::class)->step($id);
    }
}

function bsMessages(string $mailer): array
{
    try {
        return Mail::mailer($mailer)->getSymfonyTransport()->messages()->all();
    } catch (\Throwable) {
        return [];
    }
}

it('sends campaigns through the bulk server with its own From, Reply-To and Message-ID domain', function () {
    bsConnect();
    bsSendOne();

    expect(bsMessages(MailConfigurator::MAILER))->toHaveCount(0);
    $sent = bsMessages(BulkSender::MAILER);
    expect($sent)->toHaveCount(1);

    $m = $sent[0]->getOriginalMessage();
    expect($m->getFrom()[0]->getAddress())->toBe('news@mail.kbeautybliss.com')
        ->and($m->getReplyTo())->toHaveCount(1)
        ->and($m->getReplyTo()[0]->getAddress())->toBe('care@kbeautybliss.com')
        ->and((string) $m->getHeaders()->get('Message-ID')?->getBodyAsString())->toContain('@mail.kbeautybliss.com')
        ->and($m->getHeaders()->get('List-Unsubscribe-Post')?->getBodyAsString())->toBe('List-Unsubscribe=One-Click')
        ->and($m->getTextBody())->not->toBe('');
});

it('keeps the store mailer while the sender is off or half filled in', function () {
    bsConnect(false);
    bsSendOne();
    expect(bsMessages(MailConfigurator::MAILER))->toHaveCount(1)->and(bsMessages(BulkSender::MAILER))->toHaveCount(0);

    // On, but the password removed: not complete, so still the store mailer.
    app(BulkSender::class)->save(['enabled' => true, 'preset' => 'brevo', 'username' => 'u', 'from_email' => 'news@mail.kbeautybliss.com']);
    app(BulkSender::class)->forgetPassword();
    expect(app(BulkSender::class)->active())->toBeFalse()
        ->and(app(BulkSender::class)->mailer())->toBe(MailConfigurator::MAILER);
});

it('uses the bulk server\'s limits, none of Google\'s', function () {
    $limits = app(SendLimits::class);
    expect($limits->perMinute())->toBe(SendLimits::RATE_GOOGLE)->and($limits->gap())->toBe(SendLimits::GAP_GOOGLE);

    bsConnect();
    $limits = app(SendLimits::class);
    expect($limits->perMinute())->toBe(300)->and($limits->perDay())->toBe(50000)->and($limits->gap())->toBe(0);

    app(BulkSender::class)->save(['enabled' => true, 'preset' => 'brevo', 'username' => 'u', 'from_email' => 'news@mail.kbeautybliss.com', 'rate' => 99999, 'cap' => 9999999]);
    expect(app(BulkSender::class)->rate())->toBe(BulkSender::RATE_MAX)->and(app(BulkSender::class)->cap())->toBe(BulkSender::CAP_MAX);
});

it('stores the password encrypted and never returns it', function () {
    bsConnect();
    $raw = (string) DB::table('mail_credentials')->where('id', BulkSender::ROW)->value('config');
    expect($raw)->not->toContain('S3cret-Key-123')->not->toContain('news@mail');

    $owner = AdminUser::create(['name' => 'BS', 'email' => 'bs-'.uniqid().'@example.test', 'password' => 'secret-secret', 'role' => 'owner']);
    $json = $this->actingAs($owner, 'admin')->getJson('/admin-api/bulk-sender')->assertOk()->getContent();
    expect($json)->not->toContain('S3cret-Key-123')->toContain('"has_password":true');

    // A blank password box keeps the saved one.
    $this->postJson('/admin-api/bulk-sender', ['enabled' => true, 'preset' => 'brevo', 'username' => 'apikey-user', 'password' => '', 'from_email' => 'news@mail.kbeautybliss.com'])->assertOk();
    app(BulkSender::class)->forget();
    expect(app(BulkSender::class)->raw()['password'])->toBe('S3cret-Key-123');
});

it('refuses what is not valid and keeps only allowed values', function () {
    $owner = AdminUser::create(['name' => 'BS', 'email' => 'bs-'.uniqid().'@example.test', 'password' => 'secret-secret', 'role' => 'owner']);
    $this->actingAs($owner, 'admin');

    $this->postJson('/admin-api/bulk-sender', ['preset' => 'custom', 'host' => 'smtp.exa mple.com'])->assertStatus(422);
    $this->postJson('/admin-api/bulk-sender', ['from_email' => 'not-an-email'])->assertStatus(422);
    $this->postJson('/admin-api/bulk-sender', ['preset' => 'evil', 'encryption' => 'none', 'port' => 99999, 'dkim_selector' => '<x>', 'from_name' => '<b>Shop</b>', 'sneaky' => 'x'])->assertOk();

    $s = app(BulkSender::class);
    $s->forget();
    expect($s->preset())->toBe('custom')->and($s->encryption())->toBe('tls')->and($s->port())->toBe(587)
        ->and($s->raw())->not->toHaveKey('sneaky')->and($s->raw()['dkim_selector'])->toBe('')->and($s->fromName())->toBe('Shop');
});

it('is for the owner only, and never reachable signed out', function () {
    $this->getJson('/admin-api/bulk-sender')->assertUnauthorized();
    foreach (['manager', 'editor', 'support'] as $role) {
        $u = AdminUser::create(['name' => 'BS', 'email' => 'bs-'.$role.'-'.uniqid().'@example.test', 'password' => 'secret-secret', 'role' => $role]);
        $this->actingAs($u, 'admin')->getJson('/admin-api/bulk-sender')->assertForbidden();
        $this->actingAs($u, 'admin')->postJson('/admin-api/bulk-sender/test', [])->assertForbidden();
    }
});

it('reads the From domain\'s DNS and says exactly what to add', function () {
    $dns = new class extends BsArraySender
    {
        public array $txt = [];

        protected function txt(string $host): array { return $this->txt[$host] ?? []; }

        protected function cname(string $host): ?string { return $host === 's1._domainkey.mail.kbeautybliss.com' ? 's1.domainkey.brevo.com' : null; }

        protected function mx(string $domain): bool { return false; }

        protected function resolves(string $domain): bool { return $this->dnsUp; }

        public bool $dnsUp = true;
    };
    $dns->save(['preset' => 'brevo', 'username' => 'u', 'password' => 'p', 'from_email' => 'news@mail.kbeautybliss.com', 'dkim_selector' => 's1']);

    $rows = collect($dns->dnsReport()['records'])->keyBy('record');
    expect($rows['SPF']['status'])->toBe('missing')->and($rows['SPF']['fix'])->toContain('include:spf.brevo.com')
        ->and($rows['DKIM']['status'])->toBe('ok')
        ->and($rows['DMARC']['status'])->toBe('missing')
        ->and($rows['MX']['status'])->toBe('problem');

    $dns->txt = ['mail.kbeautybliss.com' => ['v=spf1 include:_spf.google.com ~all'], '_dmarc.kbeautybliss.com' => ['v=DMARC1; p=none']];
    $rows = collect($dns->dnsReport()['records'])->keyBy('record');
    expect($rows['SPF']['status'])->toBe('problem')->and($rows['DMARC']['status'])->toBe('ok')->and($rows['DMARC']['host'])->toBe('_dmarc.kbeautybliss.com');

    // No resolver at all: one honest "could not read", never four false "missing".
    $dns->dnsUp = false;
    $rows = $dns->dnsReport()['records'];
    expect($rows)->toHaveCount(1)->and($rows[0]['status'])->toBe('unknown');
});

it('tests the connection without sending, and hides the password in a refusal', function () {
    $s = new class extends BsArraySender
    {
        protected function transport(): \Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport
        {
            throw new \RuntimeException('Expected response code "235" but got code "535", with message "535 Authentication failed for S3cret-Key-123".');
        }
    };
    $s->save(['preset' => 'brevo', 'username' => 'u', 'password' => 'S3cret-Key-123', 'from_email' => 'news@mail.kbeautybliss.com']);
    $r = $s->testConnection();

    expect($r['ok'])->toBeFalse()->and($r['message'])->not->toContain('S3cret-Key-123')->toContain('username or password')
        ->and($s->forAdmin()['last_test']['ok'])->toBeFalse();
});

it('is a Marketing Emails tab, drawn once', function () {
    $app = (string) file_get_contents(resource_path('views/admin/app.blade.php'));
    $screen = (string) file_get_contents(resource_path('views/admin/partials/marketing-emails-screens.blade.php'));
    expect(substr_count($app, "@include('admin.partials.marketing-sender-screen')"))->toBe(1)
        ->and($screen)->toContain("['sender', 'Sender']")
        ->and(substr_count((string) file_get_contents(base_path('routes/web.php')), "require __DIR__.'/bulk-sender-admin.php';"))->toBe(1);
});
