@once
@if(empty($embedded))
<link href="https://fonts.googleapis.com/css2?family=Great+Vibes&display=swap" rel="stylesheet">
@endif
<style>
.inv-env-stage { max-width: 420px; }
.inv-env:not(.is-open) .studio-wrap{height:320px}
.studio-wrap .inv-env-flap-face{background:linear-gradient(155deg,var(--env-accent),var(--env-paper) 86%)!important}
.studio-wrap .inv-env-seal-wax{background:linear-gradient(140deg,var(--env-accent),var(--env-accent));box-shadow:inset 1px 3px 9px #fff6,inset -3px -4px 7px #0003,0 0 0 3px var(--env-paper),0 0 0 5px var(--env-accent),0 9px 16px #0005}
.studio-wrap .inv-env-seal-wax:before{border-color:var(--seal-ink);opacity:.45}
.studio-wrap .inv-env-seal-icon{color:var(--seal-ink);font-size:34px}
.studio-wrap .inv-env-cta>span:not(:last-child){color:var(--env-ink)!important;display:block}
.studio-wrap .inv-env-cta>span:first-child{font:700 10px/1.3 sans-serif;letter-spacing:.18em;text-transform:uppercase}
.studio-wrap .inv-env-cta>span:nth-child(2){font:600 clamp(13px,4.5cqw,17px)/1.19 Georgia,serif!important;text-wrap:balance;margin:5px auto}
.studio-wrap .inv-env-cta>span:last-child{display:inline-block;padding:6px 14px;background:#fff;border-radius:20px;font:700 11px/1.2 sans-serif;margin-top:5px}
.studio-wrap .inv-env-cta{width:78%;animation:none}
.studio-wrap .inv-env-cta>span:first-child{text-overflow:ellipsis;white-space:nowrap;overflow:hidden}
.studio-wrap .inv-env-seal{top:29%}
.studio-wrap .inv-env-cta>span:nth-child(2){max-height:5em;overflow:auto;pointer-events:auto}
.inv-env.is-done .studio-wrap{max-height:none}
.studio-wrap .inv-env-hit{padding-bottom:19px}
.studio-wrap[data-lined] .inv-env-flap-face{background:linear-gradient(0deg,#0003,transparent 40%),var(--liner) center top/100% 235%!important}
.studio-wrap[data-lined] .inv-env-front{background:linear-gradient(90deg,transparent,var(--env-paper) 23% 77%,transparent),var(--liner) center bottom/100% 180%!important}
.studio-wrap[data-lined] .inv-env-front svg{opacity:.23}
.studio-wrap[data-lined] .inv-env-cta{background:var(--env-paper);border-radius:12px;padding:5px 7px;box-shadow:0 0 15px 7px var(--env-paper)}
.studio-wrap[data-lined] .inv-env-hit{padding-bottom:12px}
.studio-wrap[data-lined] .inv-env-seal{top:30%}
@media (prefers-reduced-motion:no-preference){
    .inv-env.is-open .studio-wrap[data-fold="1"] .inv-env-flap{transform:perspective(870px) rotateY(-156deg);transform-origin:left}
    .inv-env.is-open .studio-wrap[data-fold="2"] .inv-env-flap{transform:perspective(870px) rotateY(156deg);transform-origin:right}
    .inv-env.is-open .studio-wrap[data-fold="3"] .inv-env-flap{transform:translateY(-110%) rotate(var(--turn))}
    .inv-env.is-open .studio-wrap[data-fold="4"] .inv-env-flap{transform:scale(.02) rotate(120deg);transform-origin:center bottom}
    .inv-env.is-open .studio-wrap[data-fold="5"] .inv-env-flap{transform:translateX(115%) rotate(28deg)}
    .inv-env.is-open .studio-wrap[data-fold="6"] .inv-env-flap{transform:translateX(-115%) rotate(-28deg)}
    .inv-env.is-open .studio-wrap[data-lined] .inv-env-flap{opacity:0;transition:transform calc(var(--speed)*.47) var(--env-ease),opacity calc(var(--speed)*.17) ease calc(var(--speed)*.31)}

    .inv-env.is-open .studio-wrap{transition:max-height calc(var(--speed)*.55) ease calc(var(--speed)*.35),background-color .45s ease .45s,box-shadow .6s}
    .inv-env.is-open .studio-wrap .inv-env-flap{transform-origin:var(--hinge);transform:perspective(850px) rotateZ(var(--fold)) rotateX(-175deg);transition-duration:calc(var(--speed)*.46)}
    .inv-env.is-open .studio-wrap .inv-env-seal{transform:translate(calc(var(--dx)*.4),calc(var(--dy)*-.3)) rotate(calc(var(--turn)*8)) scale(.1)}
    .inv-env.is-open .studio-wrap .inv-env-front{transition:opacity calc(var(--speed)*.32) ease calc(var(--speed)*.48),transform calc(var(--speed)*.46) ease calc(var(--speed)*.45);transform:translate(calc(var(--dx)*-.6),48%) rotate(calc(var(--turn)*-.65))}
    .inv-env.is-open:not(.is-done) .studio-wrap .inv-env-letter{transition:none;animation:studio-reveal var(--speed) cubic-bezier(.19,.79,.3,1) both}
    @keyframes ek-glint {
        from {transform:translateX(-140%) skewX(-18deg)}
        to {transform:translateX(145%) skewX(-18deg)}
    }
    .studio-wrap .inv-env-flap-face::after {
        content:"";display:block;height:100%;background:linear-gradient(90deg, transparent 30%,#ffffff36 50%,transparent 70%);
        animation:ek-glint 2.8s ease-in-out .25s both;
    }
    .studio-wrap .inv-env-seal-wax {
        background:radial-gradient(ellipse at 32% 15%,#fff7,transparent 40%),linear-gradient(125deg,#0002,transparent 48%,#0003),var(--env-accent)
    }
    .inv-env.is-open:not(.is-done) .studio-wrap .inv-env-letter::after {
        content:"";position:absolute;inset:0;pointer-events:none;
        background:linear-gradient(90deg,transparent 36%,#fff3 48%,transparent 64%);
        animation:ek-glint calc(var(--speed)*.53) ease-out calc(var(--speed)*.46) both
    }
    @keyframes ek-bloom {
        from {opacity:0;translate:0 8%;filter:blur(3px)}
        to {translate:0 0;filter:blur(0)}
    }
    .inv-env.is-open:not(.is-done) .studio-wrap [data-part]:is([data-part="guest"],[data-part="couple"],[data-part="photo"],[data-part="title"],[data-part="field"],[data-part="date"],[data-part="time"],[data-part="venue"]) {
        animation:ek-bloom calc(var(--speed)*.24) ease-out calc(var(--speed)*.40 + var(--arrival)*.65) backwards
    }
    @keyframes studio-reveal{
        0%,31%{opacity:0;transform:translate(var(--dx),var(--dy)) rotate(var(--turn)) scale(var(--shrink))}
        67%{opacity:1;transform:translate(calc(var(--dx)*-.05),-4px) rotate(calc(var(--turn)*-.14)) scale(1.01)}
        100%{opacity:1;transform:none}
    }
}
.inv-env {
    --env-ease: cubic-bezier(.22, 1, .36, 1);
    position: relative;
    perspective: 1400px;
}
.inv-env-shell {
    position: relative;
    container-type: inline-size;
    background-color: var(--env-paper);
    max-height: 320px;
    overflow: hidden;
    border-radius: 6px 6px 14px 14px;
    box-shadow: 0 22px 50px -18px rgb(0 0 0 / .45);
    transition: max-height .9s ease .55s, box-shadow .6s ease .5s, background-color .45s ease .55s;
}
.inv-env.is-open .inv-env-shell {
    max-height: 920px;
    /* The revealed ticket owns its silhouette, including any rounded corners. */
    background-color: transparent;
    box-shadow: none;
}
.inv-env.is-done .inv-env-shell { max-height: none; overflow: visible; }
.inv-env-flap {
    position: absolute;
    top: 0; left: 0; right: 0;
    height: min(46%, 147px);
    z-index: 30;
    transform-origin: top center;
    transform: perspective(850px) rotateX(0deg);
    transition: transform .8s ease-in-out .12s;
    pointer-events: none;
}
.inv-env-flap-face {
    width: 100%;
    height: 100%;
    clip-path: polygon(0 0, 100% 0, 50% 100%);
    box-shadow: 0 8px 18px rgb(0 0 0 / .18);
}
.inv-env.is-open .inv-env-flap {
    transform: perspective(850px) rotateX(-172deg);
}
.inv-env-seal {
    position: absolute;
    left: 50%;
    top: calc(46% - 36px);
    width: 72px;
    height: 72px;
    margin-left: -36px;
    z-index: 46;
    pointer-events: none;
    display: block;
    transition: transform .4s var(--env-ease), opacity .35s ease;
}
.inv-env-seal-wax {
    position: absolute;
    inset: 0;
    border-radius: 50%;
    background:
        radial-gradient(circle at 30% 26%, #f7d9a4 0 14%, #d4a017 38%, #9a6410 72%, #6a430c 100%);
    box-shadow:
        0 0 0 3px #e8c56a,
        0 0 0 7px #8c4d16,
        0 10px 18px rgb(0 0 0 / .4),
        inset 0 2px 0 rgb(255 255 255 / .28);
}
.inv-env-seal-wax::before {
    content: '';
    position: absolute;
    inset: 9px;
    border-radius: 50%;
    border: 1.5px dashed rgb(90 40 8 / .45);
}
.inv-env-seal-icon {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 26px;
    line-height: 1;
    color: #5a2e0a;
    text-shadow: 0 1px 0 rgb(255 255 255 / .35);
}
.inv-env.is-open .inv-env-seal {
    transform: scale(0.15);
    opacity: 0;
}
.inv-env-front {
    position: absolute;
    inset: 36% 0 0;
    z-index: 20;
    pointer-events: none;
    clip-path: polygon(0 0, 50% 42%, 100% 0, 100% 100%, 0 100%);
    transition: opacity .55s ease .75s;
}
.inv-env.is-open .inv-env-front { opacity: 0; }
.inv-env:not(.is-open) .inv-env-letter { visibility: hidden; }
.inv-env-letter {
    position: relative;
    z-index: 10;
    opacity: 0;
    transform: translateY(160px);
    filter: brightness(.96);
    transition: opacity .3s ease .43s, transform .9s var(--env-ease) .53s, filter .6s ease .4s;
}
.inv-env.is-open .inv-env-letter {
    opacity: 1;
    transform: translateY(0);
    filter: none;
}
.inv-env-hit {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    touch-action: manipulation;
    z-index: 80;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: flex-end;
    padding: 0 1.25rem 1.35rem;
    background: transparent;
    border: 0;
    cursor: pointer;
    pointer-events: auto;
}
.inv-env.is-open .inv-env-hit { display: none; }
.inv-env.is-done {
    pointer-events: none;
}
.inv-env.is-done .inv-env-flap,
.inv-env.is-done .inv-env-front,
.inv-env.is-done .inv-env-seal,
.inv-env.is-done .inv-env-hit,
.inv-env.is-done .inv-env-cta {
    display: none !important;
}
.inv-env-cta {
    pointer-events: none;
    max-width: 100%;
    overflow-wrap: anywhere;
    text-align: center;
    animation: inv-env-pulse 2.2s ease-in-out infinite;
}
.inv-env-replay { display: none; }
@container (max-width: 380px) {
    .inv-env-seal { top: 31%; }
    .inv-env-cta > span:nth-child(2) { font-size: 16px; line-height: 1.25; }
}
.inv-env.is-open ~ .inv-env-replay { display: block; }
.inv-env:not(.is-open) .inv-env-shell,
.inv-env:not(.is-open) .inv-env-shell > * { transition: none; }
@keyframes inv-env-pulse {
    0%, 100% { transform: translateY(0); opacity: 1; }
    50% { transform: translateY(-4px); opacity: .85; }
}
@media (prefers-reduced-motion: reduce) {
    /* Unseal in stages without a 3D flip or sliding the whole ticket. */
    .inv-env-cta { animation: none; }
    .inv-env-shell { background: transparent; transition: none; }
    .inv-env-shell::before {
        content: '';
        position: absolute;
        inset: 0 0 auto;
        height: 320px;
        background: var(--env-paper);
    }
    .inv-env.is-open .inv-env-shell::before { opacity: 0; transition: opacity .35s ease .2s; }
    .inv-env.is-open .inv-env-shell { max-height: none; }
    .inv-env-seal, .inv-env.is-open .inv-env-seal { transform: none; transition: opacity .18s ease; }
    .inv-env-flap, .inv-env.is-open .inv-env-flap { transform: none; transition: opacity .25s ease .1s; }
    .inv-env.is-open .inv-env-flap { opacity: 0; }
    .inv-env.is-open .inv-env-flap-face {
        clip-path: polygon(0 0, 100% 0, 50% 0);
        transition: clip-path .28s ease .08s;
    }
    .inv-env-front { inset: 115px 0 auto; height: 205px; transition: opacity .3s ease .3s; }
    .inv-env-letter, .inv-env.is-open .inv-env-letter { transform: none; transition: opacity .4s ease .2s; }
}
</style>
<script>
document.addEventListener('click', function (e) {
    const replay = e.target.closest('.js-replay-envelope');
    if (replay) {
        const stage = replay.closest('.inv-env-stage') || replay.closest('.relative');
        const env = stage ? stage.querySelector('.inv-env') : e.target.closest('.inv-env');
        if (env) {
            window.clearTimeout(env.openTimer);
            env.classList.remove('is-open', 'is-done');
        }
        e.preventDefault();
        e.stopPropagation();
        return;
    }
    const hit = e.target.closest('.inv-env-hit, .js-open-envelope');
    if (!hit) return;
    const env = hit.closest('.inv-env');
    if (!env || env.classList.contains('is-open')) return;
    e.preventDefault();
    e.stopPropagation();
    env.classList.add('is-open');
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const duration = Number(env.querySelector('.studio-wrap')?.dataset.duration || 1500);
    env.openTimer = window.setTimeout(function () { env.classList.add('is-done'); }, reduced ? 650 : duration);
}, true);
document.addEventListener('mousedown', function (e) {
    const hit = e.target.closest('.inv-env-hit, .js-open-envelope');
    if (!hit) return;
    const env = hit.closest('.inv-env');
    if (!env || env.classList.contains('is-open')) return;
    e.preventDefault();
    e.stopPropagation();
}, true);
</script>
@endonce


