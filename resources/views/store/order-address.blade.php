{{--
    "Update my address" (4 Dec 2026) — opened from the address request email. The address on the order, the four
    fields of the order-received page's card (same labels, same rule: OrderAddressController::apply), one button.
    A plain form, no script. $order is null for a forged, expired or other-order link: the same block for all three.
--}}
@extends('layouts.store')
@php use App\Support\Url; use App\Support\AddressRegions; @endphp
@section('title', __('store.order_address.page_title'))
@section('no-trust-strip', '1')

@push('styles')
<style>
.kbbad{max-width:520px;margin:0 auto;padding:28px 16px 48px}
.kbbad-card{background:#fff;border:1px solid var(--line-2);border-radius:16px;padding:24px 22px}
.kbbad-eb{font-size:11.5px;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:var(--pink-deep)}
.kbbad h1{font-size:23px;line-height:1.25;margin:6px 0 8px;color:var(--ink)}
.kbbad .lede{font-size:14.5px;line-height:1.55;color:var(--ink-2);margin:0}
.kbbad-now{margin-top:16px;background:#FFF5F8;border:1px solid #F7DDE6;border-radius:12px;padding:12px 14px;font-size:14.5px;line-height:1.6;color:var(--ink)}
.kbbad-now b{display:block;font-size:11.5px;letter-spacing:.06em;text-transform:uppercase;color:var(--pink-deep);margin-bottom:2px}
.kbbad label{display:block;margin-top:14px;font-size:12.5px;font-weight:700;color:var(--ink-2)}
.kbbad input,.kbbad select{display:block;width:100%;box-sizing:border-box;margin-top:6px;border:1.5px solid var(--line-2);border-radius:12px;padding:12px 14px;font:inherit;font-size:16px;color:var(--ink);background:#fff}
.kbbad input:focus,.kbbad select:focus{outline:0;border-color:var(--pink);box-shadow:0 0 0 3px rgba(224,86,123,.18)}
.kbbad-err{margin-top:12px;font-size:13px;color:#B4472B;font-weight:600}
.kbbad-btn{margin-top:18px;width:100%;min-height:48px;border:0;border-radius:12px;background:var(--pink);color:#fff;font:inherit;font-weight:700;font-size:16px;cursor:pointer}
.kbbad-btn:hover{background:var(--pink-deep)}
.kbbad-done{margin-top:16px;background:#E9F6EE;color:#2E7D4F;border-radius:12px;padding:13px 14px;font-weight:600;font-size:14.5px;line-height:1.5}
.kbbad-more{margin-top:14px;font-size:13.5px;color:var(--ink-2)}
</style>
@endpush

@section('content')
<div class="kbbad">
    <div class="kbbad-card">
    @if ($order === null)
        <h1>{{ __('store.order_address.heading') }}</h1>
        <p class="lede">{{ __('store.order_phone.not_found') }}</p>
        <p class="kbbad-more"><a href="{{ Url::to('/track-my-order/') }}">{{ __('store.order_pay.find_order') }}</a></p>
    @else
        @php
            $kbbAdCountry = strtoupper((string) ($ship['country'] ?? 'AE')) ?: 'AE';
            $kbbAdListed = AddressRegions::has($kbbAdCountry);
            $kbbAdState = (string) (AddressRegions::canonical($kbbAdCountry, (string) ($ship['state'] ?? '')) ?? '');
        @endphp
        <div class="kbbad-eb">{{ __('store.order_phone.order_label', ['number' => $order->order_number]) }}</div>
        <h1>{{ __('store.order_address.heading') }}</h1>
        @if ($saved)
            <div class="kbbad-now"><b>{{ __('email.address_request.row_have') }}</b>@foreach ($lines as $line){{ $line }}@if (! $loop->last)<br>@endif @endforeach</div>
            <div class="kbbad-done" role="status">&#10003; {{ __('store.order_received.check_done') }}</div>
        @elseif (! $open)
            <p class="lede">{{ __('store.order_phone.closed') }}</p>
        @else
            <p class="lede">{{ __('store.order_address.lead') }}</p>
            <div class="kbbad-now"><b>{{ __('email.address_request.row_have') }}</b>@forelse ($lines as $line){{ $line }}@if (! $loop->last)<br>@endif @empty&mdash;@endforelse</div>
            <form method="post" action="{{ Url::to('/order-address') }}?{{ http_build_query(['order' => (string) $order->order_number, 't' => $token]) }}">
                @csrf
                <label>{{ __('store.order_received.check_line1') }}<input name="line1" maxlength="255" autocomplete="shipping address-line1" value="{{ $ship['line1'] ?? '' }}" required></label>
                <label>{{ __('store.order_received.check_line2') }}<input name="line2" maxlength="255" autocomplete="shipping address-line2" value="{{ $ship['line2'] ?? '' }}"></label>
                @if ($kbbAdListed)
                <label>{{ __('store.order_received.check_state') }}<select name="state" required><option value="" @selected($kbbAdState === '')>{{ __('store.order_received.check_state_pick') }}</option>@foreach (AddressRegions::options($kbbAdCountry) as $kbbAdValue => $kbbAdText)<option value="{{ $kbbAdValue }}" @selected($kbbAdState === $kbbAdValue)>{{ $kbbAdText }}</option>@endforeach</select></label>
                @else
                <label>{{ __('store.order_received.check_state') }}<input name="state" maxlength="120" value="{{ $ship['state'] ?? '' }}"></label>
                @endif
                <label>{{ __('store.order_received.check_phone') }}<input name="phone" type="tel" maxlength="40" autocomplete="tel" dir="ltr" value="{{ $ship['phone'] ?? '' }}" required></label>
                @if ($error !== '')<div class="kbbad-err" role="alert">{{ $error }}</div>@endif
                <button type="submit" class="kbbad-btn">{{ __('store.order_received.check_save') }}</button>
            </form>
        @endif
    @endif
    </div>
</div>
@endsection
