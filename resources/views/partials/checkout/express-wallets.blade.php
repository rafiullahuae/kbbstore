{{--
    Apple Pay and Google Pay on /checkout/ — Stripe's Express Checkout Element.

    ═══════════════════════════════════════════════════════════════════════════
    WHAT THIS REPLACED
    ═══════════════════════════════════════════════════════════════════════════

    Two buttons that did nothing:

        <div class="express" aria-hidden="true">
          <button type="button" class="xbtn xapple" tabindex="-1"> Apple&nbsp;Pay</button>
          <button type="button" class="xbtn xgoogle" tabindex="-1">…Pay</button>
        </div>

    They were drawn on every checkout, on every browser, with no listener behind
    them and no gateway behind that — `aria-hidden` and `tabindex="-1"` kept a
    screen reader and a keyboard away from them, which is a fair description of
    what they were: a picture of a feature. This is the feature.

    ═══════════════════════════════════════════════════════════════════════════
    IT RIDES THE CARD GATEWAY. THERE IS NO SECOND PAYMENT PIPELINE
    ═══════════════════════════════════════════════════════════════════════════

    Apple Pay and Google Pay are CARD wallets: the PaymentMethod Stripe returns
    from either sheet has `type: card` and carries `card.wallet.type`. So the
    money moves over the same PaymentIntent a typed card moves over — the one
    StripeGateway::openIntent() opens with `payment_method_types: ['card']`,
    which already admits both and needed no widening. `orders.payment_method`
    stays `stripe`, and the capturer, the refunder, the voider, the ledger and
    the reconciler are untouched: a wallet order is refundable by exactly the
    same button as a card order, on day one.

    ═══════════════════════════════════════════════════════════════════════════
    THE ONE BEHAVIOUR THAT MATTERS MOST: NEVER A DEAD BUTTON
    ═══════════════════════════════════════════════════════════════════════════

    A shopper offered Apple Pay on a browser that cannot do Apple Pay is worse
    off than one who was never offered it — they press it, nothing happens, and
    they have learned that this shop's checkout is broken. So the row is drawn
    `hidden`, and the ONLY thing that reveals it is Stripe telling us, in the
    element's `ready` event, that this browser has a wallet with a card in it.
    If `availablePaymentMethods` comes back empty, or the element fails to load,
    or Stripe.js never arrives, the row and its "or pay with" divider are
    REMOVED FROM THE DOCUMENT rather than left hidden — there is then no gap, no
    stray divider, and nothing to press.

    Four gates have already passed on the server before this partial renders at
    all (App\Services\Payments\Wallets): the card gateway is switched on, its
    secret key is present, its publishable key is present, and the merchant has
    switched that wallet on in Store → Payments. The browser gate above is the
    fifth and it is the only one that can be asked from here.

    ═══════════════════════════════════════════════════════════════════════════
    WHY THE SCRIPT IS IN THE VIEW
    ═══════════════════════════════════════════════════════════════════════════

    The same reason partials/checkout/stripe-elements gives at length: this host
    serves BUILT assets and has no Node, so anything added under resources/js
    ships inert until somebody rebuilds the bundle off-server. A checkout that
    cannot take a payment is an outage, so the code that takes it travels in the
    view that draws it, where a package is enough on its own.

    js.stripe.com IS NOT LOADED HERE. partials/checkout/stripe-elements loads it
    later in the same document, under exactly the condition that makes this
    partial render — Stripe on offer with a publishable key — so a second
    <script src> would be a second copy of the same file. This waits for it
    instead, and if it never arrives it removes the row. See waitForStripe().
    `requires_capture` COUNTS AS A FINISHED PAYMENT (Lane SR). Under Store ->
    Payments -> Stripe -> "Authorise only, capture later" an approved card
    stops at requires_capture, not succeeded: the money is held for the shop
    and the order is confirmed exactly as a captured one. Treating it as a
    failure would show the shopper an error for a card the bank approved.
--}}
@php
    /*
     * Everything this row needs, decided on the server.
     *
     * $gateways is the checkout's own list of what may be paid with, so
     * `stripe` being in it means the card gateway passed every gate
     * GatewayRegistry applies to THIS basket — configured, enabled, and
     * available for this total and country. The wallet switches sit on top of
     * that, and App\Services\Payments\Wallets is the one place they are read;
     * the footer, the basket and the product page ask the same object.
     */
    $kbbWallets = app(\App\Services\Payments\Wallets::class);
    $kbbStripe = app(\App\Services\Payments\GatewayRegistry::class)->find('stripe');
    $kbbStripeOnOffer = $kbbStripe instanceof \App\Services\Payments\Gateways\StripeGateway
        && in_array('stripe', array_column($gateways ?? [], 'id'), true);

    $kbbApplePay = $kbbStripeOnOffer && $kbbWallets->applePay();
    $kbbGooglePay = $kbbStripeOnOffer && $kbbWallets->googlePay();

    /*
     * Appearance -> Checkout page -> 13 October layout -> "Apple Pay as the
     * second payment method".
     *
     * 2.60.496, the owner: "i wanted the apple pay also in the list, without
     * the disturbance to the top express checkout ... express checkout will
     * also show, and also the apple pay only in the list too." So the Express
     * row is drawn and run EXACTLY as before, Apple Pay and Google Pay, and the
     * list row is a SECOND, separate copy of the script below (its own Stripe
     * object, its own deferred elements group, its own Element, Apple Pay
     * only) mounted under the total. Same endpoints, same amount check, same
     * release on failure. 2.60.495 had moved the one Element out of the top
     * row instead, and the row was gone; that is what this undoes.
     */
    $kbbApRow = $kbbApplePay && app(\App\Services\CheckoutPage::class)->lo('apple_row');
    $kbbEceModes = $kbbApRow ? [false, true] : [false];

    /*
     * The figure the sheet opens with, from the server, in integer fils.
     *
     * The same arithmetic place() uses to write `orders.total`: this basket's
     * total for the country the page was rendered for, plus the gift fee from
     * settings, plus the gateway's own surcharge. It is refreshed from
     * /checkout/wallet/amount whenever anything that can move it changes, and
     * it is checked against the order's real total before a penny is taken.
     *
     * A zero or negative total means there is nothing to pay for, and Stripe
     * refuses an Element with such an amount — so the row is not rendered at
     * all rather than rendered and then failing to load.
     */
    $kbbSettings ??= app(\App\Services\SettingsService::class);
    $kbbBasketTotal = (int) ($totals['total'] ?? 0);

    // CheckoutController::giftFee(), read the same way it reads it: the form
    // posts WHETHER they want wrapping and settings hold what it costs. A price
    // from the request would be a price the browser chose.
    $kbbGiftFee = ($kbbSettings->get('gift_enabled', '1') && session('kbb_gift'))
        ? (int) $kbbSettings->get('gift_fee', '1500')
        : 0;

    $kbbWalletAmount = $kbbBasketTotal
        + $kbbGiftFee
        + ($kbbStripeOnOffer ? $kbbStripe->feeFils($kbbBasketTotal) : 0);

    /*
     * The language the sheet and its button label are drawn in.
     *
     * THE SAME VALUE partials/checkout/stripe-elements COMPUTES, from the same
     * class, because the two are one decision: a checkout whose card fields
     * speak Arabic and whose Apple Pay button speaks the phone's language is
     * the defect half-fixed. App\Support\StripeLocale says which way the
     * fallback goes and why it is not `auto`.
     */
    $kbbStripeLocale = \App\Support\StripeLocale::current();
@endphp
{!! request()->query('kbbdiag') === '1' ? view('partials.checkout.wallet-diag', ['kbbWalletDiagServer' => [
    'row_drawn' => ($kbbApplePay || $kbbGooglePay) && $kbbWalletAmount > 0,
    'card_gateway_offered' => $kbbStripeOnOffer,
    'apple_pay_offered' => $kbbApplePay,
    'google_pay_offered' => $kbbGooglePay,
    'amount_fils' => $kbbWalletAmount,
    'currency' => 'aed',
]])->render() : '' !!}@if (($kbbApplePay || $kbbGooglePay) && $kbbWalletAmount > 0)
{{-- INVISIBLE UNTIL STRIPE SAYS A WALLET IS THERE. Both nodes carry the hook the
     script removes them by, so a browser with no wallet is left with the
     payment list exactly as it was before this round.

     NOT `hidden`, AND THAT IS THE FIX (Lane WL, 9 October 2026). The owner had
     both wallets on, the domain registered and green in Stripe, a card in
     Google Wallet on Android Chrome — and no button. This row used to carry
     `hidden`, and `.kbb-checkout [hidden]{display:none!important}` in
     checkout.blade.php beats the inline display:block beside it, so Stripe's
     Express Checkout Element was mounted into a display:none box. Stripe's own
     pattern for "hide until ready" is visibility:hidden on a box that is laid
     out; a display:none box has no width for the element to draw its buttons
     in. So: laid out at full width, visibility:hidden, height 0 and clipped
     (no gap, no layout shift for a shopper without a wallet, and nothing to
     click or read — aria-hidden), and show() takes all of it off. --}}
{{-- UNDER THE COUPON BOX NOW, with a heading above and an OR line below
     (Lane CO: "bring the apple google pay row to above, right after the coupon
     box nicely with Express checkout grey same heading ... and bottom OR with a
     nice seperator"). The heading is the third node the script reveals and
     removes with the other two, so a shopper with no wallet sees none of them
     and the coupon box sits on the form exactly as before. Its words are
     Appearance -> Checkout page -> Coupon, express & sign in, escaped. --}}
<p class="co-xc-h" data-kbb-express-head hidden>{{ app(\App\Services\CheckoutPage::class)->expressHeading() }}</p>
<div class="express" style="display:block;visibility:hidden;height:0;overflow:hidden;margin:0" data-kbb-express data-kbb-express-pending aria-hidden="true">
    <div data-kbb-express-mount></div>
    <p class="pay-note" data-kbb-express-error role="status" aria-live="polite" hidden></p>
</div>
<div class="ordiv co-xc-or" data-kbb-express-divider hidden>{{ __('store.checkout.express_or') }}</div>
@if ($kbbApRow)
<div class="express" style="display:none" data-kbb-ap-row aria-hidden="true"><div data-kbb-express-mount></div><p class="pay-note" data-kbb-express-error hidden></p></div>
@endif
@foreach ($kbbEceModes as $kbbEceApay)
<script>
(function () {
  'use strict';

  var FORM = document.getElementById('kbbCheckoutForm');
@if ($kbbEceApay)
  /* The list row's own copy (2.60.496): its own hidden holder, and never the
     Express row's heading or OR line, which belong to the copy above. */
  var ROW = document.querySelector('[data-kbb-ap-row]');
  var DIVIDER = null;
  var HEAD = null;
@else
  var ROW = document.querySelector('[data-kbb-express]');
  var DIVIDER = document.querySelector('[data-kbb-express-divider]');
  var HEAD = document.querySelector('[data-kbb-express-head]');
@endif

  if (!FORM || !ROW) return;

  /* ?kbbdiag=1 only (partials/checkout/wallet-diag); null on every other load. */
  var DIAG = window.kbbWalletDiag || null;
@if ($kbbEceApay)
  DIAG = null; // ?kbbdiag=1 reports the Express row's copy only
@endif

  var PK          = @json($kbbStripe->publishableKey());
  /* See stripe-elements for why this is set on the Stripe object as well as on
     the group: the constructor governs the error strings Stripe.js METHODS
     return — result.error.message from confirmPayment(), which say() prints
     verbatim — and the group governs what is drawn inside the sheet, including
     the "Buy with Apple Pay" / "Buy with Google Pay" label itself. */
  var LOCALE      = @json($kbbStripeLocale);
  var APPLE       = @json($kbbApplePay);
  var GOOGLE      = @json($kbbGooglePay && ! $kbbEceApay);
  /* 2.60.495: Apple Pay as a row of the payment list (see the @php above). */
  var APAY        = @json($kbbEceApay);
  var AMOUNT_URL  = @json(\App\Support\Url::to('/checkout/wallet/amount'));
  var PLACE_URL   = @json(\App\Support\Url::to('/checkout/place'));
  var PAID_URL    = @json(\App\Support\Url::to('/checkout/card/paid'));
  var ABANDON_URL = @json(\App\Support\Url::to('/checkout/card/abandon'));

  var TEXT = {
    details: @json(__('store.checkout.wallet_details_first')),
    moved:   @json(__('store.checkout.wallet_total_moved')),
    failed:  @json(__('store.checkout.wallet_failed'))
  };

  /* The server's figure, in integer fils. Never parsed out of anything the
     page displays — a formatted "AED 220.00" turned back into a number is a
     float on a money path, and this project keeps money integral end to end. */
  var amount = @json($kbbWalletAmount);

  var stripe = null;
  var elements = null;
  var busy = false;

  /* ------------------------------------------------------------- the row */

  function gone(why) {
    if (DIAG) { DIAG.gone(ROW, DIVIDER, why || 'unknown'); return; }
    /* REMOVED, not hidden. A hidden row leaves a gap in the grid and a
       divider announcing a thing that is not there; and `hidden` can be
       overridden by a stylesheet, while a node that is not in the document
       cannot be shown by anything. */
    if (ROW && ROW.parentNode) ROW.parentNode.removeChild(ROW);
    if (DIVIDER && DIVIDER.parentNode) DIVIDER.parentNode.removeChild(DIVIDER);
    if (HEAD && HEAD.parentNode) HEAD.parentNode.removeChild(HEAD);
  }

  function show() {
    if (DIAG) { DIAG.shown(); }
    /* Everything the pending state put on, taken off: the row is in the flow
       at its natural height, visible and readable. (Lane WL.) */
    ROW.removeAttribute('data-kbb-express-pending');
    ROW.removeAttribute('aria-hidden');
    ROW.style.cssText = 'display:block';
    ROW.hidden = false;
    if (DIVIDER) DIVIDER.hidden = false;
    if (HEAD) HEAD.hidden = false;
  }

  function say(message) {
    if (APAY) { apSay(message || TEXT.failed); return; }
    var box = ROW.querySelector('[data-kbb-express-error]');
    if (!box) return;
    box.textContent = message || TEXT.failed;
    box.hidden = false;
  }

  function quiet() {
    var box = ROW.querySelector('[data-kbb-express-error]');
    if (!box) return;
    box.textContent = '';
    box.hidden = true;
  }

  /* ---------------------------------------- Apple Pay as a row (2.60.495) */

  /* The slot under the total of the order block on show: the box at the foot
     of the page on a phone, the summary column on a laptop. Asked each time,
     because checkout.js replaces both blocks on every coupon and quantity
     answer. */
  function apSlot() {
    var phone = window.matchMedia && window.matchMedia('(max-width: 900px)').matches;
    var scope = phone ? document.querySelector('.kbb-mobile-order') : document.getElementById('kbbSummary');
    return scope ? scope.querySelector('[data-kbb-ap-slot]') : null;
  }
  function apSay(message) {
    var slot = apSlot();
    var box = slot ? slot.querySelector('[data-kbb-ap-err]') : null;
    if (!box) return;
    box.textContent = message || '';
    box.hidden = !message;
  }
  /* The row: shown once Stripe says this device has Apple Pay, again after
     the list is re-drawn, and the choice carried across a re-draw. Its radio
     has no name, so choosing it un-chooses the gateways by hand and the
     gateways un-choose it. */
  var apReady = false;
  var apPicked = false;
  function apRow() {
    var li = document.querySelector('[data-kbb-ap-li]');
    if (li && apReady) li.hidden = false;
    var pick = document.getElementById('payment_method_applepay');
    if (pick && apPicked && !pick.checked) {
      pick.checked = true;
      FORM.querySelectorAll('input[name="payment_method"]').forEach(function (r) { r.checked = false; });
    }
  }
  if (APAY) {
    FORM.addEventListener('change', function (e) {
      var t = e.target;
      if (!t) return;
      if (t.id === 'payment_method_applepay' && t.checked) {
        apPicked = true;
        FORM.querySelectorAll('input[name="payment_method"]').forEach(function (r) { r.checked = false; });
        apSay('');
      } else if (t.name === 'payment_method' && t.checked) {
        apPicked = false;
        var pick = document.getElementById('payment_method_applepay');
        if (pick) pick.checked = false;
      }
    });
    var payList = document.getElementById('payment');
    if (payList && window.MutationObserver) {
      new MutationObserver(function () { apRow(); }).observe(payList, { childList: true });
    }
  }

  /* ---------------------------------------------------------- the plumbing */

  async function post(url, body) {
    var response = await fetch(url, {
      /* Same-origin said out loud, for the reason stripe-elements gives: every
         one of these endpoints identifies the shopper by cookie alone, so a
         request without them does not fail as unauthenticated — it reads as an
         empty basket, which is the confusing failure rather than the obvious
         one. */
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': (window.KBB && window.KBB.csrf) || '',
        'X-Requested-With': 'XMLHttpRequest',
        Accept: 'application/json'
      },
      body: JSON.stringify(body || {})
    });

    var parsed = null;
    try { parsed = await response.json(); } catch (e) { parsed = null; }

    return { ok: response.ok, status: response.status, body: parsed };
  }

  function field(name) {
    var el = FORM.querySelector('[name="' + name + '"]');
    return el ? el.value : '';
  }

  /*
   * The whole form, as place() expects it, with two deliberate overrides.
   *
   *   payment_method — forced to `stripe` whatever radio happens to be
   *     selected. The wallet IS the card gateway; a shopper who left Cash on
   *     delivery selected and then tapped Apple Pay is asking to pay by card,
   *     and place() would otherwise place a COD order and take no money.
   *
   *   save_card — cleared. "Save this card for future purchases" is a tick
   *     beside the typed-card fields and belongs to them. What a wallet hands
   *     over is a device token for one payment, and keeping it on file is a
   *     larger promise than anything on this page made.
   */
  function payload() {
    var data = new FormData(FORM);
    var out = {};
    data.forEach(function (value, key) { out[key] = value; });
    out.payment_method = 'stripe';
    out.save_card = '';
    /* A Firefox-restored body _token can be stale; the header carries this
       load's (see checkout.blade.php). */
    delete out._token;
    return out;
  }

  /* What the wallet sheet handed over fills a box the shopper left empty (or an email that is not one); a box the
     shopper typed in is never overwritten. The sheet's name goes into the name box, its phone and email likewise. */
  /* App\Rules\StorefrontEmail::passes(), line for line, so a typed email the server would refuse is replaced by the
     sheet's before the order is placed -- never refused after the shopper has authorised the payment. */
  function emailOk(v) {
    if (typeof v !== 'string' || v === '' || v.length > 254 || /[^\x21-\x7E]/.test(v)) return false;
    var parts = v.split('@');
    if (parts.length !== 2 || /["(),:;<>\[\]\\]/.test(v)) return false;
    var local = parts[0], domain = parts[1];
    if (local === '' || local.length > 64 || local.charAt(0) === '.' || local.slice(-1) === '.' || local.indexOf('..') !== -1) return false;
    return /^(?:[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?\.)+[A-Za-z]{2,}$/.test(domain);
  }

  function fromSheet(out, b, wallet) {
    var typed = (out.billing_email || '').trim();
    out.billing_email = (b.email && (!emailOk(typed) || typed.length > 160)) ? b.email : typed;
    if (b.phone && !(out.billing_phone || '').trim()) out.billing_phone = b.phone;
    if (b.name && !(out.billing_first_name || '').trim()) out.billing_first_name = b.name;
    /* tells place() the order came from the Apple Pay / Google Pay sheet, which asks the form for the email only */
    out.express_wallet = wallet === 'google_pay' ? 'google_pay' : 'apple_pay';
    return out;
  }

  /* ------------------------------------------------------------ the amount */

  /*
   * Ask the server what this basket costs, and tell the Element.
   *
   * Debounced, and only ever called for a shopper who actually has a wallet —
   * the Element is not created until `ready` says so, and this is not wired up
   * until then either. A quantity tap, a coupon, a country change and the gift
   * tick can each move the total, and they do it through four different
   * endpoints; asking the one server-side figure after any of them is one
   * mechanism instead of four.
   *
   * A failure is silent ON PURPOSE. The sheet keeps the figure it had, and the
   * comparison in confirm() below is what stops a wrong one being charged —
   * so a dropped request costs a retry at worst and never a wrong amount.
   */
  var pending = null;

  function refreshAmount() {
    if (pending) { clearTimeout(pending); }

    pending = setTimeout(async function () {
      pending = null;

      try {
        var answer = await post(AMOUNT_URL, {
          country: field('billing_country'),
          state: field('billing_state')
        });

        if (!answer.ok || !answer.body || answer.body.ok !== true) return;

        var next = parseInt(answer.body.amount, 10);

        if (!isFinite(next) || next <= 0 || next === amount) return;

        amount = next;
        if (elements) elements.update({ amount: amount });
      } catch (e) { /* keep the figure we have; confirm() checks it */ }
    }, 350);
  }

  /* --------------------------------------------------------------- the flow */

  async function release(order) {
    /* Give the basket back: cancel the intent at Stripe, return the stock and
       the coupon, put the cart to `active`. Best effort and never thrown —
       the shopper is already being told what happened, and an order left
       `pending` is recovered by the same sweep that recovers an abandoned card
       attempt. */
    try { await post(ABANDON_URL, { order: order }); } catch (e) {}
  }

  function boot() {
    stripe = window.Stripe(PK, { locale: LOCALE });

    /*
     * A SECOND elements() GROUP, deliberately, and it does not disturb the
     * first. partials/checkout/stripe-elements creates its three card fields
     * from a plain stripe.elements() with no mode; the Express Checkout
     * Element needs a DEFERRED group that knows the amount and currency up
     * front. Two groups on one page is Stripe's own arrangement for exactly
     * this, and it means not one byte of the card form changed this round.
     *
     * `paymentMethodTypes: ['card']` MATCHES THE INTENT. StripeGateway opens
     * every intent with `payment_method_types: ['card']`, and a group that
     * assumed automatic payment methods would disagree with it at confirm
     * time. If one of the two ever changes, both change.
     */
    var groupOptions = {
      mode: 'payment',
      amount: amount,
      currency: 'aed',
      paymentMethodTypes: ['card'],
      locale: LOCALE
    };
    elements = stripe.elements(groupOptions);

    var eceOptions = {
      /* The sheet collects the shopper's email and phone: the form is not asked for them (see the click handler). */
      emailRequired: true,
      phoneNumberRequired: true,
      /*
       * 'never' is not the same as leaving one out. It tells Stripe not to
       * offer that wallet even where the browser has it, which is what makes
       * the merchant's switch in Store → Payments actually govern the button
       * rather than merely govern the logo beside it.
       *
       * Link, PayPal and Amazon Pay are all 'never'. None of them is a card
       * wallet, none would be accepted by an intent restricted to `card`, and
       * none is a payment this shop has agreed to take.
       */
      paymentMethods: {
        applePay: APPLE ? 'auto' : 'never',
        googlePay: GOOGLE ? 'auto' : 'never',
        link: 'never',
        paypal: 'never',
        amazonPay: 'never'
      },
      buttonType: { applePay: 'buy', googlePay: 'buy' },
      /* Both buttons side by side, and no "more" chevron. Stripe REFUSES
         `overflow: 'never'` together with `maxRows: 1` -- it throws "options.
         layout.overflow: 'never' is only supported when options.layout.maxRows
         is 0" -- and the Element was never drawn, on any phone, for either
         wallet (measured on kbeautybliss.com with real Stripe.js, 9 October).
         maxRows 0 is "as many rows as needed"; with only Apple Pay and Google
         Pay ever offered and two columns, that is still one row. */
      layout: { maxColumns: 2, maxRows: 0, overflow: 'never' }
    };
    if (DIAG) { DIAG.boot(PK, groupOptions, eceOptions); }
    var ece = elements.create('expressCheckout', eceOptions);

    ece.on('ready', function (event) {
      if (DIAG) { DIAG.ready(event); }
      var available = event && event.availablePaymentMethods;

      /* Row mode: Apple Pay or nothing. The row stays hidden on any device
         Stripe does not offer Apple Pay on, and the pay button is untouched. */
      if (APAY) {
        if (!available || !available.applePay) {
          gone('Stripe\'s ready event listed no Apple Pay');
          return;
        }
        if (!apReady) {
          apReady = true;
          apRow();
          wireRefresh();
        }
        return;
      }

      /* THE GATE. No wallet on this browser, no row on this page. */
      if (!available || (!available.applePay && !available.googlePay)) {
        gone('Stripe\'s ready event listed no Apple Pay or Google Pay');
        return;
      }

      show();
      wireRefresh();
    });

    /* Stripe could not draw it — a blocked domain, a wallet that disappeared,
       a network that went away. Same answer as no wallet at all. */
    ece.on('loaderror', function (event) {
      if (DIAG) { DIAG.loadError(event); }
      gone('Stripe reported loaderror');
    });

    /*
     * PRESSED, BEFORE THE SHEET OPENS.
     *
     * event.resolve() is what opens it, so NOT calling it is how the sheet is
     * refused. A form with a missing email or address cannot become an order,
     * so opening a payment sheet over it would ask the shopper to authorise a
     * payment that place() is about to turn down — the sheet must not open at
     * all, and the field that needs filling in is scrolled to and focused
     * instead.
     */
    ece.on('click', function (event) {
      quiet();

      /* APPLE PAY AND GOOGLE PAY ARE NEVER STOPPED BY THE FORM (the owner, 4 Dec 2026: "if for apple pay, for sure
         the system should not stop in any case, just collect the payment and on thank you customer can update the
         details" -- then: "apply it only for apple pay / google pay, for the rest, the phone and email will be
         required. as before."). The sheet is asked for the shopper's email and phone instead -- the wallet already
         holds both -- and confirm() below writes them into any box left empty. The card form, Tabby, Tamara and cash
         on delivery keep every check they had.
         The two are asked for in eceOptions (emailRequired / phoneNumberRequired), where @stripe/stripe-js 10.5
         declares them; the same keys on event.resolve() are marked @deprecated there.
         MUTATION: put `if (!formReady()) return;` back here and CheckoutWalletFirstTest is red. */
      event.resolve();
    });

    /*
     * AUTHORISED IN THE SHEET. Nothing has been charged yet.
     *
     * Order of operations, and each step is where it is for a reason:
     *
     *   1. one at a time — `busy` is a courtesy, and the real guards are on the
     *      server. Placing an order marks the cart `converted` and CartService
     *      only ever resolves an `active` one, so a second POST arrives with no
     *      basket and cannot mint a second order; and StripeGateway::start()
     *      reuses an intent the order already has, with Stripe's own
     *      Idempotency-Key underneath it.
     *   2. elements.submit() — Stripe's own validation of the group.
     *   3. place() — the order and the intent, written from the form as it
     *      reads now, with the amount computed server-side.
     *   4. THE COMPARISON. If the order's real total is not the figure the
     *      sheet showed, nothing is confirmed: the order is released, the
     *      basket comes back and the shopper is told the total moved. This is
     *      the last line of defence behind refreshAmount(), and it is the one
     *      that makes it impossible to charge a figure nobody agreed to.
     *   5. confirmPayment with `redirect: 'if_required'` — 3-D Secure on a
     *      wallet is rare but real, and Stripe runs it over this page.
     *   6. tell the shop, then go. If that report never arrives the webhook
     *      marks the order paid anyway, so a failure there must not keep the
     *      shopper off their order-received page for a payment that worked.
     */
    ece.on('confirm', async function (event) {
      if (busy) { event.paymentFailed({ reason: 'fail' }); return; }

      busy = true;
      quiet();

      var order = null;

      try {
        var submitted = await elements.submit();

        if (submitted && submitted.error) {
          event.paymentFailed({ reason: 'fail' });
          say(submitted.error.message || TEXT.failed);
          busy = false;
          return;
        }

        var placed = await post(PLACE_URL, fromSheet(payload(), event.billingDetails || {}, event.expressPaymentType));

        if (!placed.ok || !placed.body || placed.body.ok !== true
            || placed.body.action !== 'confirm' || !placed.body.client_secret) {
          event.paymentFailed({ reason: 'fail' });
          say((placed.body && placed.body.error) || TEXT.failed);
          busy = false;
          return;
        }

        order = placed.body.order;

        /* 4 — the amounts must agree, to the fil. */
        if (parseInt(placed.body.amount, 10) !== amount) {
          event.paymentFailed({ reason: 'fail' });
          await release(order);
          say(TEXT.moved);
          refreshAmount();
          busy = false;
          return;
        }

        var result = await stripe.confirmPayment({
          elements: elements,
          clientSecret: placed.body.client_secret,
          confirmParams: { return_url: placed.body.return_url },
          redirect: 'if_required'
        });

        if (result.error) {
          /*
           * A DECLINED WALLET IS RELEASED RATHER THAN RETRIED, and that is the
           * one place this differs from the card path on purpose.
           *
           * A declined card leaves the intent in `requires_payment_method`,
           * alive and retryable, and the card form deliberately keeps the
           * order so a second card reuses it. A wallet has no second card on
           * this page: what the sheet handed over was a single-use token, and
           * the next attempt is a fresh authorisation in a fresh sheet. Keeping
           * the order would hold this basket's stock and its coupon against an
           * intent nothing can now confirm, and would leave a second script on
           * this page (the card form's) unaware that an order is already open.
           *
           * So the basket comes back, the shopper reads Stripe's own sentence
           * about why, and the card fields below are still there if they would
           * rather type one.
           */
          event.paymentFailed({ reason: 'fail' });
          await release(order);
          say(result.error.message || TEXT.failed);
          refreshAmount();
          busy = false;
          return;
        }

        var intent = result.paymentIntent;

        if (!intent || (intent.status !== 'succeeded' && intent.status !== 'processing' && intent.status !== 'requires_capture')) {
          event.paymentFailed({ reason: 'fail' });
          await release(order);
          say(TEXT.failed);
          busy = false;
          return;
        }

        /*
         * ══════════════════════════════════════════════════════════════════
         * THE PLACE-ORDER OVERLAY, AND WHY IT IS RAISED **HERE** AND NOWHERE
         * EARLIER ON THIS PATH. (Lane PLC)
         * ══════════════════════════════════════════════════════════════════
         *
         * Apple Pay and Google Pay are not our user interface. From the press
         * until this line the shopper has been looking at the BROWSER'S OWN
         * payment sheet — a native surface we cannot layer with, cannot blur
         * and must not compete with. Freezing the page behind it would put a
         * "Placing your order…" card under a sheet that already says what is
         * happening, and leaving that card up while the shopper is choosing a
         * card in the sheet, or has just dismissed it, is the "overlay that
         * outlives its reason" this feature exists to prevent.
         *
         * Every failure above therefore says its piece through say() on the
         * checkout, with no overlay to take down — which is also why none of
         * them has to remember to.
         *
         * By this line the sheet is finished and Stripe has said `succeeded`.
         * The shopper is about to be navigated away, there is a real wait while
         * the shop is told, and the tick is now TRUE. So the overlay goes up
         * for the one moment it belongs: the confirmation, and the wait behind
         * it. Guarded, because a payment path may not depend on a decoration.
         */
        var ov = (window.KBB && window.KBB.placing) || null;
        if (ov) { ov.begin(); }

        /* (Lane PO) The report runs under the tick rather than before it;
           confirmed() opens the received page once both are done (or the
           report has had a second and a half). Same as the card form, and
           (Lane SW) the page is told Stripe's status the same way, so a report
           still running reads "confirming payment", never "Total to pay". */
        var report = post(PAID_URL, { order: order }).catch(function () { /* the webhook has it */ });
        var landing = placed.body.success_url;
        try {
          var lu = new URL(landing, window.location.href);
          lu.searchParams.set('redirect_status', String(intent.status || ''));
          landing = lu.href;
        } catch (e2) { /* the plain address: the wording falls back to "to pay" */ }

        if (ov) { ov.confirmed(landing, report); return; }

        await report;
        window.location.assign(landing);
      } catch (e) {
        /* If the overlay went up a line or two ago and then something threw,
           it comes down with everything else — a frozen shop is not an
           acceptable resting state for a failure. */
        var down = (window.KBB && window.KBB.placing) || null;
        if (down) { down.dismiss(); }

        /*
         * CONTAINED. Whatever went wrong, the shopper must end up with their
         * basket and a sentence, never with a half-placed order and a spinner.
         * If an order was created before the failure it is released here, which
         * is the same call the shopper's own "return to your basket" makes.
         */
        event.paymentFailed({ reason: 'fail' });
        if (order) { await release(order); }
        say(TEXT.failed);
        busy = false;
      }
    });

    if (!APAY) {
      ece.mount(ROW.querySelector('[data-kbb-express-mount]'));
      return;
    }

    /* Row mode: mounted in the slot under the total, and moved -- unmount,
       mount -- when checkout.js replaces that block (a coupon, a quantity) or
       the page crosses the phone width. Each move re-reads the amount, since
       the block is replaced exactly when the total may have moved. */
    var mountedIn = null;
    function place() {
      var slot = apSlot();
      var target = slot ? slot.querySelector('[data-kbb-ap-mount]') : null;
      if (!target || target === mountedIn) return;
      if (mountedIn) { try { ece.unmount(); } catch (e) { /* already detached */ } }
      ece.mount(target);
      mountedIn = target;
      if (apReady) refreshAmount();
    }
    place();
    if (window.MutationObserver) {
      document.querySelectorAll('.kbb-order-slot').forEach(function (slot) {
        new MutationObserver(function () { place(); }).observe(slot, { childList: true });
      });
    }
    if (window.matchMedia) {
      var mq = window.matchMedia('(max-width: 900px)');
      if (mq.addEventListener) mq.addEventListener('change', place);
    }
  }

  /*
   * Anything that can move the total, and nothing that cannot.
   *
   * `change` rather than `input`, so correcting one character of an address
   * does not ask the server five times. #payment is watched as well because
   * the quantity steppers, the coupon box and the one-tap Browsed add all
   * re-render it from the server — that mutation is the signal that a total
   * the shopper did not type has moved.
   */
  function wireRefresh() {
    FORM.addEventListener('change', function () { refreshAmount(); });

    var payment = document.getElementById('payment');

    if (payment && window.MutationObserver) {
      new MutationObserver(function () { refreshAmount(); })
        .observe(payment, { childList: true, subtree: true });
    }

    /* One read at the start, so a page restored from the back/forward cache
       with a basket that moved in another tab does not open a sheet on a
       figure from before. */
    refreshAmount();
  }

  /*
   * partials/checkout/stripe-elements loads js.stripe.com, and it sits LOWER in
   * this document — so Stripe is not defined while this script is parsed. By
   * DOMContentLoaded every parser-inserted script has run, which is the
   * ordinary case and costs nothing.
   *
   * The poll behind it is for the case where that partial has moved, or where
   * the script is slow: twenty attempts at 250ms is five seconds, after which
   * the row is removed rather than left as a button that cannot work. A dead
   * button is the one outcome this file exists to prevent, and "Stripe never
   * loaded" is simply another way to arrive at it.
   */
  var waitStart = Date.now();

  function waitForStripe(attempts) {
    if (typeof window.Stripe === 'function') {
      if (DIAG) { DIAG.stripe(Date.now() - waitStart); }
      try { boot(); } catch (e) { gone('boot threw: ' + (e && e.message)); }
      return;
    }

    if (attempts <= 0) { gone('Stripe.js never loaded'); return; }

    setTimeout(function () { waitForStripe(attempts - 1); }, 250);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { waitForStripe(20); });
  } else {
    waitForStripe(20);
  }
})();
</script>
@endforeach
@endif
