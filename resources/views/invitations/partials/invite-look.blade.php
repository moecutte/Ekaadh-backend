{{-- Same invitation card + envelope as /i/{token}. --}}
@php
    $showQr = $showQr ?? false;
    $compact = $compact ?? false;
    $withEnvelope = $withEnvelope ?? true;
    $autoOpen = $autoOpen ?? false;
    $hideReplay = $hideReplay ?? false;
    $envelopeGuest = trim((string) ($envelopeGuest ?? ''));
    $envelopeDoc = $design['velvet']['layout']['studio'] ?? null;
    if (!$envelopeDoc && ($design['blade_key']??'') === 'studio') {
        $envelopeDoc = \App\Support\InvitationStudio::release($design['id']);
    }
    $theme = $envelopeDoc ? \App\Support\StudioEnvelope::theme($envelopeDoc) : null;
    $card = [
        'ticket' => $ticket,
        'qrImage' => $qrImage ?? '',
        'design' => $design,
        'showQr' => $showQr,
        'compact' => $compact,
    ];
@endphp

@if($withEnvelope)
    @include('invitations.partials.envelope-open-styles')
    <div class="inv-env-stage mx-auto mb-6"
         style="--env-paper: {{ $design['header_from'] ?? '#3d2a32' }}; --env-flap: {{ $design['header_to'] ?? '#8b5a6b' }}; --env-accent: {{ $design['accent'] ?? '#c5a059' }}; --env-ink: {{ $design['text'] ?? '#fff' }};">
        <div class="inv-env {{ $autoOpen ? 'is-open is-done' : '' }}"
             style="--env-paper: {{ $design['header_from'] ?? '#3d2a32' }}; --env-flap: {{ $design['header_to'] ?? '#8b5a6b' }}; --env-accent: {{ $design['accent'] ?? '#c5a059' }}; --env-ink: {{ $design['text'] ?? '#fff' }};">
            <div class="inv-env-shell{{ $theme ? ' studio-wrap' : '' }}"
                @if($theme)
                data-fold="{{ $theme['index'] % 7 }}" @if(!empty($theme['liner'])) data-lined @endif
                data-theme="{{ $theme['index'] }}" data-duration="{{ $theme['ms'] }}"
                style="@if(!empty($theme['liner']))--liner:url('{{$theme['liner']}}');@endif --env-paper:{{$theme['paper']}};--env-flap:{{$theme['accent']}};--env-ink:{{$theme['ink']}};--env-accent:{{$theme['accent']}};--seal-ink:{{$theme['sealInk']}};--dx:{{$theme['x']}}px;--dy:{{$theme['y']}}px;--turn:{{$theme['turn']}}deg;--shrink:{{$theme['scale']}};--speed:{{$theme['ms']}}ms;--hinge:{{['50% 0','0 0','100% 0','50% 0'][$theme['index']%4]}};--fold:{{[0,-28,28,0][$theme['index']%4]}}deg"
                @endif>
                <div class="inv-env-flap" aria-hidden="true">
                    <div class="inv-env-flap-face" style="background: linear-gradient(165deg, var(--env-flap), var(--env-paper));"></div>
                </div>
                <div class="inv-env-seal" aria-hidden="true">
                    <span class="inv-env-seal-wax"></span>
                    <span class="inv-env-seal-icon">{{ $theme['seal'] ?? ($design['ornament'] ?: '❖') }}</span>
                </div>

                <div class="inv-env-letter">
                    <div id="invitation-share-card" class="invitation-share-card">
                        @include('tickets.partials.designed-card', $card)
                    </div>
                </div>

                <div class="inv-env-front" style="background: var(--env-paper);">
                    @if($theme)
                        @include('invitations.partials.studio-envelope')
                    @endif
                </div>

                <button type="button" class="inv-env-hit js-open-envelope" aria-label="{{ app()->getLocale()==='so' ? 'Fur casuumaadda' : 'Open invitation' }}">
                    <span class="inv-env-cta">
                        <span class="block text-[10px] font-bold tracking-[0.28em] uppercase mb-1" style="color: #fff;">{{ $theme['name'] ?? ($design['badge'] ?: 'Invitation') }}</span>
                        <span class="block text-lg font-semibold" style="font-family: 'Great Vibes', cursive; color: #fff;">
                            @if($envelopeGuest !== '')
                                {{ app()->getLocale()==='so' ? 'Ku socota' : 'For' }} {{ $envelopeGuest }}
                            @else
                                {{ app()->getLocale()==='so' ? 'Fur casuumaaddaada' : 'Open your invitation' }}
                            @endif
                        </span>
                        <span class="mt-2 inline-flex items-center rounded-full px-3 py-1 text-[11px] font-bold bg-white/95" style="color: #172344;">{{ app()->getLocale()==='so' ? 'Taabo si aad u furto' : 'Tap to open' }}</span>
                    </span>
                </button>
            </div>
        </div>
        @unless($hideReplay)
            <p class="inv-env-replay text-center mt-3">
                <button type="button" class="js-replay-envelope text-[11px] font-bold underline-offset-2 hover:underline" style="color: {{ $design['muted'] ?? '#64748b' }};">{{ app()->getLocale()==='so' ? 'Mar kale fur baqshadda' : 'Replay envelope opening' }}</button>
            </p>
        @endunless
    </div>
@else
    <div id="invitation-share-card" class="invitation-share-card">
        @include('tickets.partials.designed-card', $card)
    </div>
@endif

