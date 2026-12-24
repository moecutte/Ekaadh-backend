const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function wizard() {
    const blade = fs.readFileSync(path.join(__dirname, '../resources/views/private-events/create.blade.php'), 'utf8');
    const script = blade.split('<script>').pop().split('</script>')[0]
        .replace(/\{\{.*?\}\}/g, '0').replace(/@js\(old\(.*?\)\)/g, "''");
    const pending = [];
    const ctx = {
        clearTimeout(){}, setTimeout(){}, document:{querySelector:()=>null},
        fetch:(_, options) => new Promise(resolve=> {
            const photo = JSON.parse(options.body).velvet_has_photo;
            pending.push(() => resolve({
                ok:true, text:async()=>'<meta name="velvet-revision" content="v1">'+
                    (photo ? '<img data-velvet-slot="portrait">' : 'plain')
            }));
        })
    };
    vm.runInNewContext(script, ctx);
    const form = ctx.privateEventForm({designs:{gold:{velvet_revision:'v1'}},
        previewUrl:'demo',initialDesign:'gold',i18n:{retryPreview:'retry'}});
    form.step=2;
    form.invitationDesignId=1;
    form.$refs={themePreview:{},themePreviewPay:{}};
    return {form, pending};
}

test('a late photo preview cannot undo removal or attach an old photo to checkout', async()=>{
    const {form, pending} = wizard();
    form.fieldValues = {venue:'Demo Hall', couple_name_1:'Aamina'};
    form.portrait = {src:'data:image/jpeg;base64,demo',blob:'sample'};
    const old = form.refreshPreview();
    form.clearPortrait();
    const plain = form.refreshPreview();
    pending[1]();
    await plain;
    pending[0]();
    await old;
    assert.ok(form.previewReady);
    assert.match(form.$refs.themePreview.srcdoc,/plain/);
    assert.match(form.$refs.themePreviewPay.srcdoc,/plain/);
    assert.equal(form.fieldValues.venue,'Demo Hall');
    form.attachPortrait({formData:{set:()=>assert.fail('removed photo submitted')}});
});

test('the review frame and multipart form receive only the final portrait', async()=>{
    const {form,pending} = wizard();
    for (const image of ['first','second']) {
        form.portrait = {src:'data:image/jpeg;base64,'+image,blob:image};
        const load = form.refreshPreview();
        pending.shift()();
        await load;
        assert.ok(form.previewReady);
        assert.ok(form.$refs.themePreviewPay.srcdoc.includes(image));
        assert.equal(form.$refs.themePreviewPay.srcdoc,form.$refs.themePreview.srcdoc);
    }
    let sent;
    form.attachPortrait({formData:{set:(...args)=>sent=args}});
    assert.deepEqual(sent,['velvet_photo','second','portrait.jpg']);
    form.selectDesign('other',2);
    assert.equal(form.$refs.themePreview.srcdoc,'');
    assert.equal(form.$refs.themePreviewPay.srcdoc,'');
    assert.equal(form.portrait,null);
});
