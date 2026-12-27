{{-- Router: picks real invitation template by design id --}}
@php
    $compact = $compact ?? false;
    $showQr = $showQr ?? true;
    $template = \App\Support\TicketDesigns::templateView($design);
    $cardData = \App\Support\InvitationCardData::hydrate($design, $ticket ?? null, $compact, $showQr);
@endphp
@if(($design['blade_key']??'')==='studio')
    @php
        $snapshot = $design['velvet'] ?? \App\Support\VelvetGold::stored($ticket->event);
        $snapshot ??= ['layout'=>['studio'=>\App\Support\InvitationStudio::release($design['id']), 'variant'=>'plain']];
        $entry = $showQr && filled($qrImage??'');
        $qr = !$entry ? null : (str_starts_with($qrImage,'data:image/png;') ? $qrImage : app(\App\Services\TicketQrService::class)->pngDataUri($ticket->ticket_code,480));
    @endphp
    @include('invitations.partials.studio',['event'=>$ticket->event,'guest'=>$ticket->holder_name])
@elseif(! $showQr && !empty($design['velvet']))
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
