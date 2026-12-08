(()=>{'use strict';
 const base=window.IEJN_BASE_PATH||'';
 document.querySelectorAll('[data-readers-form]').forEach(form=>{
  const button=form.querySelector('[type=submit]'),label=button.querySelector('span'),feedback=form.querySelector('.r-form-feedback');
  if(button.disabled)return;
  const choices=['email'].map(channel=>({input:form.elements[channel],check:form.elements['choose_'+channel]}));
  const update=()=>choices.forEach(({input,check})=>{input.required=check.checked;check.setCustomValidity('');});
  choices.forEach(({check})=>check.addEventListener('change',update));update();
  form.addEventListener('submit',async event=>{
   event.preventDefault();feedback.replaceChildren();
   if(!choices.some(({check})=>check.checked)){feedback.textContent='Marque a autorização para receber as matérias por e-mail.';feedback.focus();return;}
   if(!form.reportValidity())return;
   button.disabled=true;label.textContent='Registrando…';form.dataset.state='loading';form.setAttribute('aria-busy','true');
   const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),20000);
   try{
    const response=await fetch(base+'/leitores/inscrever/',{method:'POST',body:new FormData(form),credentials:'same-origin',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'},signal:controller.signal});
    const type=response.headers.get('Content-Type')||'';
    if(!type.includes('application/json'))throw Error('O servidor não confirmou o cadastro. Tente novamente mais tarde.');
    const data=await response.json();
    if(!response.ok||data.ok!==true)throw Error(data.message||'Não foi possível concluir o cadastro.');
    form.dataset.state=data.state==='active'?'done':'pending';feedback.textContent=data.message;
    form.reset();update();
   }catch(error){form.dataset.state='error';feedback.textContent=error.name==='AbortError'?'O servidor não confirmou a resposta a tempo. Seu cadastro pode ter sido recebido. Você pode tentar novamente com os mesmos dados, sem duplicar a inscrição.':error.message;}
   finally{clearTimeout(timeout);button.disabled=false;label.textContent='Quero receber';form.removeAttribute('aria-busy');feedback.focus();}
  });
 });
 // Modal de cancelar/reativar aberto pelos links dos e-mails: vira modal de verdade
 // (foco preso, Esc fecha) e, ao fechar, a barra de endereço volta para o blog sem o token.
 const sub=document.querySelector('[data-r-sub-dialog]');
 if(sub&&typeof sub.showModal==='function'){
  sub.close();sub.showModal();
  const clean=()=>{try{history.replaceState(null,'',base+'/')}catch(e){}};clean();
  sub.addEventListener('cancel',()=>{clean();});
  sub.addEventListener('close',()=>{document.body.style.overflow='';});
  sub.querySelectorAll('a[data-r-sub-close]').forEach(a=>a.addEventListener('click',event=>{event.preventDefault();sub.close();}));
 }
})();
