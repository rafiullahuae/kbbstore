<?php

/**
 * Prices Updates (Lane PRICES): supplier prices on Noon, Amazon, Chemist Warehouse and Aster.
 *
 * Each case names the defect it guards and, where it is short, the mutation that turns it red.
 */

use App\Models\AdminUser;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Services\PriceWatch\CheckRunner;
use App\Services\PriceWatch\FetchRefused;
use App\Services\PriceWatch\Learning;
use App\Services\PriceWatch\Mailer;
use App\Services\PriceWatch\Platforms;
use App\Services\PriceWatch\PriceActions;
use App\Services\PriceWatch\PriceWatchSettings;
use App\Services\PriceWatch\Report;
use App\Services\PriceWatch\RunnerAuth;
use App\Services\PriceWatch\SafeFetcher;
use App\Services\PriceWatch\Scope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

beforeEach(function () {
    CheckRunner::$pause = 0;
    \App\Services\PriceWatch\Scanners::$retryPause = [0, 0];
    SafeFetcher::$resolver = fn (string $h) => ['93.184.216.34'];
    Http::preventStrayRequests();
    DB::table('price_watch_scope')->delete();
});

afterEach(function () {
    SafeFetcher::$resolver = null;
    CarbonImmutable::setTestNow();
    \Illuminate\Support\Carbon::setTestNow();
});

function pxwAdmin(string $role = 'owner'): AdminUser
{
    return AdminUser::create(['name' => 'PU '.$role, 'email' => 'pu-'.$role.'-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'), 'role' => $role]);
}

function pxwBrand(string $name = 'Puglow'): Brand
{
    return Brand::create(['name' => $name, 'slug' => Str::slug($name).'-'.Str::random(4)]);
}

function pxwProduct(Brand $b, array $extra = []): Product
{
    static $n = 0;
    $n++;

    return Product::create(array_merge(['slug' => 'pu-prod-'.$n.'-'.Str::random(4), 'name' => 'Pu Product '.$n, 'brand_id' => $b->id,
        'price' => 10000, 'status' => 'publish', 'is_visible' => 1, 'stock_status' => 'instock', 'type' => 'simple'], $extra));
}

function pxwWatch(string $kind, int $id): void
{
    DB::table('price_watch_scope')->insert(['kind' => $kind, 'ref_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
}

function pxwCheck(string $status = 'done', array $extra = []): int
{
    return DB::table('price_watch_checks')->insertGetId(array_merge(['trigger' => 'manual', 'status' => $status, 'total' => 1, 'processed' => 1,
        'started_at' => now(), 'heartbeat_at' => now(), 'finished_at' => $status === 'done' ? now() : null, 'created_at' => now(), 'updated_at' => now()], $extra));
}

function pxwObs(int $check, int $product, string $platform, array $o): void
{
    CheckRunner::record($check, $product, $platform, $o + ['found' => true, 'in_stock' => true]);
}

/** A page a person confirmed for a product: what every real observation is read from. */
function pxwLink(int $product, string $platform, bool $confirmed = true): void
{
    DB::table('price_watch_links')->insertOrIgnore(['product_id' => $product, 'platform' => $platform, 'url' => 'https://example.test/'.$platform.'/'.$product,
        'external_id' => $platform.$product, 'confirmed' => $confirmed, 'created_at' => now(), 'updated_at' => now()]);
}

function pxwSign(string $secret, string $action, string $body, ?int $ts = null, ?string $nonce = null): array
{
    $ts ??= time();
    $nonce ??= Str::random(24);

    return ['X-KBB-Timestamp' => (string) $ts, 'X-KBB-Nonce' => $nonce,
        'X-KBB-Signature' => hash_hmac('sha256', RunnerAuth::message((string) $ts, $nonce, 'POST', '/price-runner/v1/'.$action, $body), $secret)];
}

/* ------------------------------------------------------------------ the seller rule */

it('counts only the sellers the owner named, decided by the server from the name', function () {
    // The defect this guards: an Amazon listing "Sold by Amazon Seller Services" or a marketplace seller treated as
    // Amazon's own price. MUTATION: make eligible() a substring match and the second line is red.
    expect(Platforms::eligible('noon', 'noon'))->toBeTrue()
        ->and(Platforms::eligible('noon', 'Noon Seller Center'))->toBeFalse()
        ->and(Platforms::eligible('amazon', 'Amazon.ae'))->toBeTrue()
        ->and(Platforms::eligible('amazon', 'Esthetica'))->toBeTrue()
        ->and(Platforms::eligible('amazon', 'Amazon Seller Services'))->toBeFalse()
        ->and(Platforms::eligible('amazon', ''))->toBeFalse()
        ->and(Platforms::eligible('cw', null))->toBeTrue()
        ->and(Platforms::eligible('nope', 'noon'))->toBeFalse();
});

it('re-decides the seller rule on the server for a signed runner batch, whatever the Mac claims', function () {
    // The defect: trusting an `eligible` flag from the Mac. The schema refuses that key outright, and the stored row's
    // eligibility comes from the seller name alone.
    $secret = PriceWatchSettings::make()->rotateSecret();
    $b = pxwBrand();
    pxwWatch('brand', $b->id);
    $p = pxwProduct($b);
    DB::table('price_watch_links')->insert(['product_id' => $p->id, 'platform' => 'amazon', 'url' => 'https://www.amazon.ae/dp/B000000001', 'external_id' => 'B000000001', 'confirmed' => 1, 'created_at' => now(), 'updated_at' => now()]);

    $body = '{}';
    $start = $this->call('POST', '/price-runner/v1/start', [], [], [], array_merge(['CONTENT_TYPE' => 'application/json'], pxwServer(pxwSign($secret, 'start', $body))), $body)->assertOk()->json();
    expect($start['links'])->toHaveCount(1);

    $bad = json_encode(['check' => $start['check'], 'results' => [['product' => $p->id, 'platform' => 'amazon', 'found' => true, 'in_stock' => true, 'price_fils' => 5000, 'seller' => 'Cheap Shop', 'eligible' => true]]]);
    $this->call('POST', '/price-runner/v1/results', [], [], [], pxwServer(pxwSign($secret, 'results', $bad)), $bad)->assertStatus(422);

    $good = json_encode(['check' => $start['check'], 'results' => [['product' => $p->id, 'platform' => 'amazon', 'found' => true, 'in_stock' => true, 'price_fils' => 5000, 'seller' => 'Cheap Shop', 'url' => 'https://evil.example/x']]]);
    $this->call('POST', '/price-runner/v1/results', [], [], [], pxwServer(pxwSign($secret, 'results', $good)), $good)->assertOk();
    $row = DB::table('price_watch_observations')->where('check_id', $start['check'])->first();
    expect((bool) $row->eligible)->toBeFalse()->and($row->url)->toBeNull();
});

function pxwServer(array $headers): array
{
    $out = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
    foreach ($headers as $k => $v) {
        $out['HTTP_'.strtoupper(str_replace('-', '_', $k))] = $v;
    }

    return $out;
}

/* ------------------------------------------------------------------ HMAC */

it('refuses an unsigned, stale, replayed or tampered runner call with one answer', function () {
    // The defects: a replayed capture re-posting old prices; a request signed five minutes ago accepted; no secret
    // made yet meaning "anyone". MUTATION: drop useNonce() and the replay line returns 200.
    $body = '{}';
    $this->call('POST', '/price-runner/v1/start', [], [], [], pxwServer(pxwSign('x', 'start', $body)), $body)->assertStatus(401);   // no secret yet

    $secret = PriceWatchSettings::make()->rotateSecret();
    $this->call('POST', '/price-runner/v1/start', [], [], [], pxwServer([]), $body)->assertStatus(401)->assertExactJson(['error' => 'Not signed']);
    $this->call('POST', '/price-runner/v1/start', [], [], [], pxwServer(pxwSign($secret, 'start', $body, time() - 301)), $body)->assertStatus(401);
    $this->call('POST', '/price-runner/v1/start', [], [], [], pxwServer(pxwSign('wrong-secret', 'start', $body)), $body)->assertStatus(401);
    $h = pxwSign($secret, 'start', $body);
    $this->call('POST', '/price-runner/v1/start', [], [], [], pxwServer($h), '{"x":1}')->assertStatus(401);   // body changed
    $this->call('POST', '/price-runner/v1/start', [], [], [], pxwServer($h), $body)->assertOk();
    $this->call('POST', '/price-runner/v1/start', [], [], [], pxwServer($h), $body)->assertStatus(401);       // replay
    // signed for another action
    $x = pxwSign($secret, 'finish', $body);
    $this->call('POST', '/price-runner/v1/start', [], [], [], pxwServer($x), $body)->assertStatus(401);
});

it('stores the runner secret encrypted, never in the autoloaded settings map', function () {
    $s = PriceWatchSettings::make()->rotateSecret();
    $raw = DB::table('settings')->where('key', PriceWatchSettings::SECRET_KEY)->first();
    expect($raw)->not->toBeNull()->and((string) $raw->value)->not->toContain($s)->and(PriceWatchSettings::make()->secret())->toBe($s);
});

/* ------------------------------------------------------------------ SSRF */

it('fetches only https pages on the platform\'s own hosts, at public addresses, with no redirects', function () {
    // The defect: a link pointing the server at 169.254.169.254 (cloud metadata) or a private host, or a redirect
    // out of the allowlist. MUTATION: drop the isPublic() check and the metadata line does not throw.
    $refused = function (string $platform, string $url) {
        try {
            SafeFetcher::get($platform, $url);
        } catch (FetchRefused) {
            return true;
        }

        return false;
    };
    expect($refused('cw', 'http://www.chemistwarehouse.ae/products/x.js'))->toBeTrue()
        ->and($refused('cw', 'https://evil.example/products/x.js'))->toBeTrue()
        ->and($refused('cw', 'https://www.chemistwarehouse.ae:8443/x'))->toBeTrue()
        ->and($refused('cw', 'https://user:pw@www.chemistwarehouse.ae/x'))->toBeTrue()
        ->and($refused('noon', 'https://www.chemistwarehouse.ae/x'))->toBeTrue();

    foreach (['169.254.169.254', '127.0.0.1', '10.0.0.5', '192.168.1.1', '172.16.0.1', '100.64.0.1', '::1', 'fd00::1'] as $ip) {
        SafeFetcher::$resolver = fn () => [$ip];
        expect($refused('cw', 'https://www.chemistwarehouse.ae/products/x.js'))->toBeTrue();
    }

    SafeFetcher::$resolver = fn () => ['93.184.216.34'];
    Http::fake(['*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/'])]);
    expect($refused('cw', 'https://www.chemistwarehouse.ae/products/x.js'))->toBeTrue();
});

it('keeps and prints only links on the platform\'s own host', function () {
    expect(\App\Services\PriceWatch\Scanners::safeLink('noon', 'https://www.noon.com/uae-en/x/N123/p/'))->not->toBeNull()
        ->and(\App\Services\PriceWatch\Scanners::safeLink('noon', 'javascript:alert(1)'))->toBeNull()
        ->and(\App\Services\PriceWatch\Scanners::safeLink('noon', 'https://www.noon.com.evil.io/x'))->toBeNull()
        ->and(\App\Services\PriceWatch\Scanners::safeLink('amazon', 'https://www.noon.com/x'))->toBeNull();
});

/* ------------------------------------------------------------------ change detection */

it('detects price up, price down, gone, back and a seller change against the previous report', function () {
    // The defect the owner described: "this product was not available, but now it's available; the price was high,
    // but now it's low". MUTATION: compare against the FIRST observation instead of the previous one and the
    // third-check case is red.
    $b = pxwBrand();
    pxwWatch('brand', $b->id);
    $up = pxwProduct($b);
    $down = pxwProduct($b);
    $gone = pxwProduct($b);
    $back = pxwProduct($b);
    $seller = pxwProduct($b);
    foreach ([[$up, 'cw'], [$down, 'cw'], [$gone, 'aster'], [$back, 'aster'], [$seller, 'noon']] as [$x, $k]) {
        pxwLink($x->id, $k);
    }
    $c1 = pxwCheck();
    pxwObs($c1, $up->id, 'cw', ['price_fils' => 5000]);
    pxwObs($c1, $down->id, 'cw', ['price_fils' => 5000]);
    pxwObs($c1, $gone->id, 'aster', ['price_fils' => 5000]);
    pxwObs($c1, $back->id, 'aster', ['price_fils' => 5000, 'in_stock' => false]);
    pxwObs($c1, $seller->id, 'noon', ['price_fils' => 5000, 'seller' => 'noon']);
    $c2 = pxwCheck();
    pxwObs($c2, $up->id, 'cw', ['price_fils' => 6000]);
    pxwObs($c2, $down->id, 'cw', ['price_fils' => 4000]);
    pxwObs($c2, $gone->id, 'aster', ['found' => false, 'in_stock' => null]);
    pxwObs($c2, $back->id, 'aster', ['price_fils' => 5500]);
    pxwObs($c2, $seller->id, 'noon', ['price_fils' => 5000, 'seller' => 'Other Seller']);

    $by = collect(Report::build()['products'])->keyBy('id');
    expect(array_column($by[$up->id]['changes'], 'type'))->toBe(['up'])
        ->and($by[$up->id]['platforms']['cw']['prev_price'])->toBe(5000)
        ->and(array_column($by[$down->id]['changes'], 'type'))->toBe(['down'])
        ->and(array_column($by[$gone->id]['changes'], 'type'))->toBe(['gone'])
        ->and(array_column($by[$back->id]['changes'], 'type'))->toBe(['back'])
        ->and(array_column($by[$seller->id]['changes'], 'type'))->toBe(['gone', 'seller']);

    // a third check, same as the second: nothing changed any more
    $c3 = pxwCheck();
    pxwObs($c3, $up->id, 'cw', ['price_fils' => 6000]);
    $by = collect(Report::build()['products'])->keyBy('id');
    expect($by[$up->id]['changes'])->toBe([])->and($by[$up->id]['platforms']['cw']['prev_price'])->toBe(6000);
});

it('never reports a change from a page it could not read', function () {
    $b = pxwBrand();
    pxwWatch('brand', $b->id);
    $p = pxwProduct($b);
    pxwObs(pxwCheck(), $p->id, 'cw', ['price_fils' => 5000]);
    pxwObs(pxwCheck(), $p->id, 'cw', ['found' => false, 'error' => 'the site did not answer']);
    expect(collect(Report::build()['products'])->first()['changes'])->toBe([]);
});

it('does not use a suggested, unconfirmed match as the buy price', function () {
    $b = pxwBrand();
    pxwWatch('brand', $b->id);
    $p = pxwProduct($b);
    DB::table('price_watch_links')->insert(['product_id' => $p->id, 'platform' => 'cw', 'url' => 'https://www.chemistwarehouse.ae/products/x', 'external_id' => 'x', 'confirmed' => 0, 'created_at' => now(), 'updated_at' => now()]);
    pxwObs(pxwCheck(), $p->id, 'cw', ['price_fils' => 100]);
    $row = collect(Report::build()['products'])->first();
    expect($row['platforms']['cw']['buyable'])->toBeFalse()->and($row['best'])->toBeNull();
});

/* ------------------------------------------------------------------ email */

it('sends no email when nothing changed, and lists only changed products worst first when something did', function () {
    // The defect: an email every Monday and Thursday saying nothing. MUTATION: drop the skip test and the first
    // assertNothingSent is red.
    Mail::fake();
    DB::table('settings')->updateOrInsert(['key' => 'mail_merchant_address'], ['value' => 'shop@example.com']);
    \App\Models\Setting::flushMap();
    \App\Services\SettingsService::forgetMemo();
    $b = pxwBrand();
    pxwWatch('brand', $b->id);
    $p = pxwProduct($b, ['name' => 'Down one']);
    $q = pxwProduct($b, ['name' => 'Gone one']);
    pxwLink($p->id, 'cw');
    pxwLink($q->id, 'cw');
    $c1 = pxwCheck();
    pxwObs($c1, $p->id, 'cw', ['price_fils' => 5000]);
    pxwObs($c1, $q->id, 'cw', ['price_fils' => 5000]);
    $c2 = pxwCheck();
    pxwObs($c2, $p->id, 'cw', ['price_fils' => 5000]);
    pxwObs($c2, $q->id, 'cw', ['price_fils' => 5000]);
    expect(Mailer::afterCheck($c2, Report::build()))->toBe('skipped');
    Mail::assertNothingSent();

    $c3 = pxwCheck();
    pxwObs($c3, $p->id, 'cw', ['price_fils' => 4000]);
    pxwObs($c3, $q->id, 'cw', ['found' => false]);
    expect(Mailer::afterCheck($c3, Report::build()))->toBe('sent');
    Mail::assertSent(\App\Mail\PriceWatchReport::class, function ($m) use ($q, $p) {
        return $m->hasTo('shop@example.com') && count($m->rows) === 2 && $m->rows[0]['id'] === $q->id && $m->rows[1]['id'] === $p->id;
    });
    expect(DB::table('price_watch_checks')->where('id', $c3)->value('mailed_at'))->not->toBeNull();
});

/* ------------------------------------------------------------------ schedule */

it('is due on Monday and Thursday at 07:30 UAE time by default, once a day', function () {
    // The owner: "by default keep bi weekly. Monday morning and Thursday morning". MUTATION: ship prices_auto '0'
    // and the first line is red.
    $at = fn (string $local) => CarbonImmutable::parse($local, 'Asia/Dubai');
    expect(CheckRunner::due($at('2026-12-14 07:30')))->toBeTrue()      // Monday
        ->and(CheckRunner::due($at('2026-12-14 07:29')))->toBeFalse()
        ->and(CheckRunner::due($at('2026-12-15 08:00')))->toBeFalse()   // Tuesday
        ->and(CheckRunner::due($at('2026-12-17 09:00')))->toBeTrue()    // Thursday, later is fine
        ->and(CheckRunner::due($at('2026-12-19 08:00')))->toBeFalse();  // Saturday

    \Illuminate\Support\Carbon::setTestNow($at('2026-12-14 07:31')->utc());
    pxwCheck('done', ['trigger' => 'scheduled', 'created_at' => now()]);
    expect(CheckRunner::due($at('2026-12-14 09:00')))->toBeFalse();    // already ran today

    PriceWatchSettings::make()->save(['frequency' => 'weekly']);
    expect(CheckRunner::due($at('2026-12-17 09:00')))->toBeFalse();
    PriceWatchSettings::make()->save(['auto' => false]);
    expect(CheckRunner::due($at('2026-12-21 09:00')))->toBeFalse()->and(CheckRunner::nextScheduled())->toBeNull();
});

it('ships automatic checks ON, twice a week at 07:30', function () {
    expect(PriceWatchSettings::make()->values())->toMatchArray(['auto' => true, 'frequency' => 'twice_weekly', 'time' => '07:30', 'email_on' => true, 'email_skip_empty' => true]);
});

it('registers the minute tick in the scheduler', function () {
    $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->filter(fn ($e) => str_contains((string) $e->command, 'kbb:prices-run'));
    expect($events)->toHaveCount(1)->and($events->first()->expression)->toBe('* * * * *');
});

/* ------------------------------------------------------------------ the lock, progress, stall */

it('refuses a second start while a check runs, with a sentence that says what is running', function () {
    // The defect: two runs reading the same sites at once, or a Start button that did nothing. MUTATION: drop the
    // active() check in start() and the second start returns ok.
    $b = pxwBrand();
    pxwWatch('brand', $b->id);
    pxwProduct($b);
    pxwProduct($b);
    $first = CheckRunner::start('manual');
    expect($first['ok'])->toBeTrue();
    DB::table('price_watch_checks')->where('id', $first['check']['id'])->update(['status' => 'running', 'processed' => 1, 'started_at' => now()]);
    $second = CheckRunner::start('manual');
    expect($second['ok'])->toBeFalse()
        ->and($second['message'])->toContain('A check is already running')->toContain('1 of 2 products done');

    $owner = pxwAdmin();
    $this->actingAs($owner, 'admin')->postJson('/admin-api/prices-updates/run')->assertStatus(409)->assertJsonPath('ok', false);

    // the short start lock: held by someone else -> refused, nothing inserted
    DB::table('price_watch_checks')->delete();
    $l = Cache::lock('price-watch:start', 10);
    $l->get();
    expect(CheckRunner::start('manual')['ok'])->toBeFalse()->and(DB::table('price_watch_checks')->count())->toBe(0);
    $l->release();
});

it('works out the percentage from processed and total, and never past 100', function () {
    expect(CheckRunner::percent(0, 0))->toBe(0)->and(CheckRunner::percent(12, 35))->toBe(34)
        ->and(CheckRunner::percent(35, 35))->toBe(100)->and(CheckRunner::percent(50, 35))->toBe(100);
    $row = CheckRunner::publicRow((object) ['id' => 1, 'trigger' => 'manual', 'status' => 'running', 'total' => 35, 'processed' => 12, 'current_platform' => 'aster',
        'found' => 0, 'changes' => 0, 'error' => null, 'started_at' => now()->toDateTimeString(), 'created_at' => now()->toDateTimeString(), 'finished_at' => null]);
    expect($row['percent'])->toBe(34)->and($row['platform'])->toBe('Aster');
});

it('marks a run with no heartbeat for 10 minutes failed, and a new start then works', function () {
    // The defect: a worker killed mid-run leaves "Check in progress" for ever and the Start button grey for ever.
    $b = pxwBrand();
    pxwWatch('brand', $b->id);
    pxwProduct($b);
    $id = pxwCheck('running', ['heartbeat_at' => now()->subMinutes(11), 'finished_at' => null]);
    expect(CheckRunner::start('manual')['ok'])->toBeTrue();
    $row = DB::table('price_watch_checks')->find($id);
    expect($row->status)->toBe('failed')->and($row->error)->toContain('no progress for 10 minutes');
});

it('runs a check product by product, storing progress, and the scheduler minute finishes it', function () {
    Mail::fake();
    $b = pxwBrand('Glowx');
    pxwWatch('brand', $b->id);
    $p = pxwProduct($b, ['name' => 'Glowx Toner 150ml']);
    DB::table('price_watch_links')->insert([
        ['product_id' => $p->id, 'platform' => 'cw', 'url' => 'https://www.chemistwarehouse.ae/products/glowx-toner', 'external_id' => 'glowx-toner', 'confirmed' => 1, 'created_at' => now(), 'updated_at' => now()],
        ['product_id' => $p->id, 'platform' => 'aster', 'url' => 'https://www.myaster.com/en/online-pharmacy/p/glowx-toner/123456', 'external_id' => '123456', 'confirmed' => 1, 'created_at' => now(), 'updated_at' => now()],
    ]);
    Http::fake([
        'www.chemistwarehouse.ae/*' => Http::response(['available' => true, 'price' => 4500, 'compare_at_price' => 5000]),
        'api.myaster.com/*' => Http::response([['sku' => '123456', 'variants' => [['priceWithTax' => 47.5, 'ogPriceWithTax' => 50, 'deliveryPromise' => ['isOutOfStock' => false, 'availableStock' => 3]]]]]),
    ]);
    $s = CheckRunner::start('manual');
    CheckRunner::work();
    $c = DB::table('price_watch_checks')->find($s['check']['id']);
    expect($c->status)->toBe('done')->and((int) $c->processed)->toBe(1)->and((int) $c->found)->toBe(2);
    $obs = DB::table('price_watch_observations')->where('check_id', $c->id)->get()->keyBy('platform');
    expect((int) $obs['cw']->price_fils)->toBe(4500)->and((int) $obs['aster']->price_fils)->toBe(4750);
});

/* ------------------------------------------------------------------ the status endpoint and capabilities */

it('returns only allowlisted fields from the status endpoint, and refuses roles without prices.view', function () {
    $b = pxwBrand();
    pxwWatch('brand', $b->id);
    pxwProduct($b);
    pxwCheck('running', ['started_by' => 99, 'product_ids' => json_encode([1, 2]), 'finished_at' => null]);
    $this->getJson('/admin-api/prices-updates/status')->assertStatus(401);
    $j = $this->actingAs(pxwAdmin('manager'), 'admin')->getJson('/admin-api/prices-updates/status')->assertOk()->json();
    expect(array_keys($j['active']))->toBe(['id', 'trigger', 'status', 'total', 'processed', 'percent', 'platform', 'found', 'changes', 'error', 'started_at', 'finished_at', 'message']);
    foreach (['support', 'editor'] as $role) {
        $who = pxwAdmin($role);
        expect($this->actingAs($who, 'admin')->getJson('/admin-api/prices-updates/status')->status())->toBe(403)
            ->and($this->actingAs($who, 'admin')->getJson('/admin-api/prices-updates')->status())->toBe(403)
            ->and($this->actingAs($who, 'admin')->postJson('/admin-api/prices-updates/run')->status())->toBe(403)
            ->and($this->actingAs($who, 'admin')->postJson('/admin-api/prices-updates/actions', ['op' => 'out_of_stock', 'ids' => [1]])->status())->toBe(403);
    }
    // the runner key is the owner's alone
    expect($this->actingAs(pxwAdmin('manager'), 'admin')->postJson('/admin-api/prices-updates/runner-secret')->status())->toBe(403)
        ->and($this->actingAs(pxwAdmin('owner'), 'admin')->postJson('/admin-api/prices-updates/runner-secret')->status())->toBe(200);
});

it('maps every Prices Updates path to its own capability, failing closed', function () {
    $f = fn ($m, $p) => \App\Support\AdminCapabilities::forPath($m, $p);
    expect($f('GET', 'admin-api/prices-updates'))->toBe('prices.view')
        ->and($f('GET', 'admin-api/prices-updates/status'))->toBe('prices.view')
        ->and($f('POST', 'admin-api/prices-updates/run'))->toBe('prices.manage')
        ->and($f('POST', 'admin-api/prices-updates/actions'))->toBe('prices.manage')
        ->and($f('POST', 'admin-api/prices-updates/runner-secret'))->toBe('prices.secret')
        ->and($f('DELETE', 'admin-api/prices-updates'))->toBeNull();
});

it('mounts each route file exactly once', function () {
    $web = file_get_contents(base_path('routes/web.php'));
    expect(substr_count($web, "require __DIR__.'/prices-updates-admin.php';"))->toBe(1)
        ->and(substr_count($web, "require __DIR__.'/price-runner.php';"))->toBe(1);
    $app = file_get_contents(resource_path('views/admin/app.blade.php'));
    expect(substr_count($app, "@include('admin.partials.prices-updates-screen')"))->toBe(1);
});

it('polls only while a run is active and stops when another screen is on show', function () {
    // The landmine: a late answer painting over another screen (marketing-emails 2.60.488). The guard and the stop
    // conditions are in the partial; this pins that they stay.
    $js = file_get_contents(resource_path('views/admin/partials/prices-updates-screen.blade.php'));
    expect($js)->toContain("function ours() { var c = document.querySelector('#content'); return !!c && (!c.firstElementChild || !!c.querySelector('[data-pu]')); }")
        ->and($js)->toContain("if (data.report.checks.active) { macPolls = 0; pollT = setTimeout(poll, 2000); return; }")
        // waiting on the Mac: every 15 s, and never more than 40 times (10 minutes) per visit -- a Mac left shut
        // must not keep this page asking for ever. MUTATION: drop "macPolls < 40" and this is red.
        ->and($js)->toContain("if ((macBusy() || m.waiting) && macPolls < 40) { macPolls++; pollT = setTimeout(poll, 15000); }")
        ->and($js)->toContain("if (!ours() || !screen || !document.querySelector('[data-pu]')) return;")
        ->and($js)->toContain('pollT = setTimeout(poll, 2000)')
        ->and($js)->not->toContain('setInterval')
        ->and($js)->not->toContain('getBoundingClientRect')
        ->and($js)->not->toContain('offsetWidth')
        ->and($js)->toContain('width:calc(var(--p,0) * 1%)');
});

/* ------------------------------------------------------------------ bulk bounds and undo */

it('bounds bulk actions and refuses products that are not being watched', function () {
    $b = pxwBrand();
    pxwWatch('brand', $b->id);
    $p = pxwProduct($b);
    $other = pxwProduct(pxwBrand('Elsewhere'));
    $admin = pxwAdmin();
    expect(PriceActions::apply(['op' => 'increase', 'mode' => 'pct', 'value' => 91, 'ids' => [$p->id]], $admin)['ok'])->toBeFalse()
        ->and(PriceActions::apply(['op' => 'increase', 'mode' => 'pct', 'value' => 0, 'ids' => [$p->id]], $admin)['ok'])->toBeFalse()
        ->and(PriceActions::apply(['op' => 'increase', 'mode' => 'aed', 'value' => 5001, 'ids' => [$p->id]], $admin)['ok'])->toBeFalse()
        ->and(PriceActions::apply(['op' => 'drop_table', 'ids' => [$p->id]], $admin)['ok'])->toBeFalse()
        ->and(PriceActions::apply(['op' => 'out_of_stock', 'ids' => range(1, 501)], $admin)['message'])->toContain('At most 500');
    $r = PriceActions::apply(['op' => 'decrease', 'mode' => 'aed', 'value' => 200, 'ids' => [$p->id, $other->id]], $admin);
    expect($r['ok'])->toBeFalse()->and(collect($r['skipped'])->pluck('id')->all())->toBe([$p->id, $other->id]);   // AED 100 - 200 <= 0; not watched
    expect((int) Product::find($p->id)->price)->toBe(10000)->and((int) Product::find($other->id)->price)->toBe(10000);
});

it('applies a percentage through the product editor, rounds to whole dirhams, and undoes it', function () {
    // The defects: a 5% rise writing AED 105.35 (the editor refuses fils on a change; the action must round first);
    // an undo overwriting a price someone changed since. MUTATION: drop the snapshot comparison in undo() and the
    // last product is put back over the person's edit.
    $b = pxwBrand();
    pxwWatch('brand', $b->id);
    $a = pxwProduct($b, ['price' => 10030]);
    $s = pxwProduct($b, ['price' => 12000, 'sale_price' => 9900]);
    $later = pxwProduct($b, ['price' => 5000]);
    $admin = pxwAdmin();
    $r = PriceActions::apply(['op' => 'increase', 'mode' => 'pct', 'value' => 5, 'rounding' => 'whole', 'target' => 'selling', 'ids' => [$a->id, $s->id, $later->id]], $admin);
    expect($r['done'])->toBe(3);
    expect((int) Product::find($a->id)->price)->toBe(10500)              // 105.315 -> 105
        ->and((int) Product::find($s->id)->price)->toBe(12000)           // selling = the sale price
        ->and((int) Product::find($s->id)->sale_price)->toBe(10400)      // 103.95 -> 104
        ->and((int) Product::find($later->id)->price)->toBe(5300);       // 52.5 -> 53 (half up)
    expect(DB::table('price_change_log')->where('batch', $r['batch'])->count())->toBe(3);

    Product::whereKey($later->id)->update(['price' => 6000]);   // somebody edits it afterwards
    $u = PriceActions::undo($r['batch'], $admin);
    expect($u['restored'])->toBe(2)->and($u['kept'])->toBe(1)
        ->and((int) Product::find($a->id)->price)->toBe(10030)
        ->and((int) Product::find($s->id)->sale_price)->toBe(9900)
        ->and((int) Product::find($later->id)->price)->toBe(6000);
    expect(PriceActions::undo($r['batch'], $admin)['ok'])->toBeFalse();   // twice is nothing
});

it('rounds to a price ending in 9 when asked, and marks out of stock with undo', function () {
    expect(PriceActions::round(10531, 'nine'))->toBe(10900)->and(PriceActions::round(10200, 'nine'))->toBe(9900)
        ->and(PriceActions::round(300, 'nine'))->toBe(900)->and(PriceActions::round(-100, 'whole'))->toBeNull();
    $b = pxwBrand();
    pxwWatch('brand', $b->id);
    $p = pxwProduct($b);
    $r = PriceActions::apply(['op' => 'out_of_stock', 'ids' => [$p->id]], pxwAdmin());
    expect(Product::find($p->id)->stock_status)->toBe('outofstock');
    PriceActions::undo($r['batch'], pxwAdmin());
    expect(Product::find($p->id)->stock_status)->toBe('instock');
});

it('saves the regular and sale price exactly as typed by hand, the default way to change a price, with undo', function () {
    // 16 Dec 2026: "by default price change i want manual to edit sale and regular price". MUTATION: drop the
    // sale-below-regular check in typed() and the third product saves a sale above its price -- red.
    $b = pxwBrand();
    pxwWatch('brand', $b->id);
    $a = pxwProduct($b, ['price' => 10000]);
    $s = pxwProduct($b, ['price' => 12000, 'sale_price' => 9900]);
    $bad = pxwProduct($b, ['price' => 5000]);
    $same = pxwProduct($b, ['price' => 7000]);
    $admin = pxwAdmin();
    $r = PriceActions::apply(['op' => 'set', 'ids' => [$a->id, $s->id, $bad->id, $same->id], 'prices' => [
        $a->id => ['regular' => '110', 'sale' => '95'],
        $s->id => ['regular' => '120', 'sale' => ''],          // sale removed
        $bad->id => ['regular' => '50', 'sale' => '60'],
        $same->id => ['regular' => '70', 'sale' => ''],        // unchanged: nothing saved, nothing logged
    ]], $admin);
    expect($r['done'])->toBe(2)->and($r['skipped'])->toHaveCount(1)->and($r['skipped'][0]['why'])->toContain('below the regular');
    expect((int) Product::find($a->id)->price)->toBe(11000)->and((int) Product::find($a->id)->sale_price)->toBe(9500)
        ->and(Product::find($s->id)->sale_price)->toBeNull()->and((int) Product::find($bad->id)->price)->toBe(5000);
    expect(PriceActions::apply(['op' => 'set', 'ids' => [$a->id], 'prices' => [$a->id => ['regular' => 'AED 9', 'sale' => '']]], $admin)['ok'])->toBeFalse()
        ->and(PriceActions::apply(['op' => 'set', 'ids' => [$a->id], 'prices' => [$a->id => ['regular' => '0', 'sale' => '']]], $admin)['ok'])->toBeFalse();
    PriceActions::undo($r['batch'], $admin);
    expect((int) Product::find($a->id)->price)->toBe(10000)->and(Product::find($a->id)->sale_price)->toBeNull()
        ->and((int) Product::find($s->id)->sale_price)->toBe(9900);

    // the admin screen opens on "Type the prices"; the formula is the second choice
    $v = file_get_contents(resource_path('views/admin/partials/prices-updates-screen.blade.php'));
    expect($v)->toContain("var bulk = { kind: 'manual'")->and($v)->toContain("['manual', 'Type the prices'], ['formula', 'By formula']");
    // ... and opens in place, under the product clicked, never as a bar stuck to the bottom of the screen
    expect($v)->toContain("if (at === p.id) body += '<tr class=\"pu-edr\">")->and($v)->not->toMatch('/\.pu-bulk\{[^}]*position:sticky/');
    // every icon in a row says what it does on hover, in one line, drawn by CSS and never in the way of a click
    expect($v)->toContain("'edit', 'Edit price', 'Edit the regular and sale price')")->and($v)->toContain("'no', 'Wrong match', 'Not the same product: drop this page')")
        ->and($v)->toContain('data-tip="Open this product on ')->and($v)->toMatch('/\[data-tip\]:hover::after\{content:attr\(data-tip\);[^}]*pointer-events:none/');
    // the row's icons sit on one line at every width
    expect($v)->toContain('[data-pu] .pu-t td .pu-ca{flex-wrap:nowrap;gap:3px}')->and($v)->toContain("'ok', 'Confirm', 'This link is correct (no price is changed)')");
    // ... with a red cross that closes it without saving
    expect($v)->toContain('<button type="button" class="pu-close" data-pu-clear title="Close without saving"');
    // ... with the rest of the screen faded a little while it is open, the edited row and the panel left as they are
    expect($v)->toContain('[data-pu]:has(tr.pu-edr) .pu-t tbody>tr:not(.sel):not(.pu-edr){opacity:.55;filter:blur(.8px)');
    expect(file_get_contents(resource_path('js/owner-app/prices.js')))->toContain("const st = { kind: 'manual'");
});

it('tries a page the site was slow or busy on again before calling it unreadable', function () {
    // 16 Dec 2026: an Aster eye patch showed "Could not read the page this time" while Aster answered it a moment
    // later with AED 67.75 in stock. MUTATION: set $retryPause to [] and this is an error -- red.
    Http::fake(['api.myaster.com/*' => Http::sequence()->push('', 503)->push([['sku' => '1065794', 'variants' => [['priceWithTax' => 67.75, 'ogPriceWithTax' => 135.5, 'deliveryPromise' => ['isOutOfStock' => false, 'availableStock' => 529]]]]])]);
    $r = \App\Services\PriceWatch\Scanners::scan('aster', ['url' => 'https://www.myaster.com/en/online-pharmacy/p/abib-jericho-rose-jelly-collagen-eye-patches-pack-of-60s/1065794', 'external_id' => '1065794']);
    expect($r['error'])->toBeNull()->and($r['price_fils'])->toBe(6775)->and($r['in_stock'])->toBeTrue();
    // a final answer is not retried: a bad id never reaches the network
    expect(\App\Services\PriceWatch\Scanners::scan('aster', ['url' => 'x', 'external_id' => 'abc'])['error'])->toBe('bad SKU');
});

it('only records that a link is right when Confirm is pressed, and never changes a price on the shop', function () {
    // 16 Dec 2026: "the green confirm button ... is only to inform the system that we confirmed that the link is fully
    // accurate". MUTATION: run a price action from link() and the product's price or the change log moves -- red.
    $b = pxwBrand();
    pxwWatch('brand', $b->id);
    $p = pxwProduct($b, ['price' => 12000, 'sale_price' => 9900]);
    DB::table('price_watch_links')->insert(['product_id' => $p->id, 'platform' => 'noon', 'url' => 'https://www.noon.com/uae-en/x/N70012345V/p/',
        'external_id' => 'N70012345V', 'confirmed' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $this->actingAs(pxwAdmin(), 'admin')->postJson('/admin-api/prices-updates/links/'.$p->id, ['platform' => 'noon', 'url' => 'https://www.noon.com/uae-en/x/N70012345V/p/'])->assertOk();
    expect((bool) DB::table('price_watch_links')->where('product_id', $p->id)->value('confirmed'))->toBeTrue()
        ->and(Learning::summary()['noon']['right'])->toBe(1)
        ->and((int) Product::find($p->id)->price)->toBe(12000)->and((int) Product::find($p->id)->sale_price)->toBe(9900)
        ->and(DB::table('price_change_log')->count())->toBe(0);
});

it('skips variable products for a price change', function () {
    $b = pxwBrand();
    pxwWatch('brand', $b->id);
    $v = pxwProduct($b, ['type' => 'variable']);
    $r = PriceActions::apply(['op' => 'increase', 'mode' => 'pct', 'value' => 5, 'ids' => [$v->id]], pxwAdmin());
    expect($r['done'])->toBe(0)->and($r['skipped'][0]['why'])->toContain('options');
});

/* ------------------------------------------------------------------ scope */

it('covers brands and categories de-duplicated, rejects unknown ids, and drops a removed brand', function () {
    $b = pxwBrand('Scopeb');
    $cat = Category::create(['name' => 'Toners PU', 'slug' => 'toners-pu-'.Str::random(4)]);
    $both = pxwProduct($b, ['category_id' => $cat->id]);
    $onlyB = pxwProduct($b);
    $onlyC = pxwProduct(pxwBrand('Otherb'));
    DB::table('category_product')->insert(['product_id' => $onlyC->id, 'category_id' => $cat->id]);
    pxwProduct($b, ['status' => 'draft']);

    $r = Scope::change([['kind' => 'brand', 'id' => $b->id], ['kind' => 'category', 'id' => $cat->id]], []);
    expect($r['ok'])->toBeTrue()->and(Scope::productIds())->toBe([$both->id, $onlyB->id, $onlyC->id])
        ->and($r['added_products'])->toBe([$both->id, $onlyB->id, $onlyC->id]);

    expect(Scope::change([['kind' => 'brand', 'id' => 999999]], [])['ok'])->toBeFalse()
        ->and(Scope::change([['kind' => 'tag', 'id' => 1]], [])['ok'])->toBeFalse()
        ->and(Scope::change([['kind' => 'brand', 'id' => '1 OR 1=1']], [])['ok'])->toBeFalse();

    Scope::change([], [['kind' => 'brand', 'id' => $b->id]]);
    expect(Scope::productIds())->toBe([$both->id, $onlyC->id]);   // still in the category

    // a product joining a watched category later is picked up without anything else
    $new = pxwProduct(pxwBrand('Thirdb'), ['category_id' => $cat->id]);
    expect(Scope::productIds())->toContain($new->id);
});

it('answers the scope endpoint with the new products, for the Yes / No question', function () {
    $b = pxwBrand('Askb');
    $p = pxwProduct($b);
    $j = $this->actingAs(pxwAdmin(), 'admin')->postJson('/admin-api/prices-updates/scope', ['add' => [['kind' => 'brand', 'id' => $b->id]]])->assertOk()->json();
    expect($j['added_products'])->toBe([$p->id]);
    $this->actingAs(pxwAdmin(), 'admin')->postJson('/admin-api/prices-updates/scope', ['add' => [['kind' => 'brand', 'id' => 987654]]])->assertStatus(422);
});

/* ------------------------------------------------------------------ cost stays flat */

it('reads the report in the same number of queries for 3 products as for 40', function () {
    $count = function (int $n) {
        DB::table('price_watch_scope')->delete();
        $b = pxwBrand('Flat'.$n);
        pxwWatch('brand', $b->id);
        $c1 = pxwCheck();
        $c2 = pxwCheck();
        for ($i = 0; $i < $n; $i++) {
            $p = pxwProduct($b);
            pxwObs($c1, $p->id, 'cw', ['price_fils' => 5000]);
            pxwObs($c2, $p->id, 'cw', ['price_fils' => 5100]);
            DB::table('price_watch_links')->insert(['product_id' => $p->id, 'platform' => 'cw', 'url' => 'https://www.chemistwarehouse.ae/products/p'.$i, 'external_id' => 'p'.$i, 'confirmed' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        Report::build();   // warm: the settings map is read once per request, not per product
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = Report::build();
        $q = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect($r['products'])->toHaveCount($n);

        return $q;
    };
    expect($count(3))->toBe($count(40));
});

it('renders the admin page JSON for an owner without leaking product columns', function () {
    $b = pxwBrand();
    pxwWatch('brand', $b->id);
    pxwProduct($b, ['sku' => 'SECRET-SKU', 'wc_id' => 4242]);
    $j = $this->actingAs(pxwAdmin(), 'admin')->getJson('/admin-api/prices-updates')->assertOk()->json();
    $p = $j['report']['products'][0];
    expect(array_keys($p))->not->toContain('sku')->not->toContain('wc_id')->not->toContain('total_sales')
        ->and(json_encode($j))->not->toContain('SECRET-SKU')
        ->and($j['settings']['auto'])->toBeTrue();
});

it('seeds the first real check for Abib, APRILSKIN and Aromatica from the 15 December research', function () {
    // The defect this guards: a report screen that opens empty on the live shop, or a seed that runs twice.
    DB::table('price_watch_checks')->delete();
    $abib = pxwBrand('Abib');
    pxwBrand('APRILSKIN');
    pxwBrand('Other Brand');
    $p = pxwProduct($abib, ['slug' => 'abib-glutathiosome-dark-spot-pad-vita-touch']);
    $m = require database_path('migrations/2028_03_10_100000_create_price_watch_tables.php');
    $seed = (new ReflectionClass($m))->getMethod('seed');
    $seed->setAccessible(true);
    $seed->invoke($m);
    $seed->invoke($m);   // twice is once

    expect(DB::table('price_watch_scope')->count())->toBe(2)
        ->and(DB::table('price_watch_checks')->count())->toBe(1)
        ->and(DB::table('price_watch_checks')->value('finished_at'))->toBe('2026-12-15 08:21:00');
    $row = collect(Report::build()['products'])->firstWhere('id', $p->id);
    expect($row['platforms']['cw']['price'])->toBe(5849)->and($row['platforms']['cw']['link'])->toBe('https://www.chemistwarehouse.ae/products/abib-glutathiosome-dark-spot-vita-touch-60-pads');
});

/* ------------------------------------------------------------------ Noon / Amazon search (runner suggest) */

it('asks the Mac to search Noon and Amazon for watched products with no page there, and stores only a real match, unconfirmed', function () {
    // The defect this guards: the first live run read "0 pages to read" -- nothing ever found a product's Noon or
    // Amazon page, so those columns could never fill. And a search result is untrusted: a wrong brand, a wrong
    // product, a page off the platform's host or a tracking URL must never become a link, and a match is a
    // SUGGESTION (never a buy price) until a person confirms it.
    // MUTATION: drop the brand check in pickRunnerSuggestion and the "Other brand" candidate is stored instead.
    $secret = PriceWatchSettings::make()->rotateSecret();
    $b = pxwBrand('Abib');
    pxwWatch('brand', $b->id);
    $p = pxwProduct($b, ['name' => 'Abib - Heartleaf Essence Calming Pump']);
    $q = pxwProduct($b, ['name' => 'Abib - Airy Sunstick Smoothing Bar']);

    $body = '{}';
    $start = $this->call('POST', '/price-runner/v1/start', [], [], [], pxwServer(pxwSign($secret, 'start', $body)), $body)->assertOk()->json();
    expect(collect($start['search'])->where('product', $p->id)->pluck('platform')->sort()->values()->all())->toBe(['amazon', 'noon'])
        ->and(collect($start['search'])->firstWhere('product', $p->id)['query'])->toBe('Abib Heartleaf Essence Calming Pump');

    $sug = json_encode(['check' => $start['check'], 'suggestions' => [
        ['product' => $p->id, 'platform' => 'noon', 'candidates' => [
            ['url' => 'https://evil.example/uae-en/heartleaf-essence-calming-pump-50ml/ZA658F90912CDA8DB41EFZ/p/', 'title' => 'abib Heartleaf Essence Calming Pump 50ml'],
            ['url' => 'https://www.noon.com/uae-en/x/ZAAAAAAAAAAAAAAAAAAAAZ/p/', 'title' => 'Other brand Heartleaf Essence Calming Pump'],
            ['url' => 'https://www.noon.com/uae-en/heartleaf-essence-calming-pump-50ml/ZA658F90912CDA8DB41EFZ/p/?o=za658-1', 'title' => 'abib Heartleaf Essence Calming Pump 50ml  50 Extra 15% cashback'],
        ]],
        ['product' => $p->id, 'platform' => 'amazon', 'candidates' => [
            ['url' => 'https://www.amazon.ae/Abib-Heartleaf-Calming-Moisturizer/dp/B01CVXQGGU/ref=sr_1_1?k=x', 'title' => 'Abib Heartleaf Creme Calming Tube 75ml'],
            // 3 of 4 name words: a near-namesake, not the product -- refused at the 0.8 bar.
            ['url' => 'https://www.amazon.ae/dp/B01CVXRQSW', 'title' => 'Abib Heartleaf Sun Essence Calming Drop'],
        ]],
        ['product' => $q->id, 'platform' => 'noon', 'candidates' => []],
    ]]);
    $res = $this->call('POST', '/price-runner/v1/suggest', [], [], [], pxwServer(pxwSign($secret, 'suggest', $sug)), $sug)->assertOk()->json();

    expect($res['links'])->toBe([['product' => $p->id, 'platform' => 'noon', 'url' => 'https://www.noon.com/uae-en/heartleaf-essence-calming-pump-50ml/ZA658F90912CDA8DB41EFZ/p/']]);
    $link = DB::table('price_watch_links')->where('product_id', $p->id)->get();
    expect($link)->toHaveCount(1)
        ->and((bool) $link[0]->confirmed)->toBeFalse()
        ->and($link[0]->external_id)->toBe('ZA658F90912CDA8DB41EFZ');

    // Searched (even with nothing found) -> not asked again on the next run; the matched one now has a link.
    $again = $this->call('POST', '/price-runner/v1/start', [], [], [], pxwServer(pxwSign($secret, 'start', $body)), $body)->assertOk()->json();
    $left = collect($again['search'])->map(fn ($s) => $s['product'].'|'.$s['platform'])->all();
    expect($left)->toBe([$q->id.'|amazon'])
        ->and(collect($again['links'])->pluck('url')->all())->toContain('https://www.noon.com/uae-en/heartleaf-essence-calming-pump-50ml/ZA658F90912CDA8DB41EFZ/p/');
});

it('refuses a suggest batch for an unwatched product, a server-read platform or an unexpected key', function () {
    $secret = PriceWatchSettings::make()->rotateSecret();
    $b = pxwBrand('Abib');
    pxwWatch('brand', $b->id);
    $p = pxwProduct($b);
    $other = pxwProduct(pxwBrand('Elsewhere'));
    $body = '{}';
    $check = $this->call('POST', '/price-runner/v1/start', [], [], [], pxwServer(pxwSign($secret, 'start', $body)), $body)->json('check');
    foreach ([
        ['product' => $other->id, 'platform' => 'noon', 'candidates' => []],
        ['product' => $p->id, 'platform' => 'cw', 'candidates' => []],
        ['product' => $p->id, 'platform' => 'noon', 'candidates' => [], 'confirmed' => true],
    ] as $row) {
        $b2 = json_encode(['check' => $check, 'suggestions' => [$row]]);
        $this->call('POST', '/price-runner/v1/suggest', [], [], [], pxwServer(pxwSign($secret, 'suggest', $b2)), $b2)->assertStatus(422);
    }
    expect(DB::table('price_watch_links')->count())->toBe(0);
});

/* ------------------------------------------------------------------ strict matching (15 Dec 2026) */

it('does not suggest Chemist Warehouse\'s face mask for our eye patch, and does suggest the real eye patch with its title', function () {
    // The live defect: the scan suggested "Abib Face Mask Collagen Gel Jericho Rose Jelly 35ml" for "Abib - Collagen
    // Eye Patch Jericho Rose Jelly" (Size: 60 pcs). MUTATION: go back to the word count in discover() and the face
    // mask is stored.
    Mail::fake();
    $b = pxwBrand('Abib');
    pxwWatch('brand', $b->id);
    $p = pxwProduct($b, ['name' => 'Abib - Collagen Eye Patch Jericho Rose Jelly', 'description' => '<p><strong>Size:</strong> <span>60 pcs</span></p>']);
    $mask = ['handle' => 'abib-face-mask-collagen-gel-jericho-rose-jelly-35ml', 'title' => 'Abib Face Mask Collagen Gel Jericho Rose Jelly 35ml', 'vendor' => 'Abib'];
    Http::fake([
        'www.chemistwarehouse.ae/search/*' => Http::response(['resources' => ['results' => ['products' => [$mask]]]]),
        'api.myaster.com/uae/ae/search/*' => Http::response(['data' => [
            ['sku' => '1234567', 'brand' => 'Abib', 'name' => "Abib Jericho Rose Jelly Collagen Eye Patches, Pack of 60's", 'productUrl' => '/p/abib-jericho-rose-jelly-collagen-eye-patches-pack-of-60-s/1234567'],
        ]]),
        'api.myaster.com/*' => Http::response([['sku' => '1234567', 'variants' => [['priceWithTax' => 89, 'ogPriceWithTax' => 89, 'deliveryPromise' => ['isOutOfStock' => false, 'availableStock' => 3]]]]]),
    ]);
    CheckRunner::start('manual');
    CheckRunner::work();

    $links = DB::table('price_watch_links')->where('product_id', $p->id)->get()->keyBy('platform');
    expect($links->has('cw'))->toBeFalse()
        ->and($links['aster']->external_id)->toBe('1234567')
        ->and((bool) $links['aster']->confirmed)->toBeFalse()
        ->and($links['aster']->title)->toBe("Abib Jericho Rose Jelly Collagen Eye Patches, Pack of 60's");
    $row = collect(Report::build()['products'])->firstWhere('id', $p->id);
    expect($row['platforms']['aster']['match'])->toBe("Abib Jericho Rose Jelly Collagen Eye Patches, Pack of 60's")
        ->and($row['platforms']['aster']['buyable'])->toBeFalse()
        ->and($row['changes'])->toBe([]);
});

it('keeps an unconfirmed suggestion out of the changes and the email, and compares only the same page', function () {
    // The screenshot read "was not available" under a face mask that was never ours: a suggestion's readings were
    // treated as news. MUTATION: drop the confirmed test in Report::build() and the first expectation is red.
    $b = pxwBrand();
    pxwWatch('brand', $b->id);
    $p = pxwProduct($b);
    $q = pxwProduct($b);
    pxwLink($p->id, 'cw', false);
    pxwLink($q->id, 'cw');
    pxwObs(pxwCheck(), $p->id, 'cw', ['found' => false]);
    pxwObs($c1 = pxwCheck(), $q->id, 'cw', ['price_fils' => 5000, 'url' => 'https://www.chemistwarehouse.ae/products/old']);
    pxwObs($c2 = pxwCheck(), $p->id, 'cw', ['price_fils' => 1199]);
    pxwObs($c2, $q->id, 'cw', ['price_fils' => 9000, 'url' => 'https://www.chemistwarehouse.ae/products/new']);
    $by = collect(Report::build()['products'])->keyBy('id');
    expect($by[$p->id]['changes'])->toBe([])
        ->and($by[$q->id]['changes'])->toBe([]); // the owner changed the link: two pages, not a price rise
});

it('forgets a wrong match, never suggests that page for the product again, and drops what was read from it', function () {
    $b = pxwBrand('Abib');
    pxwWatch('brand', $b->id);
    $p = pxwProduct($b, ['name' => 'Abib Heartleaf Essence Calming Pump']);
    $url = 'https://www.chemistwarehouse.ae/products/abib-heartleaf-essence-calming-pump';
    DB::table('price_watch_links')->insert(['product_id' => $p->id, 'platform' => 'cw', 'url' => $url, 'external_id' => 'abib-heartleaf-essence-calming-pump',
        'title' => 'Abib Heartleaf Essence Calming Pump', 'confirmed' => 0, 'created_at' => now(), 'updated_at' => now()]);
    pxwObs(pxwCheck(), $p->id, 'cw', ['price_fils' => 1199, 'url' => $url]);

    expect($this->actingAs(pxwAdmin('viewer'), 'admin')->postJson('/admin-api/prices-updates/links/'.$p->id, ['platform' => 'cw', 'wrong' => true])->status())->toBe(403);
    $this->actingAs(pxwAdmin('manager'), 'admin')->postJson('/admin-api/prices-updates/links/'.$p->id, ['platform' => 'cw', 'wrong' => true])->assertOk();

    expect(DB::table('price_watch_links')->where('product_id', $p->id)->count())->toBe(0)
        ->and(DB::table('price_watch_observations')->where('product_id', $p->id)->count())->toBe(0)
        ->and(DB::table('price_watch_rejects')->where('product_id', $p->id)->pluck('external_id')->all())->toBe(['abib-heartleaf-essence-calming-pump']);

    Http::fake(['www.chemistwarehouse.ae/search/*' => Http::response(['resources' => ['results' => ['products' => [
        ['handle' => 'abib-heartleaf-essence-calming-pump', 'title' => 'Abib Heartleaf Essence Calming Pump', 'vendor' => 'Abib'],
    ]]]])]);
    expect(\App\Services\PriceWatch\Scanners::discover('cw', 'Abib', $p->name, null, \App\Services\PriceWatch\Scanners::rejected([$p->id])[$p->id.'|cw'] ?? []))->toBeNull()
        ->and(\App\Services\PriceWatch\Scanners::discover('cw', 'Abib', $p->name))->not->toBeNull();
});

it('removes, on update, the stored suggestions that are not the same product and keeps the ones that are', function () {
    $b = pxwBrand('Abib');
    $p = pxwProduct($b, ['name' => 'Abib - Collagen Eye Patch Jericho Rose Jelly', 'description' => '<p>Size: 60 pcs</p>']);
    $q = pxwProduct($b, ['name' => 'Abib - Glutathiosome Dark Spot Pad Vita Touch']);
    $bad = 'https://www.chemistwarehouse.ae/products/abib-face-mask-collagen-gel-jericho-rose-jelly-35ml';
    $good = 'https://www.chemistwarehouse.ae/products/abib-glutathiosome-dark-spot-vita-touch-60-pads';
    $mine = 'https://www.chemistwarehouse.ae/products/somebody-checked-this';
    DB::table('price_watch_links')->insert([
        ['product_id' => $p->id, 'platform' => 'cw', 'url' => $bad, 'external_id' => 'x', 'title' => null, 'confirmed' => 0, 'created_at' => now(), 'updated_at' => now()],
        ['product_id' => $q->id, 'platform' => 'cw', 'url' => $good, 'external_id' => 'y', 'title' => null, 'confirmed' => 0, 'created_at' => now(), 'updated_at' => now()],
        ['product_id' => $p->id, 'platform' => 'aster', 'url' => $mine, 'external_id' => 'z', 'title' => null, 'confirmed' => 1, 'created_at' => now(), 'updated_at' => now()],
    ]);
    pxwObs(pxwCheck(), $p->id, 'cw', ['price_fils' => 1199, 'url' => $bad]);

    (require base_path('database/migrations/2028_03_12_110000_price_watch_strict_matches.php'))->up();

    $left = DB::table('price_watch_links')->orderBy('id')->get(['product_id', 'platform', 'title']);
    expect($left->map(fn ($l) => $l->product_id.'|'.$l->platform)->all())->toBe([$q->id.'|cw', $p->id.'|aster'])
        ->and($left[0]->title)->toBe('abib glutathiosome dark spot vita touch 60 pads')
        ->and(DB::table('price_watch_observations')->where('product_id', $p->id)->count())->toBe(0);
});

/* ------------------------------------------------------------------ Start wakes the Mac (15 Dec 2026) */

it('tells the Mac to run when Start is pressed, the schedule comes round or products are added -- once', function () {
    // The owner, 15 Dec: "when press start button, it should auto utilise my mac". Noon and Amazon read "no link yet"
    // because the Mac only ran on its own Monday / Thursday timer. MUTATION: drop wantMac() from CheckRunner::start()
    // and the second expectation is red.
    \Illuminate\Support\Facades\Cache::forget(CheckRunner::MAC_WANTED);
    $secret = PriceWatchSettings::make()->rotateSecret();
    $b = pxwBrand();
    pxwWatch('brand', $b->id);
    pxwProduct($b);
    $ask = function () use ($secret) {
        $body = '{}';

        return $this->call('POST', '/price-runner/v1/wanted', [], [], [], pxwServer(pxwSign($secret, 'wanted', $body)), $body)->assertOk()->json('run');
    };

    expect($ask())->toBeFalse();
    $this->actingAs(pxwAdmin(), 'admin')->postJson('/admin-api/prices-updates/run')->assertOk();
    expect($ask())->toBeTrue()
        ->and(\Illuminate\Support\Facades\Cache::get(CheckRunner::MAC_SEEN))->toBeInt();

    // the Mac starts: no second run while this one moves, and none after it until somebody asks again
    $body = '{}';
    $this->call('POST', '/price-runner/v1/start', [], [], [], pxwServer(pxwSign($secret, 'start', $body)), $body)->assertOk();
    expect($ask())->toBeFalse();
    DB::table('price_watch_checks')->where('trigger', 'runner')->update(['status' => 'done', 'finished_at' => now()]);
    expect($ask())->toBeFalse();

    $this->travel(2)->minutes();
    CheckRunner::wantMac();
    expect($ask())->toBeTrue();

    // and the screens say so, without the key
    $mac = $this->actingAs(pxwAdmin(), 'admin')->getJson('/admin-api/prices-updates/status')->assertOk()->json('mac');
    expect(array_keys($mac))->toBe(['key', 'seen_at', 'online', 'waiting'])
        ->and($mac['key'])->toBeTrue()->and($mac['online'])->toBeTrue()->and($mac['waiting'])->toBeTrue()
        ->and(json_encode($mac))->not->toContain($secret);
});

it('refuses an unsigned or replayed "wanted" question', function () {
    $secret = PriceWatchSettings::make()->rotateSecret();
    $body = '{}';
    expect($this->call('POST', '/price-runner/v1/wanted', [], [], [], pxwServer([]), $body)->status())->toBe(401);
    $h = pxwSign($secret, 'wanted', $body);
    $this->call('POST', '/price-runner/v1/wanted', [], [], [], pxwServer($h), $body)->assertOk();
    expect($this->call('POST', '/price-runner/v1/wanted', [], [], [], pxwServer($h), $body)->status())->toBe(401);
});

it('remembers what the Mac searched across an update\'s cache clear, and counts searches in the progress', function () {
    // 16 Dec: applying 2.60.704 / .705 ran cache:clear, the "already searched" memory lived in the cache, and the Mac
    // searched all 45 unmatched products again (11 minutes instead of 5). MUTATION: keep the memory in the cache and
    // the second start lists both searches again.
    $secret = PriceWatchSettings::make()->rotateSecret();
    $b = pxwBrand('Abib');
    pxwWatch('brand', $b->id);
    $p = pxwProduct($b, ['name' => 'Abib Heartleaf Essence Calming Pump']);
    $body = '{}';
    $s1 = $this->call('POST', '/price-runner/v1/start', [], [], [], pxwServer(pxwSign($secret, 'start', $body)), $body)->assertOk()->json();
    expect($s1['search'])->toHaveCount(2)
        ->and((int) DB::table('price_watch_checks')->where('id', $s1['check'])->value('total'))->toBe(2);
    $sug = json_encode(['check' => $s1['check'], 'suggestions' => [
        ['product' => $p->id, 'platform' => 'noon', 'candidates' => []], ['product' => $p->id, 'platform' => 'amazon', 'candidates' => []]]]);
    $this->call('POST', '/price-runner/v1/suggest', [], [], [], pxwServer(pxwSign($secret, 'suggest', $sug)), $sug)->assertOk();
    expect((int) DB::table('price_watch_checks')->where('id', $s1['check'])->value('processed'))->toBe(2);

    \Illuminate\Support\Facades\Cache::flush();
    $s2 = $this->call('POST', '/price-runner/v1/start', [], [], [], pxwServer(pxwSign($secret, 'start', $body)), $body)->assertOk()->json();
    expect($s2['search'])->toBe([]);

    $this->travel(7)->days();
    $s3 = $this->call('POST', '/price-runner/v1/start', [], [], [], pxwServer(pxwSign($secret, 'start', $body)), $body)->assertOk()->json();
    expect($s3['search'])->toHaveCount(2);
});

it('tags a product New only when the report before never read it, and draws one compact action row', function () {
    // The owner, 16 Dec 2026: "if the product is new and not mentioned in the previous report, then it should with be
    // new small tag", and the cell's buttons in one small row with the link saying only "Open".
    // MUTATION: drop "! $seenPrev" from Report::build() and the old product is tagged New too -- red.
    $b = pxwBrand();
    pxwWatch('brand', $b->id);
    $old = pxwProduct($b);
    $added = pxwProduct($b);
    $never = pxwProduct($b);
    pxwLink($old->id, 'cw');
    pxwLink($added->id, 'cw');
    $c1 = pxwCheck();
    pxwObs($c1, $old->id, 'cw', ['price_fils' => 5000]);
    $c2 = pxwCheck();
    pxwObs($c2, $old->id, 'cw', ['price_fils' => 4500]);
    pxwObs($c2, $added->id, 'cw', ['price_fils' => 3000]);

    $by = collect(Report::build()['products'])->keyBy('id');
    expect($by[$old->id]['is_new'])->toBeFalse()
        ->and($by[$added->id]['is_new'])->toBeTrue()
        ->and($by[$never->id]['is_new'])->toBeFalse();   // never read anywhere: "Not found", not New

    $view = file_get_contents(resource_path('views/admin/partials/prices-updates-screen.blade.php'));
    expect($view)->toContain("ic('open') + '<span class=\"bl\">Open</span></a>")->not->toContain('>Open on \' + esc(plat(k))')
        ->and($view)->toContain('<div class="pu-ca">\' + sure + open + edit + \'</div>')
        ->and($view)->toContain('You sell ')->and($view)->toContain("(p.is_new && data.report.checks.previous_at ? '<span class=\"pu-tag t-new\"");
});

it('turns every product into one card on a phone, with icon buttons and nothing scrolling sideways', function () {
    // The owner, 16 Dec 2026: "in mobile, i don't want scroller horizontal, each row should be box type row, but less
    // heighted. with icons buttons." Measured at 390px: scrollWidth 390, cards 192-358px tall (were 301-416 as table
    // rows reached by a sideways scroll). MUTATION: drop "min-width:0" from the phone block and the 1180px table
    // comes back -- red here, and a sideways scroller on the phone.
    $view = file_get_contents(resource_path('views/admin/partials/prices-updates-screen.blade.php'));
    $phone = substr($view, strpos($view, '/* ── phone: every product is one card'));
    expect($phone)->toContain('[data-pu] table.pu-t{min-width:0;display:block}')
        ->and($phone)->toContain('[data-pu] .pu-scroll{overflow:visible;')
        ->and($phone)->toContain('[data-pu] .pu-ca .bl{display:none}')
        ->and(substr_count($view, 'ibtn('))->toBeGreaterThanOrEqual(6)
        // every icon is constant markup with its own size, never a setting
        ->and($view)->toContain('<svg class="pu-i" width="14" height="14" viewBox="0 0 24 24"');
});

it('fits the computer table to its box with no sideways scroll, sizing type and buttons from the box', function () {
    // The owner, 16 Dec 2026: "The desktop has still scroll ... auto adjust the font size spacing etc. as per the
    // screen size. i don't want any scroll." Measured: table width == box width at 768, 1024, 1280, 1440 and 1920,
    // no cell content wider than its cell. MUTATION: put back "min-width:1180px" on table.pu-t and the 1024 box
    // scrolls sideways again -- red here.
    $view = file_get_contents(resource_path('views/admin/partials/prices-updates-screen.blade.php'));
    $desk = substr($view, strpos($view, '@media (min-width:701px){'));
    expect($desk)->toContain('[data-pu] .pu-scroll{overflow-x:hidden;container-type:inline-size}')
        ->and($desk)->toContain('[data-pu] table.pu-t{min-width:0;table-layout:fixed}')
        ->and($view)->toContain("/* at every width the row's buttons are icons only, side by side")
        ->and($view)->toContain('@container (max-width:1000px){')
        // every clamp() has a plain value before it, so an older browser keeps a size
        ->and($desk)->toContain('font-size:12.5px;font-size:clamp(11px,1.15cqi,13px)');
});

/* ------------------------------------------------------------------ the system trains itself (16 Dec 2026) */

it('learns trust per site from the owner\'s verdicts, and one wrong match takes it back', function () {
    // The owner: "the system must train itself." Eight confirmed suggestions earn a site trust; the next Wrong match
    // (1 of 9 = 11%, over the 5% line) withdraws it. MUTATION: drop the wrong-rate test in summary() and the site
    // stays trusted after the wrong match -- red.
    expect(Learning::summary()['noon']['trusted'])->toBeFalse();
    for ($i = 0; $i < 7; $i++) {
        Learning::decided('noon', true);
    }
    expect(Learning::summary()['noon']['trusted'])->toBeFalse();   // 7 is not enough
    Learning::decided('noon', true);
    expect(Learning::summary()['noon'])->toBe(['right' => 8, 'wrong' => 0, 'trusted' => true])
        ->and(Learning::summary()['amazon']['trusted'])->toBeFalse();   // per site
    Learning::decided('noon', false);
    expect(Learning::summary()['noon']['trusted'])->toBeFalse();

    // only the last 30 answers count, and only they are kept
    for ($i = 0; $i < 40; $i++) {
        Learning::decided('noon', true);
    }
    expect(DB::table('price_watch_decisions')->where('platform', 'noon')->count())->toBe(Learning::WINDOW)
        ->and(Learning::summary()['noon'])->toBe(['right' => 30, 'wrong' => 0, 'trusted' => true]);
});

it('confirms only an exact match on a trusted site by itself, and records the owner\'s Confirm and Wrong match', function () {
    // MUTATION: make Matcher::sure() ignore the size and the size-less suggestion below confirms itself -- red.
    $secret = PriceWatchSettings::make()->rotateSecret();
    $b = pxwBrand('Abib');
    pxwWatch('brand', $b->id);
    $exact = pxwProduct($b, ['name' => 'Abib Heartleaf Essence Calming Pump 50ml']);
    $loose = pxwProduct($b, ['name' => 'Abib Airy Sunstick Smoothing Bar']);   // no size known: never confirms itself
    for ($i = 0; $i < 8; $i++) {
        Learning::decided('noon', true);
    }
    $body = '{}';
    $start = $this->call('POST', '/price-runner/v1/start', [], [], [], pxwServer(pxwSign($secret, 'start', $body)), $body)->assertOk()->json();
    $sug = json_encode(['check' => $start['check'], 'suggestions' => [
        ['product' => $exact->id, 'platform' => 'noon', 'candidates' => [['url' => 'https://www.noon.com/uae-en/heartleaf/ZA658F90912CDA8DB41EFZ/p/', 'title' => 'Abib Heartleaf Essence Calming Pump 50ml']]],
        ['product' => $loose->id, 'platform' => 'noon', 'candidates' => [['url' => 'https://www.noon.com/uae-en/sunstick/ZB658F90912CDA8DB41EFZ/p/', 'title' => 'Abib Airy Sunstick Smoothing Bar 22g']]],
        ['product' => $exact->id, 'platform' => 'amazon', 'candidates' => [['url' => 'https://www.amazon.ae/dp/B01CVXQGGU', 'title' => 'Abib Heartleaf Essence Calming Pump 50ml']]],
    ]]);
    $this->call('POST', '/price-runner/v1/suggest', [], [], [], pxwServer(pxwSign($secret, 'suggest', $sug)), $sug)->assertOk();
    $l = fn ($p, $k) => DB::table('price_watch_links')->where('product_id', $p)->where('platform', $k)->first();
    expect((bool) $l($exact->id, 'noon')->confirmed)->toBeTrue()->and((bool) $l($exact->id, 'noon')->learned)->toBeTrue()
        ->and((bool) $l($loose->id, 'noon')->confirmed)->toBeFalse()
        ->and((bool) $l($exact->id, 'amazon')->confirmed)->toBeFalse();   // Amazon has earned nothing yet

    // the auto-match shows on the row as such, with its listing, and counts as a buy price
    $cell = collect(Report::build()['products'])->firstWhere('id', $exact->id)['platforms']['noon'];
    expect($cell['learned'])->toBeTrue()->and($cell['match'])->toBe('Abib Heartleaf Essence Calming Pump 50ml');

    // Wrong match on the auto-match is a wrong answer for Noon -- it stops matching by itself at once
    $admin = pxwAdmin();
    $this->actingAs($admin, 'admin')->postJson('/admin-api/prices-updates/links/'.$exact->id, ['platform' => 'noon', 'wrong' => true])->assertOk();
    expect(Learning::summary()['noon'])->toBe(['right' => 8, 'wrong' => 1, 'trusted' => false]);
    // Confirm on a suggestion is a right answer for Amazon, and the link is the owner's now
    $this->actingAs($admin, 'admin')->postJson('/admin-api/prices-updates/links/'.$exact->id, ['platform' => 'amazon', 'url' => 'https://www.amazon.ae/dp/B01CVXQGGU'])->assertOk();
    expect(Learning::summary()['amazon']['right'])->toBe(1)->and((bool) $l($exact->id, 'amazon')->learned)->toBeFalse();
});

it('waits longer after each search that found nothing, and asks the site more broadly each time', function () {
    // MUTATION: make waitDays() return 6 always and the twice-missed product is searched again after 7 days -- red.
    expect([Learning::waitDays(1), Learning::waitDays(2), Learning::waitDays(3), Learning::waitDays(4), Learning::waitDays(9)])->toBe([6, 12, 24, 48, 48]);
    $rows = [(object) ['product_id' => 1, 'platform' => 'noon', 'searched_at' => now()->subDays(7), 'misses' => 1],
        (object) ['product_id' => 2, 'platform' => 'noon', 'searched_at' => now()->subDays(7), 'misses' => 2]];
    expect(Learning::waiting($rows))->toBe(['2|noon' => 2]);

    expect(Learning::query('Abib', 'Abib Collagen Eye Patch Jericho Rose Jelly 60 pcs', 0))->toBe('Abib Collagen Eye Patch Jericho Rose Jelly 60 pcs')
        ->and(Learning::query('Abib', 'Abib Collagen Eye Patch Jericho Rose Jelly 60 pcs', 1))->toBe('Abib Collagen Eye Patch Jericho Rose Jelly')
        ->and(Learning::query('Abib', 'Abib Collagen Eye Patch Jericho Rose Jelly 60 pcs', 2))->toBe('Abib Collagen Eye Patch');
});

it('drops a saved page that answers "gone" three times in a row, and looks for the product again', function () {
    // A page that could not be read proves nothing; a page that was found clears the run. MUTATION: count errors as
    // gone and the second case loses its link -- red.
    $b = pxwBrand();
    pxwWatch('brand', $b->id);
    $p = pxwProduct($b);
    pxwLink($p->id, 'cw');
    DB::table('price_watch_searches')->insert(['product_id' => $p->id, 'platform' => 'cw', 'searched_at' => now(), 'misses' => 0]);
    $url = 'https://example.test/cw/'.$p->id;
    $gone = fn () => Learning::pageRead($p->id, 'cw', $url, false, null);
    $gone();
    $gone();
    Learning::pageRead($p->id, 'cw', $url, false, 'could not open the page');   // proves nothing
    Learning::pageRead($p->id, 'cw', $url, true, null);                         // found: the run starts again
    $gone();
    $gone();
    expect(DB::table('price_watch_links')->where('product_id', $p->id)->value('misses'))->toBe(2);
    $gone();
    expect(DB::table('price_watch_links')->where('product_id', $p->id)->exists())->toBeFalse()
        ->and(DB::table('price_watch_searches')->where('product_id', $p->id)->exists())->toBeFalse();
});
