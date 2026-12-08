(() => {
 const {Editor,StarterKit,TextStyleKit,TextAlign,Highlight}=window.IEJNTiptap;
 const palette=['#002d27','#013e35','#262626','#526059','#7a4300','#8a2c14'];
 const make=(tag,cls,text)=>{const el=document.createElement(tag);if(cls)el.className=cls;if(text)el.textContent=text;return el;};
 const validLink=value=>{try{if(/^\/(?!\/)[a-zA-Z0-9/_?=&%#.-]*$/.test(value))return true;const u=new URL(value);return ['http:','https:'].includes(u.protocol)&&!u.username&&!u.password&&!/[\x00-\x20\x7f]/.test(value);}catch{return false;}};
 // Colagem limpa: mantém a estrutura editorial e descarta estilos de documentos.
 function cleanPaste(html){
  const doc=new DOMParser().parseFromString(html,'text/html');
  doc.querySelectorAll('script,style,iframe,object,embed,svg,math,form,input,img,video,audio,meta,link').forEach(n=>n.remove());
  doc.body.querySelectorAll('*').forEach(el=>{
   const href=el.getAttribute('href'),target=el.getAttribute('target');
   const bold=el.style.fontWeight==='bold'||Number(el.style.fontWeight)>=600,italic=el.style.fontStyle==='italic',underline=el.style.textDecoration.includes('underline');
   [...el.attributes].forEach(a=>el.removeAttribute(a.name));
   if(el.tagName==='A'&&href&&validLink(href)){el.setAttribute('href',href);if(target==='_blank')el.setAttribute('target',target);}
   if(bold&&el.tagName!=='B'&&el.tagName!=='STRONG'){const b=doc.createElement('strong');b.append(...el.childNodes);el.append(b);}
   if(italic&&el.tagName!=='I'&&el.tagName!=='EM'){const i=doc.createElement('em');i.append(...el.childNodes);el.append(i);}
   if(underline&&el.tagName!=='U'){const u=doc.createElement('u');u.append(...el.childNodes);el.append(u);}
   if(el.tagName==='H1'){const h=doc.createElement('h2');h.append(...el.childNodes);el.replaceWith(h);}
  });return doc.body.innerHTML;
 }
 function mount(parent,html,onChange){
  const shell=make('div','rich-editor'),toolbar=make('div','rich-toolbar'),primary=make('div','rich-primary'),more=make('details','rich-more'),summary=make('summary',null,'Mais formatação'),secondary=make('div','rich-secondary'),surface=make('div','rich-surface');
  const media=window.matchMedia?.('(min-width:1000px)'),resize=event=>{more.open=event.matches;};more.open=media?media.matches:true;media?.addEventListener?.('change',resize);
  toolbar.setAttribute('role','group');toolbar.setAttribute('aria-label','Formatação do texto');more.append(summary,secondary);toolbar.append(primary,more);shell.append(toolbar,surface);parent.append(shell);
  const controls=[];let editor;
  const cmd=(label,action,active=null,group=primary)=>{
   const b=make('button','editor-command',label);b.type='button';b.title=label;b.setAttribute('aria-label',label);b.addEventListener('mousedown',e=>e.preventDefault());b.addEventListener('click',()=>{action(editor.chain().focus());update();});group.append(b);if(active)controls.push([b,active]);return b;
  };
  const select=(label,options,action,group=primary)=>{
   const wrap=make('label','editor-select'),caption=make('span',null,label),el=make('select');for(const [value,text] of options){const opt=make('option',null,text);opt.value=value;el.append(opt);}el.setAttribute('aria-label',label);el.addEventListener('change',()=>action(el.value));wrap.append(caption,el);group.append(wrap);return el;
  };
  const level=select('Estrutura',[['p','Parágrafo'],['2','Título de seção · H2'],['3','Subtítulo · H3'],['4','Subseção · H4']],v=>v==='p'?editor.chain().focus().setParagraph().run():editor.chain().focus().setHeading({level:Number(v)}).run());
  cmd('Negrito',c=>c.toggleBold().run(),'bold');cmd('Itálico',c=>c.toggleItalic().run(),'italic');cmd('Sublinhar',c=>c.toggleUnderline().run(),'underline');
  cmd('Inserir / editar link',()=>linkDialog(editor),'link');
  const font=select('Fonte',[['Poppins','Poppins · padrão EJN'],['Reaktif','Reaktif · identidade EJN'],['Georgia','Georgia · leitura editorial']],v=>editor.chain().focus().setFontFamily(v).run(),secondary);
  const size=select('Tamanho visual',[['16px','Padrão · 16'],['14px','Pequeno · 14'],['18px','Confortável · 18'],['20px','Grande · 20'],['24px','Destaque · 24'],['28px','Chamada · 28']],v=>editor.chain().focus().setFontSize(v).run(),secondary);
  const color=select('Cor do texto',palette.map((v,i)=>[v,['Verde EJN','Verde profundo','Texto escuro','Cinza editorial','Âmbar escuro','Terracota'][i]]),v=>editor.chain().focus().setColor(v).run(),secondary);
  cmd('Destacar trecho',c=>c.toggleHighlight({color:'#fff0b3'}).run(),'highlight',secondary);
  for(const [align,label]of[['left','Alinhar à esquerda'],['center','Centralizar'],['right','Alinhar à direita']])cmd(label,c=>c.setTextAlign(align).run(),()=>editor.isActive({textAlign:align}),secondary);
  cmd('Lista com marcadores',c=>c.toggleBulletList().run(),'bulletList',secondary);cmd('Lista numerada',c=>c.toggleOrderedList().run(),'orderedList',secondary);cmd('Citação',c=>c.toggleBlockquote().run(),'blockquote',secondary);cmd('Separador',c=>c.setHorizontalRule().run(),null,secondary);
  cmd('Remover link',c=>c.extendMarkRange('link').unsetLink().run(),null,secondary);cmd('Desfazer',c=>c.undo().run(),null,secondary);cmd('Refazer',c=>c.redo().run(),null,secondary);cmd('Limpar formatação',c=>c.unsetAllMarks().clearNodes().run(),null,secondary);
  function update(){if(!editor)return;controls.forEach(([b,active])=>b.setAttribute('aria-pressed',String(typeof active==='function'?active():editor.isActive(active))));level.value=[2,3,4].find(n=>editor.isActive('heading',{level:n}))||'p';font.value=editor.getAttributes('textStyle').fontFamily||'Poppins';size.value=editor.getAttributes('textStyle').fontSize||'16px';color.value=editor.getAttributes('textStyle').color||'#262626';}
  editor=new Editor({element:surface,content:html||'<p></p>',extensions:[StarterKit.configure({heading:{levels:[2,3,4]},link:{openOnClick:false,autolink:false,defaultProtocol:'https',HTMLAttributes:{rel:'noopener noreferrer',target:null},isAllowedUri:url=>validLink(url)}}),TextStyleKit,TextAlign.configure({types:['heading','paragraph']}),Highlight.configure({multicolor:true})],editorProps:{attributes:{class:'article-body prose-editor','aria-label':'Texto formatado da matéria',role:'textbox','aria-multiline':'true'},transformPastedHTML:cleanPaste},onUpdate:()=>{onChange(editor.getHTML());update();},onSelectionUpdate:update});
  update();return {editor,destroy:()=>{media?.removeEventListener?.('change',resize);editor.destroy();},getHTML:()=>editor.getHTML()};
 }
 function linkDialog(editor){
  const dialog=make('dialog','editor-dialog'),title=make('h2',null,'Link no trecho selecionado'),intro=make('p',null,'Busque uma matéria do blog ou informe um endereço externo.');
  const selection={from:editor.state.selection.from,to:editor.state.selection.to};
  const urlLabel=make('label',null,'Endereço do destino'),url=make('input');url.type='url';url.placeholder='https://…';url.value=editor.getAttributes('link').href||'';urlLabel.append(url);
  const searchLabel=make('label',null,'Buscar matéria do blog'),search=make('input');search.type='search';search.placeholder='Título, pessoa ou assunto';searchLabel.append(search);
  const results=make('div','internal-results'),status=make('p','editor-help');status.setAttribute('role','status');
  const checkLabel=make('label','inline-check'),check=make('input');check.type='checkbox';check.checked=editor.getAttributes('link').target==='_blank';checkLabel.append(check,document.createTextNode('Abrir em nova aba'));
  const apply=make('button','donate','Aplicar link'),remove=make('button','management-button','Remover link'),cancel=make('button','management-button','Cancelar');[apply,remove,cancel].forEach(b=>b.type='button');
  let timer,abort;async function lookup(){abort?.abort();abort=new AbortController();results.replaceChildren();status.textContent='Buscando matérias…';try{const r=await fetch((window.IEJN_BASE_PATH||'')+'/api/editor/posts?q='+encodeURIComponent(search.value),{signal:abort.signal,credentials:'same-origin'});const data=await r.json();if(!r.ok)throw Error(data.error||'Busca indisponível.');status.textContent=data.posts.length?`${data.posts.length} matérias encontradas`:'Nenhuma matéria encontrada.';for(const p of data.posts){const b=make('button','internal-result');b.type='button';b.append(make('strong',null,p.title),make('small',null,`${p.category} · ${p.date.split('-').reverse().join('/')}`));b.addEventListener('click',()=>{url.value=p.url;status.textContent='Matéria selecionada. Clique em Aplicar link.';});results.append(b);}}catch(e){if(e.name!=='AbortError')status.textContent=e.message;}}
  search.addEventListener('input',()=>{clearTimeout(timer);timer=setTimeout(lookup,250);});
  const restore=()=>editor.chain().focus().setTextSelection(selection).extendMarkRange('link');
  apply.addEventListener('click',()=>{if(!validLink(url.value.trim())){status.textContent='Informe um endereço válido, começando com https://.';url.focus();return;}if(selection.from===selection.to&&!editor.isActive('link')){status.textContent='Selecione primeiro a palavra ou expressão que receberá o link.';return;}restore().setLink({href:url.value.trim(),target:check.checked?'_blank':null,rel:check.checked?'noopener noreferrer':null}).run();dialog.close();});
  remove.addEventListener('click',()=>{restore().unsetLink().run();dialog.close();});cancel.addEventListener('click',()=>dialog.close());const close=make('button','modal-close');close.type='button';close.setAttribute('aria-label','Fechar');close.innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';close.addEventListener('click',()=>dialog.close());dialog.append(close,title,intro,searchLabel,results,urlLabel,checkLabel,status,apply,remove,cancel);document.body.append(dialog);dialog.addEventListener('close',()=>{clearTimeout(timer);abort?.abort();dialog.remove();editor.commands.focus();});dialog.showModal();search.focus();lookup();
 }
 window.IEJNRich=Object.freeze({mount,cleanPaste,validLink});
})();
