// Run with node --test tests/velvet.test.cjs. No database, browser or network.
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname,'../public/js/velvet.js'),'utf8');
const view = fs.readFileSync(path.join(__dirname,'../resources/views/admin/invitation-designs/velvet.blade.php'),'utf8');

function mount(storage = {}) {
    const elements = [...view.matchAll(/<(\w+)([^>]*)>/g)].map(([,tag,attrs])=>{
        const attr = name => attrs.match(new RegExp(' '+name+'="([^"]*)"'))?.[1];
        return {
            tag, id:attr('id'), class:attr('class'), type:attr('type'), value:attr('value')||'',
            src:attr('src'), dataset:Object.fromEntries([...attrs.matchAll(/data-(\w+)="([^"]*)"/g)].map(([,k,v])=>[k,v])),
            textContent:'', style:{setProperty(k,v){this[k]=v}}, classList:{toggle(){}}, setAttribute(){},
            querySelector:()=>({style:{}})
        };
    });
    const get = id => elements.find(el=>el.id===id);
    const all = selector => elements.filter(el=>selector.split(',').some(s=>s[0]==='.' ?
        el.class===s.slice(1) : Object.hasOwn(el.dataset,s.slice(6,-1))));
    const body = elements.find(el=>el.tag==='body');
    body.dataset={save:'',draft:''};
    const revoked=[];
    let n=0;
    vm.runInNewContext(source,{
        document:{body,getElementById:get,querySelectorAll:all},
        URL:{createObjectURL:()=> 'blob:'+ ++n,revokeObjectURL:url=>revoked.push(url)},
        Image:class { async decode(){if(this.src==='blob:2')throw Error('broken')} },
        window:{scrollTo(){}},ResizeObserver:class {observe(){}},
        localStorage:{getItem:k=>storage[k],setItem:(k,v)=>storage[k]=v}
    });
    return {get,all,revoked,click:id=>get(id).onclick(),upload:(type='image/png',size=2000)=>
        get('upload').onchange({target:{files:[{type,size}]}})};
}
test('Layouts are independent and both survive draft reload',async()=>{
    const storage={};
    const {get,all,click}=mount(storage);
    const width=all('[data-key]').find(el=>el.dataset.key==='width');
    const position=all('[data-key]').find(el=>el.dataset.key==='qr_position');
    position.value='above';
    position.oninput();
    width.valueAsNumber=36;
    width.oninput();
    all('[data-view]')[1].onclick();
    assert.equal(get('portrait').hidden,true);
    assert.equal(width.value,40);
    assert.equal(position.value,'below');
    await click('save');
    assert.equal(get('status').textContent,'Saved locally');
    assert.equal(mount(storage).get('portrait').style.width,36/.82+'%');
    assert.equal(mount(storage).all('[data-key]').find(el=>el.dataset.key==='qr_position').value,'above');
    assert.doesNotMatch(JSON.stringify(storage),/Aamina|Hodan|blob:/);
});
test('Upload, crop, failed replacements, valid replacement, remove and return',async()=>{
    const {get,click,upload,revoked}=mount();
    click('mode');
    assert.equal(get('portrait').hidden,true);
    get('a').value='Aamina Cabdiraxmaan Maxamed Xasan';
    get('venue').value='Demo venue';
    await upload();
    assert.equal(get('portrait').hidden,false);
    assert.equal(get('image').src,'blob:1');
    get('zoom').value=130;
    get('crop').oninput();
    assert.equal(get('image').style.transform,'scale(1.3)');
    await upload();
    assert.match(get('error').textContent,/Cannot/);
    await upload('image/png',6*1024*1024);
    assert.match(get('error').textContent,/5 MB/);
    await upload('text/plain');
    assert.equal(get('image').src,'blob:1');
    await upload();
    assert.equal(get('image').src,'blob:3');
    click('remove');
    assert.equal(get('portrait').hidden,true);
    assert.equal(get('place').textContent,'Demo venue');
    assert.equal(get('a').value,'Aamina Cabdiraxmaan Maxamed Xasan');
    assert.deepEqual(revoked,['blob:2','blob:1','blob:3']);
    click('sample');
    assert.equal(get('portrait').hidden,false);
    click('remove');
    click('mode');
    assert.equal(get('portrait').hidden,false);
});
