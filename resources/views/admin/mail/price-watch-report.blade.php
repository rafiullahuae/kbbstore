{{-- Prices Updates: the owner's "what changed" email. Every value escaped; links were host-checked before they got here. --}}
@php
    $aed = fn ($f) => $f === null ? '—' : 'AED '.number_format($f / 100, ($f % 100) === 0 ? 0 : 2);
    $label = ['noon' => 'Noon', 'amazon' => 'Amazon', 'cw' => 'Chemist Warehouse', 'aster' => 'Aster'];
    $say = function (array $c) use ($aed): array {
        return match ($c['type']) {
            'gone' => ['#C0392B', 'Became unavailable', match ($c['detail'] ?? '') { 'unlisted' => 'no longer listed', 'seller' => 'no longer sold by an accepted seller', default => 'out of stock' }.' (was '.$aed($c['from']).')'],
            'up' => ['#C0392B', 'Price up ▲', $aed($c['from']).' → '.$aed($c['to'])],
            'seller' => ['#B9770E', 'Seller changed', ($c['prev_seller'] ?? '—').' → '.($c['seller'] ?? '—')],
            'back' => ['#1E8449', 'Became available', 'now '.$aed($c['to'])],
            default => ['#1E8449', 'Price down ▼', $aed($c['from']).' → '.$aed($c['to'])],
        };
    };
@endphp
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Prices Updates</title></head>
<body style="margin:0;padding:24px;background:#FFF8F5;font-family:Arial,Helvetica,sans-serif;color:#2A2228">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:640px;margin:0 auto;background:#ffffff;border:1px solid #F3D9E1;border-radius:14px">
<tr><td style="padding:22px 24px 8px">
<p style="margin:0 0 4px;font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:#C6395F;font-weight:bold">Prices Updates{{ $test ? ' · test email' : '' }}</p>
<h1 style="margin:0 0 6px;font-size:20px;line-height:1.3">{{ count($rows) === 0 ? 'Nothing changed since the last report' : count($rows).' product'.(count($rows) === 1 ? '' : 's').' changed since the last report' }}</h1>
<p style="margin:0 0 10px;font-size:13px;color:#756C74">Worst first. Noon counts only “Sold by noon”; Amazon only Amazon.ae or Esthetica.</p>
</td></tr>
@foreach ($rows as $p)
<tr><td style="padding:10px 24px;border-top:1px solid #F3E6EA">
<p style="margin:0 0 2px;font-size:12px;color:#756C74">{{ $p['brand'] }}</p>
<p style="margin:0 0 6px;font-size:15px;font-weight:bold"><a href="{{ $p['url'] }}" style="color:#2A2228;text-decoration:none">{{ $p['name'] }}</a> <span style="font-weight:normal;color:#756C74;font-size:13px">· our price {{ $aed($p['selling']) }}</span></p>
@foreach ($p['changes'] as $c)
@php [$col, $head, $txt] = $say($c); $link = $p['platforms'][$c['platform']]['link'] ?? null; @endphp
<p style="margin:0 0 4px;font-size:13.5px;line-height:1.5"><b style="color:{{ $col }}">{{ $head }}</b> · {{ $label[$c['platform']] ?? $c['platform'] }} · {{ $txt }}@if ($link) · <a href="{{ $link }}" style="color:#C6395F">open</a>@endif</p>
@endforeach
</td></tr>
@endforeach
<tr><td style="padding:14px 24px 22px;border-top:1px solid #F3E6EA">
<p style="margin:0;font-size:12.5px;color:#756C74">The full list, with bulk price changes, is in the admin at Prices Updates → Supplier prices. Recipients and the schedule are under Prices Updates → Email reports and Settings.</p>
</td></tr>
</table>
</body>
</html>
