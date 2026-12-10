(() => {
 document.addEventListener('click',event=>{
  const launch=event.target.closest('[data-share-card]');
  if(launch){const script=document.getElementById('article-share-data');if(script){const data=JSON.parse(script.textContent);data.images=window.IEJNCarousel?.collect(document.querySelector('.article-body'))||[];window.IEJNSharing.open(data,launch.dataset.shareCard);}return;}
  const short=event.target.closest('a.short-player[data-short-id]');if(!short)return;
  event.preventDefault();if(short.dataset.loaded)return;
  const id=short.dataset.shortId;if(!/^[A-Za-z0-9_-]{11}$/.test(id))return;
  // Uma ação explícita carrega um player, sem autoplay nem reprodução simultânea automática.
  document.querySelectorAll('.short-card iframe').forEach(frame=>{const wrapper=frame.parentElement;frame.remove();const link=wrapper.querySelector('.short-player');if(link){link.hidden=false;delete link.dataset.loaded;}});
  const frame=document.createElement('iframe');frame.src='https://www.youtube-nocookie.com/embed/'+id;frame.title=short.dataset.videoTitle||'YouTube Short';frame.allow='encrypted-media; picture-in-picture; fullscreen';frame.allowFullscreen=true;frame.referrerPolicy='strict-origin-when-cross-origin';short.hidden=true;short.dataset.loaded='true';short.after(frame);frame.focus();
 });
})();
