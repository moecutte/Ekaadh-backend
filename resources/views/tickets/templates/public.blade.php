@php
    $compact = $compact ?? false;
    $event = $ticket->event;
    $valid = $ticket->status === 'valid';
    $status = in_array($ticket->status, ['valid','used','cancelled'], true)
        ? __('ui.'.$ticket->status) : ucfirst((string) $ticket->status);
@endphp
@once
<style>
.ek-pass{--blue:#373eaa;--line:#dce0f2;--pad:24px;position:relative;isolation:isolate;overflow:hidden;border-radius:24px;background:#fff;color:#101936;box-shadow:0 16px 42px -20px #18275952,0 2px 5px #1827590d;font:500 14px/1.35 'Plus Jakarta Sans',Arial,sans-serif;overflow-wrap:anywhere;text-align:left}
.ek-pass *{box-sizing:border-box}
.ek-pass .ep-hero{position:relative;isolation:isolate;display:flex;flex-direction:column;justify-content:space-between;gap:52px;padding:21px var(--pad) 23px;background:linear-gradient(115deg,#171953,#5256d5 68%,#39bed8);color:white}
.ek-pass .ep-cover,.ek-pass .ep-shade,.ek-pass .ep-lines{position:absolute;inset:0;width:100%;height:100%;z-index:0}
.ek-pass .ep-cover{background:center/cover no-repeat}
.ek-pass .ep-hero>div:not(.ep-shade){position:relative;z-index:1}
.ek-pass .ep-shade{background:linear-gradient(180deg,rgba(10,15,47,.62),rgba(16,18,62,.14) 35%,rgba(12,15,57,.88) 81%,#101341)}
.ek-pass .ep-row{display:flex;align-items:center;justify-content:space-between;gap:12px}
.ek-pass .ep-logo{width:94px;height:auto;display:block}
.ek-pass .ep-state{display:flex;align-items:center;gap:5px;border-radius:40px;padding:6px 11px;background:#cdf9e7;color:#065841;font-size:12px;font-weight:800}
.ek-pass .ep-inactive{background:#ffe8e6;color:#952a39}
.ek-pass .ep-title{font-size:clamp(24px,7vw,31px);font-weight:800;letter-spacing:-.04em;line-height:1.14;margin:0 0 9px}
.ek-pass .ep-icon{width:17px;height:17px;flex:none;fill:none;stroke:currentColor;stroke-width:1.9;stroke-linecap:round;stroke-linejoin:round}
.ek-pass .ep-place,.ek-pass .ep-date{display:flex;align-items:center;gap:7px;font-size:13px;font-weight:600}
.ek-pass .ep-place{color:#f1f2ff}
.ek-pass .ep-place svg{color:#9fedef}
.ek-pass .ep-when{flex-wrap:wrap;background:#f0f2ff;color:#252c7c;padding:15px var(--pad);gap:8px}
.ek-pass .ep-date{font-weight:800}
.ek-pass .ep-date svg{color:var(--blue)}
.ek-pass .ep-info{padding:21px var(--pad) 22px;align-items:flex-start;font-weight:800;font-size:16px;letter-spacing:-.025em}
.ek-pass .ep-info>div{flex:1;min-width:0}
.ek-pass .ep-info>div:last-child{text-align:right}
.ek-pass .ep-label{color:#606d87;display:block;letter-spacing:.11em;text-transform:uppercase;font-size:10px;font-weight:800;margin-bottom:5px}
.ek-pass .ep-tear{position:relative;z-index:1;overflow:hidden;margin:-12px 0;padding:12px 18px}
.ek-pass .ep-tear span{display:block;border-top:2px dashed var(--line)}
.ek-pass .ep-tear:before,.ek-pass .ep-tear:after{content:'';position:absolute;width:26px;height:26px;top:0;border-radius:50%;background:#f1f3f8;box-shadow:inset 0 2px 5px #20336116}
.ek-pass .ep-tear:before{left:-13px}
.ek-pass .ep-tear:after{right:-13px}
.ek-pass .ep-entry{text-align:center;padding:24px 16px 23px;background:linear-gradient(#fff 65%,#f9faff)}
.ek-pass .ep-frame{width:196px;max-width:100%;position:relative;margin:auto;background:white}
.ek-pass .ep-frame img{display:block;width:100%;height:auto}
.ek-pass .ep-frame i{position:absolute;width:21px;height:21px;border:solid var(--blue);border-width:3px 0 0 3px;border-top-left-radius:10px}
.ek-pass .ep-frame i:nth-child(1){top:0;left:0}
.ek-pass .ep-frame i:nth-child(2){top:0;right:0;transform:rotate(90deg)}
.ek-pass .ep-frame i:nth-child(3){bottom:0;right:0;transform:rotate(180deg)}
.ek-pass .ep-frame i:nth-child(4){bottom:0;left:0;transform:rotate(270deg)}
.ek-pass .ep-code{margin-top:14px;font:700 15px/1.4 ui-monospace,monospace;letter-spacing:.13em;color:#252c7c}
.ek-pass .ep-hint{margin-top:5px;color:#56637e;font-size:12px;font-weight:600}
.ek-pass.ep-small{--pad:16px}
.ek-pass.ep-small .ep-hero{gap:20px;padding-block:14px}
.ek-pass.ep-small .ep-title{font-size:21px}
.ek-pass.ep-small .ep-frame{width:144px}
.ek-pass.ep-small .ep-when,.ek-pass.ep-small .ep-entry,.ek-pass.ep-small .ep-info{padding-block:12px}
@media(max-width:400px){.ek-pass{--pad:17px}.ek-pass .ep-info{font-size:14px}.ek-pass .ep-date{font-size:12px}.ek-pass .ep-hero{gap:38px}}
</style>
@endonce
<article class="ek-pass invitation-design-card{{ $compact ? ' ep-small' : '' }}">
    <div class="ep-hero">
        @if($event?->invitationCoverUrl())
            <span class="ep-cover" aria-hidden="true" style="background-image:url({{ json_encode($event->invitationCoverUrl(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_QUOT) }})"></span>
        @endif
        <div class="ep-shade"></div>
        <svg class="ep-lines" viewBox="0 0 420 200" preserveAspectRatio="none" fill="none" aria-hidden="true">
            @for($i=0;$i<13;$i++)
                <path d="M{{ 125+$i*10 }} 216 C310 {{ 165+$i*4 }}, 360 {{ 209-$i*8 }}, 440 {{ 69-$i*6 }}" stroke="#91c9ff" stroke-opacity=".28" stroke-width=".9"/>
            @endfor
        </svg>
        <div class="ep-row">
            <img class="ep-logo" src="{{ asset('images/ekaadh-logo-white.png') }}" alt="Ekaadh">
            <span class="ep-state{{ $valid ? '' : ' ep-inactive' }}">
                @if($valid)
                    <svg class="ep-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/></svg>
                @endif
                {{ $status }}
            </span>
        </div>
        <div>
            <h2 class="ep-title">{{ $event?->title }}</h2>
            @if(filled($event?->venue))
                <div class="ep-place">
                    <svg class="ep-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.7"/></svg>
                    {{ $event->venue }}
                </div>
            @endif
        </div>
    </div>
    @if($event?->event_date || $event?->event_time)
        <div class="ep-row ep-when">
            @if($event->event_date)
                <div class="ep-date">
                    <svg class="ep-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4m10-4v4M3 10h18"/></svg>
                    {{ $event->event_date->translatedFormat('D, M j, Y') }}
                </div>
            @endif
            @if($event->event_time)
                <div class="ep-date">
                    <svg class="ep-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                    {{ date('g:i A', strtotime($event->event_time)) }}
                </div>
            @endif
        </div>
    @endif
    <div class="ep-row ep-info">
        <div><span class="ep-label">{{ __('ui.ticket_holder') }}</span>{{ $ticket->holder_name ?: '—' }}</div>
        <div><span class="ep-label">{{ __('ui.ticket_type') }}</span>{{ $ticket->ticket_type_name ?: '—' }}</div>
    </div>
    @if(($showQr ?? true) && filled($qrImage ?? null))
        <div class="ep-tear"><span></span></div>
        <div class="ep-entry">
            <div class="ep-frame">
                <i></i><i></i><i></i><i></i>
                <img src="{{ $qrImage }}" alt="Ticket QR">
            </div>
            <div class="ep-code">{{ $ticket->ticket_code }}</div>
            <div class="ep-hint">{{ $valid ? __('ui.admit_one_scan') : $status }}</div>
        </div>
    @endif
</article>
