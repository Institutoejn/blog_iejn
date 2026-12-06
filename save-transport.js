(() => {
 class SaveError extends Error{
  constructor(message,{status=0,code='NETWORK_ERROR',reference='',uncertain=false}={}){super(message);this.name='SaveError';Object.assign(this,{status,code,reference,uncertain});}
 }
 async function request(url,options={}){
  const controller=new AbortController(),timer=setTimeout(()=>controller.abort(),options.method==='POST'?180000:15000);
  try{
   const response=await fetch(url,{...options,credentials:'same-origin',signal:controller.signal,headers:{...options.headers,Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});
   const raw=(await response.text()).replace(/^\uFEFF/,'').trim();let data;
   try{data=JSON.parse(raw);}catch{
    const login=response.redirected&&/\/entrar\/?(?:\?|$)/.test(response.url);
    const message=login?'Sua sessão expirou. Guarde seu rascunho e entre novamente.':response.status===413?'O servidor recusou o tamanho do envio. Reduza os arquivos ou confira os limites PHP.':response.status===403?'A hospedagem bloqueou o envio. Confira a proteção do site e informe o código HTTP 403.':response.status>=500?'O servidor encontrou um erro ao salvar. Confira os registros PHP da hospedagem.':'A hospedagem devolveu uma página em vez da confirmação. Confira se os arquivos do blog estão completos e na mesma versão.';
    throw new SaveError(message,{status:login?401:response.status,code:login?'AUTH_REQUIRED':'NON_JSON_RESPONSE',uncertain:!login&&response.status!==413&&response.status!==403});
   }
   if(!data||typeof data!=='object'||Array.isArray(data))throw new SaveError('A confirmação recebida é inválida.',{code:'INVALID_RESPONSE',uncertain:true});
   if(!response.ok)throw new SaveError(data.error||'Não foi possível concluir o salvamento.',{status:response.status,code:data.code||'SAVE_FAILED',reference:data.reference||'',uncertain:response.status>=500});
   return data;
  }catch(e){
   if(e instanceof SaveError)throw e;
   throw new SaveError(e.name==='AbortError'?'O envio demorou além do esperado. A gravação ainda pode estar em andamento.':'A conexão foi interrompida. Ainda não foi possível confirmar o salvamento.',{uncertain:true});
  }finally{clearTimeout(timer);}
 }
 const base=()=>window.IEJN_BASE_PATH||'';
 const verifyEdit=(id,operation)=>request(base()+'/api/editor/save-status?'+new URLSearchParams({id,operation}));
 const verifyCreate=submission=>request(base()+'/api/editor/create-status?'+new URLSearchParams({submission}));
 async function session(form){
  const info=await request(base()+'/api/editor/session');
  if(typeof info.csrf!=='string'||!/^[a-f0-9]{64}$/.test(info.csrf))throw new SaveError('A sessão não pôde ser validada. Entre novamente.',{status:401,code:'AUTH_REQUIRED'});
  form.querySelector('[name=csrf]').value=info.csrf;
  if(info.canFormat===false&&form.querySelector('[name=blocks]')?.value.includes('"richtext"'))throw new SaveError('Ative a extensão DOM/XML do PHP na Hostinger para salvar o texto formatado.',{code:'PHP_DOM_REQUIRED'});
  const limits=info.limits;if(limits){let total=4096,count=0;for(const value of new FormData(form).values()){
   if(typeof value==='string'){total+=new Blob([value]).size;continue;}
   if(!value.name)continue;count++;total+=value.size+512;
   if(limits.fileBytes>0&&value.size>limits.fileBytes)throw new SaveError('O arquivo '+value.name+' excede o limite ativo de '+(limits.fileBytes/1048576).toFixed(1)+' MB por arquivo da hospedagem.',{code:'FILE_TOO_LARGE'});
  }if(limits.maxFiles>0&&count>limits.maxFiles)throw new SaveError('O servidor aceita até '+limits.maxFiles+' arquivos por envio. Reduza os arquivos ou ajuste max_file_uploads.',{code:'TOO_MANY_FILES'});
  if(limits.postBytes>0&&total>limits.postBytes)throw new SaveError('O envio excede o limite ativo de '+(limits.postBytes/1048576).toFixed(1)+' MB da hospedagem. Reduza os arquivos ou ajuste post_max_size.',{code:'POST_TOO_LARGE'});}
  return info;
 }
 const operation=()=>Array.from(crypto.getRandomValues(new Uint8Array(16)),b=>b.toString(16).padStart(2,'0')).join('');
 function localRedirect(path,article=false){
  const url=new URL(path,location.href);if(url.origin!==location.origin)throw new SaveError('Destino de confirmação inválido.');
  const expected=article?(base()==='/blog'?/^\/blog\/[a-z0-9-]+\/$/:/^\/[a-z0-9-]+\/$/):/^\/(?:blog\/)?gerenciar\/$/;
  if(!expected.test(url.pathname)||url.search||url.hash)throw new SaveError('A URL de confirmação não corresponde ao blog.');return url.pathname;
 }
 window.IEJNSave=Object.freeze({request,verifyEdit,verifyCreate,session,operation,localRedirect,SaveError});
})();
