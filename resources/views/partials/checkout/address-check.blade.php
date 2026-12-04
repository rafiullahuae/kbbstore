{{--
    "PLEASE CHECK YOUR DELIVERY ADDRESS" on the order-received page (the owner, 3 Dec 2026): a paid order's address
    often comes from Apple Pay / Google Pay and is wrong, and the team had to call every time. Shown for a paid-method
    order that has not left the shop (OrderAddressController::offered); cash on delivery never sees it. "Yes, it's
    correct" or "Edit address" -> the fields open in place -> "Update address" saves with one request and the card
    says "You're all set now". Every word escaped; the new lines are written with textContent. No measuring.
--}}
@php
    $kbbAcShip = is_array($order->shipping_address) ? $order->shipping_address : [];
    $kbbAcCountry = strtoupper((string) ($kbbAcShip['country'] ?? 'AE')) ?: 'AE';
    $kbbAcListed = \App\Support\AddressRegions::has($kbbAcCountry);
    $kbbAcState = (string) (\App\Support\AddressRegions::canonical($kbbAcCountry, (string) ($kbbAcShip['state'] ?? '')) ?? '');
    // Paid by card / Apple Pay with no address yet (4 Dec 2026: "collect the payment and on thank you customer can
    // update the details"): nothing to confirm, so the boxes open at once and there is no "Yes, it's correct".
    $kbbAcEmpty = trim((string) ($kbbAcShip['line1'] ?? '')) === '';
@endphp
<style>
.kbb-checkout .co-addr{border:2px solid var(--pink);border-radius:16px;background:var(--pink-soft);margin:14px 0;padding:18px 18px 16px}
.kbb-checkout .co-addr h2{margin:0 0 6px}
.kbb-checkout .co-addr .co-lead{margin:0 0 12px}
.kbb-checkout .co-addr-box{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px 14px;line-height:1.55;font-weight:600;color:var(--ink)}
.kbb-checkout .co-addr-acts{display:flex;flex-wrap:wrap;gap:10px;margin-top:12px}
.kbb-checkout .co-addr-acts button,.kbb-checkout .co-addr-f button{min-height:44px;padding:0 20px;border-radius:99px;font-weight:700;font-size:14.5px;cursor:pointer}
.kbb-checkout .co-addr .is-main{background:var(--pink);color:#fff;border:0}
.kbb-checkout .co-addr .is-soft{background:#fff;color:var(--pink-deep);border:1.5px solid var(--pink)}
.kbb-checkout .co-addr-f{display:grid;gap:10px;margin-top:12px}
.kbb-checkout .co-addr-f label{display:grid;gap:4px;font-size:13px;font-weight:600;color:var(--ink-2)}
.kbb-checkout .co-addr-f input,.kbb-checkout .co-addr-f select{min-height:46px;border:1px solid var(--line);border-radius:10px;padding:0 12px;font-size:16px;background:#fff;color:var(--ink);width:100%}
.kbb-checkout .co-addr-done{margin:12px 0 0;padding:12px 14px;border-radius:12px;background:#E8F7EE;color:#14632f;font-weight:700}
.kbb-checkout .co-addr-err{margin:8px 0 0;color:var(--pink-ink);font-weight:600}
.kbb-checkout .co-addr [hidden]{display:none}
</style>
<div class="sec co-addr" id="kbb-addr-check">
    <h2><span class="n">⌂</span> {{ __('store.order_received.check_heading') }}</h2>
    <p class="co-lead">{{ __('store.order_received.check_lead') }}</p>
    <div class="co-addr-box" data-ac-lines{{ $kbbAcEmpty ? ' hidden' : '' }}>@foreach (\App\Http\Controllers\Store\OrderAddressController::lines($kbbAcShip) as $kbbAcLine)<span>{{ $kbbAcLine }}</span>@if (! $loop->last)<br>@endif @endforeach</div>
    <div class="co-addr-acts" data-ac-acts{{ $kbbAcEmpty ? ' hidden' : '' }}>
        <button type="button" class="is-main" data-ac-ok>{{ __('store.order_received.check_ok') }}</button>
        <button type="button" class="is-soft" data-ac-edit>{{ __('store.order_received.check_edit') }}</button>
    </div>
    <form class="co-addr-f" data-ac-form{{ $kbbAcEmpty ? '' : ' hidden' }} novalidate>
        <label>{{ __('store.order_received.check_line1') }}<input name="line1" maxlength="255" autocomplete="shipping address-line1" value="{{ $kbbAcShip['line1'] ?? '' }}" required></label>
        <label>{{ __('store.order_received.check_line2') }}<input name="line2" maxlength="255" autocomplete="shipping address-line2" value="{{ $kbbAcShip['line2'] ?? '' }}"></label>
@if ($kbbAcListed)
        <label>{{ __('store.order_received.check_state') }}<select name="state" required><option value="" @selected($kbbAcState === '')>{{ __('store.order_received.check_state_pick') }}</option>@foreach (\App\Support\AddressRegions::options($kbbAcCountry) as $kbbAcValue => $kbbAcText)<option value="{{ $kbbAcValue }}" @selected($kbbAcState === $kbbAcValue)>{{ $kbbAcText }}</option>@endforeach</select></label>
@else
        <label>{{ __('store.order_received.check_state') }}<input name="state" maxlength="120" value="{{ $kbbAcShip['state'] ?? '' }}"></label>
@endif
        <label>{{ __('store.order_received.check_phone') }}<input name="phone" type="tel" maxlength="40" autocomplete="tel" dir="ltr" value="{{ $kbbAcShip['phone'] ?? '' }}" required></label>
        <div class="co-addr-acts">
            <button type="submit" class="is-main">{{ __('store.order_received.check_save') }}</button>
            <button type="button" class="is-soft" data-ac-cancel{{ $kbbAcEmpty ? ' hidden' : '' }}>{{ __('store.order_received.check_cancel') }}</button>
        </div>
        <p class="co-addr-err" data-ac-err role="alert" hidden>{{ __('store.order_received.check_failed') }}</p>
    </form>
    <p class="co-addr-done" data-ac-done role="status" hidden>✓ {{ __('store.order_received.check_done') }}</p>
</div>
<script>(function(){var c=document.getElementById('kbb-addr-check');if(!c)return;var f=c.querySelector('[data-ac-form]'),a=c.querySelector('[data-ac-acts]'),d=c.querySelector('[data-ac-done]'),e=c.querySelector('[data-ac-err]'),box=c.querySelector('[data-ac-lines]'),busy=false;
function done(){f.hidden=true;a.hidden=true;e.hidden=true;d.hidden=false;}
c.querySelector('[data-ac-ok]').addEventListener('click',done);
c.querySelector('[data-ac-edit]').addEventListener('click',function(){a.hidden=true;d.hidden=true;f.hidden=false;var i=f.querySelector('input');if(i)i.focus();});
c.querySelector('[data-ac-cancel]').addEventListener('click',function(){f.hidden=true;e.hidden=true;a.hidden=false;});
f.addEventListener('submit',function(ev){ev.preventDefault();if(busy)return;busy=true;e.hidden=true;var b=new FormData(f);b.append('order',@json((string) $order->order_number));b.append('_token',(window.KBB&&window.KBB.csrf)||@json(csrf_token()));
fetch(@json(\App\Support\Url::to('/checkout/success/address')),{method:'POST',body:b,credentials:'same-origin',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}}).then(function(r){return r.json().then(function(j){return [r.ok,j];});}).then(function(x){busy=false;if(!x[0]||!x[1].ok){e.hidden=false;return;}
box.hidden=false;box.textContent='';(x[1].lines||[]).forEach(function(l,i){if(i)box.appendChild(document.createElement('br'));var s=document.createElement('span');s.textContent=l;box.appendChild(s);});
var m=document.querySelector('[data-ac-mirror]');if(m){m.textContent='';(x[1].lines||[]).forEach(function(l,i){if(i)m.appendChild(document.createElement('br'));m.appendChild(document.createTextNode(l));});}
done();}).catch(function(){busy=false;e.hidden=false;});});})();</script>
