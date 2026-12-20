{{--
    Track an order. Public by design: a guest checkout has no account to sign
    into, so number + email is the only way in.

    THE ORDER-RECEIVED PAGE LINKS HERE WITH THE NUMBER ONLY —
    /track-my-order/?order=123 — and that must stay true. The email is the half
    that proves identity, and a URL gets shared, pasted and kept in history;
    putting the email in it would hand that away. So the number is prefilled
    from the query string and the email field is deliberately left blank for
    the shopper to type.

    ONE ANSWER FOR TWO FAILURES. "No such order" and "wrong email for this
    order" render this same block, word for word. Anything that distinguished
    them would turn a sequential order number into a lookup oracle. The
    controller matches that on the clock as well — see AccountController::track.

    Nothing that is not needed to recognise your own parcel goes on this page:
    no address, no line items, no email. It is a public form.
--}}
@extends('layouts.store')
@php use App\Support\Money; use App\Support\Url; @endphp
@section('title', __('store.track.page_title'))

@push('styles')
<style>
.kbbtr-card{margin-top:24px;border:1px solid var(--line-2);border-radius:14px;overflow:hidden;background:#fff}
.kbbtr-top{display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding:15px 16px;background:var(--cream)}
.kbbtr-top b{flex:1 1 auto;min-width:0;font-size:14px;font-weight:800;color:var(--ink);overflow-wrap:anywhere}
.kbbtr-pill{flex:0 0 auto;border-radius:99px;padding:4px 12px;font-size:11.5px;font-weight:700;
    background:#fff;color:var(--ink-2);border:1px solid var(--line-2)}
.kbbtr-pill.is-done{background:#EEF8F1;border-color:#BFE0CD;color:#1F7D52}
.kbbtr-pill.is-live{background:var(--pink-soft,#FFF1F5);border-color:var(--blush,#F6C9D2);color:var(--pink-deep)}
.kbbtr-pill.is-hold{background:#FFF4E5;border-color:#F3DCB8;color:#B26A00}
.kbbtr-pill.is-off{background:#FDECEF;border-color:#F6C9D2;color:#B3243F}
.kbbtr-rows{padding:6px 16px 14px}
.kbbtr-row{display:flex;justify-content:space-between;gap:16px;padding:8px 0;font-size:12.5px;color:var(--ink-2);
    border-bottom:1px solid var(--line-2)}
.kbbtr-row:last-child{border-bottom:0}
.kbbtr-row span:first-child{color:var(--muted);font-weight:600}
.kbbtr-row span:last-child{text-align:end;font-weight:700;color:var(--ink);overflow-wrap:anywhere}
.kbbtr-msg{margin-top:18px;border-radius:12px;padding:12px 14px;font-size:12.5px;line-height:1.55}
.kbbtr-msg.is-miss{background:#FDECEF;border:1px solid #F6C9D2;color:#B3243F}
.kbbtr-msg.is-slow{background:#FFF4E5;border:1px solid #F3DCB8;color:#B26A00}
@if ($order)/* (20 Dec 2026) Desktop, once an order is shown: wide, the form and the order on the left, the delivery road map on
   the right. The owner: "i want the wide design in desktop, in mobile it's fine". Under 1024px nothing here applies,
   and a page with no order on it is byte-identical to before. */
@media (min-width:1024px){
.auth .auth-grid.kbbtr-w{max-width:1080px}
.kbbtr-w .kbbtr-cols{display:grid;grid-template-columns:minmax(0,5fr) minmax(0,7fr);gap:0 44px;align-items:start}
.kbbtr-w .kbbtr-r>:first-child,.kbbtr-w .kbbtr-map>:first-child{margin-top:0}
.kbbtr-w .kbbtr-map{margin-top:18px}
.kbbtr-w .kbbtr-tl .kbbtr-r{display:contents}
.kbbtr-w .kbbtr-tl .kbbtr-l{grid-column:1;grid-row:1}
.kbbtr-w .kbbtr-tl .kbbtr-card{grid-column:1;grid-row:2;margin-top:24px}
.kbbtr-w .kbbtr-tl .kbbtr-map{grid-column:2;grid-row:1/span 3;margin-top:0}
.kbbtr-w .kbbtr-tl .acw-fine{grid-column:1;grid-row:3}
.kbbtr-w .kbbtr-tl .kbbtr-r>.kbbtr-msg{grid-column:1}
}
@endif</style>
@endpush

@section('content')
@php $ap = app(\App\Services\AccountPanel::class); @endphp
@auth('customer')
{{-- (Lane ACC) A signed-in shopper gets the account bar and menu above the form; a guest's page is unchanged. --}}
<div class="acw wide kac kac-trk">@include('partials.account.chrome', ['kacTitle' => __('store.account.nav_track'), 'kacBack' => '/my-account/', 'kacBackLabel' => __('store.account.to_dashboard'), 'kacActive' => 'track', 'kacTag' => 'p'])</div>
@endauth
<div class="auth {{ $ap->formClass() }}" style="{{ $ap->cssVariables() }}">
    <div class="auth-grid{{ $order ? ' kbbtr-w' : '' }}">
        <div class="authcard">
            @if ($order)<div class="kbbtr-cols{{ ! empty($timeline) ? ' kbbtr-tl' : '' }}"><div class="kbbtr-l">@endif<h1>{{ __('store.track.heading') }}</h1>
            <p class="lede">{{ __('store.track.lead') }}</p>

            <form method="get" action="{{ Url::to('/track-my-order/') }}">
                <div class="fgroup">
                    <x-field name="order" :label="__('store.order_received.fact_order_number')" :value="request('order')" />
                    {{-- Never prefilled from the query string: see the note at
                         the top of this file. --}}
                    <x-field name="email" :label="__('store.checkout.field_email')" type="email" icon="mail" autocomplete="email" />
                </div>
                <button class="go" type="submit">{{ __('store.track.submit') }}</button>
            </form>

            @if ($retryAfter > 0)
                <div class="kbbtr-msg is-slow">
                    {!! trans_choice('store.track.too_many_tries', (int) ceil($retryAfter / 60), ['link' => '<a href="' . e(Url::to('/my-account/orders/')) . '">' . e(__('store.track.too_many_tries_link')) . '</a>']) !!}
                </div>
            @elseif ($notFound)
                {{-- The SAME words for "that order does not exist" and "that is
                     not the email on it". Two messages here would be an
                     enumeration oracle. --}}
                <div class="kbbtr-msg is-miss">
                    {{ __('store.track.not_found') }}
                </div>
            @elseif ($order)
                @php
                    $status = (string) ($order->status ?: 'pending');
                    $statusClass = match (true) {
                        in_array($status, ['completed', 'shipped'], true) => 'is-done',
                        in_array($status, ['processing', 'paid'], true) => 'is-live',
                        in_array($status, ['onhold', 'on-hold', 'pending'], true) => 'is-hold',
                        in_array($status, ['cancelled', 'refunded', 'failed'], true) => 'is-off',
                        default => '',
                    };
                @endphp
                </div><div class="kbbtr-r">
                @if (($payNotice ?? null) === 'paid')
                    <div class="kbbtr-msg" role="status" style="background:#EEF8F1;border:1px solid #BFE0CD;color:#1F7D52">{{ __('store.order_pay.already_paid') }}</div>
                @elseif (($payNotice ?? null) === 'closed')
                    <div class="kbbtr-msg is-slow" role="status">{{ __('store.order_pay.closed') }}</div>
                @endif
                <div class="kbbtr-card">
                    <div class="kbbtr-top">
                        <b>{{ __('store.orders.order_number', ['number' => $order->order_number]) }}</b>
                        <span class="kbbtr-pill {{ $statusClass }}">{{ \App\Support\OrderStatusLabel::for($status) }}</span>
                    </div>
                    <div class="kbbtr-rows">
                        <div class="kbbtr-row"><span>{{ __('store.track.row_placed') }}</span><span>{{ (class_exists(\App\Support\LocalDate::class) ? \App\Support\LocalDate::format($order->created_at, 'j F Y', '—') : (($kbbD = $order->created_at) ? $kbbD->format('j F Y') : '—')) }}</span></div>
                        @if ($order->shipping_method)
                            <div class="kbbtr-row"><span>{{ __('store.checkout.delivery') }}</span><span>{{ $order->shipping_method }}</span></div>
                        @endif
                        @if ($order->completed_at)
                            <div class="kbbtr-row"><span>{{ __('store.track.row_completed') }}</span><span>{{ (class_exists(\App\Support\LocalDate::class) ? \App\Support\LocalDate::format($order->completed_at, 'j F Y') : (($kbbD = $order->completed_at) ? $kbbD->format('j F Y') : '')) }}</span></div>
                        @endif
                        {{-- Both halves kept. Receipt precision, as on the order-detail page
                             and in the emailed receipt — this screen is reached by order number
                             and email, so it is frequently the only copy a guest ever sees. And
                             the label is keyed, so it reaches an Arabic reader in Arabic. --}}
                        <div class="kbbtr-row"><span>{{ __('email.refunded.row_order_total') }}</span><span>{!! Money::format((int) $order->total, \App\Services\Mail\OrderEmailPresenter::ledgerWidth($order)) !!}</span></div>
                    </div>
                </div>
@if (! empty($timeline))<div class="kbbtr-map">@include('partials.account.delivery-timeline', ['tl' => $timeline, 'live' => $tlLive ?? null])</div>@endif
                <p class="acw-fine">{!! __('store.track.signed_up', ['link' => '<a href="' . e(Url::to('/my-account/orders/')) . '">' . e(__('store.track.signed_up_link')) . '</a>']) !!}</p></div></div>
            @endif
        </div>
    </div>
</div>
@endsection
