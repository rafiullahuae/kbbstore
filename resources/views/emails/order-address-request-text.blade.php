{!! $eyebrow !!}

{!! $heading !!}

{!! wordwrap($body, 72) !!}

{!! __('email.address_request.row_have') !!}:
@foreach ($addressLines as $line)
{!! $line !!}
@endforeach

{!! __('email.address_request.button') !!}
{!! $addressUrl !!}

{!! wordwrap(__('email.address_request.note'), 72) !!}

{!! __('email.kit.chip_order') !!}: {!! $order['number'] !!} · {!! $order['totalPlain'] !!}

@include('emails.partials.support-text')
