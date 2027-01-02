(() => {
'use strict';
const $=s=>document.querySelector(s), root=$('#studio'), view=$('#st-view'), dialog=$('#st-dialog');
const {base,token,legacy,qr}=root.dataset, categories=JSON.parse(root.dataset.categories);
const type=JSON.parse(root.dataset.type);
const fontFamily=(font,style)=>type.faces[font]?"'ek-"+type.faces[font][style]+"',"+type.faces[font].generic:({Serif:'Georgia,serif',Sans:'Arial,sans-serif',Mono:'monospace'}[font]);
const fontStyle=l=>type.faces[l.font]||l.style==='regular'?'normal':l.style;
const fontOpts=()=>({...Object.fromEntries(Object.keys(type.faces).map(f=>[f,f])),Serif:'DejaVu Serif',Sans:'DejaVu Sans',Mono:'DejaVu Mono'});
let items=JSON.parse(root.dataset.items), item={}, doc, page, selected, zoom=1, scale, undo=[], redo=[], dirty=false, snap=true, guides=true, busy=false, toastTimer, previewSeq=0;
const id=()=>crypto.randomUUID?.() || 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g,c=>((crypto.getRandomValues(new Uint8Array(1))[0]& (c==='x'?15:3))|(c==='x'?0:8)).toString(16));
const labels={text:'Text',title:'Event title',couple:'Couple names',date:'Date',time:'Time',guest:'Guest name',venue:'Venue',field:'Custom field',photo:'Photo',cover:'Event cover',art:'Artwork',shape:'Shape',qr:'Entry QR',code:'Ticket code',status:'Status',type:'Ticket type'};
const paths={menu:'M3 4h18v16H3zM9 4v16',full:'M3 9V3h6m6 0h6v6m0 6v6h-6M9 21H3v-6',undo:'M9 5 3 11l6 6M3 11h11a6 6 0 0 1 6 6',redo:'m15 5 6 6-6 6m6-6H10a6 6 0 0 0-6 6',text:'M4 7V4h16v3m-8-3v16m-4 0h8',photo:'M3 4h18v16H3zM3 16l5-5 5 5 3-3 5 5M15 8h1',guest:'M4 21v-2a8 6 0 0 1 16 0v2M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0',date:'M3 5h18v16H3zM7 3v5m10-5v5M3 11h18',time:'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 7v5l3 2',shape:'M4 4h16v16H4z',art:'M4 15v5h16v-5M12 16V3M6 9l6-6 6 6',qr:'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM15 14v4h6v3',eye:'M2 12Q12-3 22 12 12 27 2 12M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0',lock:'M5 10h14v11H5zM8 10V7a4 4 0 0 1 8 0v3',open:'M5 10h14v11H5zM8 10V7a4 4 0 0 1 8 0'};
const icon=k=>'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linejoin="round" stroke-linecap="round" stroke-width="1.7" aria-hidden="true"><path d="'+(paths[k]||paths.text)+'"/></svg>';
const esc=s=>String(s??'').replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;');
const btn=(a,t,c='',extra='')=>`<button type="button" data-do="${a}" class="${c}" ${extra}>${t}</button>`;
const tool=(a,k,t)=>btn(a,icon(k),'quiet',`title="${t}" aria-label="${t}"`);
const check=(key,title,val)=>`<label class="check">${title}<input type="checkbox" data-key="${key}" ${val?'checked':''}></label>`;
const field=(k,t,v,type='text',extra='')=>`<label>${t}<input data-key="${k}" type="${type}" value="${esc(v)}" ${extra}></label>`;
const options=(k,t,v,opts)=>`<label>${t}<select data-key="${k}">${Object.entries(opts).map(([a,b])=>`<option value="${esc(a)}" ${String(v)===a?'selected':''}>${esc(b)}</option>`).join('')}</select></label>`;
const nav=()=>tool('fold','menu','Toggle dashboard sidebar')+tool('full','full','Toggle fullscreen');
const layer=()=>doc.pages[page].find(l=>l.id===selected);
const ticket=()=>page.endsWith('Ticket');
const variant=()=>page.startsWith('photo')?'photo':'plain';
const isPublic=()=>doc.audience==='public_event';
const variants=()=>doc.mode==='none'?['plain']:doc.mode==='required'?['photo']:['photo','plain'];
const pages=()=>variants().flatMap(v=>isPublic()?[v+'Ticket']:[v,v+'Ticket']);
const names={plain:'Without photo',photo:'With photo',plainTicket:'Ticket without photo',photoTicket:'Ticket with photo'};
const categoryOpts=()=>Object.fromEntries(categories.map(c=>[c.id,c.name]));
const value=k=>$('[data-key="'+k+'"]')?.value;
function toast(t){const el=$('#st-toast');el.textContent=t;el.hidden=false;clearTimeout(toastTimer);toastTimer=setTimeout(()=>el.hidden=true,5000)}
function modal(s){dialog.innerHTML='<div class="stack">'+s+'<p role="alert" class="bad" id="st-error"></p></div>';if(!dialog.open)dialog.showModal()}
function error(e){if(dialog.open)$('#st-error').textContent=e.message;else toast(e.message)}
async function api(path='',data=null,pdf=false){
 const form=data instanceof FormData;
 const res=await fetch(base+path,{method:data?'POST':'GET',headers:{Accept:'application/json','X-CSRF-TOKEN':token,...(form?{}:{'Content-Type':'application/json'})},body:data?(form?data:JSON.stringify(data)):undefined});
 if(!res.ok||res.redirected){const result=await res.json().catch(()=>({}));throw Error(res.status===409?'This draft changed elsewhere. Reopen it before saving.':Object.values(result.errors||{}).flat()[0]||result.message||'Request failed. Check your session and retry.')}
 return pdf?res.blob():res.json()
}
function catalog(){location.href=legacy}
function library(){
 doc=null;dirty=false;catalog()
}
function cards(){
 const list=items.filter(i=>i.name.toLowerCase().includes($('#search').value.toLowerCase())&&(!value('filter')||i.audience===value('filter'))&&(!value('catFilter')||String(i.category)===value('catFilter'))&&(value('state')==='archive'?i.archived:!i.archived&&(value('state')==='live'?i.live:value('state')==='draft'?!i.live||i.dirty:true)));
 $('#cards').innerHTML=list.map(i=>`<section class="tile stack"><div class="thumb"><img loading="lazy" alt="" src="${base}/${i.id}/thumbnail?rev=${i.revision}"></div><div class="row"><h2 class="grow">${esc(i.name)}</h2><span class="chip ${i.live?'live':''}">${i.archived?'Archived':i.live?'Published v'+i.version+(i.dirty?' + draft':''):'Draft'}</span></div>
 <small>${esc(categoryOpts()[i.category]||'Public ticket')}</small><div class="row">${i.archived?btn('restore:'+i.id,'Restore draft'):btn('open:'+i.id,'Edit design','primary')+btn('archive:'+i.id,'Archive')}${btn('copy:'+i.id,'Duplicate') }${i.version?btn('history:'+i.id,'History'):''}</div></section>`).join('')||`<div class="tile stack"><h2>${items.length?'No matching designs':'Create your first design'}</h2><p>Start with a blank canvas, uploaded artwork or a starter layout.</p>${btn('new','New design','primary')}<a href="${legacy}">View existing classic templates →</a></div>`
}
const starters=window.EkaadhStarters;
function starterLibrary(){
 view.innerHTML='<div class="bar">'+nav()+btn('new','← Create')+'<h2 class="grow">Starter library</h2>'+btn('new','＋ Blank design')+'</div><div class="scroll"><div class="row">'+options('group','Collection','',{'':'All collections',...Object.fromEntries(starters.all.map(t=>[t.group,t.group]))})+'<div class="grow"></div><small>Choose a starting point. Only a draft will be created.</small></div><div class="library" id="presets"></div></div>';
 showPresets()
}
function showPresets(){
 const list=starters.all.filter(t=>!value('group')||t.group===value('group'));
 $('#presets').innerHTML=list.map(t=>{
 if(t.motif==='pass'){
  const classic=t.index===26;
  const html=classic?document.getElementById('classic-pass-preview').innerHTML:passPreview(t);
  const scale=classic?.32:.36;
  return '<section class="tile stack"><div class="thumb" style="grid-template:100% / 100%"><iframe title="'+esc(t.name)+'" sandbox="" scrolling="no" style="pointer-events:none;border:0;width:420px;height:'+(classic?680:588)+'px;max-width:none;transform:scale('+scale+');transform-origin:center;grid-area:1/1;place-self:center" srcdoc="'+esc(html)+'"></iframe></div><h2>'+esc(t.name)+'</h2><div class="row"><small class="grow">Public ticket</small>'+btn('preset:'+t.index,'Use design','primary')+'</div></section>'
 }
 const theme=type.themes[type.starters[t.index]];
 const example={couple:'Aamina & Hassan',field:t.binding==='Baby name'?'Hodan':'Caasim Maxamed',title:t.name,date:type.dates[theme[0]].en,time:'6:00 PM',venue:'Hodan Hall, Hargeysa',guest:'Hodan Cali'};
 const layers=starters.compose(t,1080,1512,false,false);
 const [d,v,g]=['date','venue','guest'].map(k=>layers.find(l=>l.kind===k));
 const top=d.y,span=g.y+g.h-top,tm={...d,kind:'time'};layers.push(tm);
 let at=0;for(const [l,r] of [[d,.27],[tm,.19],[v,.25],[g,.29]]){l.y=top+span*at;l.h=span*r;at+=r}
 const body=layers.map(l=>{
 const role={text:'heading',couple:'display',title:'display',field:'display',date:'date',time:'time',venue:'body',guest:'guest'}[l.kind];
 if(role){const [font,style,tracking,caps]=theme[role],scale=type.scale[font];Object.assign(l,{font,style,tracking,caps,size:Math.min(l.h/1.25,({heading:32,date:44,time:35,body:40,guest:48}[role]||l.size)*scale)});if(t.index===1)l.x=(1080-l.w)/2}
  const style='position:absolute;display:flex;align-items:center;justify-content:'+({left:'flex-start',center:'center',right:'flex-end'}[l.align])+';text-align:'+l.align+';left:'+l.x/10.8+'%;top:'+l.y/15.12+'%;width:'+l.w/10.8+'%;height:'+l.h/15.12+'%;color:'+l.color+';font:'+fontStyle(l)+' '+l.size/10.8+'cqw/1.15 '+fontFamily(l.font,l.style)+';letter-spacing:'+(l.tracking||0)/100+'em;text-transform:'+(l.caps?'uppercase':'none')+';background:'+(l.kind==='shape'?l.color:'none');
  return '<span style="'+style+'">'+esc(example[l.kind]||l.text)+'</span>'
 }).join('');
 return '<section class="tile stack"><div class="thumb" style="height:315px;background:#f5f4f1"><div style="width:208px;aspect-ratio:5/7;container-type:inline-size;position:relative;box-shadow:0 6px 15px #17204428;background:url(&quot;'+esc(starters.texture(t))+'&quot;) center/100% 100%">'+body+'</div></div><h2>'+esc(t.name)+'</h2><div class="row"><small class="grow">'+esc(t.group)+'</small>'+btn('preset:'+t.index,'Use design','primary')+'</div></section>'
 }).join('')
}
function setup(preset=null){
 view.innerHTML=`<div class="bar">${nav()}${btn('library','← Designs')}${btn('starters','Starter library')}</div><div class="scroll"><section class="box stack"><h2>Create a design</h2><div class="grid2 setup">
 <div class="stack">${field('name','Design name','','text','maxlength="80" placeholder="Velvet Gold"')}
 ${options('audience','Type','private_invitation',{private_invitation:'Private invitation',public_event:'Public ticket'})}
 <div class="stack" id="private">${options('category','Category','',categoryOpts())}${options('tier','Pricing tier','standard',{standard:'Standard',premium:'Premium'})}
 ${options('mode','Customer photo','optional',{optional:'Optional · two layouts',required:'Required',none:'No photo'})}</div></div>
 <div class="stack">${options('starter','Start from','wedding',{wedding:'Wedding · emerald & gold',graduation:'Graduation · midnight',blank:'Blank canvas',upload:'Upload background'})}
 <input type="file" id="startFile" accept="image/png,image/jpeg,image/webp" hidden>
 <div class="grid2">${field('width','Width (px)',1080,'number')+field('height','Height (px)',1512,'number')}</div>
 <p class="note">Both layouts use the same customer details. Each has its own entry ticket. Saved drafts appear in the design catalog.</p></div></div>
 <div class="row">${btn('library','Cancel')+btn('create','Create draft','primary')}</div></section></div>`
 if(preset){
 const s=$('[data-key=starter]');s.add(new Option(preset.name,preset.index));s.value=preset.index;
 $('[data-key=name]').value=preset.name;
 $('[data-key=mode]').value=preset.group==='Public ticket'?'none':'optional';
 if(preset.group==='Public ticket'){$('[data-key=audience]').value='public_event';$('#private').hidden=true}
 const cat=categories.find(c=>c.name.toLowerCase()===preset.group.toLowerCase());
 $('[data-key=category]').value=cat?.id||'';
 if(!cat){
 const sel=$('[data-key=category]');sel.add(new Option('Choose a category','',true,true),0);
 }
 }
}
function make(kind,x,y,w,h,text='',size=50,props={}){
 return {id:id(),kind,x:Math.round(x*doc.width),y:Math.round(y*doc.height),w:Math.round(w*doc.width),h:Math.round(h*doc.height),text,size,min:Math.min(20,size),align:'center',font:'Serif',color:'#fff3d9',style:'regular',shape:'rectangle',fit:'cover',opacity:100,hidden:false,locked:false,editable:true,required:true,wrap:true,...(kind==='field'?{key:'custom_'+id().slice(0,8)}:{}),...props}
}
async function create(){
 const starter=value('starter'),pub=value('audience')==='public_event',grad=starter==='graduation';
 const width=Number(value('width')),height=Number(value('height'));
 if(!value('name').trim()||(!pub&&!value('category')))throw Error('Enter a name and select a category.');
 if(width<600||width>2000||height<600||height>2400)throw Error('Use width 600–2000 and height 600–2400.');
 const preset=starters.all[Number(starter)];
 if(preset&&pub&&preset.binding!=='title')throw Error('Choose a public event starter or select Private invitation.');
 if(preset&&height<width*1.15)throw Error('This starter needs a portrait canvas. Increase the height.');
 if(preset?.motif==='pass' && height<width*1.4)throw Error('Use a portrait height of at least 1.4 times the ticket width.');
 if(preset?.motif==='pass')return createPublicPass(preset,width,height);
 const art=preset?await fetch(starters.texture(preset)).then(r=>{if(!r.ok)throw Error('Artwork unavailable. Please retry.');return r.blob()}):null;
 const asset=preset?await upload(new File([art],'background.png',{type:'image/png'})):starter==='upload'?await upload($('#startFile').files[0]):null;
 item={version:0};doc={...(preset?{starter:preset.index}:{}),name:value('name').trim(),audience:value('audience'),category:pub?null:Number(value('category')),tier:pub?'standard':value('tier'),width,height,mode:pub?'none':value('mode'),paper:starter==='blank'||asset?'#ffffff':grad||pub?'#101d44':'#06382c',pages:{}};
 for(const p of pages()){
  const t=p.endsWith('Ticket'),photo=p.startsWith('photo'),ls=doc.pages[p]=[];
  if(asset)ls.push(make('art',0,0,1,1,'',40,{asset,locked:true}));
  if(preset){
   doc.paper=preset.paper;
   for(const layer of starters.compose(preset,width,height,photo,t,pub)){
    ls.push(make(layer.kind,0,0,1,1,layer.text,layer.size,layer))
   }
   continue
  }
  if(starter==='blank'||asset)continue;
  const gold='#e6c16b',end=t?.94-width*.27/height:.91;
  ls.push(make('shape',.035,.025,.93,.95,'',40,{color:gold,shape:'frame',locked:true}),
    make('text',.08,.048,.84,.065,pub?'ADMIT ONE':grad?'QALIN JABIN':'CASUUMAAD AROOS',42,{color:gold}));
  if(photo)ls.push(make('photo',.29,.125,.42,(end-.13)*.40,'',48,{shape:'arch'}));
  const top=photo?.125+(end-.13)*.40:.135, gap=end-top;
  ls.push(make(grad?'field':pub?'title':'couple',.07,top,.86,gap*.39,grad?'Graduate name':'',photo?66:88,{style:'italic'}),
   make('shape',.35,top+gap*.402,.3,.009,'',24,{color:gold,h:10}),
   make('date',.08,top+gap*.44,.84,gap*.14,'',38,{color:gold}),
   make('venue',.08,top+gap*.59,.84,gap*.14,'',37),
   make('guest',.07,top+gap*.75,.86,gap*(pub?.12:.23),'',42,{style:'italic'}));
  if(pub)ls.push(make('status',.1,top+gap*.875,.8,gap*.11,'',30));
  if(t)ls.push(make('qr',.365,end,.27,.27,'',40,{h:Math.round(width*.27)}))
 }
 await save('save');start()
}
async function createPublicPass(preset,width,height){
 const logo=await fetch(root.dataset.logo).then(r=>r.blob());
 const asset=await upload(new File([logo],'ekaadh-logo-white.png',{type:'image/png'}));
 item={version:0};
 doc={starter:preset.index,name:value('name').trim()||preset.name,audience:'public_event',category:null,tier:'standard',width,height,mode:'none',paper:preset.index===26?'#ffffff':'#101d29',pages:{plainTicket:passLayers(preset,width,height,asset)}};
 const qr=doc.pages.plainTicket.find(l=>l.kind==='qr');qr.h=qr.w;
 await save('save');start()
}
function passLayers(preset,width,height,asset){
 const sx=width/1080,sy=height/1512;
 const layers=[];
 function add(kind,x,y,w,h,color,opts={}){
  const size=Math.max(12,Math.round((opts.size||36)*sx));
  layers.push({id:id(),kind,x:Math.round(x*sx),y:Math.round(y*sy),w:Math.round(w*sx),h:Math.max(10,Math.round(h*sy)),text:'',min:Math.min(size,14),align:'left',font:'Sans',color,style:'bold',shape:'rectangle',fit:'cover',opacity:100,hidden:false,locked:kind==='shape',editable:true,required:true,wrap:true,...opts,size})
 }
 const rect=(x,y,w,h,c,o)=>add('shape',x,y,w,h,c,o);
 const label=(text,x,y,w,color,align='left')=>add('text',x,y,w,43,color,{text,size:25,align});
 const white='#ffffff',mint='#bcff73',navy='#171953',dark='#101d29';
 const classic=preset.index===26;
 const hero=classic?425:580;
 rect(0,0,1080,hero,classic?navy:dark);
 add('cover',0,0,1080,hero,white,{locked:true});
 rect(0,0,1080,hero,classic?navy:dark,{opacity:classic?68:48});
 add('art',54,48,236,78,white,{asset,fit:'contain',locked:true});
 rect(796,51,226,72,classic?'#cffaf1':mint);
 add('status',796,51,226,72,'#0c4536',{size:32,align:'center'});
 if(classic){
  add('title',54,181,972,148,white,{size:74});
  add('venue',54,339,972,54,'#e2ebff',{size:34});
  rect(0,425,1080,116,'#eef1ff');
  add('date',54,438,972,88,'#383fac',{size:38,align:'center'});
  label('TICKET HOLDER',54,583,450,'#536299');
  label('TICKET TYPE',576,583,450,'#536299','right');
  add('guest',54,633,472,100,navy,{size:45});
  add('type',554,633,472,100,navy,{size:45,align:'right'});
  rect(48,766,984,4,'#e1e6fa');
  rect(330,826,420,420,'#3942ab');
  rect(336,832,408,408,white);
  add('qr',340,836,400,400,navy);
  add('code',100,1270,880,72,'#393da8',{size:40,align:'center',font:'Mono'});
  label('ADMIT ONE   /   SCAN AT ENTRY',100,1360,880,'#66749f','center');
 }else{
  rect(56,258,86,10,mint);
  add('title',54,293,972,192,white,{size:82});
  add('venue',56,495,968,56,white,{size:35,style:'regular'});
  rect(0,580,1080,116,mint);
  add('date',56,590,968,96,dark,{size:42});
  label('TICKET HOLDER',56,780,560,mint);
  add('guest',56,836,550,183,white,{size:56});
  label('ACCESS',56,1062,550,mint);
  add('type',56,1115,550,106,white,{size:42});
  rect(644,792,388,388,white);
  add('qr',658,806,360,360,dark);
  label('SCAN AT ENTRY',632,1200,412,white,'center');
  rect(56,1300,968,3,'#46525f');
  add('code',56,1342,730,85,white,{size:35,font:'Mono'});
  label('ADMIT ONE',780,1364,244,mint,'right');
 }
 const qr=layers.find(l=>l.kind==='qr');qr.h=qr.w;
 return layers
}
function passPreview(preset){
 const values={title:'Hargeisa Live',venue:'Grand Hall, Hargeisa',guest:'Sahra Ali',date:'18 JUL 2027    /    7:00 PM',status:'Valid',type:'VIP',code:'EKD-PREVIEW'};
 const images={cover:root.dataset.cover,art:root.dataset.logo,qr:root.dataset.qr};
 return '<style>body{margin:0;background:#101d29;font-family:Arial;color:white;overflow:hidden}</style>'+passLayers(preset,1080,1512,'').map(l=>{
  const style='position:absolute;display:flex;align-items:center;justify-content:'+({left:'flex-start',right:'flex-end',center:'center'}[l.align])+';left:'+l.x/10.8+'vw;top:'+l.y/10.8+'vw;width:'+l.w/10.8+'vw;height:'+l.h/10.8+'vw;font-size:'+l.size/10.8+'vw;color:'+l.color+';font-weight:700;opacity:'+l.opacity/100+';background:'+(l.kind==='shape'?l.color:'transparent');
  return images[l.kind]?'<img src="'+esc(images[l.kind])+'" style="'+style+';object-fit:'+l.fit+'">':'<div style="'+style+'">'+esc(values[l.kind]||l.text)+'</div>'
 }).join('')
}
async function upload(file){
 if(!file||file.size>5242880)throw Error('Choose a PNG, WebP or JPEG up to 5 MB.');
 const data=new FormData();data.set('file',file);return (await api('/assets',data)).hash
}
async function save(action){
 if(busy)throw Error('A save is already in progress.');
 const before=JSON.stringify(doc);busy=true;
 try{
 const result=await api('',{action,id:item.id,revision:item.revision,doc,...(action==='publish'?{reviewed:true}:{})});
 if(!doc.typeset&&result.doc.typeset)doc=result.doc;
 delete result.doc;item=result;items=[item,...items.filter(i=>i.id!==item.id)];dirty=false;if(before!==JSON.stringify(doc)&&JSON.parse(before).typeset)dirty=true;
 history.replaceState(null,'',base+'#'+item.id);
 if($('#st-status'))$('#st-status').textContent=dirty?'Unsaved':item.dirty?'Draft saved':'Published v'+item.version;
 toast(action==='publish'?'Version '+item.version+' published':'Draft saved')
 }finally{busy=false}
}
async function openDesign(key,version=0,copy=false){
 const data=await api('/'+key+(version?'/'+version:''));
 doc=data.doc;delete data.doc;item=copy?{version:0}:data;
 if(copy){doc.name=(doc.name.slice(0,70)+' copy');await save('save')}
 dirty=!!version;history.replaceState(null,'',base+'#'+item.id);start()
}

const sample={title:'Hargeisa Live',couple:'Amina & Hassan',date:'18 Jul 2027   7:00 PM',time:'7:00 PM',venue:'Sahra Hall, Hargeisa',guest:'Hodan Ali',code:'DEMO-ONLY',type:'General Admission',status:'Valid'};
let demo={...sample},portrait=null;
const label=k=>k==='date'&&isPublic()?'Date & time':labels[k];
const demoDate=()=>type.dates[doc.date_format||'long'][lang];
const txt=l=>l.kind==='text'?l.text:l.kind==='field'?(l.editable?demo[l.key]||l.text:l.text):demo[l.kind];
function resetDemo(){
 demo={...sample};if(doc.typeset)demo.date=demoDate();else delete demo.time;portrait=doc.mode!=='none'&&Object.values(doc.pages).flat().some(o=>o.kind==='couple')?'demo':null;
 for(const l of Object.values(doc.pages).flat())if(l.kind==='field'&&l.editable)demo[l.key]=l.text==='Graduate name'?'Caasim Maxamed':l.text
}
function start(){
 undo=[];redo=[];zoom=1;resetDemo();page=pages()[0];selected=doc.pages[page].find(l=>!l.locked)?.id;editor()
}
function editor(){
 view.innerHTML=`<div class="bar">${nav()}${btn('library','←','quiet','title="Back to catalog"')}<h2 class="grow" id="st-name">${esc(doc.name)}</h2><span class="chip" id="st-status">${dirty?'Unsaved':item.live&&!item.dirty?'Published v'+item.version:'Draft'}</span>
 ${tool('undo','undo','Undo')+tool('redo','redo','Redo')+btn('settings','Canvas')+btn('save','Save draft')+btn('preview',icon('eye')+'Preview')+btn('review','Publish','primary')}</div>
 <div class="work"><aside class="side"><h3>Elements</h3><div class="tools" id="tools"></div><input type="file" hidden id="artfile" accept="image/jpeg,image/png,image/webp"><h3>Layers</h3><div id="layers"></div></aside>
 <div class="stage"><div id="tabs" class="switches"></div><div class="viewport"><div class="sheet" tabindex="0" aria-label="Design canvas"></div></div>
 <div class="switches">${btn('minus','−')}<button data-do="fit" id="zoom">Fit</button>${btn('plus','+')+btn('fit','Fit')}</div></div>
 <aside class="side inspect" id="props"></aside></div>`;refresh()
}
function refresh(){
 const kinds=['text','title','date',...(isPublic()?[]:['time']),'venue','guest','shape','art'];
 if(isPublic())kinds.push('cover');
 if(!isPublic())kinds.push('couple','field');
 if(variant()==='photo')kinds.push('photo');
 if(ticket())kinds.push('qr','code','type','status');
 $('#tools').innerHTML=kinds.map(k=>btn('add:'+k,icon(k)+(k==='art'?'Upload':label(k)),'',k==='art'?'':'draggable="true"')).join('');
 $('#tabs').innerHTML=(isPublic()?btn('ticket','Public ticket','primary'):btn('invite','Invitation',!ticket()?'primary':'')+btn('ticket','Entry ticket',ticket()?'primary':''))+
 (doc.mode==='optional'?variants().map(v=>btn('variant:'+v,names[v],v===variant()?'primary':'')).join(''):'');
 $('#layers').innerHTML=[...doc.pages[page]].reverse().map(l=>`<div class="layer ${l.id===selected?'on':''}" draggable="true" data-id="${l.id}">
 ⠿ ${btn('select:'+l.id,esc(l.kind==='field'?l.text:label(l.kind)),'grow')+tool('lock:'+l.id,l.locked?'lock':'open',l.locked?'Unlock':'Lock')+btn('hide:'+l.id,l.hidden?'–':icon('eye'),'quiet','title="Toggle visibility"')}</div>`).join('')||'<p class="note">Drag an element to the canvas or choose a tool.</p>';
 $('#st-name').textContent=doc.name;
 $('[data-do=undo]').disabled=!undo.length;$('[data-do=redo]').disabled=!redo.length;
 paint();inspect()
}
function inspect(){
 const l=layer(),panel=$('#props');
 if(!l){
 panel.innerHTML=`<div class="stack"><h2>Canvas</h2>${field('name','Design name',doc.name,'text','maxlength="80"')+field('paper','Background',doc.paper,'color')}
 <div class="grid2">${field('width','Width',doc.width,'number')+field('height','Height',doc.height,'number')}</div>
 ${doc.typeset?options('date_format','Date format',doc.date_format||'long',Object.fromEntries(Object.entries(type.dates).map(([k,d])=>[k,d.en]))):''}
 ${check('snap','Snap to grid',snap)+check('guides','Safe margins',guides)}
 ${btn('background','Upload background')+btn('sync',ticket()?'Copy from invitation':'Copy to entry ticket','',isPublic()?'disabled':'')}
 <small>Copy replaces the other layout for this photo option. Entry credentials stay on the ticket.</small></div>`;return
 }
 const isText=!['photo','cover','shape','art','qr'].includes(l.kind),photo=l.kind==='photo',art=l.kind==='art',cover=l.kind==='cover',shape=l.kind==='shape',code=l.kind==='qr';
 const num=(k,t)=>field(k,t,l[k],'number');
 panel.innerHTML=`<div class="stack"><div class="row"><h2 class="grow">${label(l.kind)}</h2>${tool('lock:'+l.id,l.locked?'lock':'open',l.locked?'Unlock':'Lock')}</div>
 <fieldset class="stack" ${l.locked?'disabled':''}><div class="grid2">${num('x','X')+num('y','Y')+num('w','Width')+num('h','Height')}</div>
 <div class="row">${btn('center','Center')+btn('raise','↑')+btn('lower','↓')}</div>
 ${isText?`${['text','field'].includes(l.kind)?field('text',l.kind==='text'?'Text':'Field label',l.text):'<small>Filled automatically from '+label(l.kind).toLowerCase()+'.</small>'}
 ${options('font','Font',l.font,fontOpts())}
 <div class="grid2">${num('size','Size')+num('min','Minimum')}</div>
 ${options('align','Alignment',l.align,{left:'Left',center:'Center',right:'Right'})+options('style','Style',l.style,{regular:'Regular',bold:'Bold',italic:'Italic'})+check('wrap','Wrap lines',l.wrap)}
 ${type.faces[l.font]?num('tracking','Letter spacing')+check('caps','Uppercase',l.caps):''}
 <small>Auto fit reduces the font to fit. Preview checks your minimum size.</small>`:''}
 ${isText||shape?field('color','Color',l.color,'color'):''}
 ${photo||art||cover||shape?options('shape','Frame',l.shape,shape?{rectangle:'Rectangle',circle:'Ellipse',frame:'Outline'}:{rectangle:'Rectangle',circle:'Ellipse',arch:'Arch'}):''}
 ${art||photo||cover?options('fit','Image fit',l.fit,{cover:'Cover',contain:'Contain'}):''}
 ${art?btn('replace','Replace artwork'):''}
 ${cover?'<small>Filled from the event invitation cover when a guest opens the ticket.</small>':''}
 ${shape&&l.shape==='frame'?num('size','Stroke × 10'):''}
 ${code?'<p>Entry only · fixed white margin</p><small>Generated per guest. Position and size are admin-only. The demo code cannot admit anyone.</small>':num('opacity','Opacity %')}
 <div class="sep"></div><strong>Customer permissions</strong>
 ${photo?check('crop','Crop & zoom',l.crop!==false):''}
 ${l.kind==='field'?check('editable','Allow text entry',l.editable)+check('required','Required',l.required):'<small>'+ (photo?'Replace photo · '+doc.mode: ['title','couple','venue','date','time'].includes(l.kind)?'Customer supplies the event details.':'Content controlled by the system or admin.')+' Position and styling are locked.</small>'}
 <div class="row">${!code&&!photo?btn('clone','Duplicate'):''}${btn('delete','Delete','bad')}</div></fieldset></div>`
}
const clamp=(n,a,b)=>Math.min(b,Math.max(a,Math.round(n)));
function bound(l){
 const max=Math.min(doc.width,doc.height);
 if(l.kind==='qr')l.h=l.w=clamp(l.w,10,max);
 l.w=clamp(l.w,10,doc.width);l.h=clamp(l.h,10,doc.height);
 l.x=clamp(l.x,0,doc.width-l.w);l.y=clamp(l.y,0,doc.height-l.h);
 l.opacity=clamp(l.opacity,1,100);l.size=clamp(l.size,12,240);l.min=clamp(l.min,10,l.size);if(l.tracking!==undefined)l.tracking=clamp(l.tracking,0,50)
}
const measure=document.createElement('canvas').getContext('2d');
function draw(l){
 const color=l.color,w=l.w*scale,h=l.h*scale;
 let css=`left:${l.x*scale}px;top:${l.y*scale}px;width:${w}px;height:${h}px;opacity:${l.opacity/100};color:${color};`,html='';
 const radius=l.shape==='circle'?'50%':l.shape==='arch'?'50% 50% 0 0':'0';
 if(l.kind==='shape')css+='border-radius:'+radius+';'+(l.shape==='frame'?'border:'+Math.max(1,l.size*scale/10)+'px solid '+color:'background:'+color);
 else if(l.kind==='art'||l.kind==='photo'||l.kind==='cover'){
 const src=l.kind==='photo'?portrait:l.kind==='cover'?root.dataset.cover:l.asset;
 html=src?`<img draggable="false" style="object-fit:${l.fit};border-radius:${radius}" src="${l.kind==='cover'?src:src==='demo'?root.dataset.demo:base+'/assets/'+src}" alt="">`:`<div style="width:100%;height:100%;border-radius:${radius};background:linear-gradient(145deg,#e8dcbd,#b99659);display:grid;place-content:center;text-align:center;color:#533e20;font-size:${Math.max(10,w/14)}px">◎<br>${l.kind==='cover'?'Event cover':'Customer photo'}</div>`
 }else if(l.kind==='qr'){css+='background:white;z-index:3;padding:'+w*.09+'px';html=`<img src="${qr}" alt="Demo QR">`}
 else{
 const family=fontFamily(l.font,l.style),style=fontStyle(l),custom=!!type.faces[l.font];
 const track=custom?(l.tracking||0)/100:0,lead=type.faces[l.font]?.generic==='cursive'?1.15:1.2;
 let text=String(txt(l)||'');if(l.caps)text=text.toUpperCase();
 const width=(s,size)=>measure.measureText(s).width+Math.max(0,s.length-1)*track*size;
 let size=l.size,lines;
 for(;size>=8;size--){
 measure.font=style+' '+size+'px '+family;lines=[''];
 for(const word of text.split(/\s+/)){
 const next=(lines.at(-1)+' '+word).trim();
 if(l.wrap&&lines.at(-1)&&width(next,size)>l.w)lines.push(word);else lines[lines.length-1]=next
 }
 if(lines.length*size*lead<=l.h&&lines.every(s=>width(s,size)<=l.w))break
 }
 html=`<div style="overflow:${custom?'visible':'hidden'};width:100%;text-align:${l.align};font:${style} ${size*scale}px/${lead} ${family};letter-spacing:${track}em;white-space:pre">${esc(lines.join('\n'))}</div>`;
 if(size<l.min)css+='box-shadow:inset 0 0 0 2px #df4949;'
 }
 return `<div data-object="${l.id}" class="object ${selected===l.id?'selected':''}" style="${css}">${html}</div>`
}
function paint(){
 const sheet=$('.sheet');if(!sheet)return;
 const vp=sheet.parentElement;
 scale=Math.max(.035,Math.min((vp.clientWidth-30)/doc.width,(vp.clientHeight-30)/doc.height))*zoom;
 sheet.style.cssText=`width:${scale*doc.width}px;height:${scale*doc.height}px;background:${doc.paper}`;
 $('#zoom').textContent=Math.round(scale*100)+'%';
 const l=layer();
 sheet.innerHTML=`<div class="artboard ${guides?'guides':''}">${doc.pages[page].filter(l=>!l.hidden).map(draw).join('')}</div>`+
 (!l||l.locked||l.hidden?'': ['nw','ne','sw','se'].map(d=>`<i class="handle" data-handle="${d}" style="cursor:${d}-resize;left:${(l.x+(d.endsWith('e')?l.w:0))*scale-6}px;top:${(l.y+(d.startsWith('s')?l.h:0))*scale-6}px"></i>`).join(''))
}
function remember(previous=JSON.stringify(doc)){
 undo.push(previous);if(undo.length>60)undo.shift();redo=[];dirty=true;
 $('#st-status').textContent='Unsaved'
}
function insert(kind,x=doc.width/2,y=doc.height/2,asset=null){
 if(['photo','qr','cover'].includes(kind)&&doc.pages[page].some(l=>l.kind===kind))throw Error('This layout already has a '+labels[kind]+' layer.');
 const l=make(kind,0,0,['shape','photo','art','cover'].includes(kind)?.42:kind==='qr'?.27:.68,kind==='qr'?.27:['shape','photo','art','cover'].includes(kind)?.3:.11,kind==='field'?'Custom label':kind==='text'?'Your text':'',48,{color:doc.paper==='#ffffff'?'#19234a':'#f7e9c6',...(doc.typeset?{font:'Cormorant Garamond'}:{}),...(asset?{asset}:{})});
 l.x=x-l.w/2;l.y=y-l.h/2;bound(l);remember();doc.pages[page].push(l);selected=l.id;refresh()
}

let drag=null,uploadMode,previewTicket=false,mobile=false,lang='en';
const round=n=>snap?Math.round(n/10)*10:Math.round(n);
view.addEventListener('pointerdown',e=>{
 if(e.button!==0||!e.target.closest('.sheet'))return;
 const handle=e.target.dataset.handle;
 if(!handle)selected=e.target.closest('[data-object]')?.dataset.object;
 const l=layer();
 if(l&&!l.locked){drag={x:e.clientX,y:e.clientY,handle,start:{...l},before:JSON.stringify(doc)};view.setPointerCapture(e.pointerId)}
 refresh();$('.sheet').focus({preventScroll:true})
});
view.addEventListener('pointermove',e=>{
 if(!drag)return;
 const {start:s,handle:d}=drag,l=layer(),dx=(e.clientX-drag.x)/scale,dy=(e.clientY-drag.y)/scale;
 if(!d){l.x=round(s.x+dx);l.y=round(s.y+dy)}
 else{
 const left=d.endsWith('w'),top=d.startsWith('n');
 l.w=clamp(round(s.w+(left?-dx:dx)),10,left?s.x+s.w:doc.width-s.x);
 l.h=clamp(round(s.h+(top?-dy:dy)),10,top?s.y+s.h:doc.height-s.y);
 if(l.kind==='qr')l.h=l.w=Math.min(l.w,l.h);
 if(left)l.x=s.x+s.w-l.w;if(top)l.y=s.y+s.h-l.h
 }
 bound(l);paint()
});
view.addEventListener('lostpointercapture',()=>{if(drag){if(JSON.stringify(doc)!==drag.before)remember(drag.before);drag=null;refresh()}});
view.addEventListener('dragstart',e=>{
 const row=e.target.closest('[data-id]'),tool=e.target.closest('[data-do]');
 if(row||tool)e.dataTransfer.setData('application/x-ekaadh',row?'layer:'+row.dataset.id:tool.dataset.do)
});
view.addEventListener('dragover',e=>{if(e.target.closest('.sheet,.layer'))e.preventDefault()});
view.addEventListener('drop',async e=>{
 const sheet=e.target.closest('.sheet'),row=e.target.closest('.layer');
 if(!sheet&&!row)return;
 e.preventDefault();
 try{
 const [act,k]=e.dataTransfer.getData('application/x-ekaadh').split(':');
 if(row&&act==='layer'){
 const arr=doc.pages[page],a=arr.findIndex(l=>l.id===k),b=arr.findIndex(l=>l.id===row.dataset.id);
 if(a<0||arr[a].locked)return;remember();arr.splice(b,0,...arr.splice(a,1));selected=k;refresh()
 }else if(sheet){
 const r=sheet.getBoundingClientRect(),x=(e.clientX-r.left)/scale,y=(e.clientY-r.top)/scale;
 if(e.dataTransfer.files.length)insert('art',x,y,await upload(e.dataTransfer.files[0]));
 else if(act==='add'&&Object.hasOwn(labels,k)&&$('#tools [data-do="add:'+k+'"]'))insert(k,x,y)
 }
 }catch(err){error(err)}
});
function preview(){
 const fields=new Map();
 for(const l of Object.values(doc.pages).flat())if(l.kind==='field'&&l.editable)fields.set(l.key,l.text);else if(Object.hasOwn(sample,l.kind))fields.set(l.kind,label(l.kind));
 view.innerHTML=`<div class="bar">${btn('editor','← Designer')}<h2 class="grow">Customer preview</h2><small>Demo data</small>${btn('locale',lang==='en'?'English → Somali':'Somali → English')+btn('device',mobile?'Web':'Mobile')+btn('review','Review','primary')}</div>
 <div class="preview"><aside class="side stack"><h3>Sample values</h3>
 ${doc.mode!=='none'?'<label>Demo photo<input id="samplefile" type="file" accept="image/png,image/jpeg,image/webp"></label>'+btn('removePhoto','Remove demo photo'):''}
 ${Array.from(fields,([k,t])=>field('demo-'+k,esc(t),demo[k]||'')).join('')}
 ${btn('long','Try long names')+btn('reset','Reset samples')}</aside><div class="scroll">
 <div class="switches">${!isPublic()?btn('pInvite','Invitation',previewTicket?'':'primary'):''}${btn('pTicket','Entry ticket',previewTicket?'primary':'')}</div>
 <div class="proofs" id="proofs"></div></div></div>`;proof()
}
const proofData=(v,pdf=false)=>({doc,values:demo,portrait:v==='photo'?portrait:null,variant:v,ticket:previewTicket,pdf});
async function proof(){
 const seq=++previewSeq,target=$('#proofs');if(!target)return;
 target.innerHTML='Rendering…';
 try{
 const rows=await Promise.all(variants().map(async v=>{
 const r=await api('/preview',proofData(v));
 return `<section style="max-width:${mobile?320:450}px"><h3>${isPublic()?'Public ticket':names[v]}</h3><div style="width:${mobile?280:360}px;max-width:100%">${r.html}</div>
 ${r.slot?'<p>Choose a demo photo to fill the portrait.</p>':''}
 ${r.overflow.length?'<p class="bad">Below minimum size: '+esc(r.overflow.join(', '))+'</p>':''}
 <div class="switches">${btn('pdf:'+v,'PDF proof')+btn('png:'+v,'PNG')}</div></section>`
 }));if(seq===previewSeq)target.innerHTML=rows.join('')
 }catch(e){if(seq===previewSeq)target.textContent=e.message}
}
async function review(){
 modal('<h2>Review before publishing</h2><p>Checking layouts…</p>'+btn('cancel','Cancel'));
 const checks=[];
 for(const p of pages()){
 const r=await api('/preview',{...proofData(p.startsWith('photo')?'photo':'plain'),ticket:p.endsWith('Ticket')});
 if(!dialog.open)return;
 checks.push(`<div class="row"><img width="60" src="${r.image}" alt=""><strong>${names[p]}</strong><small>${r.overflow.length?'Below minimum: '+esc(r.overflow.join(', ')):'Sample text fits'}</small></div>`)
 }
 modal(`<h2>Publish ${esc(doc.name)}?</h2><div class="grid2">${checks.join('')}</div>
 <p>${isPublic()?'This replaces the public default for all public events using the default, including existing events.':'New checkouts will use this version. Existing private orders retain their saved design.'}</p>
 <p class="note">Publishing checks photo slots, field mapping and QR spacing. Scan a PDF proof before release.</p>
 ${check('reviewed','I reviewed English, Somali and long names',false)}
 <div class="row">${btn('cancel','Cancel')+btn('publish','Publish version '+(item.version+1),'primary')}</div>`)
}
async function action(key){
 const [a,k,ver]=key.split(':');
 if(a==='fold'){document.body.classList.toggle('st-fold');localStorage.setItem('ekaadh-fold',document.body.classList.contains('st-fold')?'1':'0');paint();return}
 if(a==='full'){
 if(document.fullscreenElement)await document.exitFullscreen();
 else if(root.classList.contains('st-focus'))root.classList.remove('st-focus');
 else try{await root.requestFullscreen()}catch{root.classList.add('st-focus')}
 paint();return
 }
 if(a==='cancel'){dialog.close();return}
 if(a==='new')return setup();
 if(a==='starters')return starterLibrary();
 if(a==='preset')return setup(starters.all[Number(k)]);
 if(a==='create'){const createButton=$('[data-do=create]');createButton.disabled=true;try{await create()}finally{createButton.disabled=false}return}
 if(a==='library'){if(!dirty||confirm('Discard unsaved changes?'))library();return}
 if(a==='open'||a==='copy'||a==='version'){dialog.close();return openDesign(k,Number(ver)||0,a==='copy')}
 if(a==='history'){
 const i=items.find(i=>i.id===k);
 modal('<h2>Published versions</h2><p>Opening a version brings it into the editor as an unsaved draft.</p>'+Array.from({length:i.version},(_,n)=>btn('version:'+k+':'+(i.version-n),'Open version '+(i.version-n))).join('')+btn('cancel','Close'));return
 }
 if(a==='archive'||a==='restore'){
 if(!confirm(a==='archive'?'Archive this design and deactivate its live version?':'Restore as a draft?'))return;
 const i=items.find(i=>i.id===k),data=await api('',{id:k,revision:i.revision,action:a});delete data.doc;Object.assign(i,data);catalog();return
 }
 if(a==='save')return save('save');
 if(a==='review')return review();
 if(a==='publish'){
 if(!$('[data-key=reviewed]').checked)throw Error('Confirm the language and long name review first.');
 await save('publish');dialog.close();editor();return
 }
 if(a==='preview'){previewTicket=ticket();preview();return}
 if(a==='editor'){editor();return}
 if(a==='device'||a==='locale'||a==='pTicket'||a==='pInvite'||a==='reset'||a==='removePhoto'||a==='long'){
 if(a==='device')mobile=!mobile;
 if(a==='locale'){lang=lang==='en'?'so':'en';demo.status=lang==='so'?'Ansax':'Valid';demo.type=lang==='so'?'Gelitaan guud':'General Admission';demo.date=doc.typeset?demoDate():lang==='so'?'18 Luulyo 2027   7:00 PM':sample.date}
 if(a==='pTicket'||a==='pInvite')previewTicket=a==='pTicket';
 if(a==='reset'){resetDemo();lang='en'}
 if(a==='removePhoto')portrait=null;
 if(a==='long'){demo.couple='Aamina Cabdiraxmaan Maxamed Xasan & Cabdillaahi Maxamed Ibraahim Cali';demo.guest='Cabdiraxmaan Cabdillaahi Maxamed Axmed Nuur'}
 preview();return
 }
 if(a==='pdf'||a==='png'){
 const out=await api('/preview',proofData(k,a==='pdf'),a==='pdf'),link=document.createElement('a');
 link.href=a==='pdf'?URL.createObjectURL(out):out.image;link.download='Demo-'+k+'.'+a;link.click();if(a==='pdf')setTimeout(()=>URL.revokeObjectURL(link.href),60000);return
 }
 if(a==='fit'||a==='minus'||a==='plus'){zoom=a==='fit'?1:Math.max(.4,Math.min(4,zoom+(a==='plus'?.2:-.2)));paint();return}
 if(a==='add'&&k!=='art')return insert(k);
 if(['add','background','replace'].includes(a)){uploadMode=a;$('#artfile').click();return}
 const arr=doc.pages[page],l=k?arr.find(t=>t.id===k):layer();
 if(a==='undo'||a==='redo'){
 const src=a==='undo'?undo:redo;if(!src.length)return;
 (a==='undo'?redo:undo).push(JSON.stringify(doc));doc=JSON.parse(src.pop());dirty=true;$('#st-status').textContent='Unsaved'
 }else if(a==='invite'||a==='ticket'||a==='variant'){
 page=a==='variant'?k+(ticket()?'Ticket':''):variant()+(a==='ticket'?'Ticket':'');selected=null
 }else if(a==='select'||a==='settings')selected=k;
 else if(a==='sync'){
 if(!confirm('Replace the related layout with these layers?'))return;
 remember();const dest=variant()+(ticket()?'':'Ticket');
 doc.pages[dest]=structuredClone(arr.filter(o=>!['qr','code'].includes(o.kind))).concat(doc.pages[dest].filter(o=>['qr','code'].includes(o.kind)));
 page=dest;selected=null
 }else if(l){
 if(l.locked&&!['lock','hide'].includes(a))return;
 remember();const i=arr.indexOf(l);
 if(a==='lock')l.locked=!l.locked;
 if(a==='hide')l.hidden=!l.hidden;
 if(a==='delete'){arr.splice(i,1);selected=null}
 if(a==='center')l.x=Math.round((doc.width-l.w)/2);
 if(a==='raise'||a==='lower')arr.splice(clamp(i+(a==='raise'?1:-1),0,arr.length-1),0,...arr.splice(i,1));
 if(a==='clone'){const c={...l,id:id(),x:l.x+20,y:l.y+20};bound(c);arr.push(c);selected=c.id}
 }
 refresh()
}
root.addEventListener('click',e=>{const b=e.target.closest('[data-do]');if(b&&!busy)action(b.dataset.do).catch(error)});
let timer;
root.addEventListener('input',e=>{
 if(e.target.id==='search')cards();
 const k=e.target.dataset.key;
 if(k?.startsWith('demo-')){demo[k.slice(5)]=e.target.value;clearTimeout(timer);timer=setTimeout(proof,350)}
});
root.addEventListener('change',async e=>{
 const t=e.target,k=t.dataset.key;
 try{
 if(['catFilter','state','filter'].includes(k))return cards();
 if(k==='group')return showPresets();
 if(k==='audience'){$('#private').hidden=t.value==='public_event';return}
 if(k==='starter'){$('#startFile').hidden=t.value!=='upload';if(t.value==='graduation')$('[data-key=mode]').value='none';return}
 if(t.id==='samplefile'){portrait=await upload(t.files[0]);proof();return}
 if(t.id==='artfile'){
 const asset=await upload(t.files[0]);t.value='';
 if(uploadMode==='add')return insert('art',undefined,undefined,asset);
 remember();
 if(uploadMode==='replace')layer().asset=asset;
 else doc.pages[page].unshift(make('art',0,0,1,1,'',40,{asset,locked:true}));
 refresh();return
 }
 if(!k||!t.closest('#props'))return;
 const v=t.type==='checkbox'?t.checked:t.type==='number'?Number(t.value):t.value;
 if(k==='snap'){snap=v;return}
 if(k==='guides'){guides=v;paint();return}
 remember();const l=layer();
 if(l){l[k]=v;if(k==='crop')for(const p of Object.values(doc.pages))for(const obj of p)if(obj.kind==='photo')obj.crop=v;if(k==='h'&&l.kind==='qr')l.w=v;bound(l)}
 else if(k==='width'||k==='height'){
 const old=doc[k];doc[k]=clamp(v,600,k==='width'?2000:2400);
 for(const obj of Object.values(doc.pages).flat()){
 for(const prop of k==='width'?['x','w']:['y','h'])obj[prop]*=doc[k]/old;bound(obj)
 }
 }else{doc[k]=v;if(k==='date_format')demo.date=demoDate()}
 refresh()
 }catch(err){error(err)}
});
document.addEventListener('keydown',e=>{
 if(e.key==='Escape'){root.classList.remove('st-focus');paint()}
 if(!$('.sheet')||dialog.open||e.target.closest('input,textarea,select'))return;
 if((e.ctrlKey||e.metaKey)&&['s','z','y'].includes(e.key)){e.preventDefault();action(e.key==='s'?'save':e.shiftKey||e.key==='y'?'redo':'undo').catch(error);return}
 const l=layer();if(!l||l.locked)return;
 if(e.key==='Delete')action('delete');
 if(e.key.startsWith('Arrow')){e.preventDefault();remember();l[['ArrowLeft','ArrowRight'].includes(e.key)?'x':'y']+=(e.shiftKey?10:1)*(['ArrowLeft','ArrowUp'].includes(e.key)?-1:1);bound(l);refresh()}
});
window.addEventListener('beforeunload',e=>{if(dirty){e.preventDefault();e.returnValue=''}});
new ResizeObserver(paint).observe(root);
document.fonts.addEventListener('loadingdone',()=>{if(!drag)paint()});
document.body.classList.toggle('st-fold',localStorage.getItem('ekaadh-fold')==='1'||innerWidth<1100);
const params=new URLSearchParams(location.search);
const initial=location.hash.slice(1);
window.addEventListener('hashchange',()=>{
 const key=location.hash.slice(1);
 if(!key){if(!dirty||confirm('Discard unsaved changes?'))catalog();return}
 if(!dirty&&items.some(i=>i.id===key&&!i.archived))openDesign(key).catch(error)
});
if(params.get('new')==='1')setup();
else if(items.some(i=>i.id===initial&&!i.archived))openDesign(initial).catch(error);
else catalog();
})();



