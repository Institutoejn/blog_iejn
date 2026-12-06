(()=>{'use strict';
 const dialog=document.getElementById('r-privacy-dialog');
 if(!dialog||typeof dialog.showModal!=='function')return;
 let trigger=null,previousOverflow='';
 document.querySelectorAll('[data-privacy-open]').forEach(link=>link.addEventListener('click',event=>{
  event.preventDefault();trigger=link;previousOverflow=document.documentElement.style.overflow;
  dialog.showModal();document.documentElement.style.overflow='hidden';
  const scroll=dialog.querySelector('.r-privacy-scroll');if(scroll)scroll.scrollTop=0;
 }));
 dialog.querySelectorAll('[data-privacy-close]').forEach(button=>button.addEventListener('click',()=>dialog.close()));
 dialog.addEventListener('click',event=>{if(event.target!==dialog)return;const r=dialog.getBoundingClientRect();if(event.clientX<r.left||event.clientX>r.right||event.clientY<r.top||event.clientY>r.bottom)dialog.close();});
 dialog.addEventListener('close',()=>{document.documentElement.style.overflow=previousOverflow;if(trigger?.isConnected)trigger.focus();});
})();
