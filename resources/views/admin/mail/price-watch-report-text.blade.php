@php $aed = fn ($f) => $f === null ? '-' : 'AED '.number_format($f / 100, ($f % 100) === 0 ? 0 : 2); $names = ['gone' => 'Became unavailable', 'up' => 'Price up', 'seller' => 'Seller changed', 'back' => 'Became available', 'down' => 'Price down']; @endphp
Prices Updates{{ $test ? ' (test email)' : '' }} — {{ count($rows) }} changed product(s), worst first.

@foreach ($rows as $p)
{{ $p['brand'] }} — {{ $p['name'] }} (our price {{ $aed($p['selling']) }})
{{ $p['url'] }}
@foreach ($p['changes'] as $c)
  * {{ $names[$c['type']] ?? $c['type'] }} on {{ $c['platform'] }}: {{ $aed($c['from']) }} -> {{ $aed($c['to']) }}@if ($c['type'] === 'seller') ({{ $c['prev_seller'] ?? '-' }} -> {{ $c['seller'] ?? '-' }})@endif

@endforeach

@endforeach
Admin: Prices Updates → Supplier prices.
