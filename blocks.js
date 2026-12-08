(() => {
 const editor=document.querySelector('[data-block-editor]');if(!editor)return;
 const form=editor.closest('form'),list=editor.querySelector('.block-list'),hidden=editor.querySelector('[name=blocks]'),status=editor.querySelector('.editor-status'),preview=editor.querySelector('.editor-preview');
 const names={richtext:'Texto formatado',text:'Texto',heading:'Subtítulo',quote:'Citação',image:'Imagem',video:'Vídeo',audio:'Áudio',embed:'Vídeo incorporado',link:'Link externo',shorts:'Shorts',legacy:'Conteúdo original'};
 const make=(tag,cls,text)=>{const el=document.createElement(tag);if(cls)el.className=cls;if(text)el.textContent=text;return el;};
 let blocks;try{blocks=JSON.parse(editor.querySelector('.blocks-data').textContent);}catch{blocks=[{type:'text',text:''}];}
 try{const key='iejn-restore-'+(form.querySelector('[name=id]')?.value||'nova'),restored=sessionStorage.getItem(key);if(restored){blocks=JSON.parse(restored);sessionStorage.removeItem(key);}}catch{}
 blocks=blocks.filter(b=>b&&typeof b==='object'&&names[b.type]).map(({upload,...b})=>({...b,uid:crypto.getRandomValues(new Uint32Array(2)).reduce((s,n)=>s+n.toString(16).padStart(8,'0'),'')}));
 const urls=new Set();let richInstances=[];
 const shortBlock=blocks.find(b=>b.type==='shorts')||{type:'shorts',items:[],episode:'',cta:'Assista ao episódio completo no YouTube'};blocks=blocks.filter(b=>b.type!=='shorts');
 const escape=value=>String(value||'').replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
 blocks=blocks.map(b=>{if(!['text','heading','quote'].includes(b.type))return b;const tag=b.type==='heading'?'h2':b.type==='quote'?'blockquote':'p';const html=`<${tag}>${escape(b.text).replace(/\n/g,'<br>')}</${tag}>`;const {text,...rest}=b;return {...rest,type:'richtext',html};});
 if(blocks.length===0)blocks.push({type:'richtext',html:'<p></p>'});
 const sync=()=>{hidden.value=JSON.stringify([...blocks.map(({file,objectURL,uid,...b})=>{if(b.type==='legacy')delete b.html;return b;}),...(shortBlock.items.length?[shortBlock]:[])]);form.dispatchEvent(new CustomEvent('iejn:change'));};
 form.IEJNBlocks=()=>blocks;form.IEJNSync=sync;form.IEJNShorts=()=>shortBlock;
 function field(block,key,label,tag='input',extra={}){
  const wrap=make('label','block-field',label),input=make(tag);Object.assign(input,extra);input.value=block[key]||'';input.addEventListener('input',()=>{block[key]=input.value;sync();});wrap.append(input);return wrap;
 }
 function button(label,fn){const el=make('button','block-action',label);el.type='button';el.addEventListener('click',fn);return el;}
 function draw(focusIndex){
  richInstances.forEach(x=>x.destroy());richInstances=[];list.replaceChildren();
  blocks.forEach((b,i)=>{
   const panel=make('section','editor-block'),head=make('div','block-heading'),title=make('h3',null,`${i+1}. ${names[b.type]||'Bloco'}`),actions=make('div','block-actions');
   const up=button('↑',()=>move(i,-1)),down=button('↓',()=>move(i,1));up.disabled=i===0;down.disabled=i===blocks.length-1;up.setAttribute('aria-label','Mover bloco para cima');down.setAttribute('aria-label','Mover bloco para baixo');
   actions.append(up,down,button('Remover',()=>{if(b.type==='legacy'&&!confirm('Remover o conteúdo original deste artigo?'))return;if(b.objectURL){URL.revokeObjectURL(b.objectURL);urls.delete(b.objectURL);}blocks.splice(i,1);draw(Math.min(i,blocks.length-1));status.textContent='Bloco removido.';}));head.append(title,actions);panel.append(head);
   if(b.type==='richtext'){const host=make('div');panel.append(host);richInstances.push(window.IEJNRich.mount(host,b.html,html=>{b.html=html;sync();}));}
   if(['text','heading','quote'].includes(b.type))panel.append(field(b,'text',b.type==='heading'?'Subtítulo da seção':'Conteúdo','textarea',{rows:b.type==='heading'?2:5,maxLength:100000}));
   if(b.type==='legacy')panel.append(make('p',null,'O texto e a formatação deste artigo serão preservados. Você pode adicionar novos blocos abaixo ou mover este bloco. Para reformular o texto antigo, copie-o para um bloco de texto e remova este bloco.'));
   if(['image','video','audio'].includes(b.type)){
    const wrap=make('label','block-field','Arquivo'),file=make('input');file.type='file';file.name=`block_${b.uid}`;file.accept=b.type==='image'?'image/jpeg,image/png,image/webp,image/gif':b.type==='video'?'video/mp4,video/webm':'audio/mpeg,audio/ogg,audio/wav,audio/x-wav';
    if(b.file){const dt=new DataTransfer();dt.items.add(b.file);file.files=dt.files;}
    file.addEventListener('change',()=>{b.file=file.files[0];if(b.objectURL){URL.revokeObjectURL(b.objectURL);urls.delete(b.objectURL);}delete b.objectURL;if(b.file){b.upload=file.name;b.objectURL=URL.createObjectURL(b.file);urls.add(b.objectURL);}else delete b.upload;draw();});wrap.append(file);panel.append(wrap);
    if(b.src&&!b.file)panel.append(make('p','editor-help','Arquivo já salvo. Envie outro somente se quiser substituir.'));
    if(b.file)panel.append(make('p','editor-help',`${b.file.name} · ${(b.file.size/1048576).toFixed(1)} MB`));
    if(b.type==='image')panel.append(field(b,'alt','Descrição da imagem *','input',{maxLength:300,placeholder:'Descreva o que aparece na imagem'}));
    panel.append(field(b,'caption',b.type==='image'?'Legenda e crédito (opcional)':'Legenda / descrição (recomendado)','input',{maxLength:500}));
    if(b.type!=='image')panel.append(make('p','editor-help','Inclua a transcrição em um bloco de texto e, no vídeo, prefira um arquivo com legendas.'));
   }
   if(b.type==='link'){
    panel.append(field(b,'url','Endereço completo *','input',{type:'url',maxLength:2000,placeholder:'https://…'}),field(b,'text','Texto do link','input',{maxLength:500}),make('p','editor-help','Abre uma página externa. Para assistir ao vídeo dentro do artigo, use Vídeo incorporado.'));
   }
   if(b.type==='embed'){
    const input=field(b,'url','Link do vídeo ou código iframe *','textarea',{rows:4,maxLength:12000,spellcheck:false,placeholder:'Cole o link do YouTube/Vimeo ou o código <iframe ...></iframe>'});
    const feedback=make('p','editor-help'),player=make('div','inline-video-preview');feedback.setAttribute('role','status');feedback.setAttribute('aria-live','polite');
    panel.append(input,make('p','editor-help','O visitante poderá clicar e assistir aqui no blog. No YouTube: Compartilhar → Incorporar → Copiar. Cole o código completo acima, ou use o link do vídeo.'),field(b,'text','Título acessível do vídeo','input',{maxLength:500,placeholder:'Ex.: Conheça a história da nossa turma'}),field(b,'caption','Legenda e crédito (opcional)','input',{maxLength:500}),button('Testar vídeo',()=>{
     player.replaceChildren();try{player.append(embeddedVideo(b));feedback.textContent='Player preparado. Clique em reproduzir para testar. O vídeo precisa permitir incorporação em outros sites.';}catch(error){feedback.textContent=error.message;}
    }),feedback,player,make('p','editor-help','Se o vídeo estiver privado ou o autor bloquear a incorporação, ele poderá não reproduzir no blog.'));
    input.querySelector('textarea').addEventListener('input',()=>{player.replaceChildren();feedback.textContent='Clique em Testar vídeo para conferir o novo código.';});
   }
   list.append(panel);
  });sync();if(Number.isInteger(focusIndex)&&focusIndex>=0)list.children[focusIndex]?.querySelector('textarea,input,button')?.focus();
 }
 function embeddedVideo(b){
  const src=window.IEJNVideo.source(b.url),figure=make('figure','article-media'),wrap=make('div','article-embed'),frame=make('iframe');
  frame.src=src;frame.title=b.text?.trim()||'Vídeo do artigo';frame.referrerPolicy='strict-origin-when-cross-origin';frame.allow='accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture; fullscreen';frame.allowFullscreen=true;wrap.append(frame);figure.append(wrap);
  if(b.caption)figure.append(make('figcaption',null,b.caption));
  const fallback=make('p','video-fallback'),a=make('a',null,'Abrir vídeo na plataforma original ↗');a.href=src.includes('youtube-nocookie.com')?src.replace('https://www.youtube-nocookie.com/embed/','https://www.youtube.com/watch?v=').replace('?start=','&t='):src;a.target='_blank';a.rel='noopener noreferrer';fallback.append(a);figure.append(fallback);return figure;
 }
 function move(i,delta){[blocks[i],blocks[i+delta]]=[blocks[i+delta],blocks[i]];draw(i+delta);status.textContent='Ordem dos blocos atualizada.';}
 Object.entries(names).filter(([k])=>!['legacy','text','heading','quote','shorts'].includes(k)).forEach(([type,label])=>editor.querySelector('.block-tools').append(button(`+ ${label}`,()=>{if(blocks.length>=80){status.textContent='Limite de 80 blocos.';return;}blocks.push({type,uid:crypto.getRandomValues(new Uint32Array(2)).reduce((s,n)=>s+n.toString(16).padStart(8,'0'),'')});draw(blocks.length-1);}))); 
 const safeURL=url=>{try{const u=new URL(url);return ['https:','http:'].includes(u.protocol)&&!u.username&&!u.password;}catch{return false;}};
 function validate(){
  let error='';let total=Number(form.querySelector('[name=foto]')?.files?.[0]?.size||0);
  // Em preparo (rascunho) o texto pode ficar incompleto; publicar exige conteúdo.
  const preparing=form.IEJNPublishMode?.()==='preparo';
  if(!blocks.length&&!preparing)error='Adicione ao menos um bloco.';
  for(const b of blocks){
   if(['text','heading','quote'].includes(b.type)&&!b.text?.trim()&&!preparing)error='Preencha ou remova os blocos de texto vazios.';
   if(b.type==='link'&&!safeURL(b.url))error='Informe um endereço completo com https:// no bloco de link.';
   if(b.type==='embed'){try{window.IEJNVideo.source(b.url);}catch(e){error=e.message;}}
   if(['image','video','audio'].includes(b.type)){
    if(!b.src&&!b.file)error='Selecione o arquivo de cada bloco de mídia.';
    if(b.type==='image'&&!b.alt?.trim())error='Preencha a descrição de cada imagem.';
    if(b.file){total+=b.file.size;const max=b.type==='video'?30:b.type==='audio'?10:3;if(b.file.size>max*1048576)error=`Um arquivo ultrapassa o limite de ${max} MB.`;}
   }
  }
  if(shortBlock.items.length>4)error='Inclua até quatro Shorts.';
  for(const [i,item]of shortBlock.items.entries()){try{const u=new URL(item.url);if(!['youtube.com','www.youtube.com','m.youtube.com'].includes(u.hostname)||!/^\/shorts\/[A-Za-z0-9_-]{11}\/?$/.test(u.pathname)||u.username||u.password||u.port||!['http:','https:'].includes(u.protocol))throw Error();}catch{error=`Informe um link válido do YouTube Short ${i+1}.`;}}
  if(shortBlock.episode){try{if(!window.IEJNVideo.source(shortBlock.episode).includes('youtube-nocookie.com/embed/'))throw Error();}catch{error='Informe um link válido do episódio completo no YouTube.';}}
  if(total>59*1048576)error='Reduza os arquivos: o envio completo deve caber em 60 MB.';
  status.textContent=error;if(error){status.tabIndex=-1;status.focus();return false;}sync();return true;
 }
 form.IEJNValidate=validate;
 form.addEventListener('submit',event=>{if(!validate()){event.preventDefault();event.stopImmediatePropagation();}},true);
 const toggle=editor.querySelector('.preview-toggle');toggle.addEventListener('click',()=>{
  preview.hidden=!preview.hidden;toggle.setAttribute('aria-expanded',String(!preview.hidden));if(preview.hidden)return;preview.replaceChildren();
  blocks.forEach(b=>{
   if(['text','heading','quote'].includes(b.type)){const el=make(b.type==='heading'?'h2':b.type==='quote'?'blockquote':'p',null,b.text||'');el.style.whiteSpace='pre-wrap';preview.append(el);}
   if(b.type==='legacy')preview.append(make('p',null,'[Conteúdo original: será preservado na publicação.]'));
   if(['image','video','audio'].includes(b.type)){
    const figure=make('figure','article-media'),el=make(b.type==='image'?'img':b.type);if(b.type==='image')el.alt=b.alt||'';else{el.controls=true;el.preload='metadata';}
    const base=window.IEJN_BASE_PATH||'';el.src=b.objectURL||(b.src?(base&&b.src.startsWith('/media/')?base+b.src:b.src):'');figure.append(el);if(b.caption)figure.append(make('figcaption',null,b.caption));preview.append(figure);
   }
   if(b.type==='link'&&safeURL(b.url)){const a=make('a',null,b.text||b.url);a.href=b.url;a.target='_blank';a.rel='noopener noreferrer';preview.append(a);}
   if(b.type==='embed'){try{preview.append(embeddedVideo(b));}catch(e){preview.append(make('p','editor-status',e.message));}}
  });
 });
 const shortsPanel=make('section','shorts-editor');editor.querySelector('.editor-help').before(shortsPanel);
 function drawShorts(){
  shortsPanel.replaceChildren();shortsPanel.append(make('h2',null,'Vídeos relacionados · Shorts'),make('p','editor-help','Opcional: inclua até quatro links do YouTube Shorts. Eles só carregam no artigo quando o leitor clicar.'));
  if(!shortBlock.items.length)shortsPanel.append(make('p','empty-authoring','Nenhum Short adicionado. O artigo será publicado sem esta seção.'));
  shortBlock.items.forEach((item,i)=>{const card=make('section','short-editor-card');card.append(make('h3',null,`Short ${i+1}`),field(item,'url','Link do YouTube Short','input',{type:'url',maxLength:2000,placeholder:'https://www.youtube.com/shorts/…'}),field(item,'title','Título ou gancho curto','input',{maxLength:120}));const preview=make('div','short-editor-preview');card.append(button('Ver prévia',()=>{preview.replaceChildren();try{const u=new URL(item.url);if(!['youtube.com','www.youtube.com','m.youtube.com'].includes(u.hostname)||!/^\/shorts\/[A-Za-z0-9_-]{11}\/?$/.test(u.pathname))throw Error('Use um link de YouTube Shorts.');const figure=embeddedVideo({url:item.url,text:item.title});preview.append(figure);}catch(e){preview.append(make('p','editor-status',e.message));}}));const up=button('Mover antes',()=>{[shortBlock.items[i-1],shortBlock.items[i]]=[shortBlock.items[i],shortBlock.items[i-1]];drawShorts();sync();});up.disabled=i===0;const down=button('Mover depois',()=>{[shortBlock.items[i+1],shortBlock.items[i]]=[shortBlock.items[i],shortBlock.items[i+1]];drawShorts();sync();});down.disabled=i===shortBlock.items.length-1;card.append(up,down,button('Remover Short',()=>{shortBlock.items.splice(i,1);drawShorts();sync();}),preview);shortsPanel.append(card);});
  const add=button('Adicionar Short',()=>{shortBlock.items.push({url:'',title:''});drawShorts();sync();shortsPanel.querySelectorAll('input')[Math.max(0,(shortBlock.items.length-1)*2)]?.focus();});add.disabled=shortBlock.items.length>=4;shortsPanel.append(add);if(shortBlock.items.length)shortsPanel.append(field(shortBlock,'episode','Link do episódio completo (opcional)','input',{type:'url',placeholder:'https://www.youtube.com/watch?v=…'}),field(shortBlock,'cta','Chamada para o episódio completo','input',{maxLength:160}));
 }
 drawShorts();draw();form.IEJNReady=true;window.addEventListener('pagehide',()=>urls.forEach(u=>URL.revokeObjectURL(u)));
})();
