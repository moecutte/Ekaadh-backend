(() => {
    'use strict';
    const $ = id => document.getElementById(id);
    const all = selector => [...document.querySelectorAll(selector)];
    const {save, token, draft} = document.body.dataset;
    const key = 'ekaadh.velvet.draft.v1';
    const sample = $('image').src;
    function defaults(photo) {
        return {
            background:'#03241b', accent:'#edc367', ink:'#fff3d6',
            size:photo ? 48 : 63, style:'italic', spacing:photo ? 1 : 6,
            heading:'CASUUMAAD AROOS', branch:true, frame:'arch', width:40, qr_position:'below'
        };
    }
    let layouts = {photo:defaults(true), plain:defaults(false)};
    try {
        const stored = JSON.parse(save ? draft : localStorage.getItem(key));
        if (stored?.photo && stored?.plain) {
            layouts = {photo:{...defaults(true), ...stored.photo}, plain:{...defaults(false), ...stored.plain}};
        }
    } catch { $('status').textContent = 'Draft unavailable'; }
    if (!save) $('storageNote').textContent = 'Save both layouts in this browser only. Photos and host details are never saved.';
    let adminView = 'photo', layer = 'photo', preview = false, customerPhoto = '';
    let sequence = 0;
    const current = () => preview ? (customerPhoto ? 'photo' : 'plain') : adminView;
    const dirty = () => $('status').textContent = 'Unsaved';
    const nameFields = [$('a'), $('b')];

    function fit() {
        const content = $('content');
        const config = layouts[current()];
        let size = config.size;
        const overflow = () => content.scrollHeight > content.clientHeight + 1 ||
            all('.given').some(el => el.scrollWidth > content.clientWidth + 1);
        while (size > 30 && overflow()) {
            content.style.setProperty('--size', --size / 4.2 + 'cqw');
        }
        const tooLarge = overflow();
        $('warning').hidden = !tooLarge;
        $('warning').textContent = tooLarge ? 'Text exceeds the layout. Shorten the text or reduce the portrait.' : '';
        $('size').textContent = size === config.size ? size : size + ' (fit)';
        return !tooLarge;
    }

    function draw() {
        const photo = current() === 'photo';
        const config = layouts[current()];
        const card = $('card');
        card.classList.toggle('has-photo', photo);
        for (const property of ['ink','background','accent','style']) {
            card.style.setProperty('--'+property, config[property]);
        }
        card.querySelector('svg').style.display = config.branch ? '' : 'none';
        $('heading').textContent = config.heading;
        $('portrait').hidden = !photo;
        $('portrait').style.borderRadius = {arch:'50% 50% 0 0',round:'50%',square:'0'}[config.frame];
        $('portrait').style.width = config.width / .82 + '%';
        const source = preview && customerPhoto ? customerPhoto : sample;
        if ($('image').src !== source) $('image').src = source;
        $('image').style.transform = preview ? 'scale('+ $('zoom').value/100 +')' : 'none';
        $('image').style.transformOrigin = $('image').style.objectPosition =
            preview ? $('x').value+'% '+$('y').value+'%' : '50% 50%';
        $('content').style.setProperty('--size', config.size / 4.2 + 'cqw');
        $('content').style.setProperty('--spacing', config.spacing / 4.2 + 'cqw');
        nameFields.forEach((field,i) => {
            const [given,...rest] = field.value.trim().split(/\s+/);
            all('.given')[i].textContent = given;
            all('.rest')[i].textContent = rest.join(' ');
        });
        const date = $('date').value, time = $('time').value;
        const label = date && new Date(date+'T12:00').toLocaleDateString('en-GB',
            {day:'numeric',month:'short',year:'numeric'}).toUpperCase();
        const hour = Number(time.slice(0,2));
        $('when').textContent = [label,time && (hour%12 || 12)+time.slice(2)+(hour>=12?' PM':' AM')].filter(Boolean).join('  •  ');
        $('place').textContent = $('venue').value;
        $('recipient').textContent = 'Hodan Cabdirisaaq Axmed Nuur';
        return fit();
    }

    function render() {
        document.body.classList.toggle('preview', preview);
        $('mode').textContent = preview ? '← Back to designer' : 'Customer preview →';
        $('state').textContent = customerPhoto ? 'With photo' : 'Without photo';
        $('choose').textContent = customerPhoto ? 'Replace photo' : 'Upload photo';
        $('sample').hidden = !!customerPhoto;
        $('remove').hidden = $('crop').hidden = !customerPhoto;
        $('current').textContent = adminView === 'photo' ? 'With photo' : 'Without photo';
        all('[data-view]').forEach(el => el.setAttribute('aria-pressed', el.dataset.view === adminView));
        all('[data-layer]').forEach(el => {
            el.hidden = el.dataset.layer === 'photo' && adminView === 'plain';
            el.setAttribute('aria-pressed', el.dataset.layer === layer);
            if (el.dataset.layer === layer) $('layer').textContent = el.textContent.slice(1).trim();
        });
        all('[data-controls]').forEach(el => el.hidden = el.dataset.controls !== layer);
        all('[data-part]').forEach(el => el.classList.toggle('active',el.dataset.part === layer));
        all('[data-key]').forEach(el => {
            el[el.type === 'checkbox' ? 'checked' : 'value'] = layouts[adminView][el.dataset.key];
        });
        draw();
    }
    all('[data-view]').forEach(el => el.onclick = () => {
        adminView = el.dataset.view;
        layer = adminView === 'photo' ? 'photo' : 'names';
        render();
    });
    all('[data-layer],[data-part]').forEach(el => el.onclick = () => {
        if (preview) return;
        layer = el.dataset.layer || el.dataset.part;
        render();
    });
    all('[data-key]').forEach(el => el.oninput = () => {
        layouts[adminView][el.dataset.key] = el.type === 'checkbox' ? el.checked :
            el.type === 'range' ? el.valueAsNumber : el.value;
        dirty();
        draw();
    });
    $('reset').onclick = () => {
        layouts[adminView] = defaults(adminView === 'photo');
        dirty();
        render();
    };
    $('mode').onclick = () => {
        preview = !preview;
        render();
        window.scrollTo(0,0);
    };
    $('save').onclick = () => saveLayouts(false);
    if ($('activate')) {
        $('activate').hidden = !save;
        $('activate').onclick = () => {
            if (confirm('Save and enable both layouts for new checkouts? Existing orders stay unchanged.')) {
                return saveLayouts(true);
            }
        };
    }
    async function saveLayouts(activate) {
        const previous = adminView;
        for (const view of ['photo','plain']) {
            adminView = view;
            if (!draw() || !layouts[view].heading.trim()) {
                layer = 'heading';
                render();
                $('status').textContent = 'Check layout';
                return;
            }
        }
        adminView = previous;
        render();
        const snapshot = JSON.stringify(layouts);
        $('save').disabled = true;
        if ($('activate')) $('activate').disabled = true;
        try {
            if (save) {
                const response = await fetch(save, {
                    method:'PUT', headers:{'X-CSRF-TOKEN':token,'Content-Type':'application/json',Accept:'application/json'},
                    body:JSON.stringify({layouts, use_for_checkout:activate})
                });
                if (!response.ok || !(await response.json()).saved) throw Error();
            } else localStorage.setItem(key,snapshot);
            if (JSON.stringify(layouts) === snapshot) $('status').textContent = activate ? 'Enabled for checkout' : (save ? 'Draft saved' : 'Saved locally');
        } catch { $('status').textContent = 'Save failed. Retry.'; }
        finally {
            $('save').disabled = false;
            if ($('activate')) $('activate').disabled = false;
        }
    }
    $('fields').oninput = $('crop').oninput = draw;
    function changePhoto(url) {
        ++sequence;
        if (customerPhoto.startsWith('blob:')) URL.revokeObjectURL(customerPhoto);
        customerPhoto = url;
        $('error').textContent = '';
        $('x').value = $('y').value = 50;
        $('zoom').value = 100;
        $('crop').open = false;
        render();
    }
    $('sample').onclick = () => changePhoto(sample);
    $('remove').onclick = () => changePhoto('');
    $('choose').onclick = () => $('upload').click();
    $('upload').onchange = async event => {
        const file = event.target.files[0];
        event.target.value = '';
        if (!file) return;
        const request = ++sequence;
        if (!['image/jpeg','image/png','image/webp'].includes(file.type) || file.size > 5*1024*1024) {
            $('error').textContent = 'Choose a JPG, PNG or WebP up to 5 MB.';
            return;
        }
        const url = URL.createObjectURL(file);
        const img = new Image();
        img.src = url;
        try {
            await img.decode();
            if (request === sequence) return changePhoto(url);
        } catch {
            if (request === sequence) $('error').textContent = 'Cannot open this photo. Try another image.';
        }
        URL.revokeObjectURL(url);
    };
    render();
    new ResizeObserver(draw).observe($('card'));
})();
