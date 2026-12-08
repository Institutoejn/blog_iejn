(() => {
 const editor=document.querySelector('[data-block-editor]');if(!editor)return;const form=editor.closest('form');
 const make=(tag,cls,text)=>{const el=document.createElement(tag);if(cls)el.className=cls;if(text)el.textContent=text;return el;};
 const status=make('p','draft-state','Alterações ainda não publicadas.');status.setAttribute('role','status');status.setAttribute('aria-live','polite');form.prepend(status);
 const id=form.querySelector('[name=id]')?.value||'nova';const draftKey='iejn-draft-'+id;let restored=false;
 try{const key='iejn-restore-values-'+id,values=JSON.parse(sessionStorage.getItem(key)||'null');if(values){restored=true;for(const [name,value]of Object.entries(values)){const field=[...form.elements].find(e=>e.name===name);if(field&&field.type!=='file')field.value=value;}sessionStorage.removeItem(key);}}catch{}
let dirty=restored,allowNavigation=false,timer,lastDraft='',pendingOperation=null,pendingSignature='';if(restored)status.textContent='Rascunho restaurado. Confira os dados e selecione novamente os arquivos novos. Ainda não publicado.';
 function snapshot(){const values={};form.querySelectorAll('input[name],textarea[name],select[name]').forEach(el=>{if(['csrf','revision','submissionId','action','id'].includes(el.name)||el.type==='file')return;values[el.name]=el.value;});return {values,savedAt:Date.now()};}
 function saveDraft(){try{const data=snapshot(),serialized=JSON.stringify(data.values);if(serialized===lastDraft)return;localStorage.setItem(draftKey,JSON.stringify(data));lastDraft=serialized;status.textContent='Rascunho salvo neste navegador às '+new Date().toLocaleTimeString('pt-BR',{hour:'2-digit',minute:'2-digit'})+'. Ainda não publicado. Os arquivos novos precisam ser selecionados novamente após sair.';}catch{status.textContent='Há alterações não publicadas. O navegador não conseguiu guardar o rascunho; mantenha esta aba aberta.';}}
 const changed=()=>{dirty=true;status.textContent='Há alterações não publicadas. Salvando rascunho neste navegador…';clearTimeout(timer);timer=setTimeout(saveDraft,700);};
 form.addEventListener('input',changed);form.addEventListener('change',event=>{if(event.target.type==='file'){pendingOperation=null;changed();}});form.addEventListener('iejn:change',()=>{if(form.IEJNReady)changed();});
 // Um rascunho não substitui silenciosamente a versão já publicada.
 let draft;try{draft=JSON.parse(localStorage.getItem(draftKey)||'null');}catch{}
 if(draft?.values&&!restored){const notice=make('section','draft-recovery'),p=make('p',null,'Há um rascunho local de '+new Date(draft.savedAt).toLocaleString('pt-BR')+'. Ele não está publicado.'),restore=make('button','management-button','Restaurar rascunho'),discard=make('button','management-button','Descartar rascunho');restore.type=discard.type='button';restore.addEventListener('click',()=>{for(const [name,value]of Object.entries(draft.values)){const field=[...form.elements].find(el=>el.name===name);if(field&&field.type!=='file')field.value=value;}try{if(draft.values.blocks)sessionStorage.setItem('iejn-restore-'+id,draft.values.blocks);sessionStorage.setItem('iejn-restore-values-'+id,JSON.stringify(draft.values));}catch{}allowNavigation=true;form.IEJNSkipDraft=true;location.reload();});discard.addEventListener('click',()=>{localStorage.removeItem(draftKey);notice.remove();});notice.append(p,restore,discard);status.after(notice);}
 window.addEventListener('beforeunload',event=>{if(!dirty||allowNavigation)return;saveDraft();event.preventDefault();event.returnValue='';});
 form.IEJNSaved=()=>{dirty=false;allowNavigation=true;clearTimeout(timer);try{localStorage.removeItem(draftKey);}catch{}status.textContent='Alterações salvas no blog.';};
 // Guarde a versão do formulário antes de qualquer submissão; erro mantém campos e arquivos.
 const edit=!!form.querySelector('[name=revision]');
 if(edit)form.addEventListener('submit',async event=>{
  event.preventDefault();if(!form.reportValidity()||!form.IEJNValidate?.())return;
  saveDraft();clearTimeout(timer);const button=form.querySelector('[type=submit]');if(button.disabled)return;
  button.disabled=true;form.setAttribute('aria-busy','true');status.textContent='Salvando alterações no blog…';
  const signature=JSON.stringify(snapshot().values);
  if(!pendingOperation||pendingSignature!==signature){pendingOperation=window.IEJNSave.operation();pendingSignature=signature;}
  const operation=pendingOperation;
  const complete=result=>{const url=window.IEJNSave.localRedirect(result.url);form.IEJNSaved();const link=make('a','management-button','Voltar à gestão');link.href=url;status.append(document.createTextNode(' '),link);try{location.assign(url);}catch{}};
  try{
   await window.IEJNSave.session(form);
   const data=new FormData(form);data.set('ajax','1');data.set('operation',operation);
   // O campo oculto name="action" substitui a propriedade form.action no DOM.
   // Leia o atributo para enviar à rota real, mantendo a ação save no FormData.
   const result=await window.IEJNSave.request(form.getAttribute('action')||location.pathname,{method:'POST',body:data});
   if(result.ok!==true||!result.url)throw new window.IEJNSave.SaveError('A resposta não confirmou a gravação.',{uncertain:true});complete(result);
  }catch(error){
   let confirmed=false;
   if(error.uncertain){status.textContent='Conferindo no banco se as alterações foram gravadas…';try{const result=await window.IEJNSave.verifyEdit(id,operation);if(result.saved){complete(result);confirmed=true;}}catch{}}
   if(!confirmed){status.textContent=error.message+' Seus campos e arquivos continuam nesta tela.';if(error.status===401||error.status===403){const login=make('a','management-button','Entrar novamente em outra aba');login.href=(window.IEJN_BASE_PATH||'')+'/entrar/';login.target='_blank';login.rel='noopener noreferrer';status.append(document.createTextNode(' '),login);}button.disabled=false;}
  }finally{form.removeAttribute('aria-busy');}
 });
 const diagnostic=make('button','management-button','Verificar conexão e limites');diagnostic.type='button';diagnostic.addEventListener('click',async()=>{diagnostic.disabled=true;try{const info=await window.IEJNSave.request((window.IEJN_BASE_PATH||'')+'/api/editor/health');const issues=[];if(!info.checks.dom)issues.push('ativar DOM/XML do PHP');if(!info.checks.uploadsWritable)issues.push('corrigir a permissão da pasta de arquivos');if(!info.checks.mbstring)issues.push('ativar mbstring');if(!info.checks.fileinfo)issues.push('ativar fileinfo');status.textContent=issues.length?'A hospedagem precisa de ajustes: '+issues.join('; ')+'.':'Conexão com o banco confirmada. Limite total ativo: '+(info.limits.postBytes/1048576).toFixed(1)+' MB; por arquivo: '+(info.limits.fileBytes/1048576).toFixed(1)+' MB. Esta verificação não salva sua matéria.';}catch(e){status.textContent=e.message;}finally{diagnostic.disabled=false;}});status.after(diagnostic);
 const cover=form.querySelector('[name=foto]')?.closest('label, .field');if(cover){editor.before(cover);const heading=make('h2','authoring-section-title','Imagem de capa');cover.before(heading);}
 const first=form.querySelector('.admin-field-grid')||form.querySelector('label');if(first)first.before(make('h2','authoring-section-title','Informações principais'));
 const tools=make('section','authoring-preview-tools'),heading=make('h2',null,'Revisar antes de publicar'),intro=make('p',null,'Confira a matéria e os cards com os dados reais preenchidos. A prévia não publica nem altera o artigo.'),previewButton=make('button','management-button','Prévia da matéria'),cardsButton=make('button','management-button','Prévia dos cards');previewButton.type=cardsButton.type='button';tools.append(heading,intro,previewButton,cardsButton);editor.after(tools);
 let coverURL=null;form.querySelector('[name=foto]')?.addEventListener('change',()=>{if(coverURL)URL.revokeObjectURL(coverURL);const file=form.querySelector('[name=foto]').files?.[0];coverURL=file?URL.createObjectURL(file):null;});
 form.querySelector('#remove-photo')?.addEventListener('click',()=>{if(coverURL)URL.revokeObjectURL(coverURL);coverURL=null;changed();});
 const initialData=document.querySelector('#authoring-post-data');const original=initialData?JSON.parse(initialData.textContent):{};
 const draftData=()=>({title:form.querySelector('[name=titulo]').value,description:form.querySelector('[name=subtitulo],[name=resumo]')?.value||'',category:form.querySelector('[name=categoria]')?.selectedOptions[0]?.textContent||'Blog do EJN',image:form.querySelector('[name=foto]')?.files?.length?coverURL:original.image,url:original.url||'',slug:original.slug||'previa'});
 cardsButton.addEventListener('click',()=>window.IEJNSharing.open(draftData(),'story',true));
 async function articlePreview(){
  form.IEJNSync?.();if(!form.IEJNValidate?.())return;const data=draftData();if(!data.title.trim()){status.textContent='Informe o título para visualizar a matéria.';return;}
  const dialog=make('dialog','article-preview-dialog'),close=make('button','modal-close'),content=make('div','article-preview-content');close.type='button';close.setAttribute('aria-label','Fechar prévia');close.innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';close.addEventListener('click',()=>dialog.close());dialog.append(close,content);document.body.append(dialog);dialog.showModal();content.textContent='Preparando a prévia…';
  const inputs=new URLSearchParams();inputs.set('csrf',form.querySelector('[name=csrf]').value);inputs.set('preview_id',edit?id:'');const pending=new Map();let blocks=JSON.parse(form.querySelector('[name=blocks]').value);
  blocks=blocks.map(b=>{if(!['image','audio','video'].includes(b.type)||!b.upload)return b;const local=form.IEJNBlocks().find(x=>x.upload===b.upload),marker='MIDIA-PREVIA-'+b.upload;pending.set(marker,local);return {type:'richtext',html:'<p>'+marker+'</p>'};});inputs.set('blocks',JSON.stringify(blocks));
  try{const response=await fetch((window.IEJN_BASE_PATH||'')+'/api/editor/preview',{method:'POST',body:inputs,credentials:'same-origin'});const result=await response.json();if(!response.ok)throw Error(result.error);const article=make('article','full-article'),head=make('header','article-header'),category=make('p','article-category',data.category),title=make('h1',null,data.title),desc=make('p','article-deck',data.description);head.append(category,title,desc);article.append(head);if(data.image){const img=make('img','article-hero');img.src=data.image;img.alt=data.title;article.append(img);}const body=make('div','article-body');body.innerHTML=result.html;for(const p of body.querySelectorAll('p')){const media=pending.get(p.textContent);if(!media)continue;const figure=make('figure','article-media'),node=make(media.type==='image'?'img':media.type);node.src=media.objectURL;if(media.type==='image')node.alt=media.alt||'';else{node.controls=true;node.preload='metadata';}figure.append(node);if(media.caption)figure.append(make('figcaption',null,media.caption));p.replaceWith(figure);}article.append(body);content.replaceChildren(article);}catch(e){content.textContent=e.message||'Não foi possível montar a prévia.';}dialog.addEventListener('close',()=>dialog.remove());
 }
 previewButton.addEventListener('click',articlePreview);
 editor.querySelector('.preview-toggle').addEventListener('click',event=>{event.stopImmediatePropagation();articlePreview();},true);
})();
