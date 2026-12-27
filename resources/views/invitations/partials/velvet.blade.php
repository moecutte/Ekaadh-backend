@if(isset($velvet['layout']['studio']))
    @include('invitations.partials.studio', ['snapshot'=>$velvet, 'qr'=>$entryQr??null, 'entry'=>!empty($entryQr)])
@else
@php
    $settings = $velvet['layout'];
    $isEntry = !empty($entryQr);
    $paperHeight = $isEntry ? 816 : 588;
    $withPhoto = !empty($velvet['slot']) || !empty($velvet['portrait']);
    $uid = \Illuminate\Support\Str::random(10);
    $radius = ['arch'=>'50% 50% 0 0', 'round'=>'50%', 'square'=>'0'][$settings['frame']];
    $names = $event->coupleDisplayName() ? [$event->couple_name_1, $event->couple_name_2] : [$event->title];
@endphp
<style>
.vg-paper{container-type:inline-size;width:100%;max-width:420px;margin:auto}
.vg-card{position:relative;background:var(--vg-bg);color:var(--vg-ink);box-sizing:border-box;min-height:140cqw;
    display:flex;flex-direction:column;align-items:center;justify-content:space-evenly;gap:1.5cqw;text-align:center;
    font:4cqw/1.2 Georgia,serif;overflow-wrap:anywhere;padding:12cqw 9cqw}
.vg-card>*{max-width:100%}
.vg-card .vg-guest{padding-bottom:3cqw}
.vg-card.vg-entry{min-height:194.29cqw;padding:10cqw 9cqw}
.vg-entry .vg-guest{padding:0}
.vg-entry .vg-code{padding:1.5cqw 0;font:600 3.2cqw/1.3 system-ui,sans-serif;letter-spacing:.12em;color:var(--vg-gold)}
.vg-entry .vg-code img{display:block;margin:0 auto 2.5cqw;width:41cqw;min-width:144px;max-width:100%;background:white;border:1.5px solid var(--vg-gold);outline:1px solid var(--vg-gold);outline-offset:3px}
.vg-entry .vg-above{order:-1}
.vg-entry .vg-end{display:flex;flex-direction:column;align-items:center;gap:2cqw;width:100%}
.vg-card:before,.vg-card:after{content:'';position:absolute;inset:2cqw;border:.4cqw solid var(--vg-gold);pointer-events:none}
.vg-card:after{inset:3cqw;border-width:.15cqw}
.vg-card svg{position:absolute;inset:0;width:100%;height:100%;color:var(--vg-gold);pointer-events:none}
.vg-card .vg-title{letter-spacing:.17em;font-size:3.7cqw;font-weight:bold;max-width:80%}
.vg-card .vg-photo{display:block;aspect-ratio:1;object-fit:cover;border:.5cqw solid var(--vg-gold);box-sizing:border-box}
.vg-card .vg-rest{font-size:4.4cqw}
/* The canvas exporter places italic baselines lower than the browser. */
.vg-card.invite-capture .vg-rest{margin-top:2.3cqw}
.vg-card.invite-capture .vg-title{margin-bottom:2cqw}
.vg-card .vg-amp{font-size:7cqw;color:var(--vg-gold);line-height:1}
.vg-card .vg-gold{color:var(--vg-gold);font-size:5cqw}
.vg-card .vg-details{font-size:4.2cqw;line-height:1.4}
</style>
<div class="vg-paper">
<article class="vg-card invitation-design-card{{ $isEntry ? ' vg-entry' : '' }}" style="--vg-bg:{{ $settings['background'] }};--vg-gold:{{ $settings['accent'] }};--vg-ink:{{ $settings['ink'] }}">
@if($settings['branch'])
<svg viewBox="0 0 420 {{ $paperHeight }}" preserveAspectRatio="none" aria-hidden="true">
<defs>
<g id="vg{{ $uid }}twig" fill="currentColor">
<path d="M0 0Q38 23 84 3M0 0Q23 38 3 84" stroke="currentColor" fill="none" stroke-width="1.3"/>
<path id="vg{{ $uid }}leaf" d="M0 0Q-2 -11 -17 -10Q-11 0 0 0"/>
<g id="vg{{ $uid }}sprig">
<use href="#vg{{ $uid }}leaf" x="22" y="10"/><use href="#vg{{ $uid }}leaf" x="45" y="14"/><use href="#vg{{ $uid }}leaf" x="68" y="10"/>
<use href="#vg{{ $uid }}leaf" transform="translate(32 12) scale(-1 -1)"/><use href="#vg{{ $uid }}leaf" transform="translate(55 12) scale(-1 -1)"/>
<use href="#vg{{ $uid }}leaf" transform="translate(80 5) rotate(130)"/>
<circle cx="52" cy="5" r="2.2"/><circle cx="24" cy="19" r="2.3"/>
</g>
<use href="#vg{{ $uid }}sprig" transform="matrix(0 1 1 0 0 0)"/>
</g>
</defs>
<use href="#vg{{ $uid }}twig" transform="translate(18 18)"/>
<use href="#vg{{ $uid }}twig" transform="translate(402 18) scale(-1 1)"/>
<use href="#vg{{ $uid }}twig" transform="translate(18 {{ $paperHeight-18 }}) scale(1 -1)"/>
<use href="#vg{{ $uid }}twig" transform="translate(402 {{ $paperHeight-18 }}) scale(-1 -1)"/>
</svg>
@endif
@if(!$withPhoto)<div class="vg-gold">❦</div>@endif
<div class="vg-title">{{ $settings['heading'] }}</div>
@if($withPhoto)
    <img class="vg-photo" alt="{{ __('velvet.photo') }}" style="width:{{ (int) $settings['width'] }}cqw;border-radius:{{ $radius }}"
        @if(!empty($velvet['slot'])) data-velvet-slot="portrait" @else src="{{ $velvet['portrait'] }}" @endif>
@endif
<div>
@foreach($names as $name)
    @php
        $parts = preg_split('/\s+/u', trim((string) $name), 2);
        $size = max(7, min($settings['size']/4.2, 140/max(1, mb_strlen($parts[0]))));
    @endphp
    @unless($loop->first)<div class="vg-amp" style="margin:{{ $settings['spacing']/4.2 }}cqw 0">&amp;</div>@endunless
    <div style="font-size:{{ $size }}cqw;font-style:{{ $settings['style'] }};line-height:1.04">{{ $parts[0] }}</div>
    <div class="vg-rest">{{ $parts[1] ?? '' }}</div>
@endforeach
</div>
<div class="vg-details">
    <div class="vg-gold">─　✤　─</div>
    <b>{{ strtoupper($event->event_date?->format('d M Y') ?? '') }} @if($event->event_time) • {{ date('g:i A', strtotime($event->event_time)) }} @endif</b>
    <div>{{ $event->venue }}</div>
</div>
@if($isEntry)<div class="vg-end">@endif
@if(filled($guest ?? null))<div class="vg-guest"><i>Marti sharaf</i><div>{{ $guest }}</div></div>@endif
@if($isEntry)
    <div class="vg-code {{ ($settings['qr_position'] ?? 'below') === 'above' ? 'vg-above' : '' }}">
        <img src="{{ $entryQr }}" alt="{{ __('velvet.gate') }}">
        {{ $ticket->ticket_code }}
    </div>
</div>
@endif
</article>
</div>
@endif
