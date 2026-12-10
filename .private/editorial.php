<?php
declare(strict_types=1);

function editorial_link(string $url): string {
 $url=trim($url);
 if (str_starts_with($url,'/') && !str_starts_with($url,'//') && preg_match('~^/[a-zA-Z0-9/_?=&%#.-]*$~D',$url)) return $url;
 return block_url($url);
}
// Recria somente HTML editorial permitido. O navegador nunca é a fronteira de segurança.
function editorial_html(string $html): string {
 if (strlen($html)>400000) throw new InvalidArgumentException('O trecho formatado excede o limite de 400 KB.');
 $dom=new DOMDocument('1.0','UTF-8');$before=libxml_use_internal_errors(true);
 try {$dom->loadHTML('<?xml encoding="utf-8" ?><div id="iejn-editor-root">'.$html.'</div>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);} finally {libxml_clear_errors();libxml_use_internal_errors($before);}
 $root=$dom->getElementById('iejn-editor-root');
 if (!$root) throw new InvalidArgumentException('Não foi possível ler o texto formatado.');
 $walk=function(DOMNode $node,int $depth=0) use (&$walk):string {
  if($depth>40)return '';
  if($node instanceof DOMText)return e($node->nodeValue ?? '');
  if(!$node instanceof DOMElement)return '';
  $tag=strtolower($node->tagName);
  if(in_array($tag,['script','style','iframe','object','embed','svg','math','form','input','button','textarea','img','video','audio','template','noscript','link','meta'],true))return '';
  $inner='';foreach($node->childNodes as $child)$inner.=$walk($child,$depth+1);
  $tag=['b'=>'strong','i'=>'em','h1'=>'h2','h5'=>'h4','h6'=>'h4','div'=>'p','font'=>'span'][$tag] ?? $tag;
  if(!in_array($tag,['p','h2','h3','h4','strong','em','u','s','span','mark','a','ul','ol','li','blockquote','hr','br'],true))return $inner;
  if(in_array($tag,['hr','br'],true))return '<'.$tag.'>';
  $attrs='';$styles=[];
  // Propriedades e valores curados: sem classes, eventos, URLs CSS ou posicionamento.
  $allowed=[
   'font-family'=>['Poppins','Reaktif','Georgia'],
   'font-size'=>['14px','16px','18px','20px','24px','28px'],
   'color'=>['#002d27','#013e35','#262626','#526059','#7a4300','#8a2c14'],
   'background-color'=>['#fff0b3','#e3f1e9'],
   'text-align'=>['left','center','right'],
  ];
  foreach(explode(';',$node->getAttribute('style')) as $decl){
   $pair=explode(':',$decl,2);if(count($pair)!==2)continue;
   $key=strtolower(trim($pair[0]));$value=trim($pair[1]," \t\n\r\0\x0B\"'");
   if(preg_match('/^rgb\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*\)$/D',$value,$rgb))$value=sprintf('#%02x%02x%02x',min(255,(int)$rgb[1]),min(255,(int)$rgb[2]),min(255,(int)$rgb[3]));
   if(isset($allowed[$key]) && in_array($value,$allowed[$key],true) && ($key!=='text-align'||in_array($tag,['p','h2','h3','h4'],true))) $styles[$key]=$value;
  }
  if($tag==='mark' && !$styles)$styles['background-color']='#fff0b3';
  if($styles){$list=[];foreach($styles as $k=>$v)$list[]=$k.':'.$v;$attrs.=' style="'.e(implode(';',$list)).'"';}
  if($tag==='a'){
   try{$href=editorial_link($node->getAttribute('href'));}catch(InvalidArgumentException){return $inner;}
   $attrs.=' href="'.e($href).'"';
   if($node->getAttribute('target')==='_blank')$attrs.=' target="_blank" rel="noopener noreferrer"';
  }
  return '<'.$tag.$attrs.'>'.$inner.'</'.$tag.'>';
 };
 $result='';foreach($root->childNodes as $node)$result.=$walk($node);
 return $result;
}
function short_id(string $url): string {
 $p=parse_url(block_url(trim($url)));$host=strtolower($p['host']);
 if(!in_array($host,['youtube.com','www.youtube.com','m.youtube.com'],true)||isset($p['port'])||!preg_match('~^/shorts/([A-Za-z0-9_-]{11})/?$~D',$p['path'] ?? '',$m))throw new InvalidArgumentException('Use o link de um YouTube Short: https://www.youtube.com/shorts/ID_DO_VIDEO.');
 return $m[1];
}
function editorial_shorts(array $block): array {
 $items=$block['items'] ?? [];
 if(!is_array($items)||!array_is_list($items)||count($items)>4)throw new InvalidArgumentException('Inclua até quatro YouTube Shorts.');
 $clean=[];
 foreach($items as $i=>$item){
  if(!is_array($item)||!is_string($item['url'] ?? null))throw new InvalidArgumentException('Informe o link do Short '.($i+1).'.');
  $id=short_id($item['url']);$title=is_string($item['title'] ?? null)?trim($item['title']):'';
  if(mb_strlen($title)>120)throw new InvalidArgumentException('O título do Short deve ter até 120 caracteres.');
  $clean[]=['url'=>'https://www.youtube.com/shorts/'.$id,'title'=>$title];
 }
 $episode=is_string($block['episode'] ?? null)?trim($block['episode']):'';
 if($episode!==''){
  $src=block_embed($episode);
  if(!str_contains($src,'youtube-nocookie.com/embed/'))throw new InvalidArgumentException('O episódio completo deve ser um vídeo do YouTube.');
  preg_match('~/embed/([A-Za-z0-9_-]{11})~',$src,$m);$episode='https://www.youtube.com/watch?v='.$m[1];
 }
 $cta=is_string($block['cta'] ?? null)?trim($block['cta']):'';
 if(mb_strlen($cta)>160)throw new InvalidArgumentException('A chamada do episódio deve ter até 160 caracteres.');
 return ['type'=>'shorts','items'=>$clean,'episode'=>$episode,'cta'=>$cta ?: 'Assista ao episódio completo no YouTube'];
}
function editorial_shorts_html(array $block): string {
 if(!$block['items'])return '';
 $html='<section class="article-shorts" aria-label="Shorts relacionados"><header><span class="eyebrow">EM POUCOS MINUTOS</span><h2>Mais histórias em vídeo</h2><p>Escolha um trecho para assistir. Cada vídeo carrega quando você clicar.</p></header><div class="shorts-grid">';
 foreach($block['items'] as $i=>$item){$id=short_id($item['url']);$title=$item['title'] ?: 'Short relacionado '.($i+1);$html.='<article class="short-card"><a class="short-player" data-short-id="'.e($id).'" data-video-title="'.e($title).'" href="'.e($item['url']).'" target="_blank" rel="noopener noreferrer" aria-label="Assistir: '.e($title).'"><img src="https://i.ytimg.com/vi/'.e($id).'/hqdefault.jpg" alt="" loading="lazy" width="480" height="360"><span class="short-play" aria-hidden="true">▶</span><span class="short-play-label">Assistir ao Short</span></a><h3>'.e($title).'</h3></article>';}
 $html.='</div>';
 if($block['episode']!=='')$html.='<p class="shorts-cta"><a class="donate" href="'.e($block['episode']).'" target="_blank" rel="noopener noreferrer">'.e($block['cta']).' ↗</a></p>';
 return $html.'</section>';
}
function editorial_post_data(array $p): array {
 return ['id'=>(string)($p['id'] ?? ''),'title'=>$p['title'],'description'=>summary($p),'category'=>categories()[category($p)]['label'],'image'=>public_path($p['image']),'url'=>blog_canonical($p['slug'].'/'),'slug'=>$p['slug']];
}
// Imagens do conteúdo original (bloco "Conteúdo original" do editor), na ordem do texto. A prévia do
// carrossel no painel usa esta lista, porque o editor não carrega o HTML antigo no navegador.
function legacy_images(array $p): array {
 $content=(string)($p['content'] ?? '');$html='';
 foreach (article_blocks($content) as $block) if (($block['type'] ?? '')==='legacy') {$html=is_string($block['html'] ?? null)?$block['html']:(str_starts_with($content,'<!--IEJN-BLOCKS:')?'':$content);break;}
 if ($html==='' || stripos($html,'<img')===false || !class_exists('DOMDocument')) return [];
 $doc=new DOMDocument();libxml_use_internal_errors(true);$doc->loadHTML('<?xml encoding="utf-8"?><div>'.$html.'</div>',LIBXML_NONET);libxml_clear_errors();$out=[];
 foreach ($doc->getElementsByTagName('img') as $img) {
  $src=trim($img->getAttribute('src'));if ($src==='' || str_starts_with($src,'data:')) continue;$caption='';
  for ($node=$img->parentNode;$node instanceof DOMElement;$node=$node->parentNode) if (strtolower($node->tagName)==='figure') {foreach ($node->getElementsByTagName('figcaption') as $c) {$caption=trim($c->textContent);break;}break;}
  $out[]=['src'=>public_path($src),'alt'=>$img->getAttribute('alt'),'caption'=>$caption];
 }
 return $out;
}
function editorial_scripts(bool $admin=false): string {
 $base='<script src="/share-cards.js?v=8" defer></script><script src="/carousel.js?v=1" defer></script><script src="/experience.js?v=2" defer></script>';
 if($admin)$base.='<script src="/save-transport.js?v=1" defer></script><script src="/assets/editor-vendor.js?v=1" defer></script><script src="/rich-editor.js?v=2" defer></script><script src="/authoring.js?v=5" defer></script>';
 return $base;
}
function editorial_endpoints(string $path,string $method): void {
 if($path==='/api/editor/posts'){
  if($method!=='GET')json_response(['error'=>'Método não permitido.'],405);
  if(!admin())json_response(['error'=>'Entre novamente para buscar matérias.'],401);
  $term=is_string($_GET['q'] ?? null)?trim(mb_substr($_GET['q'],0,120)):'';$out=[];
  if($term!==''){$query=db()->prepare('SELECT slug,title,category,published_at FROM iejn_posts WHERE (title LIKE ? OR excerpt LIKE ?) AND '.post_released_sql().' ORDER BY published_at DESC,id DESC LIMIT 20');$query->execute(['%'.$term.'%','%'.$term.'%']);}
  else $query=db()->query('SELECT slug,title,category,published_at FROM iejn_posts WHERE '.post_released_sql().' ORDER BY published_at DESC,id DESC LIMIT 20');
  foreach($query->fetchAll() as $p){$date=(new DateTimeImmutable($p['published_at'],new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('Y-m-d');$out[]=['title'=>$p['title'],'category'=>categories()[category($p)]['label'],'date'=>$date,'url'=>blog_canonical($p['slug'].'/')];}
  json_response(['posts'=>$out]);
 }
 if($path==='/api/editor/preview'){
  if($method!=='POST')json_response(['error'=>'Método não permitido.'],405);
  if(!admin())json_response(['error'=>'Entre novamente para visualizar a matéria.'],401);
  if(!csrf_valid())json_response(['error'=>'A sessão expirou. Recarregue a página.'],403);
  $old=null;$id=input('preview_id',64);
  if($id!==''){$q=db()->prepare('SELECT content FROM iejn_posts WHERE id=?');$q->execute([$id]);$old=$q->fetchColumn();if(!is_string($old))json_response(['error'=>'Matéria não encontrada.'],404);}
  $created=[];$result=[];$status=200;
  try{$html=build_article_blocks($old,$created);$result=['html'=>localize_html(original_article_html($html))];}
  catch(InvalidArgumentException $ex){$result=['error'=>$ex->getMessage()];$status=422;}
  finally{foreach($created as $f)@unlink($f);}
  json_response($result,$status);
 }
}
