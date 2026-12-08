(() => {
 const form=document.querySelector('#create-post');if(!form)return;
 const photo=document.querySelector('#foto');
 const preview=document.querySelector('#photo-preview');
 const img=preview.querySelector('img');
 const name=document.querySelector('#photo-name');
 const feedback=document.querySelector('#form-feedback');
 const submit=form.querySelector('[type=submit]');
 const label=document.querySelector('#submit-label');
 let objectURL=null;
 const tell=(message,error=false)=>{feedback.textContent=message;feedback.classList.toggle('error',error);};
 const clear=()=>{if(objectURL)URL.revokeObjectURL(objectURL);objectURL=null;img.removeAttribute('src');preview.hidden=true;name.textContent='';};
 photo.addEventListener('change',()=>{
  clear();photo.setCustomValidity('');const file=photo.files?.[0];if(!file)return;
  if(file.size>3*1024*1024){photo.setCustomValidity('A foto deve ter no máximo 3 MB.');tell('A foto deve ter no máximo 3 MB. Escolha uma imagem menor.',true);photo.reportValidity();return;}
  if(!['image/jpeg','image/png','image/webp','image/gif'].includes(file.type)){photo.setCustomValidity('Use uma imagem JPG, PNG, WebP ou GIF.');tell('Use uma imagem JPG, PNG, WebP ou GIF.',true);photo.reportValidity();return;}
  objectURL=URL.createObjectURL(file);img.src=objectURL;name.textContent=`${file.name} · ${(file.size/1024/1024).toFixed(2)} MB`;preview.hidden=false;tell('');
 });
 document.querySelector('#remove-photo').addEventListener('click',()=>{photo.value='';photo.setCustomValidity('');clear();photo.focus();tell('');});
 let sending=false;
 form.addEventListener('submit',async event=>{
  event.preventDefault();if(sending||!form.reportValidity())return;
  if(form.IEJNValidate && !form.IEJNValidate())return;const data=new FormData(form);const mode=form.IEJNPublishMode?.()||'agora';const idle=form.IEJNPublishLabel?.()||'Publicar';sending=true;submit.disabled=true;label.textContent=mode==='preparo'?'Salvando…':mode==='agendar'?'Agendando…':'Publicando…';form.setAttribute('aria-busy','true');tell(mode==='preparo'?'Salvando o rascunho no blog…':'Enviando a imagem e criando a publicação…');
  try {
   await window.IEJNSave.session(form);data.set('csrf',form.querySelector('[name=csrf]').value);
   let result;
   try{result=await window.IEJNSave.request((window.IEJN_BASE_PATH||'')+'/api/posts',{method:'POST',body:data});}
   catch(error){if(!error.uncertain)throw error;try{const verified=await window.IEJNSave.verifyCreate(data.get('submissionId'));if(!verified.saved)throw error;result=verified;}catch{throw error;}}
   const destination=window.IEJNSave.localRedirect(result.url,!/\/gerenciar\/$/.test(new URL(result.url,location.href).pathname));result.url=destination;
   tell(mode==='preparo'?'Rascunho salvo.':mode==='agendar'?'Publicação agendada.':'Publicação criada com sucesso.');
   const link=document.createElement('a');link.href=result.url;link.textContent=mode==='agora'?' Abrir artigo':' Abrir no painel';feedback.append(link);
   label.textContent=mode==='preparo'?'Salvo':mode==='agendar'?'Agendado':'Publicado';
   form.IEJNSaved?.();window.location.assign(result.url);
  } catch(error) {
   tell(error instanceof Error?error.message:'Não foi possível salvar. Tente novamente.',true);feedback.focus();sending=false;submit.disabled=false;label.textContent=idle;
  } finally {form.removeAttribute('aria-busy');}
 });
})();
