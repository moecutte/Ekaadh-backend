@php
    $doc = $snapshot['layout']['studio'];
    $values = $catalogSample ?? \App\Support\StudioRenderer::values($event, $ticket??null, (string)($guest??''));
    if (($compact??false) && !$event->exists) {
        $values['couple'] = $values['couple'] ?: 'Amina & Hassan';
        $values['guest'] = $values['guest'] ?: 'Hodan Ali';
        foreach (\App\Support\InvitationStudio::fields($doc) as $field) {
            $values[$field['field_key']] ??= $field['label'];
        }
    }
    $markup = \App\Support\StudioRenderer::html(
        $snapshot['layout'], $values, $snapshot['portrait'] ?? null, $qr ?? null, $entry,
        \App\Support\StudioPublicPass::coverDataUri($event), !empty($snapshot['slot']), false, !empty($live)
    );
@endphp
{!! $markup !!}
@if($entry && !empty($qr))
@once
<script>
(() => {
    const title = @js(app()->getLocale()==='so' ? 'Weynee QR' : 'Enlarge entry QR');
    const closeText = @js(app()->getLocale()==='so' ? 'Xir' : 'Close');
    const setup = () => document.querySelectorAll('article[data-studio] img[data-part="qr"]').forEach(img => {
        if (img.hasAttribute('tabindex')) return;
        img.setAttribute('tabindex','0');
        img.setAttribute('role','button');
        img.setAttribute('aria-label', title);
        img.title = title;
        img.style.cursor = 'zoom-in';
        img.style.pointerEvents = 'auto';
        img.addEventListener('keydown', event => {
            if (event.key==='Enter'||event.key===' ') {event.preventDefault(); img.click();}
        });
        img.addEventListener('click', () => {
            const modal = document.createElement('dialog');
            modal.setAttribute('aria-label',title);
            modal.style.cssText='padding:12px;border:none;border-radius:16px;background:white;margin:auto;width:min(92vw,440px);max-width:95vw;color:#171953;box-sizing:border-box;box-shadow:0 0 0 100vmax #08092caa';
            const enlarged = new Image();
            enlarged.alt = img.alt;
            enlarged.src = img.src;
            enlarged.style.cssText='width:100%;height:auto;display:block;image-rendering:pixelated';
            const close = document.createElement('button');
            close.type='button';
            close.style.cssText='width:100%;border:none;border-radius:12px;background:#171953;color:white;font:bold 15px system-ui;padding:14px;cursor:pointer';
            close.textContent=closeText;
            modal.append(enlarged,close);
            modal.addEventListener('click',()=>modal.close());
            modal.addEventListener('close',()=>{modal.remove();img.focus({preventScroll:true});},{once:true});
            document.body.append(modal);
            modal.showModal();
        });
    });
    if (document.readyState==='loading') document.addEventListener('DOMContentLoaded',setup,{once:true});
    else setup();
})();
</script>
@endonce
@endif

