/* Links e iframes são tratados como dados; nenhum HTML colado é executado. */
(() => {
 const source=input=>{
  let value=String(input||'').trim();
  if(value.length>12000)throw Error('Cole somente o iframe ou o link do vídeo.');
  if(value.startsWith('<')){
   const frame=value.match(/^<iframe\b([^>]*)>\s*<\/iframe>\s*$/i);
   const matches=frame?[...frame[1].matchAll(/(?:^|\s)src\s*=\s*(["'])(.*?)\1/gi)]:[];
   if(matches.length!==1)throw Error('Cole somente o código iframe do YouTube ou Vimeo, ou o link do vídeo.');
   value=matches[0][2].replace(/&(?:amp|#38|#x26);/gi,'&');
  }
  let url;try{url=new URL(value);}catch{throw Error('Informe um link completo ou o iframe do vídeo.');}
  if(value.length>2000||/[\x00-\x20\x7f]/.test(value)||!['https:','http:'].includes(url.protocol)||url.username||url.password||(url.port&&url.port!=='443'))throw Error('Use o endereço HTTPS padrão do vídeo.');
  const host=url.hostname.toLowerCase(),path=url.pathname.replace(/\/+$/,''),q=url.searchParams;
  if(['youtube.com','www.youtube.com','m.youtube.com','youtu.be','youtube-nocookie.com','www.youtube-nocookie.com'].includes(host)){
   const id=host==='youtu.be'?path.replace(/^\//,''):path==='/watch'?q.get('v'):path.match(/^\/(?:shorts|embed|live)\/([A-Za-z0-9_-]+)$/)?.[1];
   if(id&&/^[A-Za-z0-9_-]{11}$/.test(id)){
    const start=q.get('start')??q.get('t')??'';let seconds=0;
    if(/^[0-9]{1,7}s?$/.test(start))seconds=parseInt(start,10);
    else {const t=start.match(/^(?:([0-9]{1,3})h)?(?:([0-9]{1,3})m)?(?:([0-9]{1,3})s)?$/);if(t)seconds=Number(t[1]||0)*3600+Number(t[2]||0)*60+Number(t[3]||0);}
    return `https://www.youtube-nocookie.com/embed/${id}${seconds>0?'?start='+seconds:''}`;
   }
  }
  if(['vimeo.com','www.vimeo.com','player.vimeo.com'].includes(host)){
   const m=path.match(/^\/(?:video\/)?([0-9]{1,20})(?:\/([A-Za-z0-9]{6,64}))?$/);
   if(m){const hash=q.get('h')??m[2]??'';if(hash&&!/^[A-Za-z0-9]{6,64}$/.test(hash))throw Error('O código de privacidade do vídeo Vimeo é inválido.');return `https://player.vimeo.com/video/${m[1]}${hash?'?h='+hash:''}`;}
  }
  throw Error('Vídeo não reconhecido. Use um link ou iframe do YouTube ou Vimeo.');
 };
 window.IEJNVideo=Object.freeze({source});
})();
