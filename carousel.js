(() => {
 /* Carrossel de imagens do post: junta a capa e as imagens do corpo, na ordem do texto, e prepara
    os slides em 1080 × 1350 (4:5) para o carrossel do Instagram e para a publicação com várias
    imagens ou o documento em PDF do LinkedIn. Nada é publicado: as redes não aceitam carrossel
    por link, então a entrega é baixar (ZIP, PDF ou uma a uma) ou mandar ao compartilhamento do celular.
    Reaproveita o card de feed (share-cards.js) como primeiro slide e a mesma identidade nos demais. */
 const W=1080,H=1350,PAD=72,MAX_SLIDES=20,MIN_SIDE=320;
 const el=(tag,cls,text)=>{const e=document.createElement(tag);if(cls)e.className=cls;if(text)e.textContent=text;return e;};
 const kit=()=>window.IEJNSharing._kit;
 const base=window.IEJN_BASE_PATH||'';

 /* Imagens do corpo da matéria, na ordem em que aparecem no texto. */
 function collect(root){
  const out=[];if(!root)return out;
  for(const img of root.querySelectorAll('img')){
   const src=img.currentSrc||img.getAttribute('src');if(!src||src.startsWith('data:'))continue;
   const caption=img.closest('figure')?.querySelector('figcaption')?.textContent.trim()||'';
   out.push({src,alt:img.getAttribute('alt')||'',caption});
  }
  return out;
 }

 function slideName(i,kind){return String(i+1).padStart(2,'0')+'-'+(kind==='cover'?'capa':kind==='end'?'leia-no-blog':'imagem')+'.jpg';}

 async function toJPEG(canvas){const blob=await new Promise(r=>canvas.toBlob(r,'image/jpeg',.92));if(!blob)throw Error('Não foi possível preparar a imagem.');return blob;}
 function surface(){const canvas=document.createElement('canvas');canvas.width=W;canvas.height=H;const ctx=canvas.getContext('2d');if(!ctx)throw Error('Seu navegador não permite gerar as imagens.');return [canvas,ctx];}
 function brandBar(ctx){const {C}=kit(),g=ctx.createLinearGradient(0,0,W,0);g.addColorStop(0,C.amarelo);g.addColorStop(.55,C.laranja3);g.addColorStop(1,C.laranja5);ctx.fillStyle=g;ctx.fillRect(0,H-14,W,14);}
 function drawLogo(ctx,logo,height,y=48){if(!logo)return;const w=logo.naturalWidth*height/logo.naturalHeight;ctx.save();ctx.imageSmoothingEnabled=true;ctx.imageSmoothingQuality='high';ctx.drawImage(logo,PAD-10,y,w,height);ctx.restore();}
 const logoImage=()=>kit().loadImage(base+'/assets/logo-adesivo.png?v=2').catch(()=>null);

 /* Slide de foto: "preencher" ocupa o slide inteiro (recorta as sobras, como nos cards);
    "inteira" mostra a foto sem cortes sobre o verde-noite, boa para fotos horizontais e prints. */
 async function photoSlide(item,image,logo,showCaption,options={}){
  const {C,framed,lines}=kit(),[canvas,ctx]=surface(),frame='frame' in options?options.frame:item.frame;
  ctx.fillStyle=C.noite;ctx.fillRect(0,0,W,H);
  const caption=showCaption&&item.caption?item.caption:'';
  ctx.font='600 34px Poppins';const rows=caption?lines(ctx,caption,W-PAD*2).slice(0,3):[];
  if(rows.length===3&&lines(ctx,caption,W-PAD*2).length>3){let last=rows[2];while(last&&ctx.measureText(last+'…').width>W-PAD*2)last=last.replace(/\s*\S+$/,'');rows[2]=last+'…';}
  const captionH=rows.length?rows.length*46+90:0;
  // A foto ocupa o slide inteiro, no enquadramento escolhido (padrão: preencher com foco um pouco acima do centro).
  framed(ctx,image,0,0,W,H,frame,.4);
  let g=ctx.createLinearGradient(0,0,0,260);g.addColorStop(0,'rgba(6,26,23,.6)');g.addColorStop(1,'rgba(6,26,23,0)');ctx.fillStyle=g;ctx.fillRect(0,0,W,260);
  if(rows.length){g=ctx.createLinearGradient(0,H-captionH-220,0,H);g.addColorStop(0,'rgba(6,26,23,0)');g.addColorStop(.55,'rgba(6,26,23,.78)');g.addColorStop(1,C.noite);ctx.fillStyle=g;ctx.fillRect(0,H-captionH-220,W,captionH+220);}
  drawLogo(ctx,logo,96);
  if(rows.length){ctx.fillStyle=C.branco;ctx.font='600 34px Poppins';rows.forEach((row,i)=>ctx.fillText(row,PAD,H-captionH+40+i*46+30));}
  brandBar(ctx);
  if(options.preview)return {canvas,box:{x:0,y:0,w:W,h:H},image,focusY:.4};
  return toJPEG(canvas);
 }

 /* Último slide: convite para ler a matéria completa no blog. */
 async function endSlide(data,logo){
  const {C,lines}=kit(),[canvas,ctx]=surface();
  ctx.fillStyle=C.noite;ctx.fillRect(0,0,W,H);
  const g=ctx.createRadialGradient(W*.85,H*.12,40,W*.85,H*.12,700);g.addColorStop(0,'rgba(253,211,31,.16)');g.addColorStop(1,'rgba(253,211,31,0)');ctx.fillStyle=g;ctx.fillRect(0,0,W,H);
  drawLogo(ctx,logo,150,96);
  const label='CONTINUE A LEITURA';ctx.font='800 26px Poppins';if('letterSpacing' in ctx)ctx.letterSpacing='2.5px';
  const lw=ctx.measureText(label).width+44,stripTop=430;ctx.fillStyle=C.amarelo;ctx.fillRect(PAD,stripTop,lw,58);ctx.fillStyle=C.noite;ctx.textBaseline='middle';ctx.fillText(label,PAD+22,stripTop+31);ctx.textBaseline='alphabetic';
  if('letterSpacing' in ctx)ctx.letterSpacing='-1px';
  let size=72,rows;for(;size>=46;size-=2){ctx.font=`800 ${size}px Poppins`;rows=lines(ctx,data.title,W-PAD*2);if(rows.length<=5)break;}
  if(rows.length>5){rows.length=5;rows[4]=rows[4].replace(/\s*\S+$/,'')+'…';}
  ctx.fillStyle=C.branco;const lh=Math.round(size*1.1);rows.forEach((row,i)=>ctx.fillText(row,PAD,stripTop+58+36+size*.86+i*lh));
  if('letterSpacing' in ctx)ctx.letterSpacing='0px';
  const y=Math.max(stripTop+58+36+rows.length*lh+90,1000);
  ctx.fillStyle=C.claro;ctx.font='600 34px Poppins';ctx.fillText('Leia a matéria completa no Blog do EJN',PAD,y);
  ctx.fillStyle=C.amarelo;ctx.font='800 44px Poppins';ctx.fillText('escolajovensdenegocios.com/blog',PAD,y+66);
  ctx.font='56px Yellowtail';ctx.fillText('Conhecimento que move',PAD,H-90);
  brandBar(ctx);return toJPEG(canvas);
 }

 /* ZIP sem compressão (as imagens já são JPEG) com nomes numerados. */
 const CRC=(()=>{const t=new Uint32Array(256);for(let n=0;n<256;n++){let c=n;for(let k=0;k<8;k++)c=c&1?0xEDB88320^(c>>>1):c>>>1;t[n]=c>>>0;}return t;})();
 const crc32=bytes=>{let c=0xFFFFFFFF;for(let i=0;i<bytes.length;i++)c=CRC[(c^bytes[i])&255]^(c>>>8);return (c^0xFFFFFFFF)>>>0;};
 async function zip(files){
  const enc=new TextEncoder(),parts=[],central=[];let offset=0;const now=new Date();
  const time=(now.getHours()<<11)|(now.getMinutes()<<5)|(now.getSeconds()>>1),date=((now.getFullYear()-1980)<<9)|((now.getMonth()+1)<<5)|now.getDate();
  for(const f of files){
   const data=new Uint8Array(await f.blob.arrayBuffer()),name=enc.encode(f.name),crc=crc32(data);
   const local=new DataView(new ArrayBuffer(30));[[0,0x04034b50,4],[4,20,2],[6,0x0800,2],[8,0,2],[10,time,2],[12,date,2],[14,crc,4],[18,data.length,4],[22,data.length,4],[26,name.length,2],[28,0,2]].forEach(([o,v,s])=>s===4?local.setUint32(o,v,true):local.setUint16(o,v,true));
   const dir=new DataView(new ArrayBuffer(46));[[0,0x02014b50,4],[4,20,2],[6,20,2],[8,0x0800,2],[10,0,2],[12,time,2],[14,date,2],[16,crc,4],[20,data.length,4],[24,data.length,4],[28,name.length,2],[30,0,2],[32,0,2],[34,0,2],[36,0,2],[38,0,4],[42,offset,4]].forEach(([o,v,s])=>s===4?dir.setUint32(o,v,true):dir.setUint16(o,v,true));
   parts.push(local,name,data);central.push(dir,name);offset+=30+name.length+data.length;
  }
  const size=central.reduce((n,p)=>n+p.byteLength,0),end=new DataView(new ArrayBuffer(22));
  [[0,0x06054b50,4],[8,files.length,2],[10,files.length,2],[12,size,4],[16,offset,4]].forEach(([o,v,s])=>s===4?end.setUint32(o,v,true):end.setUint16(o,v,true));
  return new Blob([...parts,...central,end],{type:'application/zip'});
 }

 /* PDF com uma página 4:5 por slide: o LinkedIn mostra documentos como carrossel deslizável. */
 async function pdf(files,title){
  const enc=new TextEncoder(),chunks=[],offsets=[];let length=0;
  const push=part=>{const bytes=typeof part==='string'?enc.encode(part):part;chunks.push(bytes);length+=bytes.length;};
  const obj=(n,body)=>{offsets[n]=length;push(`${n} 0 obj\n`);body();push('\nendobj\n');};
  const n=files.length,pageIds=files.map((_,i)=>3+i*3);
  push('%PDF-1.4\n');push(new Uint8Array([37,226,227,207,211,10]));
  obj(1,()=>push('<< /Type /Catalog /Pages 2 0 R >>'));
  obj(2,()=>push(`<< /Type /Pages /Count ${n} /Kids [${pageIds.map(id=>id+' 0 R').join(' ')}] >>`));
  for(let i=0;i<n;i++){
   const page=pageIds[i],image=page+1,content=page+2,data=new Uint8Array(await files[i].blob.arrayBuffer()),draw=`q ${W} 0 0 ${H} 0 0 cm /Im0 Do Q`;
   obj(page,()=>push(`<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${W} ${H}] /Resources << /XObject << /Im0 ${image} 0 R >> >> /Contents ${content} 0 R >>`));
   obj(image,()=>{push(`<< /Type /XObject /Subtype /Image /Width ${W} /Height ${H} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ${data.length} >>\nstream\n`);push(data);push('\nendstream');});
   obj(content,()=>push(`<< /Length ${draw.length} >>\nstream\n${draw}\nendstream`));
  }
  // Título em UTF-16BE (hex) para manter os acentos nas propriedades do PDF.
  const info=3+n*3,hex=text=>'FEFF'+Array.from(String(text).slice(0,160)).flatMap(ch=>{const c=ch.codePointAt(0);if(c<0x10000)return [c];const v=c-0x10000;return [0xD800+(v>>10),0xDC00+(v&1023)];}).map(c=>c.toString(16).padStart(4,'0')).join('').toUpperCase();
  obj(info,()=>push(`<< /Title <${hex(title||'Blog do EJN')}> /Producer (Blog do EJN) >>`));
  const xref=length;push(`xref\n0 ${info+1}\n0000000000 65535 f \n`);
  for(let i=1;i<=info;i++)push(String(offsets[i]).padStart(10,'0')+' 00000 n \n');
  push(`trailer\n<< /Size ${info+1} /Root 1 0 R /Info ${info} 0 R >>\nstartxref\n${xref}\n%%EOF\n`);
  return new Blob(chunks,{type:'application/pdf'});
 }

 function save(blob,name){const url=URL.createObjectURL(blob),a=el('a');a.href=url;a.download=name;document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),4000);}

 /* Painel do carrossel dentro do modal de compartilhar. */
 function mount(panel,data,status,draft){
  const slug=data.slug||'previa';let alive=true,logo=null,showCaptions=true,current=0;
  const items=[{id:'cover',kind:'cover',label:'Capa',src:data.image,frame:null,on:true}];
  const seen=new Set([new URL(data.image||'',location.href).pathname]);
  (data.images||[]).forEach((img,i)=>{let key;try{key=new URL(img.src,location.href).pathname;}catch{key=img.src;}if(seen.has(key))return;seen.add(key);items.push({id:'img'+i,kind:'photo',label:'Imagem '+items.length,frame:null,src:img.src,alt:img.alt,caption:img.caption,on:true});});
  items.push({id:'end',kind:'end',label:'Leia no blog',on:true});
  const intro=el('p','share-guidance');
  intro.textContent=items.length>2?`Encontramos ${items.length-2} ${items.length-2===1?'imagem':'imagens'} no texto além da capa. Todas saem em 1080 × 1350 (4:5), o formato de carrossel do Instagram, também aceito pelo LinkedIn. Marque, desmarque e reordene os slides; o Instagram aceita até ${MAX_SLIDES}.`:`Esta matéria não tem imagens no corpo do texto, então o carrossel terá a capa e o slide final. Todos em 1080 × 1350 (4:5).`;
  const how=el('details','carousel-help'),summary=el('summary',null,'Como postar o carrossel');
  const steps=el('ol');for(const text of['Instagram: no celular, toque em Compartilhar imagens… e escolha Instagram, ou baixe o ZIP, abra no celular e, no Instagram, toque em + e em Selecionar vários. Escolha as imagens na ordem dos números.','LinkedIn com várias imagens: em Começar publicação, adicione as imagens do ZIP na ordem dos números (até 20).','LinkedIn em documento (carrossel deslizável): em Começar publicação, escolha Adicionar documento, envie o PDF e dê um título.','As redes não aceitam carrossel por link: depois de anexar as imagens, use Copiar chamada + link para levar o texto.'])steps.append(el('li',null,text));
  how.append(summary,steps);
  // Visualização em sequência (como o leitor verá ao deslizar).
  const viewer=el('div','carousel-viewer'),stage=el('div','carousel-stage'),prev=el('button','carousel-nav','‹'),next=el('button','carousel-nav','›'),counterRow=el('div','carousel-counter-row'),counter=el('p','carousel-counter'),editCurrent=el('button','carousel-chip','Enquadrar este slide');editCurrent.type='button';counterRow.append(counter,editCurrent);
  prev.type=next.type='button';prev.setAttribute('aria-label','Slide anterior');next.setAttribute('aria-label','Próximo slide');counter.setAttribute('aria-live','polite');viewer.append(prev,stage,next);
  const options=el('div','carousel-options'),captionToggle=el('label','carousel-check'),captionBox=el('input');captionBox.type='checkbox';captionBox.checked=true;captionToggle.append(captionBox,document.createTextNode(' Mostrar legendas das fotos'));
  const counterSel=el('span','carousel-selected');options.append(captionToggle,counterSel);
  const list=el('ol','carousel-list');list.setAttribute('aria-label','Slides do carrossel, na ordem de publicação');
  const actions=el('div','share-panel-actions'),zipButton=el('button','donate','Baixar todas (.zip)'),pdfButton=el('button','management-button','Baixar PDF para o LinkedIn'),shareButton=el('button','management-button','Compartilhar imagens…'),copyCall=el('button','management-button','Copiar chamada + link');
  [zipButton,pdfButton,shareButton,copyCall].forEach(b=>b.type='button');shareButton.hidden=true;if(draft)copyCall.disabled=true;
  actions.append(zipButton,pdfButton,shareButton,copyCall);
  panel.replaceChildren(intro,how,viewer,counterRow,options,list,actions);

  const cache=new Map();
  const keyOf=item=>item.kind==='photo'?`${item.id}|${JSON.stringify(item.frame)}|${showCaptions&&item.caption?1:0}`:item.kind==='cover'?'cover|'+JSON.stringify(item.frame):item.id;
  async function blobFor(item){
   const key=keyOf(item);if(cache.has(key))return cache.get(key);
   const job=(async()=>{
    if(item.kind==='cover')return (await window.IEJNSharing.render(data,'feed',{frame:item.frame})).blob;
    logo=logo||await logoImage();
    if(item.kind==='end')return endSlide(data,logo);
    item.image=item.image||await kit().loadImage(item.src);
    return photoSlide(item,item.image,logo,showCaptions);
   })();
   cache.set(key,job);job.catch(()=>cache.delete(key));
   const blob=await job;if(item.url&&item.urlKey!==key){URL.revokeObjectURL(item.url);item.url=null;}
   if(!item.url){item.url=URL.createObjectURL(blob);item.urlKey=key;}
   return blob;
  }
  const selected=()=>items.filter(i=>i.on&&!i.broken);
  function files(){return selected().map((item,i)=>({item,name:slideName(i,item.kind)}));}

  function renderViewer(){
   const chosen=selected();if(current>=chosen.length)current=Math.max(chosen.length-1,0);
   stage.replaceChildren();const item=chosen[current];
   editCurrent.hidden=!item||item.kind==='end';
   if(!item){counter.textContent='Nenhum slide selecionado.';prev.disabled=next.disabled=true;return;}
   const img=el('img');img.alt=`Slide ${current+1}: ${item.kind==='cover'?'capa com o título da matéria':item.kind==='end'?'convite para ler no blog':item.alt||'imagem da matéria'}`;
   stage.classList.remove('is-loading');if(item.url&&item.urlKey===keyOf(item))img.src=item.url;else{stage.classList.add('is-loading');blobFor(item).then(()=>{if(alive&&selected()[current]===item){img.src=item.url;stage.classList.remove('is-loading');}}).catch(()=>{});}
   stage.append(img);counter.textContent=`Slide ${current+1} de ${chosen.length}`;prev.disabled=current===0;next.disabled=current>=chosen.length-1;
  }
  editCurrent.addEventListener('click',()=>{const item=selected()[current];if(item&&item.kind!=='end')openEditor(item);});
  prev.addEventListener('click',()=>{current--;renderViewer();});next.addEventListener('click',()=>{current++;renderViewer();});
  let touchX=null;stage.addEventListener('touchstart',e=>{touchX=e.touches[0].clientX;},{passive:true});stage.addEventListener('touchend',e=>{if(touchX===null)return;const dx=e.changedTouches[0].clientX-touchX;touchX=null;if(Math.abs(dx)<40)return;if(dx<0&&!next.disabled)next.click();else if(dx>0&&!prev.disabled)prev.click();},{passive:true});

  function refresh(){
   const chosen=selected(),over=chosen.length>MAX_SLIDES;
   counterSel.textContent=`${chosen.length} de ${MAX_SLIDES} slides possíveis`;counterSel.classList.toggle('is-over',over);
   zipButton.disabled=pdfButton.disabled=shareButton.disabled=!chosen.length||over;
   if(over)status.textContent=`O Instagram aceita até ${MAX_SLIDES} slides. Desmarque ${chosen.length-MAX_SLIDES} para baixar.`;
   let n=0;
   list.replaceChildren(...items.map((item,index)=>{
    const li=el('li','carousel-item'+(item.on&&!item.broken?'':' is-off')+(item.broken?' is-broken':''));li.draggable=!item.broken;li.dataset.index=index;
    const number=el('span','carousel-number',item.on&&!item.broken?String(++n).padStart(2,'0'):'—');
    const thumb=el('div','carousel-thumb');const t=el('img');t.alt='';if(item.broken){}else if(item.url&&item.urlKey===keyOf(item))t.src=item.url;else blobFor(item).then(()=>{if(alive){t.src=item.url;if(selected()[current]===item)renderViewer();}}).catch(e=>{if(item.broken||item.kind==='end')return;item.broken=true;item.on=false;item.error=e.message;if(alive)refresh();});thumb.append(t);
    const info=el('div','carousel-info'),name=el('strong',null,item.label);info.append(name);
    if(item.broken)info.append(el('small',null,item.kind==='cover'?(item.error||'Não foi possível gerar a capa.'):'Não foi possível usar esta imagem (arquivo indisponível ou muito pequeno).'));
    else if(item.kind==='photo'){if(item.caption)info.append(el('small',null,item.caption));info.append(fitTools(item));}
    else{info.append(el('small',null,item.kind==='cover'?'Mesmo card do feed, com título e categoria.':'Convite para ler a matéria completa no blog.'));if(item.kind==='cover')info.append(fitTools(item));}
    const tools=el('div','carousel-tools'),check=el('label','carousel-check'),box=el('input');box.type='checkbox';box.checked=item.on;box.disabled=!!item.broken;box.setAttribute('aria-label',`Incluir ${name.textContent} no carrossel`);box.addEventListener('change',()=>{item.on=box.checked;refresh();renderViewer();});check.append(box,document.createTextNode(' Incluir'));
    const up=el('button','carousel-move','↑'),down=el('button','carousel-move','↓'),get=el('button','carousel-move','⤓');[up,down,get].forEach(b=>b.type='button');
    up.setAttribute('aria-label',`Mover ${name.textContent} para cima`);down.setAttribute('aria-label',`Mover ${name.textContent} para baixo`);get.setAttribute('aria-label',`Baixar só ${name.textContent}`);get.title='Baixar só esta imagem';
    up.disabled=index===0;down.disabled=index===items.length-1;get.disabled=!!item.broken;
    up.addEventListener('click',()=>move(index,index-1,up));down.addEventListener('click',()=>move(index,index+1,down));
    get.addEventListener('click',async()=>{try{const blob=await blobFor(item);const pos=selected().indexOf(item);save(blob,`ejn-${slug}-${pos>=0?slideName(pos,item.kind):slideName(index,item.kind)}`);status.textContent='Download da imagem iniciado.';}catch(e){status.textContent=e.message;}});
    tools.append(check,up,down,get);li.append(number,thumb,info,tools);
    li.addEventListener('dragstart',e=>{e.dataTransfer.effectAllowed='move';e.dataTransfer.setData('text/plain',String(index));li.classList.add('is-dragging');});
    li.addEventListener('dragend',()=>li.classList.remove('is-dragging'));
    li.addEventListener('dragover',e=>{e.preventDefault();li.classList.add('is-target');});li.addEventListener('dragleave',()=>li.classList.remove('is-target'));
    li.addEventListener('drop',e=>{e.preventDefault();li.classList.remove('is-target');const from=Number(e.dataTransfer.getData('text/plain'));if(Number.isInteger(from))move(from,index);});
    return li;
   }));
   prepareShare();
  }
  // Atalhos de enquadramento + editor completo (arrastar e zoom) para a capa e cada foto.
  function frameChanged(item,frame,message){item.frame=frame;refresh();const pos=selected().indexOf(item);if(pos>=0)current=pos;renderViewer();status.textContent=message;}
  function fitTools(item){
   const fit=el('div','carousel-fit'),custom=item.frame&&!item.frame.preset;
   const chip=(text,pressed,fn)=>{const b=el('button','carousel-chip',text);b.type='button';b.setAttribute('aria-pressed',String(pressed));b.addEventListener('click',fn);fit.append(b);return b;};
   chip('Preencher',!item.frame,()=>frameChanged(item,null,`${item.label}: preencher.`));
   if(item.kind==='photo')chip('Foto inteira',item.frame?.preset==='contain',async()=>{try{const image=item.image||await kit().loadImage(item.src);item.image=image;frameChanged(item,{zoom:kit().containZoom(image,W,H),cx:.5,cy:.5,preset:'contain'},`${item.label}: foto inteira.`);}catch(e){status.textContent=e.message;}});
   const edit=chip(custom?'Enquadramento ajustado ✎':'Enquadrar…',!!custom,()=>openEditor(item));edit.setAttribute('aria-label',`Abrir o editor de enquadramento de ${item.label}`);
   return fit;
  }
  function openEditor(item){
    window.IEJNSharing.editFrame({title:`Enquadrar · ${item.label}`,frame:item.frame?{zoom:item.frame.zoom,cx:item.frame.cx,cy:item.frame.cy}:null,
     draw:async frame=>{if(item.kind==='cover')return window.IEJNSharing.render(data,'feed',{frame,preview:true});logo=logo||await logoImage();item.image=item.image||await kit().loadImage(item.src);return photoSlide(item,item.image,logo,showCaptions,{frame,preview:true});},
     onApply:frame=>frameChanged(item,frame,frame?`${item.label}: enquadramento aplicado.`:`${item.label}: enquadramento padrão.`)});
  }
  function move(from,to,button){
   if(to<0||to>=items.length||from===to)return;const [item]=items.splice(from,1);items.splice(to,0,item);refresh();renderViewer();
   status.textContent=`${item.label} movida para a posição ${to+1}.`;
   if(button){const again=list.children[to]?.querySelectorAll('.carousel-move')[to<from?0:1];(again&&!again.disabled?again:list.children[to]?.querySelector('input'))?.focus();}
  }
  async function gather(){const out=[];for(const f of files())out.push({name:f.name,blob:await blobFor(f.item)});return out;}
  try{const probe=new File([new Blob(['x'],{type:'image/jpeg'})],'a.jpg',{type:'image/jpeg'});shareButton.hidden=!(navigator.share&&navigator.canShare?.({files:[probe,probe]}));}catch{shareButton.hidden=true;}
  // O compartilhamento do aparelho precisa ser chamado no próprio toque: os arquivos ficam prontos antes.
  let shareFiles=null,shareToken=0;
  function prepareShare(){if(shareButton.hidden)return;const token=++shareToken;shareFiles=null;gather().then(all=>{if(token===shareToken)shareFiles=all;}).catch(()=>{});}
  zipButton.addEventListener('click',async()=>{zipButton.disabled=true;status.textContent='Preparando as imagens…';try{const all=await gather();save(await zip(all),`ejn-${slug}-carrossel.zip`);status.textContent=`ZIP com ${all.length} imagens baixado (01 a ${String(all.length).padStart(2,'0')}, na ordem do carrossel).`;}catch(e){status.textContent=e.message;}finally{refresh();}});
  pdfButton.addEventListener('click',async()=>{pdfButton.disabled=true;status.textContent='Montando o PDF…';try{const all=await gather();save(await pdf(all,data.title),`ejn-${slug}-carrossel-linkedin.pdf`);status.textContent=`PDF com ${all.length} páginas baixado. No LinkedIn, use Adicionar documento.`;}catch(e){status.textContent=e.message;}finally{refresh();}});
  shareButton.addEventListener('click',()=>{
   const all=shareFiles;
   if(!all){status.textContent='Ainda preparando as imagens. Toque de novo em instantes.';return;}
   const list=all.map(f=>new File([f.blob],`ejn-${slug}-${f.name}`,{type:'image/jpeg'}));
   navigator.share({files:list}).then(()=>{status.textContent='Imagens enviadas ao compartilhamento do aparelho.';}).catch(e=>{status.textContent=e.name==='AbortError'?'Compartilhamento cancelado. O ZIP continua disponível.':'O aparelho não concluiu o compartilhamento. Use Baixar todas (.zip).';});
  });
  copyCall.addEventListener('click',()=>window.IEJNSharing.copy(window.IEJNSharing.call(data),status));
  captionBox.addEventListener('change',()=>{showCaptions=captionBox.checked;refresh();renderViewer();});
  status.textContent='Preparando os slides…';
  Promise.all(items.map(i=>blobFor(i).catch(e=>{if(i.kind==='end')throw e;i.broken=true;i.on=false;i.error=e.message;}))).then(async()=>{
   for(const i of items)if(i.image&&Math.min(i.image.naturalWidth,i.image.naturalHeight)<MIN_SIDE){i.broken=true;i.on=false;}
   if(!alive)return;
   // Mais de 20 slides: ficam marcadas a capa, as primeiras imagens e o slide final; o resto pode ser trocado na lista.
   let extra=selected().length-MAX_SLIDES;for(let i=items.length-1;i>=0&&extra>0;i--)if(items[i].kind==='photo'&&items[i].on){items[i].on=false;extra--;}
   refresh();renderViewer();const ok=selected().length,off=items.filter(i=>i.kind==='photo'&&!i.on&&!i.broken).length;
   status.textContent=`Carrossel pronto: ${ok} ${ok===1?'slide':'slides'} em 1080 × 1350 px.`+(off&&ok===MAX_SLIDES?` O Instagram aceita até ${MAX_SLIDES}, então ${off===1?'1 imagem ficou desmarcada':off+' imagens ficaram desmarcadas'}. Troque na lista se quiser.`:'');
  }).catch(e=>{if(alive)status.textContent=e.message;});
  refresh();renderViewer();
  return ()=>{alive=false;for(const i of items)if(i.url)URL.revokeObjectURL(i.url);};
 }
 window.IEJNCarousel=Object.freeze({mount,collect,zip,pdf});
})();
