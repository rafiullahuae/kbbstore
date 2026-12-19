<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Order;
use App\Services\Mail\OrderEmailPresenter;
use App\Services\SettingsService;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\Log;

/**
 * "Your order is on its way", or "your order has been cancelled".
 *
 * ONE CLASS, TWO EVENTS, AND A CLOSED LIST. The statuses are not invented here:
 * `orders.status` is written in exactly four places in this app — checkout writes
 * `pending` and `failed`, CashOnDelivery and PaymentConfirmer write `processing`,
 * AdminOrderController::runAction writes `cancelled` and `draft`, and
 * AdminController::updateOrderStatus accepts the full vocabulary it validates
 * against: draft, pending, processing, onhold, shipped, completed, cancelled,
 * refunded, failed. WORDING below covers the subset a customer is owed a message
 * about; anything else mails nothing at all rather than guessing.
 *
 * WHAT IS NOT HERE, AND WHY:
 *
 *   processing — the order was confirmed seconds ago and the confirmation email
 *                already said so. Cash on delivery moves pending → processing
 *                inside CheckoutController::place() itself, so a message here
 *                would be a second email about the same event, sent in the same
 *                second as the first.
 *   refunded   — money going back is OrderRefunded's job, and it is driven by the
 *                Refund row actually settling rather than by a status column
 *                somebody typed. Mailing on both would mean two emails for one
 *                refund, or one email for a refund that never happened.
 *   failed,
 *   draft,
 *   onhold,
 *   completed  — internal bookkeeping. `failed` in particular is written when a
 *                gateway declines at checkout, where the shopper is looking at
 *                the error on screen; emailing them about it as well is noise.
 */
class OrderStatusChanged extends OrderMail
{
    use BrandedSubject;

    /**
     * The statuses worth an email, and exactly what each one says.
     *
     * THE SUBJECT TAKES TWO PLACEHOLDERS, NUMBERED — Lane DI. `%1$s` is the
     * store's name and `%2$s` is the order number. It used to be one `%s` with
     * the shop's name spelled out beside it, which is why renaming the shop
     * left two subjects claiming the old one. Numbered rather than positional
     * so a subject in another language can put them in the other order, and so
     * that reading this table says which is which.
     *
     * @var array<string, array{0:string,1:string,2:string}>  status => [subject, heading, body]
     */
    public const WORDING = [
        'shipped' => [
            'Your %1$s order %2$s is on its way 🚚💨',
            'Your order is on its way 🚚💨',
            /*
             * STILL THE DEFAULT, AND NO LONGER THE ONLY POSSIBILITY. The second
             * sentence is a delivery window for one country, and the owner can
             * now rewrite it on Store → Mail without a code change — see
             * SHIPPED_TIMING_KEY below. Left alone here so that "nothing moves
             * until he edits it" is a property of this constant rather than a
             * promise about a reconstruction: bodyFor() returns this string,
             * byte for byte, while the box is blank.
             */
            'Your order has left us and is with the courier. Delivery in the UAE normally takes one to three working days from dispatch.',
        ],
        'cancelled' => [
            'Your %1$s order %2$s has been cancelled',
            'Your order has been cancelled',
            'This order has been cancelled and nothing further will be sent.',
        ],

        /*
         * ── LANE RL: THE REST OF THE STATUSES ──────────────────────────────
         *
         * The owner asked for every status (3 October); the wording follows
         * Lane RJ's approved previews (docs/rj-email-previews/after/), trimmed
         * to what this shop's own rows can vouch for. The display copy is
         * keyed in InterfaceStrings under the same names, held equal to these
         * by OrderStatusEmailsTest, so the owner's wording editor (a later
         * package) and the Arabic translation have one place each to edit.
         *
         * `processing` is not sent when an unpaid order is paid — the receipt
         * is that message; see OrderMailer::transition(). `refunded` is not
         * sent when the shop recorded the refund — OrderRefunded said it.
         */
        'processing' => [
            'Your %1$s order %2$s is being prepared',
            'We are preparing your order',
            'Your order is confirmed and we are getting it ready. We will email you again when it is on its way.',
        ],
        'onhold' => [
            'Order on hold',
            'We have paused your order',
            'Nothing is wrong with your items — we just need to confirm one detail before we can send it.',
        ],
        'completed' => [
            'Delivered ✨',
            'Enjoy your new routine ✨',
            'Your order is complete. Open it, try it, and enjoy the little extras we tucked in.',
        ],
        'refunded' => [
            'Your %1$s order %2$s has been refunded',
            'Your order has been refunded',
            'This order has been refunded. If the money went back to a card or payment account, your bank can take a few working days to show it.',
        ],
        'failed' => [
            'Payment did not go through',
            'The payment did not go through 😔',
            'Nothing was charged and the order is not confirmed. Your order is saved — try again or choose another way to pay.',
        ],
    ];

    /**
     * The statuses whose email says "your order number is your tracking
     * number" and links to the order's own status page — the live ones. The
     * owner: "tracking number is the same order number ... the order can be
     * tracked on our website, and whatever we put the status of the order, it
     * will show." No courier reference exists in this shop and none is
     * invented.
     */
    public const TRACKABLE = ['processing', 'onhold', 'shipped', 'completed'];

    /**
     * WHAT THE CANCELLATION EMAIL USED TO SAY ABOUT MONEY, AND WHY IT IS GONE.
     *
     * The `cancelled` body above used to carry a second sentence stating that a
     * customer who had already paid would be getting their money back by the
     * method they paid with, and a separate email once it had been sent. Every
     * clause of it was written before the code that would have had to be true.
     *
     * Cancelling an order in this application starts no refund. `orders.status`
     * is moved to `cancelled` by AdminOrderController::runAction, by
     * AdminController::updateOrderStatus and by OrdersApiController::bulkStatus,
     * and not one of them touches the `refunds` table or calls a gateway.
     * App\Services\Payments\PaymentRefunder is a separate action an operator
     * takes deliberately, from a different form. So the money was not on its
     * way; nothing had been started. The promised follow-up email is
     * OrderRefunded, which is driven by a `refunds` row settling — an event
     * that, for an order nobody has refunded, never happens. The customer waits,
     * and then writes to the shop.
     *
     * NOTHING HAS BEEN INVENTED IN ITS PLACE, and no refund policy has been
     * guessed at. The store has never written one down and this is not the file
     * to write one in. What is said instead is what this order's own rows
     * record, and only that — the same restraint the Gulf delivery window got.
     *
     * THREE CASES, BECAUSE THE TRUTH IS DIFFERENT IN EACH. A single sentence
     * vague enough to cover all three would be a sentence that told a cash
     * customer nothing and a card customer less:
     *
     *   1. A REFUND IS ON THE BOOKS. `refunds` carries pending or succeeded rows
     *      against this order, so a refund of that amount HAS been started, and
     *      saying so is a fact rather than a promise. OrderRefunded is what tells
     *      them it has settled, and it really is sent, because a settled row is
     *      what triggers it.
     *
     *   2. NOTHING WAS EVER TAKEN. PaymentRefunder::capturedFils() is 0, which
     *      means neither `captured_at`/`captured_total` nor `paid_at` is set:
     *      no gateway captured anything and nothing was ever recorded as paid.
     *      That covers every cash-on-delivery order — CashOnDelivery::start()
     *      deliberately leaves `paid_at` null and the courier never goes — and
     *      every card order abandoned before the gateway confirmed. There is
     *      nothing to send back and the email says exactly that.
     *
     *   3. MONEY WAS TAKEN AND NO REFUND HAS BEEN RECORDED. The one case where
     *      the customer is owed something and the application cannot say what
     *      will happen about it, because nothing has happened yet. It states the
     *      amount and the absence, both of which are facts, and then prints
     *      whatever the owner has written in `mail_cancelled_refund_note` on
     *      Store → Mail. That setting ships BLANK: this is a hole only the owner
     *      can fill, and a default sentence written here would be the same
     *      invention that was just removed.
     *
     * IT IS ASKED OF THE PAYMENT RECORD, NOT OF THE GATEWAY ID. `payment_method
     * === 'cod'` would be a second copy of a fact that already has a home, and
     * it would answer wrongly for an imported WooCommerce order (OrderImporter
     * writes a real `paid_at` from `date_paid`) and for any provider added
     * later. capturedFils() and refundedFils() are the same two methods
     * PaymentRefunder itself decides a ceiling with, so this email and the
     * refund screen can never disagree about whether an order was paid.
     *
     * THE MONEY IS RENDERED PLAIN, NOT AS Money::format() MARKUP. The body is a
     * prose string printed through Blade's {{ }} in the HTML part, which is what
     * keeps the owner's own sentence from arriving as markup. A figure carrying
     * a <span> would have to be printed unescaped, and that would unescape the
     * operator's note beside it. Full precision, like every other figure in an
     * order email — see OrderEmailPresenter's header for why a receipt may not
     * round.
     */
    public const CANCELLED_REFUND_NOTE = 'mail_cancelled_refund_note';

    /*
     * ── THE SIX CONSTANTS BELOW ARE NOW THE ENGLISH SOURCE, NOT THE OUTPUT ──
     *
     * Lane FB moved the wording of the dispatch and cancellation emails into
     * App\Services\Translation\InterfaceStrings, under `email.order_status.*`,
     * so that a customer who checked out in Arabic is written to in Arabic.
     * What is rendered is now the KEY; these keep the English and, far more
     * usefully, the argument for why each sentence says what it says — which is
     * the half a key cannot carry and the half that took the longest to get
     * right.
     *
     * They are not dead: OrderPaperworkLabelsAreKeyedTest reads every one of them
     * and fails if the English here and the English in InterfaceStrings ever
     * stop being the same sentence. That is the only failure mode a second
     * English source has, and it is silent without the test.
     */

    /** What is said when a refund really has been recorded against the order. */
    private const CANCELLED_REFUNDED = 'A refund of %s has been recorded against it.';

    /** And when the shop has no record of ever having been paid. */
    private const CANCELLED_NOTHING_TAKEN = 'Our records show no payment taken on this order, so there is nothing to refund.';

    /** And when there is, and nothing has been started. */
    private const CANCELLED_UNREFUNDED = 'Our records show %s paid on this order and no refund recorded against it yet.';

    /**
     * The delivery estimate in WORDING['shipped'] is a UAE one, and this store
     * does not only ship to the UAE.
     *
     * ShippingSeeder has carried a "Gulf Countries" zone — Saudi Arabia,
     * Kuwait, Qatar, Bahrain, Oman — since the port began, priced at its own
     * flat rate. Every one of those customers was nevertheless told, in
     * writing, that "delivery in the UAE normally takes one to three working
     * days from dispatch" about a parcel that was never going to the UAE. The
     * sentence was not merely irrelevant to them: it is a delivery promise, and
     * it was the wrong one.
     *
     * WHAT THIS SAYS INSTEAD, AND WHAT IT DELIBERATELY DOES NOT SAY. It does
     * not quote a Gulf delivery window, because nobody has measured one. The
     * UAE figure above is the owner's, from the storefront's own delivery text;
     * a "three to seven working days" invented here to fill the gap would be
     * the same class of untruth in the other direction, and it would be
     * invented by the person least qualified to invent it. So the estimate is
     * simply dropped and the two things that ARE known are said. If the owner
     * wants a figure for the Gulf zone, it belongs in settings beside the
     * storefront's `delivery_texts`, not in this constant.
     */
    private const SHIPPED_ABROAD = 'Your order has left us and is with the courier. Deliveries outside the UAE take longer than local ones and also wait on customs clearance in your country, so please allow a few extra days.';

    /**
     * And when the order does not say where it is going.
     *
     * An order with no country on either address — an import, a half-filled
     * manual order — gets no estimate at all rather than a guessed one. Saying
     * nothing about timing is the only sentence that is certainly true.
     *
     * IT USED TO OFFER TRACKING AS WELL, and this shop has none. There is no
     * tracking number, no carrier reference and no courier integration anywhere
     * in this application — no column, no setting, no service. What
     * /track-my-order/ shows is the order's own `status` pill, which changes
     * when an operator types a new status and at no other time. So "your
     * tracking will update as it moves" described a parcel being followed by
     * something nobody built, and the one update it could ever produce comes
     * from a person at a keyboard rather than from the parcel. Removed rather
     * than reworded: a claim with nothing behind it is not softened, and the
     * email already links to the order and says plainly what that link can and
     * cannot do.
     *
     * It is SHIPPED_DISPATCHED with nothing after it, and that is the point:
     * the only sentence certainly true of a parcel whose destination this order
     * does not record is that it has gone.
     */
    private const SHIPPED_UNKNOWN = self::SHIPPED_DISPATCHED;

    /**
     * The half of the dispatch email that is true of every destination.
     *
     * One copy of it, because all three branches open with it and a fourth
     * spelling of the same sentence is a fourth place to correct it.
     */
    private const SHIPPED_DISPATCHED = 'Your order has left us and is with the courier.';

    /**
     * WHAT THE DISPATCH EMAIL SAYS ABOUT TIMING, AND WHY IT IS A SECOND BOX.
     *
     * The constant in WORDING['shipped'] above is a delivery promise for one
     * country, written in a PHP file. The owner's own editable UAE wording lives
     * in `delivery_default_text` (Store → Delivery & Shipping → Delivery lines)
     * and is read by App\Support\DeliveryLine and by nothing else. So the day he
     * rewrites his delivery line, this email goes on saying the old thing, and
     * nothing anywhere notices the two have parted company.
     *
     * IT IS NOT THE SAME SENTENCE AND MAY NOT BE SUBSTITUTED FOR IT. The two are
     * anchored to different events:
     *
     *   this one              measured FROM DISPATCH. It is sent at the moment
     *                         the parcel leaves.
     *   delivery_default_text measured FROM THE ORDER. It is printed under Place
     *                         order, before the order exists.
     *
     * On this shop that gap is a configured quantity rather than a quibble:
     * Store → Ecommerce → Delivery carries `dispatch_cutoff_hour` (15) and
     * `dispatch_days`, and the product page builds an arrival date out of both
     * precisely because ordering and dispatching are not the same moment. An
     * order placed at 16:00 on a Thursday is not dispatched that day. Printing
     * the storefront's line here would therefore quietly shorten a promise, in
     * the direction that gets a shop complained about.
     *
     * So it is its own box on Store → Mail, labelled for the clock it is
     * measured on, and SHIPPED BLANK. Blank means this email says exactly what
     * it says today — bodyFor() returns WORDING['shipped'][2] untouched — so a
     * shop that applies the package and never opens the screen tells every
     * customer precisely what it told them before.
     *
     * IT GOVERNS THE HOME-COUNTRY BRANCH ONLY. SHIPPED_ABROAD deliberately
     * quotes no window, because no Gulf transit time has been measured; a box
     * that filled that silence would be the invention the previous lane refused
     * to make. If the owner wants a Gulf figure it needs a measured one first.
     */
    public const SHIPPED_TIMING_KEY = 'mail_shipped_timing_note';

    /** The store's own country: the one destination WORDING['shipped'] describes. */
    private const HOME_COUNTRY = 'AE';

    public string $status;

    /**
     * What this order's own rows say about money going back, or ''.
     *
     * Worked out in the constructor, where the Order model is still in hand,
     * and kept as a finished string: OrderMail deliberately keeps only the
     * presented array, and this class has no business holding a model it would
     * then be tempted to read columns off inside a template. Empty for every
     * status but `cancelled`.
     */
    public string $refundSentence = '';

    /**
     * The owner's own sentence for a manually-sent on-hold email ("What we
     * need: ..."), or ''. Plain text from the order screen, printed escaped.
     */
    public string $note = '';

    /** The button: where it goes and what it says. Built from the model here. */
    public string $ctaUrl = '';

    public string $ctaLabel = '';

    /**
     * (19 Dec 2026) The Quiqup parcel behind a shipped order: ['id' => Quiqup's own order number, 'url' =>
     * its track-parcel.quiqup.com page], or null. The owner: "Shipped with Quiqup with their tracking url and
     * the order id from quiqup itself ... Track Order should lead to the quiqup website". Only a tracking link
     * Quiqup itself issued (ShipmentSync::trackingUrl re-checks the host) is ever printed.
     *
     * @var array{id: int, url: string}|null
     */
    public ?array $quiqup = null;

    /** 'card' | 'tabby' | 'tamara' | null — App\Support\PaymentMethodWords. */
    private ?string $payMethod = null;

    public function __construct(Order $order, string $status, string $note = '')
    {
        parent::__construct($order);

        $this->status = $status;
        $this->note = mb_substr(trim(str_replace(["\r\n", "\r"], "\n", $note)), 0, 500);

        // 2.60.376: a failed payment names its method — "Your Tabby payment did
        // not go through" — see App\Support\PaymentMethodWords.
        $this->payMethod = \App\Support\PaymentMethodWords::key((string) $order->payment_method);

        if ($status === 'cancelled') {
            $this->refundSentence = $this->refundSentenceFor($order);
        }

        /*
         * THE BUTTON OPENS ON ANY DEVICE NOW (Lane RL). It used to be
         * /checkout/success, which only the browser that placed the order may
         * open. A payment that failed gets "Complete your order", to the signed
         * page where that order can be paid; every other status gets the
         * signed status page. Guarded: a link that cannot be signed (no
         * APP_KEY) falls back to the old address rather than costing the
         * customer the email.
         */
        try {
            if ($status === 'failed') {
                $this->ctaUrl = \App\Support\OrderLinks::payUrl($order);
                $this->ctaLabel = __('email.reminder.button');
            } else {
                $this->ctaUrl = \App\Support\OrderLinks::trackUrl($order);
                $this->ctaLabel = in_array($status, self::TRACKABLE, true)
                    ? __('email.order_status.track_button')
                    : __('email.order_status.view_order');
            }
        } catch (\Throwable) {
            $this->ctaUrl = (string) ($this->order['trackUrl'] ?? '');
            $this->ctaLabel = __('email.order_status.view_order');
        }

        if ($status === 'shipped') {
            $this->quiqup = self::quiqupParcel((int) $order->getKey());
            if ($this->quiqup !== null) {
                $this->ctaUrl = $this->quiqup['url'];
                $this->ctaLabel = __('email.order_status.quiqup_button');
            }
        }
    }

    /** @return array{id: int, url: string}|null  The order's live Quiqup booking with a Quiqup tracking link. One query. */
    public static function quiqupParcel(int $orderId): ?array
    {
        try {
            $s = \Illuminate\Support\Facades\DB::table('shipments')->where('order_id', $orderId)->whereNotNull('active_key')
                ->whereNotNull('qq_id')->where(fn ($q) => $q->whereNull('state')->orWhere('state', '!=', 'cancelled'))
                ->orderByDesc('id')->first(['qq_id', 'tracking_url']);
        } catch (\Throwable) {
            return null;   // never cost the customer the email
        }
        $url = $s === null ? null : \App\Services\Quiqup\ShipmentSync::trackingUrl($s->tracking_url);

        return $url === null ? null : ['id' => (int) $s->qq_id, 'url' => $url];
    }

    /**
     * The true sentence about money for THIS cancelled order. See the three
     * cases set out above CANCELLED_REFUND_NOTE.
     *
     * GUARDED, and for the reason OrderMail's own header gives about branding:
     * OrderMailer's try exists so that a receipt which cannot be built costs the
     * checkout nothing, and the same applies here. This reads the `refunds`
     * table; if that read fails, the money sentence is dropped and the
     * cancellation itself is still said — the half that matters most, and the
     * half that is certainly true whatever the database is doing.
     */
    private function refundSentenceFor(Order $order): string
    {
        try {
            $refunder = app(\App\Services\Payments\PaymentRefunder::class);

            $refunded = $refunder->refundedFils($order);

            if ($refunded > 0) {
                return __('email.order_status.cancelled_refunded', [
                    'amount' => OrderEmailPresenter::plain($refunded, \App\Support\Money::receiptDecimals($refunded)),
                ]);
            }

            $captured = $refunder->capturedFils($order);

            if ($captured <= 0) {
                return __('email.order_status.cancelled_nothing_taken');
            }

            $sentence = __('email.order_status.cancelled_unrefunded', [
                'amount' => OrderEmailPresenter::plain($captured, \App\Support\Money::receiptDecimals($captured)),
            ]);

            $note = trim((string) app(SettingsService::class)->get(self::CANCELLED_REFUND_NOTE, ''));

            return $note === '' ? $sentence : $sentence . ' ' . $note;
        } catch (\Throwable $e) {
            Log::warning('cancellation refund sentence unavailable', [
                'order_id' => $order->getKey(),
                'exception' => class_basename($e),
                'message' => $e->getMessage(),
            ]);

            return '';
        }
    }

    /**
     * The sentence that follows the heading, for the event this actually is.
     *
     * `shipped` varies by where the parcel is going; `cancelled` varies by what
     * this order's rows say about money. The country comes from
     * OrderEmailPresenter, which reads the shipping address and falls back to
     * the billing one — the same choice it makes for the address it prints, so
     * the estimate and the address can never describe two different places.
     */
    private function bodyFor(string $default): string
    {
        if ($this->status === 'cancelled') {
            return $this->refundSentence === ''
                ? $default
                : $default . ' ' . $this->refundSentence;
        }

        if ($this->status !== 'shipped') {
            return $default;
        }

        $country = (string) ($this->order['destinationCountry'] ?? '');

        return match (true) {
            $country === self::HOME_COUNTRY => $this->homeShippedBody($default),
            $country === '' => __('email.order_status.shipped_dispatched'),
            default => __('email.order_status.shipped_abroad'),
        };
    }

    /**
     * The home-country dispatch sentence: the owner's timing line, or today's.
     *
     * $default is WORDING['shipped'][2] and is returned UNTOUCHED while the box
     * is blank, which is the shipped state — see SHIPPED_TIMING_KEY for why the
     * storefront's delivery line is not read here instead.
     *
     * GUARDED, for the reason refundSentenceFor() is guarded and OrderMail's
     * header gives about branding: this reads the settings table, and a table
     * read that fails must not be why a customer hears nothing about a parcel
     * that has already left. The fallback is the constant, so the failure costs
     * the wording the owner typed and nothing else.
     */
    private function homeShippedBody(string $default): string
    {
        try {
            $note = trim((string) app(SettingsService::class)->get(self::SHIPPED_TIMING_KEY, ''));
        } catch (\Throwable $e) {
            Log::warning('dispatch timing note unavailable', [
                'exception' => class_basename($e),
                'message' => $e->getMessage(),
            ]);

            return $default;
        }

        // The NOTE is the owner's own sentence from Store → Mail and is not
        // translated — see the exclusion in InterfaceStrings' header. Only the
        // half this file says is.
        if ($note === '') {
            return $default;
        }

        $lead = __('email.order_status.shipped_dispatched');

        /*
         * THE BOX IS FOR WHAT COMES AFTER THE FIRST SENTENCE, and a box that
         * already starts with it printed it twice. On the live shop, 10
         * October: "Your order has left us and is with the courier. Your order
         * has left us and is with the courier." in the editor's preview and in
         * a customer's inbox, with the delivery window gone. The label says
         * "printed after ...", but a sentence that reads naturally on its own
         * is exactly what anybody types into a box. So the lead is taken off
         * the front of the note when the note already carries it, and a note
         * that is ONLY the lead adds nothing, so the email says its own
         * default rather than one sentence short of it.
         */
        $squash = static fn (string $s): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $s)));
        $leadKey = $squash($lead);

        if ($leadKey !== '' && str_starts_with($squash($note), $leadKey)) {
            $note = trim(mb_substr(trim((string) preg_replace('/\s+/u', ' ', $note)), mb_strlen($leadKey)));

            if ($note === '') {
                return $default;
            }
        }

        return $lead . ' ' . $note;
    }

    /** Is this a status a customer gets told about at all? */
    public static function handles(string $status): bool
    {
        return array_key_exists($status, self::WORDING);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine());
    }

    /**
     * The line the customer sees in their inbox, in their own language — Lane FJ.
     *
     * The headings and bodies were keyed and this was not, so an order placed
     * in Arabic produced an Arabic email under an English subject. That is not
     * a cosmetic half-job: the subject is the part of the message that shows
     * before anything is opened, and for a dispatch notice it is often the only
     * part that gets read.
     *
     * WHY THE CONSTANT STAYS AND THIS IS LOOKED UP BY KEY. Exactly the argument
     * displayWording() makes below: WORDING is what handles() asks which
     * statuses are worth an email at all, and three test files read it by name.
     * A const cannot call __(), so the English lives there and the DISPLAY copy
     * comes from the strings table, with OrderPaperworkLabelsAreKeyedTest
     * holding the two Englishes to each other.
     *
     * THE PLACEHOLDERS CHANGE SHAPE AND MUST NOT CHANGE MEANING. The constant
     * carries sprintf's `%1$s` (the store) and `%2$s` (the order number); the
     * key carries `:store` and `:number`. Named is the point rather than a
     * convention: a translator who needs the order number first writes :number
     * first, where getting a positional pair the wrong way round yields "Your
     * KBB-10427 order Aisha Beauty Co is on its way" — grammatical, plausible
     * and wrong, which is precisely what SettingsBlankAndSupportIdentityTest
     * was written to catch and still catches.
     *
     * $status is matched against the closed list rather than interpolated into
     * a key, for the reason displayWording() gives: a status that somehow
     * reached here cannot compose a key that does not exist and render its own
     * name at a customer. The default arm is the constant, rendered exactly as
     * it was before this change.
     *
     * NAMED subjectLine() AND NOT subject(). Illuminate\Mail\Mailable already
     * declares a PUBLIC subject(), so a private subject() here is a fatal
     * "access level must be public" the moment the class is loaded — a 500 on
     * every dispatch email, from a method name.
     */
    private function subjectLine(): string
    {
        [$subject] = self::WORDING[$this->status];

        $replace = ['store' => $this->brandName(), 'number' => $this->orderNumber()];

        return match ($this->status) {
            'shipped' => __('email.order_status.shipped_subject', $replace),
            'cancelled' => __('email.order_status.cancelled_subject', $replace),
            'processing' => __('email.order_status.processing_subject', $replace),
            'onhold' => __('email.order_status.onhold_subject', $replace),
            'completed' => __('email.order_status.completed_subject', $replace),
            'refunded' => __('email.order_status.refunded_subject', $replace),
            'failed' => $this->payMethod !== null
                ? __('email.order_status.failed_subject_method', ['method' => \App\Support\PaymentMethodWords::name($this->payMethod)])
                : __('email.order_status.failed_subject', $replace),
            default => sprintf($subject, $this->brandName(), $this->orderNumber()),
        };
    }

    /**
     * The display wording, looked up by key — Lane FB.
     *
     * WHY THE CONSTANT IS STILL THE SOURCE AND THIS IS STILL BY KEY. WORDING
     * has three jobs and only one of them is wording: handles() asks it which
     * statuses are worth an email at all, DispatchEmailTimingTest asserts that
     * bodyFor() hands WORDING['shipped'][2] back BY IDENTITY while the owner's
     * timing box is blank, and CancellationEmailTruthTest reads it to prove what
     * the cancellation email does not promise. A const cannot call __(), so the
     * English stays there and the DISPLAY copy is looked up here.
     *
     * The two Englishes are held to each other by OrderPaperworkLabelsAreKeyedTest
     * rather than by anybody remembering — the failure mode of a second English
     * source is that one of them is silently stale.
     *
     * $status is not interpolated into the key: it is matched against the closed
     * list so a status that somehow reached here cannot compose a key that does
     * not exist and render its own name at a customer.
     *
     * @return array{0:string,1:string}  [heading, body default]
     */
    private function displayWording(): array
    {
        [, $heading, $body] = self::WORDING[$this->status];

        return match ($this->status) {
            'shipped' => [__('email.order_status.shipped_heading'), __('email.order_status.shipped_body')],
            'cancelled' => [__('email.order_status.cancelled_heading'), __('email.order_status.cancelled_body')],
            'processing' => [__('email.order_status.processing_heading'), __('email.order_status.processing_body')],
            'onhold' => [__('email.order_status.onhold_heading'), __('email.order_status.onhold_body')],
            'completed' => [__('email.order_status.completed_heading'), __('email.order_status.completed_body')],
            'refunded' => [__('email.order_status.refunded_heading'), __('email.order_status.refunded_body')],
            'failed' => match ($this->payMethod) {
                'card' => [__('email.order_status.failed_heading_method', ['method' => \App\Support\PaymentMethodWords::name('card')]), __('email.order_status.failed_body_card')],
                'tabby' => [__('email.order_status.failed_heading_method', ['method' => \App\Support\PaymentMethodWords::name('tabby')]), __('email.order_status.failed_body_tabby')],
                'tamara' => [__('email.order_status.failed_heading_method', ['method' => \App\Support\PaymentMethodWords::name('tamara')]), __('email.order_status.failed_body_tamara')],
                default => [__('email.order_status.failed_heading'), __('email.order_status.failed_body')],
            },
            default => [$heading, $body],
        };
    }

    public function content(): Content
    {
        [$heading, $body] = $this->displayWording();

        return new Content(
            view: 'emails.order-status',
            text: 'emails.order-status-text',
            with: [
                'kitTitle' => (string) $this->envelope()->subject,
                'heading' => $heading,
                'body' => $this->bodyFor($body),
                'status' => $this->status,
                'note' => $this->note,
                'ctaUrl' => $this->ctaUrl,
                'ctaLabel' => $this->ctaLabel,
                'trackable' => in_array($this->status, self::TRACKABLE, true),
                'quiqup' => $this->quiqup,
            ],
        );
    }
}
