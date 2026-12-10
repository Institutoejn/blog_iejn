(() => {
 const base=window.IEJN_BASE_PATH||'';
 const loadImage=src=>new Promise((resolve,reject)=>{const image=new Image();if(!src.startsWith('blob:')&&new URL(src,location.href).origin!==location.origin)image.crossOrigin='anonymous';image.onload=()=>resolve(image);image.onerror=()=>reject(Error('Não foi possível carregar a imagem da capa. Confira o arquivo e tente novamente.'));image.src=src;});
 const el=(tag,cls,text)=>{const e=document.createElement(tag);if(cls)e.className=cls;if(text)e.textContent=text;return e;};
 function lines(ctx,text,width){
  const output=[];let line='';
  for(const word of String(text).replace(/\s+/g,' ').trim().split(' ')){
   if(ctx.measureText(word).width>width){if(line){output.push(line);line='';}for(const character of Array.from(word)){if(ctx.measureText(line+character).width>width){output.push(line);line='';}line+=character;}continue;}
   const candidate=line?line+' '+word:word;if(ctx.measureText(candidate).width>width&&line){output.push(line);line=word;}else line=candidate;
  }if(line)output.push(line);return output;
 }
 /* Cards de compartilhamento na identidade do blog (tokens.css): verde-noite, amarelo e Poppins 800.
    A foto ocupa o topo em sangria total e se funde ao fundo; o texto fica ancorado embaixo,
    então títulos curtos ou longos não deixam vazios no card. */
 const C={noite:'#061A17',verde:'#123A32',amarelo:'#FDD31F',laranja3:'#F5A524',laranja5:'#E8891A',branco:'#FFFFFF',claro:'#B8C7C1'};
 const LAYOUT={
  // Stories: o Instagram cobre ~250 px no topo (perfil) e ~270 px embaixo (resposta); o conteúdo fica entre eles.
  story:{h:1920,logoY:250,footerBase:1680,minPhoto:860,maxPhoto:1200,titleMax:96,titleMin:52,maxLines:5},
  feed:{h:1350,logoY:56,footerBase:1262,minPhoto:600,maxPhoto:820,titleMax:78,titleMin:44,maxLines:4}
 };
 const PAD=72,TEXT_W=1080-PAD*2;
 function fit(ctx,text,width,height,max,min,maxLines){
  const words=String(text).split(/\s+/);
  for(let size=max;size>=min;size-=2){ctx.font=`800 ${size}px Poppins`;if(words.some(w=>ctx.measureText(w).width>width))continue;const rows=lines(ctx,text,width);if(rows.length<=maxLines&&rows.length*size*1.1<=height)return {rows,size};}
  ctx.font=`800 ${min}px Poppins`;const rows=lines(ctx,text,width);
  if(rows.length>maxLines){rows.length=maxLines;let last=rows[maxLines-1];while(last&&ctx.measureText(last+'…').width>width)last=last.replace(/\s*\S+$/,'');rows[maxLines-1]=(last||rows[maxLines-1])+'…';}
  return {rows,size:min};
 }
 // Enquadramento "cover" com foco um pouco acima do centro, onde costumam estar os rostos.
 function cover(ctx,img,x,y,w,h,focusY=.4){
  const ratio=Math.max(w/img.naturalWidth,h/img.naturalHeight),sw=w/ratio,sh=h/ratio;
  const sx=(img.naturalWidth-sw)/2,sy=Math.min(Math.max((img.naturalHeight-sh)*focusY,0),img.naturalHeight-sh);
  ctx.save();ctx.imageSmoothingEnabled=true;ctx.imageSmoothingQuality='high';ctx.drawImage(img,sx,sy,sw,sh,x,y,w,h);ctx.restore();
 }
 /* Enquadramento escolhido no editor: zoom relativo ao "preencher" (1 = cobre a área toda) e o ponto
    da foto (cx, cy de 0 a 1) que fica no centro da área. Abaixo de 1 a foto encolhe sobre o verde-noite. */
 function framed(ctx,img,x,y,w,h,frame,focusY=.4){
  if(!frame)return cover(ctx,img,x,y,w,h,focusY);
  const s=Math.max(w/img.naturalWidth,h/img.naturalHeight)*frame.zoom,dw=img.naturalWidth*s,dh=img.naturalHeight*s;
  ctx.save();ctx.beginPath();ctx.rect(x,y,w,h);ctx.clip();ctx.fillStyle=C.noite;ctx.fillRect(x,y,w,h);ctx.imageSmoothingEnabled=true;ctx.imageSmoothingQuality='high';
  ctx.drawImage(img,x+w/2-frame.cx*dw,y+h/2-frame.cy*dh,dw,dh);ctx.restore();
 }
 // Enquadramento equivalente ao padrão (preencher com foco um pouco acima do centro), ponto de partida do editor.
 function defaultFrame(img,w,h,focusY=.4){const r=Math.max(w/img.naturalWidth,h/img.naturalHeight),sh=h/r,sy=Math.min(Math.max((img.naturalHeight-sh)*focusY,0),img.naturalHeight-sh);return {zoom:1,cx:.5,cy:(sy+sh/2)/img.naturalHeight};}
 const containZoom=(img,w,h)=>Math.min(w/img.naturalWidth,h/img.naturalHeight)/Math.max(w/img.naturalWidth,h/img.naturalHeight);
 const images=new Map();const cachedImage=src=>{if(!images.has(src)){const job=loadImage(src);images.set(src,job);job.catch(()=>images.delete(src));}return images.get(src);};
 function spaced(ctx,value){if('letterSpacing' in ctx)ctx.letterSpacing=value;}
 async function render(data,format='story',options={}){
  if(!data.title?.trim()||!data.image)throw Error('Informe o título e escolha uma capa para gerar os cards.');
  const story=format!=='feed',L=story?LAYOUT.story:LAYOUT.feed,W=1080,H=L.h;
  await Promise.all(['800 80px Poppins','600 28px Poppins','400 28px Poppins','48px Yellowtail'].map(f=>document.fonts.load(f).catch(()=>null)));
  const [image,logo]=await Promise.all([cachedImage(data.image),cachedImage(base+'/assets/logo-adesivo.png?v=2').catch(()=>null)]);
  const canvas=document.createElement('canvas');canvas.width=W;canvas.height=H;const ctx=canvas.getContext('2d');if(!ctx)throw Error('Seu navegador não permite gerar o card.');
  ctx.fillStyle=C.noite;ctx.fillRect(0,0,W,H);
  // Rodapé: frase manuscrita da marca + endereço do blog.
  const footerTop=L.footerBase-96;
  // Título: maior tamanho que caiba, sem invadir a área mínima da foto.
  const stripH=story?64:56,gapStrip=story?32:26,gapFooter=story?60:44;
  const titleRoom=footerTop-gapFooter-(L.minPhoto-160)-stripH-gapStrip;
  spaced(ctx,'-1px');const title=fit(ctx,data.title.trim(),TEXT_W,titleRoom,L.titleMax,L.titleMin,L.maxLines);
  const lineH=Math.round(title.size*1.1),titleH=title.rows.length*lineH;
  const stripTop=footerTop-gapFooter-titleH-gapStrip-stripH;
  const photoBottom=Math.max(L.minPhoto,Math.min(L.maxPhoto,stripTop+170));
  // Foto em sangria total: sempre preenche todo o topo do card (Stories ou feed), com foco um pouco acima
  // do centro, e se funde ao verde-noite pelo degradê abaixo. Fotos horizontais são recortadas nas laterais
  // em vez de aparecerem inteiras sobre uma versão desfocada, que deixava o topo fosco e com recorte visível.
  const box={x:0,y:0,w:W,h:photoBottom};framed(ctx,image,0,0,W,photoBottom,options.frame,.35);
  let g=ctx.createLinearGradient(0,photoBottom-Math.round(photoBottom*.42),0,photoBottom);
  g.addColorStop(0,'rgba(6,26,23,0)');g.addColorStop(.6,'rgba(6,26,23,.72)');g.addColorStop(1,C.noite);ctx.fillStyle=g;ctx.fillRect(0,0,W,photoBottom+1);
  g=ctx.createLinearGradient(0,0,0,L.logoY+150);g.addColorStop(0,'rgba(6,26,23,.55)');g.addColorStop(1,'rgba(6,26,23,0)');ctx.fillStyle=g;ctx.fillRect(0,0,W,L.logoY+150);
  // Logo oficial em formato adesivo (contorno branco arredondado em volta de toda a marca), sem placa de fundo.
  if(logo){const lh=story?132:108,lw=logo.naturalWidth*lh/logo.naturalHeight;ctx.save();ctx.imageSmoothingEnabled=true;ctx.imageSmoothingQuality='high';ctx.drawImage(logo,PAD-10,L.logoY-8,lw,lh);ctx.restore();}
  // Categoria em faixa amarela (como os títulos de seção do blog).
  ctx.font=`800 ${story?28:24}px Poppins`;spaced(ctx,story?'2.5px':'2px');let label=String(data.category||'Blog do EJN').toUpperCase();
  while(ctx.measureText(label).width>TEXT_W-48&&label.length>3)label=label.slice(0,-2).trimEnd()+'…';
  const lw=ctx.measureText(label).width+44;ctx.fillStyle=C.amarelo;ctx.fillRect(PAD,stripTop,lw,stripH);ctx.fillStyle=C.noite;ctx.textBaseline='middle';ctx.fillText(label,PAD+22,stripTop+stripH/2+2);ctx.textBaseline='alphabetic';
  // Título.
  ctx.font=`800 ${title.size}px Poppins`;spaced(ctx,'-1px');ctx.fillStyle=C.branco;
  const titleTop=stripTop+stripH+gapStrip;title.rows.forEach((row,i)=>ctx.fillText(row,PAD,titleTop+i*lineH+title.size*.86));
  // Rodapé.
  spaced(ctx,'0px');ctx.fillStyle=C.amarelo;ctx.font=`${story?54:46}px Yellowtail`;ctx.fillText('Conhecimento que move',PAD,L.footerBase-46);
  ctx.fillStyle=C.claro;ctx.font=`600 ${story?28:25}px Poppins`;ctx.fillText('Leia no Blog do EJN · escolajovensdenegocios.com/blog',PAD,L.footerBase);
  // Assinatura de cor: degradê amarelo → laranja na base.
  g=ctx.createLinearGradient(0,0,W,0);g.addColorStop(0,C.amarelo);g.addColorStop(.55,C.laranja3);g.addColorStop(1,C.laranja5);ctx.fillStyle=g;ctx.fillRect(0,H-14,W,14);
  if(options.preview)return {canvas,box,image,focusY:.35};
  const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/jpeg',.92));if(!blob)throw Error('Não foi possível preparar o arquivo de imagem.');
  return {blob,canvas,box,image,focusY:.35,file:new File([blob],`ejn-${data.slug||'previa'}-${story?'stories':'feed'}.jpg`,{type:'image/jpeg'}),width:W,height:H};
 }
 /* Editor de enquadramento: arrastar a foto, aproximar ou afastar, e atalhos Preencher, Foto inteira
    e Centralizar. A prévia é o próprio card/slide renderizado, então o que se vê é o que será baixado.
    draw(frame) devolve {canvas,box,image,focusY}; onApply recebe o enquadramento (ou null = padrão). */
 function editFrame({title='Enquadrar imagem',draw,frame=null,onApply}){
  const dialog=el('dialog','share-dialog frame-dialog'),close=el('button','modal-close'),header=el('div','dialog-heading'),h=el('h2',null,title);
  close.type='button';close.setAttribute('aria-label','Fechar sem aplicar');close.innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';close.addEventListener('click',()=>dialog.close());header.append(h);
  const hint=el('p','share-guidance','Arraste a foto para posicionar e use o zoom para aproximar ou afastar. Abaixo de 100% sobra fundo verde-noite.');
  const stage=el('div','frame-stage'),canvas=el('canvas','frame-canvas');canvas.tabIndex=0;canvas.setAttribute('role','img');canvas.setAttribute('aria-label','Prévia do enquadramento. Use as setas do teclado para mover a foto e + ou − para o zoom.');stage.append(canvas);
  const zoomRow=el('div','frame-zoom'),minus=el('button','carousel-move','−'),plus=el('button','carousel-move','+'),range=el('input'),label=el('label','frame-zoom-label','Zoom'),value=el('output','frame-zoom-value');
  range.type='range';range.min='20';range.max='300';range.step='1';range.id='frame-zoom-'+Math.random().toString(36).slice(2,8);label.htmlFor=range.id;minus.type=plus.type='button';minus.setAttribute('aria-label','Afastar');plus.setAttribute('aria-label','Aproximar');zoomRow.append(label,minus,range,plus,value);
  const presets=el('div','carousel-fit frame-presets');const preset=(text,fn)=>{const b=el('button','carousel-chip',text);b.type='button';b.addEventListener('click',fn);presets.append(b);return b;};
  const actions=el('div','share-panel-actions'),apply=el('button','donate','Aplicar enquadramento'),cancel=el('button','management-button','Cancelar'),reset=el('button','management-button','Voltar ao padrão');[apply,cancel,reset].forEach(b=>b.type='button');actions.append(apply,cancel,reset);
  const status=el('p','share-panel-status');status.setAttribute('role','status');status.setAttribute('aria-live','polite');
  dialog.append(close,header,hint,stage,zoomRow,presets,actions,status);document.body.append(dialog);
  let current=frame?{...frame}:null,info=null,queued=false,drawing=false,again=false;
  async function paint(){if(drawing){again=true;return;}drawing=true;try{do{again=false;const result=await draw(current);info=result;if(!current){current=defaultFrame(result.image,result.box.w,result.box.h,result.focusY);}canvas.width=result.canvas.width;canvas.height=result.canvas.height;canvas.getContext('2d').drawImage(result.canvas,0,0);}while(again);sync();}catch(e){status.textContent=e.message;}finally{drawing=false;}}
  const schedule=()=>{if(queued)return;queued=true;requestAnimationFrame(()=>{queued=false;paint();});};
  function sync(){const z=Math.round(current.zoom*100);range.value=String(Math.min(300,Math.max(20,z)));value.textContent=z+'%';fill.setAttribute('aria-pressed',String(Math.abs(current.zoom-1)<.005));whole.setAttribute('aria-pressed',String(!!info&&Math.abs(current.zoom-containZoom(info.image,info.box.w,info.box.h))<.005));}
  const clamp=(v,a,b)=>Math.min(b,Math.max(a,v));
  function setZoom(z){if(!current)return;current={...current,zoom:clamp(z,.2,3)};schedule();}
  const fill=preset('Preencher',()=>{if(!info)return;current={...defaultFrame(info.image,info.box.w,info.box.h,info.focusY)};schedule();});
  const whole=preset('Foto inteira',()=>{if(!info)return;current={zoom:containZoom(info.image,info.box.w,info.box.h),cx:.5,cy:.5};schedule();});
  preset('Centralizar',()=>{if(!current)return;current={...current,cx:.5,cy:.5};schedule();});
  range.addEventListener('input',()=>setZoom(Number(range.value)/100));minus.addEventListener('click',()=>setZoom(current.zoom-.1));plus.addEventListener('click',()=>setZoom(current.zoom+.1));
  // Arrastar: o deslocamento na tela vira deslocamento do ponto central da foto (em fração da foto).
  let drag=null;
  canvas.addEventListener('pointerdown',e=>{if(!info||!current)return;canvas.setPointerCapture(e.pointerId);drag={x:e.clientX,y:e.clientY,frame:{...current}};canvas.classList.add('is-dragging');});
  canvas.addEventListener('pointermove',e=>{if(!drag)return;const scale=canvas.width/canvas.getBoundingClientRect().width,img=info.image,s=Math.max(info.box.w/img.naturalWidth,info.box.h/img.naturalHeight)*drag.frame.zoom;
   current={...current,cx:clamp(drag.frame.cx-(e.clientX-drag.x)*scale/(img.naturalWidth*s),0,1),cy:clamp(drag.frame.cy-(e.clientY-drag.y)*scale/(img.naturalHeight*s),0,1)};schedule();});
  const stop=()=>{drag=null;canvas.classList.remove('is-dragging');};canvas.addEventListener('pointerup',stop);canvas.addEventListener('pointercancel',stop);
  canvas.addEventListener('wheel',e=>{if(!current)return;e.preventDefault();setZoom(current.zoom*(e.deltaY<0?1.06:1/1.06));},{passive:false});
  canvas.addEventListener('keydown',e=>{if(!current)return;const step=e.shiftKey?.1:.02,moves={ArrowLeft:[step,0],ArrowRight:[-step,0],ArrowUp:[0,step],ArrowDown:[0,-step]};
   if(moves[e.key]){e.preventDefault();current={...current,cx:clamp(current.cx+moves[e.key][0],0,1),cy:clamp(current.cy+moves[e.key][1],0,1)};schedule();}
   else if(e.key==='+'||e.key==='='){e.preventDefault();setZoom(current.zoom+.1);}else if(e.key==='-'){e.preventDefault();setZoom(current.zoom-.1);}});
  let result;
  apply.addEventListener('click',()=>{result={frame:current};dialog.close();});
  reset.addEventListener('click',()=>{result={frame:null};dialog.close();});
  cancel.addEventListener('click',()=>dialog.close());
  dialog.addEventListener('close',()=>{dialog.remove();if(result)onApply?.(result.frame);});
  dialog.showModal();canvas.focus();status.textContent='Carregando a imagem…';paint().then(()=>{if(status.textContent==='Carregando a imagem…')status.textContent='';});
  return dialog;
 }
 async function copy(text,status){try{await navigator.clipboard.writeText(text);status.textContent='Copiado!';return true;}catch{status.textContent='Selecione e copie o texto abaixo.';const input=el('textarea','copy-fallback');input.value=text;input.readOnly=true;status.append(input);input.focus();input.select();return false;}}
 const call=data=>`${data.title}\n\n${data.description||'Conheça essa história no Blog do EJN.'}\n\n${data.url}`;
 function open(data,initial='story',draft=false){
  const dialog=el('dialog','share-dialog'),header=el('div','dialog-heading'),title=el('h2',null,draft?'Prévia dos cards':'Compartilhe uma história que transforma'),close=el('button','modal-close');close.type='button';close.setAttribute('aria-label','Fechar');close.innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';close.addEventListener('click',()=>dialog.close());header.append(title);
  const intro=el('p','share-guidance','Card pronto para os Stories. No celular, toque em Compartilhar imagem… e escolha Instagram. No computador, baixe o card e envie para o celular. Nos Stories, adicione a figurinha de link com o endereço da matéria (use Copiar link).'),choices=el('div','share-format'),preview=el('div','share-card-preview'),status=el('p','share-panel-status');status.setAttribute('role','status');status.setAttribute('aria-live','polite');
  const actions=el('div','share-panel-actions'),download=el('button','donate','Baixar card'),native=el('button','management-button','Compartilhar imagem…'),copyLink=el('button','management-button','Copiar link'),copyCall=el('button','management-button','Copiar chamada + link');[download,native,copyLink,copyCall].forEach(b=>b.type='button');
  const instagram=el('a','management-button','Abrir Instagram ↗');instagram.href='https://www.instagram.com/';instagram.target='_blank';instagram.rel='noopener noreferrer';instagram.setAttribute('aria-label','Abrir Instagram em outra aba ou no aplicativo, conforme o aparelho');instagram.addEventListener('click',()=>{status.textContent='No Instagram, escolha Stories e selecione o card baixado. Depois adicione a figurinha de link. Abrir o Instagram não anexa a imagem automaticamente.';});
  let prepared=null,objectURL=null,version=0,carousel=null,unmount=null,shown='story';const formats=[],frames={story:null,feed:null};
  const adjust=el('button','management-button','Enquadrar foto');adjust.type='button';adjust.addEventListener('click',()=>{const format=shown;editFrame({title:format==='story'?'Enquadrar foto · Stories':'Enquadrar foto · Feed',frame:frames[format],draw:frame=>render(data,format,{frame,preview:true}),onApply:frame=>{frames[format]=frame;prepare(format).then(()=>{if(prepared)status.textContent+=frame?' Enquadramento aplicado.':' Enquadramento padrão restaurado.';});}});});
  // Carrossel: todas as imagens do post em slides 4:5 (carousel.js), no lugar do card único.
  function showCarousel(){++version;formats.forEach(([b,k])=>b.setAttribute('aria-pressed',String(k==='carousel')));intro.hidden=preview.hidden=actions.hidden=true;status.textContent='';if(!carousel){carousel=el('div','carousel-panel');choices.after(carousel);if(window.IEJNCarousel)unmount=window.IEJNCarousel.mount(carousel,data,status,draft);else carousel.textContent='Não foi possível carregar o carrossel. Recarregue a página.';}carousel.hidden=false;}
  async function prepare(format){if(format==='carousel')return showCarousel();if(carousel)carousel.hidden=true;intro.hidden=preview.hidden=actions.hidden=false;instagram.hidden=format!=='story';if(!draft)intro.textContent=format==='story'?'Card pronto para os Stories. No celular, toque em Compartilhar imagem… e escolha Instagram. No computador, baixe o card e envie para o celular. Nos Stories, adicione a figurinha de link com o endereço da matéria (use Copiar link).':'Card de feed (1080 × 1350) para Instagram, LinkedIn, Facebook e WhatsApp. Baixe o card, anexe como imagem na publicação e use Copiar chamada + link para levar o texto. O botão LinkedIn da matéria compartilha só o link, com uma prévia no mesmo visual deste card.';shown=format;const current=++version;prepared=null;download.disabled=native.disabled=adjust.disabled=true;native.hidden=true;status.textContent='Preparando card com a capa e o título da matéria…';formats.forEach(([b,k])=>b.setAttribute('aria-pressed',String(k===format)));preview.replaceChildren();try{const result=await render(data,format,{frame:frames[format]});if(!dialog.open||current!==version)return;adjust.disabled=false;if(objectURL)URL.revokeObjectURL(objectURL);prepared=result;objectURL=URL.createObjectURL(result.blob);const image=el('img');image.src=objectURL;image.alt=`Prévia ${format==='story'?'Stories':'feed'}: ${data.title}`;preview.append(image);download.disabled=false;native.hidden=!(navigator.share&&navigator.canShare?.({files:[result.file]}));native.disabled=false;status.textContent=`Card pronto: ${result.width} × ${result.height} px.${format==='story'?' Deixe livre o topo e a base ao posicionar a figurinha de link, onde o Instagram mostra seus botões.':''}`;}catch(e){if(current===version)status.textContent=e.message;}}
  for(const [key,label]of[['story','Stories · Instagram'],['feed','Feed · Instagram e LinkedIn'],['carousel','Carrossel · todas as imagens']]){const b=el('button','management-button',label);b.type='button';b.addEventListener('click',()=>prepare(key));formats.push([b,key]);choices.append(b);}
  download.addEventListener('click',()=>{if(!prepared)return;const a=el('a');a.href=objectURL;a.download=prepared.file.name;a.click();status.textContent='Download iniciado. Compartilhe a imagem no aplicativo desejado.';});
  native.addEventListener('click',()=>{if(!prepared)return;/* chamada imediata: mantém a ativação transitória do clique */const request=navigator.share({files:[prepared.file]});request.then(()=>{status.textContent='Imagem enviada ao compartilhamento do aparelho.';}).catch(e=>{status.textContent=e.name==='AbortError'?'Compartilhamento cancelado. O download continua disponível.':'O aparelho não concluiu o compartilhamento. Use Baixar card.';});});
  copyLink.addEventListener('click',()=>copy(data.url,status));copyCall.addEventListener('click',()=>copy(call(data),status));if(draft){copyLink.disabled=copyCall.disabled=true;intro.textContent='Prévia visual com os dados preenchidos. O link definitivo estará disponível após publicar. Você também pode baixar estas imagens.';}
  actions.append(download,adjust,native,instagram,copyLink,copyCall);dialog.append(close,header,intro,choices,preview,actions,status);document.body.append(dialog);dialog.addEventListener('close',()=>{version++;unmount?.();if(objectURL)URL.revokeObjectURL(objectURL);dialog.remove();});dialog.showModal();close.focus();prepare(initial);return dialog;
 }
 window.IEJNSharing=Object.freeze({render,open,copy,call,editFrame,_kit:Object.freeze({loadImage:cachedImage,cover,framed,defaultFrame,containZoom,lines,C})});
})();
