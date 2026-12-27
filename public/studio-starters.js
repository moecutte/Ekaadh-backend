// The studio builds editable layers over these original, locally drawn backgrounds.
// Tuples: collection, name, heading, paper, ink, accent, artwork, primary field.
window.EkaadhStarters = (() => {
const all=[
 ['Aroos','Velvet Vine','CASUUMAAD AROOS','063528','fff7df','efc973','vine','couple'],
 ['Aroos','Blush Petal','CASUUMAAD AROOS','fff5ed','762d46','be6275','petal','couple'],
 ['Aroos','Sapphire Arch','WEDDING INVITATION','122450','fef8e8','efc484','arch','couple'],
 ['Aroos','Pearl & Olive','CASUUMAAD AROOS','f9f8ec','304637','829455','vine','couple'],
 ['Aroos','Copper Dusk','OUR WEDDING','4d2036','fff0dc','eba578','sun','couple'],
 ['Aroos','Ivory Lace','CASUUMAAD AROOS','fff9ec','402e21','ae7536','lace','couple'],
 ['Graduation','Midnight Scholar','QALIN JABIN','101c45','fff4db','ffcf6a','cap','Graduate name'],
 ['Graduation','Laurel Hall','GRADUATION','f5f7ee','0b433d','427951','vine','Graduate name'],
 ['Graduation','The Graduate','CLASS CELEBRATION','331936','fff5e4','edad8e','cap','Graduate name'],
 ['Graduation','Bright Future','QALIN JABIN','e5f4ff','173466','2561ad','sun','Graduate name'],
 ['Birthday','Confetti Club','HAPPY BIRTHDAY','53257a','fff0e0','ffc971','confetti','Name'],
 ['Birthday','Candy Sky','BIRTHDAY PARTY','fff0f3','75284e','cc4278','balloons','Name'],
 ['Birthday','After Dark','BIRTHDAY DINNER','171927','fff8dc','e7c781','stars','Name'],
 ['Birthday','Ocean Pop','CELEBRATE WITH US','094660','ffffff','69ecdb','balloons','Name'],
 ['Conference','Cobalt Summit','CONFERENCE','102d63','ffffff','84dada','grid','title'],
 ['Conference','Signal','FORUM','f0f6ff','0e2348','2858c2','wave','title'],
 ['Conference','Horizon','SUMMIT','181731','faf6ff','daaeff','sun','title'],
 ['Corporate','Slate & Brass','RECEPTION','1e2b36','f7f5ea','deb473','grid','title'],
 ['Corporate','Meridian','BUSINESS EVENT','f5f6fa','17294f','3868ad','line','title'],
 ['Corporate','Annual Gala','GALA DINNER','34152a','fff3db','ffc38a','lace','title'],
 ['Baby celebration','Little Moon','WELCOME BABY','dceaff','293f66','4d70af','moon','Baby name'],
 ['Baby celebration','Soft Blossom','BABY CELEBRATION','fff1ec','7e4041','c45e69','petal','Baby name'],
 ['Baby celebration','Tiny Stars','A LITTLE CELEBRATION','edf7e9','244b40','428264','stars','Baby name'],
 ['Special occasions','Lantern Night','YOU ARE INVITED','0a3a46','fff6df','ffcf78','moon','title'],
 ['Special occasions','Orchid Table','SPECIAL INVITATION','efe6ff','48275e','8a53ae','petal','title'],
 ['Special occasions','Tidal Blue','CASUUMAAD','08274a','effaff','69d7e6','wave','title'],
 ['Public ticket','Ekaadh Classic','ADMIT ONE','171953','ffffff','39bed8','pass','title'],
 ['Public ticket','Ekaadh Aurora','ADMIT ONE','101d29','f8faf5','c4fc68','pass','title']
].map(([group,name,heading,paper,ink,accent,motif,binding],index)=>({group,name,heading,paper:'#'+paper,ink:'#'+ink,accent:'#'+accent,motif,binding,index}));

// Safe typesetting rectangles are measured against each illustration.
// top, bottom, horizontal inset, alignment, portrait shape, display size
const frames=[
 [20,87,16,0,'arch',107],[17,78,17,0,'arch',96],[23,89,14,0,'arch',96],
 [19,83,17,0,'circle',100],[24,80,12,-1,'circle',100],[22,85,18,0,'arch',94],
 [21,85,13,0,'circle',96],[14,79,17,0,'arch',96],[23,84,14,1,'arch',85],[16,78,14,-1,'circle',105],
 [18,82,14,0,'circle',119],[15,84,18,0,'arch',107],[23,80,15,0,'rectangle',95],[17,83,15,0,'circle',120],
 [16,82,12,-1,'rectangle',91],[18,76,16,1,'circle',85],[16,79,11,0,'arch',100],
 [22,80,14,-1,'rectangle',79],[19,81,14,0,'circle',93],[25,83,17,0,'arch',94],
 [24,81,14,0,'circle',106],[18,75,16,0,'arch',98],[16,73,17,0,'circle',105],
 [24,81,20,0,'arch',85],[22,78,18,0,'rectangle',102],[18,79,15,0,'circle',95]
];
const accents=['#ffd88f','#902340','#dce5ff','#47602c','#ffbb91','#82451e','#ffd269','#2f654c','#ffcd74','#194991','#ffc365','#992958','#f1c477','#75f3f9','#86fbff','#114cc9','#e5b2ff','#f7cc7b','#285280','#ffd080','#385583','#a93b44','#44642d','#ffce77','#77337f','#ffd28e'];
const base=new URL('atelier/',document.currentScript.src);
function texture(t){return new URL(t.index+'.png',base).href}
function compose(t,width,height,photo,ticket,pub=false){
 const [top,bottom,inset,side,shape,display]=frames[t.index];
 const {binding,heading,index,ink}=t,accent=accents[index];
 const align=['left','center','right'][side+1];
 const modern=[9,10,13,14,15,16,17,18].includes(index);
 const qr=Math.round(width*.265);
 const start=top/100-(ticket?.035:0);
 const end=ticket?Math.min(.73,.956-qr/height-.014):bottom/100;
 const span=end-start;
 const x=inset/100,w=1-2*x;
 const layers=[];
 function put(kind,left,y,breadth,h,size,color,opts={}){
  layers.push({kind,x:Math.round(width*left),y:Math.round(height*(start+span*y)),w:Math.round(width*breadth),h:Math.max(10,Math.round(height*span*h)),size:Math.max(12,Math.round(width*size/1080)),color,align,font:modern?'Sans':'Serif',style:'regular',text:'',...opts})
 }
 const wide=photo&&[1,8,14,17,24].includes(index);
 const headingY=wide?.31:0;
 put('text',x,headingY,w,.095,37,accent,{text:heading,style:'bold',font:'Sans'});
 if(photo){
  const ph=span*(wide?.285:.27)*height;
  const pw=wide?Math.min(w,ph/width*([14,17].includes(index)?2.15:1.38)):Math.min(w,ph/width*(shape==='arch'?.88:1));
  put('photo',.5-pw/2,wide?0:.107,pw,wide?.285:.27,36,ink,{shape,align:'center'});
 }
 const kind=['couple','title'].includes(binding)?binding:'field';
 const size=photo?Math.round(display*.76):display;
 put(kind,x,photo?.413:.137,w,photo?.211:.376,size,ink,{
  style:modern?'bold':index===0||index===2||index===6?'regular':'italic',
  ...(kind==='field'?{key:'custom_00000001',text:binding}:{})
 });
 const rule=modern?.21:.136;
 put('shape',side<0?x:side>0?1-x-rule:.5-rule/2,photo?.637:.544,rule,.003,20,accent);
 put('date',x,photo?.666:.585,w,photo?.094:.108,40,accent,{style:'bold',font:'Sans'});
 put('venue',index===1?.25:x,photo?.766:.708,index===1?.61:w,.084,38,ink);
 put('guest',index===1?.28:x,photo?.866:.831,index===1?.57:w,pub?.078:photo?.132:.16,46,ink,{style:modern?'bold':'italic'});
 if(pub)put('status',x,.916,w,.08,30,accent);
 if(ticket)put('qr',.5-qr/width/2,1,qr/width,.2,30,ink,{y:Math.round(end*height)+10,w:qr,h:qr});
 return layers
}
return {all,texture,compose}
})();

