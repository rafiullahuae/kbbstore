<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduled work
|--------------------------------------------------------------------------
|
| Wired from bootstrap/app.php (`commands: __DIR__.'/../routes/console.php'`).
|
| ── ONE CRON LINE DRIVES EVERYTHING BELOW ───────────────────────────────────
|
| Laravel's scheduler is not a daemon. It needs exactly one crontab entry, and
| every schedule in this file is then decided inside PHP rather than in cron:
|
|     * * * * * cd /home/1672906.cloudwaysapps.com/yjmakdgtjs/private_html/kbb-app \
|               && php artisan schedule:run >> /dev/null 2>&1
|
| On Cloudways that is Application Settings → Cron Job Management → Add New
| Cron. docs/SERVER-PROC-OPEN.md §5 carries the walkthrough.
|
| Adding a second crontab line per command is the mistake this comment exists
| to prevent: the schedule below would then run twice, and `withoutOverlapping`
| is a lock, not a licence to double the work.
*/

/*
| ── CUT THE COVERS THE BROWSER ON THIS HOST CANNOT CUT ──────────────────────
|
| THIS IS THE WHOLE REASON THE SCHEDULE EXISTS, and it turns on one fact that
| was measured on the owner's own server rather than assumed: `php -i` over SSH
| answers `disable_functions => no value`, while the PHP-FPM pool serving the
| shop has proc_open switched off. ffmpeg is installed and runnable there — the
| shop's log proves it, because `new Process` was REACHED, which only happens
| after the binary has been found on disk.
|
| So the web request genuinely cannot start ffmpeg and THIS PROCESS CAN. A
| cover that could not be cut at upload time is cut here, within a minute,
| with no change to the server at all.
|
| Every minute, not every five: an operator who uploads a clip and switches to
| the Details step should find the cover waiting when he gets back. The run
| costs one indexed query when there is nothing to do — `whereNull(poster_path)`
| over a table with a handful of rows — so a minute is not expensive, and the
| lock below means a long transcode simply holds the next tick off.
|
| --limit=20 rather than the default 50: this shares a machine with the shop,
| and twenty is far more than a minute of hand-uploading can produce while
| still bounding the worst case after a bulk import.
|
| --unattended turns "this machine cannot cut" from a failure into a no-op, so
| a host without ffmpeg does not mail its owner 1,440 times a day. The command's
| own comment carries that argument.
*/
Schedule::command('ugc:cut-covers --limit=20 --unattended')
    ->everyMinute()
    // Ten minutes is the lock's EXPIRY, not a timeout on the work: it is what
    // releases the lock if this process is killed mid-transcode, and without
    // it a hard kill would stop covers being cut until somebody noticed.
    ->withoutOverlapping(10)
    // The scheduler waits for a foreground command, and a 30-second transcode
    // would hold `schedule:run` — and therefore every later entry in this file
    // — for those 30 seconds.
    ->runInBackground();

/*
| ── CAPTURE THE TAMARA ORDERS THAT HAVE ALREADY SHIPPED ─────────────────────
|
| The owner turned this on in as many words on 28 September 2026, and the
| migration 2027_03_21_000000_tamara_auto_capture_on_by_default writes the
| switch. Without a schedule that switch does nothing: TamaraCaptureSweep is
| only reached by this command, and until now nothing ran it, so an install
| with auto-capture On would still have been waiting for somebody to type the
| command over SSH.
|
| WHY HOURLY AND NOT EVERY MINUTE. This one makes network calls to Tamara and
| moves money, which the cover cutter above does neither of. The thing it is
| racing is Tamara voiding an authorisation after ~180 days; an hour of latency
| against a 180-day deadline is nothing, and an hourly run keeps the shop's
| API traffic to Tamara proportionate to what it is doing.
|
| THE COMMAND IS SAFE TO RUN WITH NOTHING TO DO, which is what it does almost
| every hour: `run()` returns early with a reason when the gateway is not
| configured or the switch is off, and the candidate query is one indexed
| SELECT bounded by `--limit`. `--minutes` defaults to 30, so an operator who
| marks the wrong order shipped has half an hour to undo it before this takes
| the money.
|
| withoutOverlapping, because a slow Tamara is the case where two runs would
| otherwise ask about the same orders; runInBackground, because the scheduler
| waits for a foreground command and this one talks to the network.
*/
Schedule::command('payments:tamara-capture')
    ->hourly()
    ->withoutOverlapping(30)
    ->runInBackground();

/*
| ── CAPTURE AUTHORISED TABBY ORDERS, ALMOST AT ONCE ────────────────────────
|
| The owner asked for this in as many words — "the tabby orders must be
| captured automatically ... before in wordpress website the orders were auto
| capturing" — and the serious half of why: "until capture tabby is not
| counting those orders and not count in payout". Tabby authorises at checkout
| and pays nothing; the money, and the payout, only arrive on capture, and
| Tabby voids an uncaptured authorisation after about 30 days.
|
| WHY EVERY FIVE MINUTES AND NOT HOURLY. Unlike Tamara, which captures when the
| goods ship and has a 180-day window to do it in, Tabby here captures on
| AUTHORISATION — the owner's policy — so "automatically" means "soon after
| checkout". Five minutes is effectively immediate for a payout while touching
| none of the locked checkout path: the capture is a network call to Tabby and
| MUST NOT sit inside the order's confirmation transaction, so a sweep a few
| minutes behind the shopper is the safe shape, not a hook on the webhook.
|
| SAFE TO RUN WITH NOTHING TO DO, which is almost every tick: TabbyCaptureSweep
| ::run() returns early when Tabby is unconfigured or the switch is off, and the
| candidate query is one indexed SELECT bounded by --limit. withoutOverlapping,
| because a slow Tabby is when two runs would otherwise ask about the same
| orders — though PaymentCapturer's conditional claim makes even that safe;
| runInBackground, because the scheduler waits for a foreground command and this
| one talks to the network.
*/
Schedule::command('payments:tabby-capture')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->runInBackground();

/*
| ── "COMPLETE YOUR ORDER" REMINDERS (Lane RL) ───────────────────────────────
|
| 30 minutes and 24 hours after an order nobody has paid for. Every minute, so
| the 30-minute one is never more than a minute late. With no cron line, the
| same sweep runs after ordinary page requests instead
| (App\Services\Mail\OrderReminderTick), and each send is claimed in
| `order_emails`, so both running is harmless. Costs two indexed queries a
| minute when nothing is due.
*/
/*
| ── CATEGORIES THAT MIRROR A BRAND (2.60.633) ───────────────────────────────
|
| Catalog -> Categories -> "Same products as brand". A product save and a
| category save already keep them level; this catches what moved another way
| (an import, a bulk edit). Two set-based statements per linked category.
*/
Schedule::command('kbb:category-brand-sync')
    ->dailyAt('03:17')
    ->withoutOverlapping(30);

Schedule::command('kbb:order-reminders')
    ->everyMinute()
    ->withoutOverlapping(5);

/*
| ── MARKETING EMAILS: SCHEDULED SENDS (Lane MK) ─────────────────────────────
|
| Growth & Marketing → Marketing Emails. Starts every scheduled campaign that
| has come due — once, because CampaignSender::start() flips the status with a
| conditional UPDATE — and sends the next batch of every campaign that is
| sending, within the per-minute rate and the daily cap. Costs two indexed
| queries a minute when nothing is due.
|
| Driver A (the admin's open tab on Review & send) does the same steps without
| this line; with it, a campaign keeps going after the tab is closed, and a
| scheduled one starts on time. The Campaigns screen notices when no tick has
| been seen for ten minutes and shows the cron line above.
|
| NEVER on a shopper's request: unlike the reminders above there is no
| page-view fallback, by design (docs/EMAILS-PLAN.md §4.5).
*/
Schedule::command('kbb:campaigns-step')
    ->everyMinute()
    ->withoutOverlapping(5);

/*
| ── BOUNCES (Lane EB) ───────────────────────────────────────────────────────
|
| Marketing Emails → Bounces & unsubscribes. Reads ONLY the Gmail label the
| owner's filter fills ("KBB Bounces"), files each report, and moves it to
| "KBB Bounces/Processed". Every five minutes; while "Read bounces" is off it
| returns before opening any connection. withoutOverlapping(10): one slow IMAP
| session must not be joined by a second reading the same messages.
*/
Schedule::command('kbb:bounces-read')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

/*
| ── PUSH NOTIFICATIONS (Lane PN) ────────────────────────────────────────────
|
| Growth & Marketing → Push Notifications. Starts due campaigns (once: a
| conditional UPDATE), sweeps the automations (back in stock, baskets, price
| drops), sends what is queued within the frequency cap and outside quiet
| hours, and steps campaigns that are sending. The same cron line as the
| marketing emails above; a handful of indexed statements when idle.
|
| The IP → emirate table refreshes itself: hourly the command asks whether it
| is due (switch on, table empty or a month old, no failure in six hours) and
| almost always answers no without touching the network. In the background,
| because the monthly download is ~130 MB.
*/
Schedule::command('kbb:push-step')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::command('kbb:push-geo-import --auto')
    ->hourlyAt(23)
    ->withoutOverlapping(60)
    ->runInBackground();

/*
|--------------------------------------------------------------------------
| Cart Tracking retention (Lane CT)
|--------------------------------------------------------------------------
|
| Deletes cart events older than Growth & Marketing → Cart Tracking →
| Settings → "Keep cart events for" (default 180 days), counting them into the
| all-time product totals first. Carts themselves are kept. Without a cron
| line, App\Services\CartTracking\CartTrackingTick does the same after an
| ordinary response at most every six hours; both touch one marker.
*/
Schedule::command('kbb:cart-tracking-prune')
    ->dailyAt('03:17')
    ->withoutOverlapping(30);

/*
| (Lane IGR) The daily `kbb:instagram-sync` (posts, pictures and the token
| refresh of the Instagram API module) was removed with that module at the
| owner's request. Instagram on the shop is Content → Instagram embeds, which
| calls nothing on a schedule.
*/

/*
|--------------------------------------------------------------------------
| Replaced product pictures, 30 days on (Lane RPL)
|--------------------------------------------------------------------------
|
| Catalog → Products → edit: a picture the owner replaced or removed moved to
| storage/app/picture-trash on Save, with Undo on the product screen. After 30
| days this deletes it for good -- asking again whether anything uses it, and
| putting it back if something does. Without the cron line the Media Library
| does the same when it is opened, at most every six hours.
*/
Schedule::command('kbb:picture-trash-purge')
    ->dailyAt('03:29')
    ->withoutOverlapping(30);

/*
|--------------------------------------------------------------------------
| Store → Security → Firewall data (Lane FW)
|--------------------------------------------------------------------------
|
| The country database (DB-IP IP to Country Lite, monthly, ~30 MB download,
| converted to a ~5 MB lookup file) and the search engines' published address
| lists (weekly). Hourly the command asks whether either is due and almost
| always answers no without touching the network; a failure waits six hours.
| Without a cron line, the owner presses "Download country database" once on
| the Firewall screen.
*/
Schedule::command('kbb:firewall data --auto')
    ->hourlyAt(37)
    ->withoutOverlapping(30)
    ->runInBackground();

/*
| ── ANALYTICS: THE MINUTE ROLLUP (Lane AN) ─────────────────────────────────
|
| The only thing Analytics runs when nobody is looking: today's raw page views
| (an_hits) rebuilt into the daily summaries the board reads, and hits older
| than 48 hours deleted. A minute with no new hits costs one MAX(id). The
| live panel is NOT kept warm here -- it is read from the last minutes of
| an_hits only while the Analytics screen is open. Without cron, the board
| rebuilds today itself when it opens and finds the summary stale.
*/
Schedule::command('kbb:analytics-rollup')
    ->everyMinute()
    ->withoutOverlapping(5);

/*
| ── ORDERS BY EMIRATE (Lane EM) ────────────────────────────────────────────
|
| Store -> Orders counts and filters by `orders.ship_emirate`. The checkout does
| not write it (the payment path is locked), so this reads the emirate of any
| order that has none yet. The admin list and the owner app do the same when
| opened; this keeps the figures right while nobody is looking. One indexed
| `IS NULL` query a minute when there is nothing to do.
*/
Schedule::command('kbb:order-emirates')
    ->everyMinute()
    ->withoutOverlapping(5);

/*
| ── NEW ARRIVALS KEEPS ITSELF (Lane NA) ─────────────────────────────────────
|
| Catalog -> New Arrivals: the newest products added in the window (default 3
| months), at most the limit (default 300). Product writes sync when their
| request ends; this minute run is what ages a product out with nobody
| touching anything, and lets a scheduled product in at its publish time. A
| cache read when nothing keeps itself; two reads and no writes when nothing
| changed (App\Services\NewArrivals).
*/
Schedule::command('kbb:new-arrivals-sync')
    ->everyMinute()
    ->withoutOverlapping(5);

/*
| ── QUIQUP DELIVERIES (Lane QQB, QUIQUP-PLAN §6.3) ─────────────────────────
|
| Re-applies a webhook event whose apply failed, finishes bookings a closed
| tab left queued, and polls Quiqup for shipments that are due -- the backup
| to webhooks, never the primary. No queue worker exists on the live host, so
| this tick is the only background worker. One indexed EXISTS a minute when
| nothing is due; at most 30 Quiqup calls an hour whatever the backlog.
*/
Schedule::command('kbb:quiqup-sync')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->runInBackground();

/*
| ── META CONVERSIONS API RETRIES (Lane AP-API) ──────────────────────────────
|
| A Meta Purchase / OrderRefunded / OrderCancelled that failed for a reason
| worth retrying (no answer, 429, 5xx, refused token) is kept encrypted in
| marketing_capi_retries and re-sent from here: 5 min .. 12 h after the first
| try, never past 47 h (Meta dedups a browser/server pair only within 48 h).
| One indexed read a minute when nothing is due. Growth & Marketing -> Ads
| Autopilot -> Measurement switches it off.
*/
Schedule::command('kbb:capi-retry')
    ->everyMinute()
    ->withoutOverlapping(5);

/*
| ── PRICES UPDATES (Lane PRICES) ────────────────────────────────────────────
|
| Supplier price checks: Chemist Warehouse and Aster from this server, on the
| schedule set in Prices Updates -> Settings (ON by default: Monday and
| Thursday, 07:30 UAE time), plus any "Start check" the owner pressed. Noon
| and Amazon are read by the owner's Mac (tools/price-runner). In the
| background, because one check reads ~70 pages with a pause between them;
| CheckRunner's own lock keeps it to one run at a time.
*/
Schedule::command('kbb:prices-run')
    ->everyMinute()
    ->withoutOverlapping(120)
    ->runInBackground();
