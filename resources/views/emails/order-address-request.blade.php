{{--
    "Ask to confirm address" (4 Dec 2026) — App\Mail\OrderAddressRequest. The UAE number email's shape: the soft line
    above the heading, the address on the order in a pink box, one button to the signed page
    (OrderLinks::addressUrl), and the order chip, help box, sign-off and footer every order email carries.
    Every address line is the customer's own text, printed escaped.
--}}
@extends('emails.kit.order')
@php
    $k = \App\Services\Mail\Kit\MailKit::for($brand ?? []);
    $kitTitle = $kitTitle ?? $heading;
    $kitPreheader = __('email.address_request.preheader');
    $kitHeroView = 'emails.kit.hero-pill';
    $kitHero = ['spark', 'pink', $eyebrow, $heading, $body];
    $kitTracker = null;
    $kitShowItems = false;
    $kitShowTotals = false;
    $kitShowInfo = false;
    $kitCta = [__('email.address_request.button'), $addressUrl, __('email.address_request.note')];
    $kitWhy = __('email.kit.why_order', ['site' => $k['site']]);
    $kitTemplate = 'order_address_request';
@endphp

@section('kit_before')
<tr><td class="px" style="padding:18px 24px 4px;font-family:{!! $k['sans'] !!};"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#FFF5F8" style="background:#FFF5F8;border:1px solid #F7DDE6;border-radius:14px;">
<tr><td class="ink2" style="padding:14px 16px 6px;font-family:{!! $k['sans'] !!};font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#B0446A;">&#128205; {{ __('email.address_request.row_have') }}</td></tr>
<tr><td class="ink" style="padding:0 16px 14px;font-family:{!! $k['sans'] !!};font-size:14.5px;line-height:1.6;color:#2B2328;">@forelse ($addressLines as $line){{ $line }}@if (! $loop->last)<br>@endif @empty&mdash;@endforelse</td></tr>
</table></td></tr>
@endsection
