{{-- Router: picks real invitation template by design id --}}
@php
    $compact = $compact ?? false;
    $showQr = $showQr ?? true;
    $template = \App\Support\TicketDesigns::templateView($design);
    $cardData = \App\Support\InvitationCardData::hydrate($design, $ticket ?? null, $compact, $showQr);
@endphp
@if(! $showQr && !empty($design['velvet']))
    @include('invitations.partials.velvet', ['velvet' => $design['velvet'], 'event' => $ticket->event, 'guest' => $ticket->holder_name])
@else
@include($template, array_merge($cardData, [
    'ticket' => $ticket,
    'qrImage' => $qrImage ?? '',
    'design' => $design,
    'compact' => $compact,
    'showQr' => $showQr,
]))
@endif
