<?php
declare(strict_types=1);
// Estrutura editável no próprio conteúdo: não requer migração nem altera posts antigos.
function article_blocks(string $html): array {
 if (preg_match('~^<!--IEJN-BLOCKS:([A-Za-z0-9+/=]+)-->~',$html,$m)) {
  $data=json_decode(base64_decode($m[1],true) ?: '',true);
  if (is_array($data) && ($data['v'] ?? null)===1 && is_array($data['blocks'] ?? null)) return $data['blocks'] ?: [['type'=>'text','text'=>'']];
 }
 return $html!=='' ? [['type'=>'legacy','text'=>'Conteúdo original preservado']] : [['type'=>'text','text'=>'']];
}
function original_article_html(string $html): string {
 return preg_replace('~^<!--IEJN-BLOCKS:[A-Za-z0-9+/=]+-->~','',$html) ?? $html;
}
function blocks_editor(string $content='',bool $submitted=false): string {
 $blocks=article_blocks($content);
 if ($submitted) { $draft=json_decode(input('blocks',500000),true);if(is_array($draft) && array_is_list($draft) && count($draft)<=80) $blocks=$draft; }
 return '<section class="block-editor" data-block-editor><div class="editor-heading"><h2>Corpo do artigo</h2><p>Escreva e formate sua matéria. Use as setas para organizar os blocos. Para o vídeo principal, escolha Vídeo incorporado; os Shorts ficam na seção abaixo.</p></div><input type="hidden" name="blocks" value=""><script type="application/json" class="blocks-data">'.json_encode($blocks,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE).'</script><noscript>Ative o JavaScript para usar o editor de conteúdo.</noscript><div class="block-list"></div><div class="block-tools" aria-label="Adicionar conteúdo"></div><p class="editor-help">Imagens: até 3 MB. Vídeos MP4/WebM: até 30 MB. Áudios MP3, OGG ou WAV: até 10 MB. Envio total: até 60 MB. Para vídeos maiores, use YouTube ou Vimeo.</p><button type="button" class="management-button preview-toggle" aria-expanded="false">Prévia do conteúdo</button><div class="editor-preview article-body" hidden></div><p class="editor-status" role="status" aria-live="polite"></p></section>';
}
function block_url(string $url): string {
 $p=parse_url($url);
 if (strlen($url)>2000 || !$p || !in_array(strtolower($p['scheme'] ?? ''),['https','http'],true) || empty($p['host']) || isset($p['user']) || isset($p['pass']) || preg_match('/[\x00-\x20\x7f]/',$url)) throw new InvalidArgumentException('Informe um link completo, começando com https://.');
 return $url;
}
function block_embed(string $input): string {
 $url=trim($input);
 if (strlen($url)>12000) throw new InvalidArgumentException('O código do vídeo é muito longo. Cole apenas o iframe ou o link.');
 if (str_starts_with($url,'<')) {
  // Nunca publica HTML recebido: extrai somente src e recria um player permitido.
  if (!preg_match('~^<iframe\b([^>]*)>\s*</iframe>\s*$~isD',$url,$frame) || preg_match_all('~(?:^|\s)src\s*=\s*(["\x27])(.*?)\1~is',$frame[1],$sources)!==1) throw new InvalidArgumentException('Cole somente o código iframe do YouTube ou Vimeo, ou o link do vídeo.');
  $url=html_entity_decode($sources[2][0],ENT_QUOTES|ENT_HTML5,'UTF-8');
 }
 $p=parse_url(block_url($url));$host=strtolower($p['host']);$path=rtrim($p['path'] ?? '','/');
 if (isset($p['port']) && (int)$p['port']!==443) throw new InvalidArgumentException('Use o endereço HTTPS padrão do vídeo.');
 parse_str($p['query'] ?? '',$q);
 if (in_array($host,['youtube.com','www.youtube.com','m.youtube.com','youtu.be','youtube-nocookie.com','www.youtube-nocookie.com'],true)) {
  $id=$host==='youtu.be'?trim($path,'/'):($path==='/watch'?($q['v'] ?? ''):(preg_match('~^/(?:shorts|embed|live)/([A-Za-z0-9_-]+)$~D',$path,$m)?$m[1]:''));
  if (is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/D',$id)) {
   $start=$q['start'] ?? $q['t'] ?? '';$seconds=0;
   if(is_string($start) && preg_match('/^([0-9]{1,7})s?$/D',$start,$m)) $seconds=(int)$m[1];
   elseif(is_string($start) && preg_match('/^(?:([0-9]{1,3})h)?(?:([0-9]{1,3})m)?(?:([0-9]{1,3})s)?$/D',$start,$m)) $seconds=(int)($m[1] ?? 0)*3600+(int)($m[2] ?? 0)*60+(int)($m[3] ?? 0);
   return 'https://www.youtube-nocookie.com/embed/'.$id.($seconds>0?'?start='.$seconds:'');
  }
 }
 if (in_array($host,['vimeo.com','www.vimeo.com','player.vimeo.com'],true) && preg_match('~^/(?:video/)?([0-9]{1,20})(?:/([A-Za-z0-9]{6,64}))?$~D',$path,$m)) {
  $hash=$q['h'] ?? $m[2] ?? '';
  if(!is_string($hash) || ($hash!=='' && !preg_match('/^[A-Za-z0-9]{6,64}$/D',$hash))) throw new InvalidArgumentException('O código de privacidade do vídeo Vimeo é inválido.');
  return 'https://player.vimeo.com/video/'.$m[1].($hash!==''?'?h='.$hash:'');
 }
 throw new InvalidArgumentException('Vídeo não reconhecido. Cole o link ou o iframe de um vídeo do YouTube ou Vimeo.');
}
function block_embed_html(string $source,string $title,string $caption): string {
 $src=block_embed($source);
 $watch=str_contains($src,'youtube-nocookie.com')?str_replace('https://www.youtube-nocookie.com/embed/','https://www.youtube.com/watch?v=',$src):$src;
 if (str_contains($watch,'watch?v=') && str_contains($watch,'?start=')) $watch=str_replace('?start=','&t=',$watch);
 return '<figure class="article-media"><div class="article-embed"><iframe src="'.e($src).'" title="'.e($title ?: 'Vídeo do artigo').'" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" allow="accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen></iframe></div>'.($caption!==''?'<figcaption>'.e($caption).'</figcaption>':'').'<p class="video-fallback"><a href="'.e($watch).'" target="_blank" rel="noopener noreferrer">Abrir vídeo na plataforma original <span aria-hidden="true">↗</span><span class="sr-only"> (abre em nova aba)</span></a></p></figure>';
}
function store_block_file(array $file,string $type): array {
 if ($type==='image') return store_cover($file);
 $limit=$type==='video'?30:10;
 if (($file['error'] ?? -1)!==UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) throw new InvalidArgumentException('Selecione novamente o arquivo de '.$type.'.');
 $tmp=$file['tmp_name'];$size=filesize($tmp);
 $types=$type==='video'?['video/mp4'=>'mp4','video/webm'=>'webm']:['audio/mpeg'=>'mp3','audio/ogg'=>'ogg','application/ogg'=>'ogg','audio/wav'=>'wav','audio/x-wav'=>'wav','audio/vnd.wave'=>'wav'];
 $mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
 if (!$size || $size>$limit*1024*1024 || !isset($types[$mime])) throw new InvalidArgumentException('Arquivo incompatível ou maior que '.$limit.' MB. Use os formatos indicados no editor.');
 $key=bin2hex(random_bytes(16)).'.'.$types[$mime];$target=__DIR__.'/uploads/'.$key;
 if (!move_uploaded_file($tmp,$target)) throw new RuntimeException('UPLOAD_WRITE_FAILED');
 chmod($target,0640);return [$key,$target];
}
function build_article_blocks(?string $old,array &$created,bool $allowEmpty=false): string {
 $raw=input('blocks',500000);
 try {$blocks=json_decode($raw,true,32,JSON_THROW_ON_ERROR);} catch (Throwable) {throw new InvalidArgumentException('O conteúdo do editor é inválido. Confira os blocos.');}
 if (!is_array($blocks) || !array_is_list($blocks) || (!$blocks && !$allowEmpty) || count($blocks)>80) throw new InvalidArgumentException('Use entre 1 e 80 blocos no artigo.');
 $oldBlocks=$old!==null?article_blocks($old):[];$existing=[];
 foreach ($oldBlocks as $b) if (isset($b['src'],$b['type'])) $existing[$b['type'].'|'.$b['src']]=true;
 $clean=[];$html='';$length=0;$legacyUsed=false;$shortsUsed=false;
 foreach ($blocks as $b) {
  if (!is_array($b)) throw new InvalidArgumentException('Bloco inválido.');
  $type=$b['type'] ?? '';$text=is_string($b['text'] ?? null)?trim($b['text']):'';
  $caption=is_string($b['caption'] ?? null)?trim($b['caption']):'';
  $alt=is_string($b['alt'] ?? null)?trim($b['alt']):'';
  $length+=mb_strlen($text)+mb_strlen($caption)+mb_strlen($alt);
  if ($length>100000 || mb_strlen($caption)>500 || mb_strlen($alt)>300) throw new InvalidArgumentException('Respeite o limite de 100.000 caracteres; legendas até 500 e descrições até 300.');
  $item=['type'=>$type];
  if ($type==='richtext') {
   $raw=is_string($b['html'] ?? null)?$b['html']:'';$safe=editorial_html($raw);
   $length+=mb_strlen(text_plain($safe));if($length>100000)throw new InvalidArgumentException('O artigo deve ter até 100.000 caracteres.');
   if(text_plain($safe)===''&&!str_contains($safe,'<hr>'))continue;
   $item['html']=$safe;$html.=$safe;
  } elseif($type==='shorts') {
   if($shortsUsed)throw new InvalidArgumentException('Use somente uma seção de Shorts.');
   $shortsUsed=true;$item=editorial_shorts($b);if(!$item['items'])continue;$html.=editorial_shorts_html($item);
  } elseif (in_array($type,['text','heading','quote'],true)) {
   if ($text==='') continue;
   $item['text']=$text;
   $html.=$type==='text'?plain_html($text):($type==='heading'?'<h2>'.e($text).'</h2>':'<blockquote><p>'.nl2br(e($text),false).'</p></blockquote>');
  } elseif ($type==='legacy') {
   if ($old===null || $legacyUsed || !array_filter($oldBlocks,fn($v)=>($v['type'] ?? '')==='legacy')) throw new InvalidArgumentException('Bloco original inválido.');
   $legacyUsed=true;$legacyHtml=$old;foreach ($oldBlocks as $previous) if (($previous['type'] ?? '')==='legacy' && isset($previous['html'])) $legacyHtml=$previous['html'];$html.=$legacyHtml;$item['text']='Conteúdo original preservado';$item['html']=$legacyHtml;
  } elseif (in_array($type,['image','video','audio'],true)) {
   $upload=$b['upload'] ?? '';$src=$b['src'] ?? '';
   if (is_string($upload) && preg_match('/^block_[a-f0-9]{16}$/D',$upload)) {
    [$key,$target]=store_block_file($_FILES[$upload] ?? [],$type);$created[]=$target;$src='/media/'.$key;
   } elseif (!is_string($src) || !isset($existing[$type.'|'.$src])) throw new InvalidArgumentException('Selecione novamente os arquivos dos blocos antes de salvar.');
   if ($type==='image' && $alt==='') throw new InvalidArgumentException('Descreva cada imagem para leitores que usam recursos de acessibilidade.');
   $item+=['src'=>$src,'caption'=>$caption,'alt'=>$alt];
   $html.='<figure class="article-media">';
   if ($type==='image') $html.='<img src="'.e($src).'" alt="'.e($alt).'" loading="lazy" decoding="async">';
   else $html.='<'.$type.' controls preload="metadata"'.($type==='video'?' playsinline':'').' aria-label="'.e($caption ?: ($type==='video'?'Vídeo do artigo':'Áudio do artigo')).'"><source src="'.e($src).'"><a href="'.e($src).'">Abrir arquivo de mídia</a></'.$type.'>';
   $html.=($caption!==''?'<figcaption>'.e($caption).'</figcaption>':'').'</figure>';
  } elseif (in_array($type,['link','embed'],true)) {
   $rawUrl=is_string($b['url'] ?? null)?trim($b['url']):'';
   $url=$type==='embed'?block_embed($rawUrl):block_url($rawUrl);$item+=['url'=>$url,'text'=>$text,'caption'=>$caption];
   if ($type==='link') $html.='<p class="article-link"><a href="'.e($url).'" target="_blank" rel="noopener noreferrer">'.e($text ?: $url).'<span class="sr-only"> (abre em nova aba)</span></a></p>';
   else $html.=block_embed_html($url,$text,$caption);
  } else throw new InvalidArgumentException('Tipo de bloco desconhecido.');
  $clean[]=$item;
 }
 // Rascunho pode ser salvo ainda sem texto; publicar exige conteúdo.
 if (!$clean && !$allowEmpty) throw new InvalidArgumentException('Adicione conteúdo ao artigo.');
 // O comentário contém somente a estrutura validada; HTML é sempre gerado no servidor.
 return '<!--IEJN-BLOCKS:'.base64_encode(json_encode(['v'=>1,'blocks'=>$clean],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)).'-->'.$html;
}
