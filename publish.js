// Caixa "Publicação" (criar e editar): preparo, publicar agora, agendar ou manter.
(() => {
 const box=document.querySelector('[data-publish-box]');if(!box)return;
 const form=box.closest('form');const state=box.dataset.state;
 const when=form.querySelector('[name=agendar_em]');const stage=form.querySelector('select[name=etapa]');
 const category=form.querySelector('[name=categoria]');const photo=form.querySelector('#foto');
 const label=document.querySelector('#submit-label')||form.querySelector('[data-publish-submit]');
 const note=form.querySelector('[data-publish-note]');
 const mode=()=>form.querySelector('[name=publicacao]:checked')?.value||'preparo';
 form.IEJNPublishMode=mode;
 const stageLabel={rascunho:'Salvar rascunho',revisao:'Salvar e enviar para revisão',pronto:'Salvar como pronto'};
 function text(){
  const m=mode();
  if(m==='preparo')return state==='publicado'?'Tirar do ar':state==='agendado'?'Cancelar agendamento':stageLabel[stage?.value]||'Salvar rascunho';
  if(m==='agora')return 'Publicar agora';
  if(m==='agendar')return state==='agendado'?'Salvar agendamento':'Agendar publicação';
  return 'Salvar alterações';
 }
 function sync(){
  const m=mode();
  box.querySelectorAll('[data-publish-extra]').forEach(el=>{el.hidden=el.dataset.publishExtra!==m;});
  box.querySelectorAll('.publish-option').forEach(el=>el.classList.toggle('is-selected',el.querySelector('input').checked));
  if(when)when.required=m==='agendar';
  if(category)category.required=m!=='preparo';
  if(photo)photo.required=m!=='preparo';
  if(label)label.textContent=text();
  if(note)note.textContent=m==='preparo'?'O post fica só no painel até você publicar. Nada aparece no blog e nenhum e-mail é enviado.':m==='agendar'?'O post fica escondido e entra no ar sozinho na data marcada (horário de Brasília).':'Ao enviar, o post aparece no blog na hora.';
 }
 box.addEventListener('change',sync);sync();
 form.IEJNPublishLabel=text;
})();
