<!doctype html>
<html lang="{{ app()->getLocale() }}">
@php
    $s = $velvet['layout'];
    $photo = $velvet['portrait'];
    $above = ($s['qr_position'] ?? 'below') === 'above';
    $qrTop = $above ? 518 : 575;
    $width = min(157, $s['width'] * 3.7);
    $radius = ['arch'=>'100pt 100pt 0 0','round'=>'100pt','square'=>'0'][$s['frame']];
    $names = $event->coupleDisplayName() ? [$event->couple_name_1, $event->couple_name_2] : [$event->title];
    $fit = fn ($value, $max) => max(8, min($max, 535 / max(1, mb_strlen($value))));
@endphp
<head>
<meta charset="utf-8">
<style>
@page{margin:0}
body{margin:0;text-align:center;font-family:"DejaVu Serif",serif;color:{{ $s['ink'] }};line-height:1.1}
.paper{position:fixed;left:0;top:0;width:420pt;height:816pt;background:{{ $s['background'] }}}
.border{position:absolute;left:10pt;top:10pt;width:398pt;height:794pt;border:1pt solid {{ $s['accent'] }}}
.inner{left:15pt;top:15pt;width:389pt;height:785pt;border-width:.5pt}
.gold{color:{{ $s['accent'] }};font-family:"DejaVu Sans",sans-serif}
.row{position:absolute;left:32pt;width:356pt;word-wrap:break-word}
.qr-frame{position:absolute;left:121pt;top:{{ $qrTop-5 }}pt;width:176pt;height:176pt;border:1pt solid {{ $s['accent'] }}}
.qr{position:absolute;left:125pt;top:{{ $qrTop-1 }}pt;width:168pt;height:168pt;border:1pt solid {{ $s['accent'] }};background:white}
</style>
</head>
<body>
<div class="paper"></div><div class="border"></div><div class="border inner"></div>
@if($s['branch'])
@php
    // Dompdf needs a self-contained SVG image for the four botanical corners.
    $accent = $s['accent'];
    $sprig = '<path d="M0 0 Q38 23 84 3" stroke="'.$accent.'" fill="none" stroke-width="1.3"/>';
    foreach ([[5,3,0],[22,10,0],[45,14,0],[68,10,0],[32,12,180],[55,12,180],[80,5,130]] as [$x,$y,$angle]) {
        $sprig .= '<path transform="translate('.$x.' '.$y.') rotate('.$angle.')" d="M0 0 Q-2 -11 -17 -10 Q-11 0 0 0"/>';
    }
    $twig = $sprig.'<g transform="matrix(0 1 1 0 0 0)">'.$sprig.'</g>';
    $art = '<svg xmlns="http://www.w3.org/2000/svg" width="420" height="816" viewBox="0 0 420 816" fill="'.$accent.'">';
    foreach ([[18,18,1,1],[402,18,-1,1],[18,798,1,-1],[402,798,-1,-1]] as [$x,$y,$sx,$sy]) {
        $art .= '<g transform="translate('.$x.' '.$y.') scale('.$sx.' '.$sy.')">'.$twig.'</g>';
    }
@endphp
<img src="data:image/svg+xml;base64,{{ base64_encode($art.'</svg>') }}" style="position:absolute;top:0;left:0;width:420pt;height:816pt" alt="">
<div class="gold row" style="top:20pt;font-size:19pt">❧</div>
@endif
<div class="row" style="top:{{ $photo ? 53 : 80 }}pt;letter-spacing:1.4pt;font-size:{{ $fit($s['heading'],14) }}pt">{{ $s['heading'] }}</div>
@if($photo)
<img src="{{ \App\Support\VelvetGold::squarePortrait($photo) }}" style="position:absolute;left:{{ 209-$width/2 }}pt;top:{{ 239-$width }}pt;width:{{ $width }}pt;height:{{ $width }}pt;border:1pt solid {{ $s['accent'] }};border-radius:{{ $radius }}">
@endif
<div class="row" style="top:{{ $photo ? 249 : 155 }}pt">
@foreach($names as $name)
    @php
        $parts=preg_split('/\s+/u',trim((string)$name),2);
        $size=$fit($parts[0],min($s['size'],$photo ? 39 : 53));
    @endphp
    @unless($loop->first)
        <div class="gold" style="font-size:20pt;margin:{{ min($photo ? 4 : 14,$s['spacing']) }}pt 0">&amp;</div>
    @endunless
    <div style="font-family:Times,serif;font-size:{{ $size }}pt;font-style:{{ $s['style'] }}">{{ $parts[0] }}</div>
    <div style="font-size:{{ $fit($parts[1]??'',16) }}pt">{{ $parts[1]??'' }}</div>
@endforeach
</div>
<div class="row" style="top:425pt">
    <div class="gold" style="font-size:16pt">── ✦ ──</div>
    <div style="font-size:14pt;margin-top:5pt">{{ strtoupper($event->event_date?->format('d M Y') ?? '') }} @if($event->event_time) • {{ date('g:i A', strtotime($event->event_time)) }} @endif</div>
    <div style="font-size:{{ $fit($event->venue??'',14) }}pt;margin-top:4pt">{{ $event->venue }}</div>
</div>
<div class="row" style="top:{{ $above ? 735 : 512 }}pt">
    <div class="gold" style="font-size:10pt;letter-spacing:2pt">MARTI SHARAF</div>
    <div style="font-size:{{ $fit($ticket->holder_name,16) }}pt;margin-top:5pt">{{ $ticket->holder_name }}</div>
</div>
<div class="qr-frame"></div>
<img class="qr" src="{{ $qrDataUri }}" alt="{{ __('velvet.gate') }}">
<div class="row gold" style="top:{{ $qrTop+181 }}pt;font-size:11pt;font-weight:bold;letter-spacing:1.5pt">EKAADH · {{ $ticket->ticket_code }}</div>
</body></html>
