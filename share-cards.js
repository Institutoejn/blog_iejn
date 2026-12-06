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
 function fit(ctx,text,width,height,max,min=28,family='Reaktif'){
  for(let size=max;size>=min;size--){ctx.font=`700 ${size}px ${family}`;const rows=lines(ctx,text,width);if(rows.length*size*1.23<=height)return {rows,size};}
  throw Error('O título está longo demais para o card. Use um título de até 180 caracteres.');
 }
 function cover(ctx,img,x,y,w,h){const ratio=Math.max(w/img.naturalWidth,h/img.naturalHeight),sw=w/ratio,sh=h/ratio;ctx.save();ctx.beginPath();ctx.roundRect(x,y,w,h,28);ctx.clip();ctx.drawImage(img,(img.naturalWidth-sw)/2,(img.naturalHeight-sh)/2,sw,sh,x,y,w,h);ctx.restore();}
 async function render(data,format='story'){
  if(!data.title?.trim()||!data.image)throw Error('Informe o título e escolha uma capa para gerar os cards.');
  await Promise.all([document.fonts.load('700 64px Reaktif'),document.fonts.load('400 28px Poppins'),document.fonts.load('700 32px Poppins')]);
  const [image,logo]=await Promise.all([loadImage(data.image),loadImage(base+'/assets/logo.webp')]);
  const canvas=document.createElement('canvas');canvas.width=1080;canvas.height=format==='feed'?1350:1920;const ctx=canvas.getContext('2d');if(!ctx)throw Error('Seu navegador não permite gerar o card.');
  ctx.fillStyle='#002d27';ctx.fillRect(0,0,1080,canvas.height);
  const story=format!=='feed',brandY=story?230:64,imageY=story?355:185,imageH=story?520:440,titleY=story?1080:820,titleH=story?290:280;
  ctx.fillStyle='#f7f6ee';ctx.beginPath();ctx.roundRect(64,brandY,328,92,16);ctx.fill();const lr=Math.min(280/logo.naturalWidth,66/logo.naturalHeight);ctx.drawImage(logo,86,brandY+(92-logo.naturalHeight*lr)/2,logo.naturalWidth*lr,logo.naturalHeight*lr);
  ctx.fillStyle='#d8e7df';ctx.font='400 23px Poppins';ctx.fillText('HISTÓRIAS QUE TRANSFORMAM',430,brandY+53);
  cover(ctx,image,64,imageY,952,imageH);
  ctx.fillStyle='#ffa500';ctx.fillRect(64,imageY+imageH+36,44,5);
  ctx.font='700 26px Poppins';ctx.fillStyle='#ffd387';const categoryLines=lines(ctx,data.category||'Blog do EJN',880);categoryLines.slice(0,2).forEach((line,i)=>ctx.fillText(line,64,imageY+imageH+82+i*32));
  const title=fit(ctx,data.title,952,titleH,story?70:66,30);ctx.font=`700 ${title.size}px Reaktif`;ctx.fillStyle='#fff';title.rows.forEach((line,i)=>ctx.fillText(line,64,titleY+i*title.size*1.23));
  ctx.fillStyle='#e0eae3';ctx.font='400 28px Poppins';ctx.fillText('Conheça a história completa no Blog do EJN.',64,story?1430:1172);
  ctx.fillStyle='#ffa500';ctx.font='700 25px Poppins';ctx.fillText('Juntos, podemos criar o impossível.',64,story?1480:1220);
  ctx.font='400 21px Poppins';ctx.fillStyle='#d8e7df';ctx.fillText('escolajovensdenegocios.com/blog',64,story?1530:1280);
  if(story){ctx.save();ctx.strokeStyle='#8ba99d';ctx.setLineDash([8,8]);ctx.lineWidth=2;ctx.beginPath();ctx.roundRect(250,1574,580,94,47);ctx.stroke();ctx.restore();/* Reserva para a figurinha de link; sem simular um botão funcional na imagem. */}
  const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/png'));if(!blob)throw Error('Não foi possível preparar o arquivo de imagem.');
  return {blob,canvas,file:new File([blob],`ejn-${data.slug||'previa'}-${story?'stories':'feed'}.png`,{type:'image/png'}),width:1080,height:canvas.height};
 }
 async function copy(text,status){try{await navigator.clipboard.writeText(text);status.textContent='Copiado!';return true;}catch{status.textContent='Selecione e copie o texto abaixo.';const input=el('textarea','copy-fallback');input.value=text;input.readOnly=true;status.append(input);input.focus();input.select();return false;}}
 const call=data=>`${data.title}\n\n${data.description||'Conheça essa história no Blog do EJN.'}\n\n${data.url}`;
 function open(data,initial='story',draft=false){
  const dialog=el('dialog','share-dialog'),header=el('div','dialog-heading'),title=el('h2',null,draft?'Prévia dos cards':'Compartilhe uma história que transforma'),close=el('button','management-button','Fechar');close.type='button';close.addEventListener('click',()=>dialog.close());header.append(title,close);
  const intro=el('p','share-guidance','Seu card já está formatado para Stories. Use Compartilhar imagem… e escolha Instagram, se disponível no menu do aparelho. Você também pode baixar o card, copiar o link e usar Abrir Instagram. Lá, escolha Stories, selecione a imagem e adicione a figurinha de link. O atalho abre o app ou o site conforme o aparelho; não anexa o card automaticamente.'),choices=el('div','share-format'),preview=el('div','share-card-preview'),status=el('p','share-panel-status');status.setAttribute('role','status');status.setAttribute('aria-live','polite');
  const actions=el('div','share-panel-actions'),download=el('button','donate','Baixar card'),native=el('button','management-button','Compartilhar imagem…'),copyLink=el('button','management-button','Copiar link'),copyCall=el('button','management-button','Copiar chamada + link');[download,native,copyLink,copyCall].forEach(b=>b.type='button');
  const instagram=el('a','management-button','Abrir Instagram ↗');instagram.href='https://www.instagram.com/';instagram.target='_blank';instagram.rel='noopener noreferrer';instagram.setAttribute('aria-label','Abrir Instagram em outra aba ou no aplicativo, conforme o aparelho');instagram.addEventListener('click',()=>{status.textContent='No Instagram, escolha Stories e selecione o card que você baixou. Depois adicione a figurinha de link. Abrir o Instagram não anexa a imagem automaticamente.';});
  let prepared=null,objectURL=null,version=0;const formats=[];
  async function prepare(format){instagram.hidden=format!=='story';if(!draft)intro.textContent=format==='story'?'Seu card já está formatado para Stories. Use Compartilhar imagem… e escolha Instagram, se disponível no menu do aparelho. Você também pode baixar o card, copiar o link e usar Abrir Instagram. Lá, escolha Stories, selecione a imagem e adicione a figurinha de link. O atalho abre o app ou o site conforme o aparelho; não anexa o card automaticamente.':'Baixe o card de feed para anexar manualmente ao WhatsApp ou LinkedIn. Use Copiar chamada + link para levar o texto da matéria. O botão LinkedIn compartilha o endereço e usa a prévia do próprio site.';const current=++version;prepared=null;download.disabled=native.disabled=true;native.hidden=true;status.textContent='Preparando card com a capa e o título da matéria…';formats.forEach(([b,k])=>b.setAttribute('aria-pressed',String(k===format)));preview.replaceChildren();try{const result=await render(data,format);if(!dialog.open||current!==version)return;if(objectURL)URL.revokeObjectURL(objectURL);prepared=result;objectURL=URL.createObjectURL(result.blob);const image=el('img');image.src=objectURL;image.alt=`Prévia ${format==='story'?'Stories':'feed'}: ${data.title}`;preview.append(image);download.disabled=false;native.hidden=!(navigator.share&&navigator.canShare?.({files:[result.file]}));native.disabled=false;status.textContent=`Card pronto: ${result.width} × ${result.height} px.${format==='story'?' A área pontilhada está reservada para sua figurinha de link.':''}`;}catch(e){if(current===version)status.textContent=e.message;}}
  for(const [key,label]of[['story','Stories · 1080 × 1920'],['feed','Feed · 1080 × 1350']]){const b=el('button','management-button',label);b.type='button';b.addEventListener('click',()=>prepare(key));formats.push([b,key]);choices.append(b);}
  download.addEventListener('click',()=>{if(!prepared)return;const a=el('a');a.href=objectURL;a.download=prepared.file.name;a.click();status.textContent='Download iniciado. Compartilhe a imagem no aplicativo desejado.';});
  native.addEventListener('click',()=>{if(!prepared)return;/* chamada imediata: mantém a ativação transitória do clique */const request=navigator.share({files:[prepared.file]});request.then(()=>{status.textContent='Imagem enviada ao compartilhamento do aparelho.';}).catch(e=>{status.textContent=e.name==='AbortError'?'Compartilhamento cancelado. O download continua disponível.':'O aparelho não concluiu o compartilhamento. Use Baixar card.';});});
  copyLink.addEventListener('click',()=>copy(data.url,status));copyCall.addEventListener('click',()=>copy(call(data),status));if(draft){copyLink.disabled=copyCall.disabled=true;intro.textContent='Prévia visual com os dados preenchidos. O link definitivo estará disponível após publicar. Você também pode baixar estas imagens.';}
  actions.append(download,native,instagram,copyLink,copyCall);dialog.append(header,intro,choices,preview,actions,status);document.body.append(dialog);dialog.addEventListener('close',()=>{version++;if(objectURL)URL.revokeObjectURL(objectURL);dialog.remove();});dialog.showModal();close.focus();prepare(initial);return dialog;
 }
 window.IEJNSharing=Object.freeze({render,open,copy,call});
})();
