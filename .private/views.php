<?php
declare(strict_types=1);
function blog_canonical(string $path=''): string {
 $url=origin();
 $host=(string)parse_url($url,PHP_URL_HOST);
 $scheme=(string)parse_url($url,PHP_URL_SCHEME);
 if ($host==='blog.escolajovensdenegocios.com') $url=$scheme.'://escolajovensdenegocios.com';
 return $url.'/blog/'.ltrim($path,'/');
}

const ARROW='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>';
function document(string $title,string $content,string $description='',string $canonical='',string $extra='',?array $meta=null): string {
 $chrome=json_decode(file_get_contents(__DIR__.'/data/chrome.json'),true,512,JSON_THROW_ON_ERROR);
 ob_start(); ?>
<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=e($title)?> — Escola Jovens de Negócios</title><meta name="description" content="<?=e($description)?>"><meta name="theme-color" content="#061A17">
<link rel="canonical" href="<?=e($canonical ?: origin().'/blog/')?>">
<link rel="icon" type="image/x-icon" href="/favicon.ico?v=4"><link rel="icon" type="image/png" sizes="32x32" href="/assets/ejn-icon-32.png?v=4"><link rel="icon" type="image/png" sizes="192x192" href="/assets/ejn-icon-192.png?v=4"><link rel="apple-touch-icon" sizes="180x180" href="/assets/ejn-icon-180.png?v=4">
<link rel="preload" href="/assets/Poppins-Regular.woff2" as="font" type="font/woff2" crossorigin><link rel="preload" href="/assets/Poppins-ExtraBold.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/tokens.css?v=2"><link rel="stylesheet" href="/blog.css?v=13"><script src="/readers.js?v=3" defer></script><script src="/privacy.js?v=1" defer></script>
<?php if($meta): ?><meta property="og:type" content="<?=isset($meta['published'])?'article':'website'?>"><meta property="og:locale"  content="pt_BR"><meta property="og:site_name" content="Escola Jovens de Negócios"><meta property="og:title" content="<?=e($title)?>"><meta property="og:description" content="<?=e($description)?>"><meta property="og:url" content="<?=e($canonical)?>"><meta property="og:image" content="<?=e($meta['image'])?>"><?php if (str_contains($meta['image'],'/og/')): ?><meta property="og:image:type" content="image/jpeg"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><?php endif ?><meta property="og:image:alt" content="<?=e($title)?>"><?php if (isset($meta['published'])): ?><meta property="article:published_time" content="<?=e($meta['published'])?>">
<script type="application/ld+json"><?=json_encode([
 '@context'=>'https://schema.org','@type'=>'BlogPosting','mainEntityOfPage'=>$canonical,
 'headline'=>$title,'description'=>$description,'image'=>[$meta['image']],
 'datePublished'=>$meta['published'],'inLanguage'=>'pt-BR',
 'publisher'=>['@type'=>'Organization','name'=>'Instituto Escola Jovens de Negócios'],
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE)?></script><?php endif ?><meta name="twitter:card" content="summary_large_image"><meta name="twitter:title" content="<?=e($title)?>"><meta name="twitter:description" content="<?=e($description)?>"><meta name="twitter:image" content="<?=e($meta['image'])?>"><?php endif ?>
<?=$extra?><script>window.IEJN_BASE_PATH=<?=json_encode(mount_path(),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;</script><script>document.documentElement.classList.add('js')</script><script src="/app.js?v=4" defer></script></head><body class="ejn-blog"><?=$chrome['header']?><?=$content?><?=r_privacy_modal()?><div class="r-footer-privacy"><a href="/leitores/privacidade/" data-privacy-open>Política de privacidade do blog</a></div><?=$chrome['footer']?></body></html>
<?php return localize_html(ob_get_clean());
}
function post_card(array $p,int $i=0,bool $loaded=true,bool $matched=true): string {
 $cat=category($p);$search=normalize($p['title'].' '.$p['excerpt'].' '.text_plain($p['content']));$url='/'.$p['slug'].'/';
 ob_start(); ?>
<article class="card<?=$loaded?' loaded':''?>" data-index="<?=$i?>" data-category="<?=$cat?>" data-date="<?=e($p['date'])?>" data-published="<?=pubtime($p)*1000?>" data-search="<?=e($search)?>"<?=$matched?'':' hidden'?>>
<a class="card-image" href="<?=e($url)?>" tabindex="-1" aria-hidden="true"><img src="<?=e($p['image'])?>" alt="" width="768" height="576" loading="<?=$loaded?'eager':'lazy'?>" decoding="async"></a>
<div class="card-content"><span class="badge card-category"><?=e(categories()[$cat]['label'])?></span><h3 class="card-title"><a href="<?=e($url)?>"><?=e($p['title'])?></a></h3>
<p class="card-excerpt"><?=e(summary($p))?></p>
<div class="card-meta"><time datetime="<?=e($p['date'])?>"><?=implode('/',array_reverse(explode('-',$p['date'])))?></time><span aria-hidden="true">·</span><span><?=minutes($p['content'])?> min de leitura</span></div>
<a class="read-more" href="<?=e($url)?>" aria-label="Leia mais: <?=e($p['title'])?>">Leia mais <span><?=ARROW?></span></a></div></article>
<?php return ob_get_clean(); }
function listing(array $posts): string {
 $get=fn(string $key):string=>is_string($_GET[$key] ?? null)?trim($_GET[$key]):'';
 $q=mb_substr($get('q'),0,120);$cat=isset(categories()[$get('categoria')])?$get('categoria'):'';
 $from=$get('de');$to=$get('ate');$error='';
 if (($from!==''&&!valid_date($from)) || ($to!==''&&!valid_date($to))) {$error='Informe datas válidas.';$from=valid_date($from)?$from:'';$to=valid_date($to)?$to:'';}
 elseif ($from!=='' && $to!=='' && $from>$to) $error='A data final deve ser igual ou posterior à inicial.';
 $match=function(array $p,string $selected='') use($q,$from,$to,$error):bool {
  return !$error && (!$selected||category($p)===$selected) && str_contains(normalize($p['title'].' '.$p['excerpt'].' '.text_plain($p['content'])),normalize($q)) && (!$from||$p['date']>=$from) && (!$to||$p['date']<=$to);
 };
 usort($posts,fn($a,$b)=>pubtime($b)<=>pubtime($a) ?: strnatcmp((string)$b['id'],(string)$a['id']));
 $keys=array_keys(categories());$latest=array_fill_keys($keys,0);
 foreach($posts as $p) if($match($p)) $latest[category($p)]=max($latest[category($p)],pubtime($p));
 usort($keys,fn($a,$b)=>$latest[$b]<=>$latest[$a] ?: array_search($a,array_keys(categories()))<=>array_search($b,array_keys(categories())));
 $ordered=[];foreach($keys as $key) foreach($posts as $p) if(category($p)===$key) $ordered[]=$p;
 $results=array_values(array_filter($ordered,fn($p)=>$match($p,$cat)));$initial=array_column(array_slice($results,0,3),'id');$n=count($results);
 $count=fn(string $key):int=>count(array_filter($posts,fn($p)=>$match($p,$key)));
 $href=function(string $key) use($q,$from,$to):string {$params=array_filter(['q'=>$q,'categoria'=>$key,'de'=>$from,'ate'=>$to],fn($v)=>$v!=='');return '/blog/'.($params?'?'.http_build_query($params):'');};
 $description='Aqui você encontra histórias de alunos, conteúdos relacionados a empreendedorismo e muito mais.';
 ob_start(); ?>
<main id="content"><?=readers_signup()?>
<section class="shell blog-discovery" aria-labelledby="discovery-title"><h2 id="discovery-title" class="faixa-titulo"><span>Encontre uma publicação</span></h2><div class="discovery-controls"><form id="blog-search-form" class="blog-search" role="search" action="/blog/" method="get">
<div class="search-field"><label for="blog-query">Buscar por tema, pessoa ou assunto</label><div class="search-input"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg><input id="blog-query" name="q" type="search" maxlength="120" value="<?=e($q)?>" placeholder="Busque um tema ou uma pessoa…" autocomplete="off"></div></div><input name="categoria" id="active-category" type="hidden" value="<?=$cat?>">
<fieldset class="date-filters">
 <legend class="sr-only">Data de publicação</legend>
 <?php foreach (['from'=>['Publicado a partir de','de',$from],'to'=>['Publicado até','ate',$to]] as $id=>[$label,$name,$value]): ?>
 <div class="date-field">
  <label for="date-<?=$id?>"><?=$label?></label>
  <div class="date-control" data-empty="<?=$value===''?'true':'false'?>">
   <input type="date" id="date-<?=$id?>" name="<?=$name?>" form="blog-search-form" value="<?=e($value)?>" aria-describedby="date-filter-error">
   <span class="date-placeholder" aria-hidden="true">dd/mm/aaaa</span>
  </div>
 </div>
 <?php endforeach ?>
</fieldset><button type="submit" class="btn btn--escuro search-submit">Buscar <?=ARROW?></button></form></div>
<p id="date-filter-error" class="date-error" role="status"<?=$error?'':' hidden'?>><?=e($error)?></p>
<h3 id="category-heading" class="discovery-label">Categorias</h3>
<div class="category-filters" role="group" aria-labelledby="category-heading"><?php foreach([''=>'Todos']+array_map(fn($c)=>$c['label'],categories()) as $key=>$label): ?><a class="category-filter<?=$cat===$key?' active':''?>" href="<?=e($href($key))?>" data-filter="<?=e($key)?>"<?=$cat===$key?' aria-current="true"':''?>><?=e($label)?> <span data-filter-count><?=$count($key)?></span></a><?php endforeach ?></div>
<div class="search-feedback"><p id="search-summary" role="status" aria-live="polite"><?=$n?> <?=$n===1?'publicação':'publicações'?> para explorar</p><a class="clear-filters" id="reset-filters" href="/blog/"<?=$q||$cat||$from||$to||$error?'':' hidden'?>>Limpar filtros</a></div></section>
<?=podjovens_highlight('strip')?>
<section class="shell feed" id="publicacoes" aria-label="Publicações do blog" data-query="<?=e($q)?>" data-selected-category="<?=$cat?>" data-date-from="<?=$from?>" data-date-to="<?=$to?>">
<?php foreach($keys as $key): $group=array_values(array_filter($posts,fn($p)=>category($p)===$key));if(!$group)continue;$matching=array_filter($group,fn($p)=>$match($p,$cat));$visible=count(array_filter($matching,fn($p)=>in_array($p['id'],$initial,true)))>0; ?>
<section class="post-section<?=$visible?' section-visible':''?>" data-section="<?=e($key)?>" data-section-order="<?=array_search($key,array_keys(categories()))?>" aria-labelledby="section-<?=e($key)?>"<?=$matching?'':' hidden'?>><header class="section-heading"><div><h2 id="section-<?=e($key)?>" class="faixa-titulo"><span><?=e(categories()[$key]['label'])?></span></h2><p><?=e(categories()[$key]['description'])?></p></div><span class="section-count" data-section-count><?=count($matching)?> publicações</span></header><div class="blog-grid"><?php foreach($group as $i=>$p) echo post_card($p,$i,in_array($p['id'],$initial,true),$match($p,$cat)); ?></div></section>
<?php endforeach ?>
<div id="empty-results" class="empty-results"<?=$n?' hidden':''?>><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5M8 10.5h5"/></svg><h2>Nenhuma publicação <span class="destaque-manuscrito">por aqui</span></h2><p>Tente outro termo ou explore as outras categorias.</p><a href="/blog/" class="btn btn--secundario clear-filters">Limpar busca e filtros</a></div>
<div class="feed-tail"<?=$n?'':' hidden'?>><div class="feed-progress"><span class="progress-line"></span><span id="post-count"><?=str_pad((string)min(3,$n),2,'0',STR_PAD_LEFT)?> / <?=str_pad((string)$n,2,'0',STR_PAD_LEFT)?></span><span class="progress-line"></span></div><div id="load-trigger"><button id="load-more" class="btn btn--secundario load-more"<?=$n<=3?' hidden':''?>>Ver mais publicações <span aria-hidden="true">↓</span></button><p id="feed-status" class="feed-status" role="status" aria-live="polite"></p></div></div></section></main>
<?php return document('Blog',ob_get_clean(),$description,blog_canonical(),'', ['image'=>blog_canonical('assets/og-blog.jpg?v=2')]); }
function sharing(array $p,string $place): string {
 $url=blog_canonical($p['slug'].'/');$call=$p['title']."\n\n".summary($p)."\n\n".$url;ob_start(); ?>
<div class="share-block" aria-label="Compartilhar publicação"><span>Leve esta história mais longe</span><div class="share-actions"><?=function_exists('like_button')?like_button($p):''?><a href="https://wa.me/?text=<?=rawurlencode($call)?>" target="_blank" rel="noopener noreferrer" class="share-button">WhatsApp</a><a href="https://www.linkedin.com/sharing/share-offsite/?url=<?=rawurlencode($url)?>" target="_blank" rel="noopener noreferrer" class="share-button">LinkedIn</a><button type="button" class="share-button" data-share-card="story">Instagram</button><button type="button" class="share-button copy-link" data-share-url="<?=e($url)?>" aria-describedby="share-status-<?=$place?>"><span>Copiar link</span></button><button type="button" class="share-button" data-share-card="feed">Cards e chamada</button><?php if (stripos($p['content'],'<img')!==false): ?><button type="button" class="share-button" data-share-card="carousel">Carrossel de imagens</button><?php endif ?></div><span id="share-status-<?=$place?>" class="share-status" role="status" aria-live="polite"></span></div>
<?php return ob_get_clean(); }
// Destaque do PodJovens (podcast oficial do EJN). Só marcação: link para o canal no YouTube.
function podjovens_highlight(string $variant='strip'): string {
 $url='https://www.youtube.com/@podjovens.oficial';
 $mic='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3M8 21h8"/></svg>';
 $id='podjovens-'.$variant;
 if ($variant==='cta') return '<aside class="podjovens podjovens--cta" aria-labelledby="'.$id.'"><div class="podjovens-copy"><span class="badge badge--escuro">PodJovens</span><h2 id="'.$id.'">Tem história que merece ser <span class="destaque-manuscrito">ouvida</span></h2><p>O podcast oficial do Instituto Escola Jovens de Negócios conversa com quem está empreendendo, estudando e fazendo acontecer.</p></div><a class="btn btn--destaque" href="'.$url.'" target="_blank" rel="noopener noreferrer">'.$mic.'Ouvir o PodJovens</a></aside>';
 // Faixa da listagem: o título "Ouça o PodJovens" e o link para a categoria deixam claro que a faixa é o podcast
 // no YouTube e que a seção "PodJovens" mais abaixo reúne os posts do blog sobre ele.
 $category='';foreach(categories() as $slug=>$c) if(normalize($c['label'])==='podjovens'){$category=(string)$slug;break;}
 $posts=$category!==''?'<a class="podjovens-link" href="/blog/?categoria='.e($category).'#publicacoes">Ver posts do PodJovens no blog</a>':'';
 return '<section class="shell podjovens podjovens--strip" aria-labelledby="'.$id.'"><span class="podjovens-icon">'.$mic.'</span><div class="podjovens-copy"><p class="podjovens-kicker">Podcast oficial do EJN · no YouTube</p><h2 id="'.$id.'">Ouça o Pod<span class="destaque-manuscrito">Jovens</span></h2><p>Histórias reais de jovens que decidiram empreender, contadas por quem viveu.</p></div><div class="podjovens-actions"><a class="btn btn--destaque" href="'.$url.'" target="_blank" rel="noopener noreferrer">Assistir no YouTube '.ARROW.'</a>'.$posts.'</div></section>';
}
function article(array $p,array $posts): string {
 $cat=category($p);$related=array_values(array_filter($posts,fn($other)=>$other['id']!==$p['id']));
 usort($related,fn($a,$b)=>(int)(category($b)===$cat)<=>(int)(category($a)===$cat) ?: pubtime($b)<=>pubtime($a));
 $settings=json_decode(file_get_contents(__DIR__.'/data/site-settings.json'),true);$support=$settings['catarseUrl'];
 ob_start(); ?>
<div class="reading-progress" aria-hidden="true"><span></span></div><main id="content" class="article-main"><div class="shell"><a href="/blog/" class="back-link">← Voltar para o blog</a><article class="full-article"><header class="article-header"><a class="badge article-category" href="/blog/?categoria=<?=$cat?>"><?=e(categories()[$cat]['label'])?></a><h1><?=e($p['title'])?></h1><?php if (str_starts_with($p['content'],'<!--IEJN-BLOCKS:') && $p['excerpt']!==''): ?><p class="article-deck"><?=e($p['excerpt'])?></p><?php endif ?><div class="article-meta"><span>Publicação do IEJN</span><span aria-hidden="true">·</span><time datetime="<?=$p['date']?>"><?=implode('/',array_reverse(explode('-',$p['date'])))?></time><span aria-hidden="true">·</span><span><?=minutes($p['content'])?> min de leitura</span></div></header><figure class="article-hero-frame"><img class="article-hero" src="<?=e($p['image'])?>" alt="<?=e($p['alt'])?>" width="1100" height="680"></figure><div class="reading-column"><?=sharing($p,'top')?><div class="article-body"><?=$p['content']?></div><div class="article-end"><?=readers_signup(true)?><?=sharing($p,'bottom')?><a href="/blog/" class="back-link">← Explorar outras publicações</a></div></div></article>
<?=podjovens_highlight('cta')?>
<aside class="support-cta" aria-labelledby="support-title"><div><span class="eyebrow">Faça parte dessa transformação</span><h2 id="support-title"><?=$cat==='historias-de-transformacao'?'Ajude a transformar outras histórias.':'Sua empresa também pode apoiar.'?></h2><p>Apoie o IEJN e ajude a ampliar as oportunidades de formação e desenvolvimento para jovens.</p></div><div class="support-action"><a class="btn btn--escuro" href="<?=e($support)?>" target="_blank" rel="noopener noreferrer">Apoiar pelo Catarse <?=ARROW?></a></div></aside>
<section class="related" aria-labelledby="related-title"><h2 id="related-title" class="faixa-titulo"><span>Continue a leitura</span></h2><div class="blog-grid"><?php foreach(array_slice($related,0,3) as $i=>$other)echo post_card($other,$i); ?></div></section></div></main>
<?php return document($p['title'],ob_get_clean(),mb_substr(summary($p),0,160),blog_canonical($p['slug'].'/'),editorial_scripts().'<script src="/likes.js?v=2" defer></script><script type="application/json" id="article-share-data">'.json_encode(editorial_post_data($p),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE).'</script>', ['image'=>og_image_url($p),'published'=>$p['createdAt']]); }
function admin_navigation(string $current): string {
 ob_start(); ?>
<nav class="admin-nav" aria-label="Administração do blog">
 <?php foreach (['criar'=>'Nova publicação','gerenciar'=>'Gerenciar posts e categorias','gerenciar/leitores'=>'Leitores e distribuição'] as $route=>$label): ?>
  <a href="/blog/<?=$route?>/"<?=$route===$current?' aria-current="page"':''?>><?=e($label)?></a>
 <?php endforeach ?>
</nav>
<?php return ob_get_clean();
}
function admin_logout(): string {
 return '<form class="logout-form" method="post" action="/sair/">'.csrf_input().'<button class="cancel-link" type="submit">Sair da administração</button></form>';
}
function creator(): string {
 ob_start(); ?>
<main id="content" class="create-main"><div class="shell">
<div class="admin-toolbar"><a href="/blog/" class="back-link">← Voltar para o blog</a><?=admin_navigation('criar')?></div>
<header class="create-heading admin-heading"><p class="admin-kicker"><span class="badge">Administração</span></p><h1>Nova publicação</h1><p>Preencha os campos e monte o corpo do artigo. Salve como rascunho, publique agora ou agende. Campos com * são obrigatórios para publicar.</p></header>
<form id="create-post" class="create-form" action="/api/posts" method="post" enctype="multipart/form-data"><?=csrf_input()?><input type="hidden" name="submissionId" value="<?=bin2hex(random_bytes(16))?>">
<div class="admin-field-grid"><div class="field"><label for="titulo">Título *</label><input id="titulo" name="titulo" placeholder="Título da publicação" required maxlength="180" autocomplete="off"></div><div class="field"><label for="subtitulo">Subtítulo</label><input id="subtitulo" name="subtitulo" placeholder="Subtítulo opcional" maxlength="300" autocomplete="off"></div>
<div class="field"><label for="categoria">Categoria *</label><select id="categoria" name="categoria" required><option value="" disabled selected>Selecione a seção do blog</option><?php foreach(categories() as $id=>$c): ?><option value="<?=e($id)?>"><?=e($c['label'])?></option><?php endforeach ?></select></div></div>
<?=blocks_editor()?>
<?=function_exists('like_icon_picker')&&likes_schema_ready()?like_icon_picker():''?>
<div class="field"><label for="foto">Foto *</label><input id="foto" name="foto" type="file" accept="image/jpeg,image/png,image/webp,image/gif" required aria-describedby="photo-help"><small id="photo-help">JPG, PNG, WebP ou GIF. Limite de 3 MB. Obrigatória para publicar; o rascunho pode ser salvo sem foto.</small><div id="photo-preview" class="photo-preview" hidden><img alt="Prévia da foto selecionada"><span id="photo-name"></span><button type="button" id="remove-photo">Remover foto</button></div></div>
<?=publication_fieldset()?>
<div id="form-feedback" class="form-feedback" role="status" aria-live="polite" tabindex="-1"></div><div class="form-actions"><a href="/blog/" class="cancel-link">Voltar ao blog</a><button class="donate form-submit" type="submit"><span id="submit-label">Salvar rascunho</span><?=ARROW?></button></div><p class="publish-note" data-publish-note>O post fica só no painel até você publicar.</p></form>
<?=admin_logout()?></div></main>
<?php return document('Criar Post (Blog)',ob_get_clean(),'Crie uma publicação para o blog do IEJN.',origin().'/blog/criar/','<meta name="robots" content="noindex,nofollow"><link rel="stylesheet" href="/admin.css?v=5">'.editorial_scripts(true).'<script src="/video-embed.js?v=2" defer></script><script src="/blocks.js?v=4" defer></script><script src="/publish.js?v=1" defer></script><script src="/create.js?v=7" defer></script>'); }
function auth_page(string $title,string $description,string $form,string $error=''): string {
 $content='<main id="content" class="create-main auth-main"><div class="shell"><a href="/blog/" class="back-link">← Voltar para o blog</a><header class="create-heading admin-heading"><p class="admin-kicker"><span class="badge">Blog EJN</span></p><h1>'.e($title).'</h1><p>'.e($description).'</p></header><section class="editor-signin" aria-label="Formulário de acesso">'.($error?'<p role="alert" class="form-feedback error">'.e($error).'</p>':'').$form.'</section></div></main>';
 return document($title,$content,$description,origin().'/entrar/','<meta name="robots" content="noindex,nofollow"><link rel="stylesheet" href="/admin.css?v=5">');
}
// ---------- Rascunhos e agendamento (painel) ----------
function br_datetime(string $iso,bool $withTime=true): string {
 try {$d=(new DateTimeImmutable($iso))->setTimezone(new DateTimeZone('America/Sao_Paulo'));}
 catch (Exception) {return '';}
 return $withTime ? $d->format('d/m/Y \à\s H:i') : $d->format('d/m/Y');
}
function status_badge(string $state): string {
 return '<span class="status-badge status-badge--'.e($state).'">'.e(POST_STATES[$state]['label'] ?? $state).'</span>';
}
/** Situação de envio automático da newsletter, para avisar com precisão no painel. */
function newsletter_auto_on(): bool {
 try {return function_exists('r_installed') && r_installed() && r_setting('automatic')==='1';}
 catch (Throwable) {return false;}
}
/** O post já foi visto pelo envio automático (e-mail enviado ou descartado antes da newsletter existir). */
function newsletter_already_sent(string $postId): bool {
 try {return function_exists('r_installed') && r_installed() && (bool)r_query('SELECT 1 FROM iejn_r_seen WHERE post_id=?',[$postId])->fetchColumn();}
 catch (Throwable) {return false;}
}
/**
 * Caixa "Publicação" usada em /criar/ e na edição: preparo (rascunho, em revisão, pronto),
 * publicar agora ou agendar (horário de Brasília). Em post no ar: manter ou tirar do ar.
 */
function publication_fieldset(?array $post=null,bool $submitted=false): string {
 $state=$post?post_state($post):'novo';
 $mail=newsletter_auto_on()?' Os assinantes recebem o e-mail automático alguns minutos depois.':' O envio automático da newsletter está desligado: nenhum e-mail sai sozinho.';
 $options=[];
 $prep=['preparo','Salvar em preparo','Fica só no painel, como rascunho, em revisão ou pronto. Ninguém vê no blog e nenhum e-mail é enviado.'];
 $now=['agora','Publicar agora','Entra no blog na hora.'.$mail];
 $schedule=['agendar','Agendar publicação','Fica escondido até a data e a hora marcadas (horário de Brasília) e entra no ar sozinho.'.$mail];
 if ($state==='publicado') $options=[['manter','Manter publicado','O post continua no ar com a data de publicação atual.'],['preparo','Tirar do ar e voltar para preparo','Some do blog, da busca e do sitemap até ser publicado de novo. Quem já recebeu o e-mail não recebe outro.']];
 elseif ($state==='agendado') $options=[['agendar','Manter agendado','Altere a data ou a hora se quiser. O post segue escondido até lá.'.$mail],$now,['preparo','Cancelar o agendamento e voltar para preparo','O post não entra no ar sozinho.']];
 else $options=[$prep,$now,$schedule];
 $default=['novo'=>'preparo','rascunho'=>'preparo','revisao'=>'preparo','pronto'=>'preparo','agendado'=>'agendar','publicado'=>'manter'][$state];
 $choice=$submitted?input('publicacao',16):$default;if(!in_array($choice,array_column($options,0),true))$choice=$default;
 $stage=$submitted?input('etapa',16):((string)($post['status'] ?? 'rascunho'));if(!in_array($stage,POST_PREPARING_STATES,true))$stage='rascunho';
 $when=$submitted?input('agendar_em',16):($state==='agendado'?(new DateTimeImmutable($post['createdAt']))->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('Y-m-d\TH:i'):'');
 $min=(new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo')))->modify('+2 minutes')->format('Y-m-d\TH:i');
 $notes=$submitted?input('observacoes',2000):(string)($post['notes'] ?? '');
 $detail=match($state){
  'novo'=>'Novo post. Escolha abaixo se ele fica em preparo, entra no ar agora ou é agendado.',
  'agendado'=>'Entra no ar em '.br_datetime($post['createdAt']).' (horário de Brasília).',
  'publicado'=>'No ar desde '.br_datetime($post['createdAt']).'.',
  default=>'Não aparece no blog. '.POST_STATES[$state]['description'],
 };
 ob_start(); ?>
<fieldset class="publish-box" data-publish-box data-state="<?=e($state)?>">
 <legend>Publicação</legend>
 <p class="publish-state"><?php if($state!=='novo'): ?><span>Situação atual:</span> <?=status_badge($state)?> <?php endif ?><span class="publish-state-detail"><?=e($detail)?></span></p>
 <div class="publish-options" role="radiogroup" aria-label="O que fazer ao salvar">
 <?php foreach($options as [$value,$label,$help]): ?>
  <label class="publish-option"><input type="radio" name="publicacao" value="<?=e($value)?>"<?=$choice===$value?' checked':''?>><span><strong><?=e($label)?></strong><small><?=e($help)?></small></span></label>
  <?php if($value==='preparo' && $state!=='publicado'): ?>
  <div class="publish-extra" data-publish-extra="preparo"><label for="etapa">Etapa</label><select id="etapa" name="etapa"><?php foreach(POST_PREPARING_STATES as $s): ?><option value="<?=$s?>"<?=$stage===$s?' selected':''?>><?=e(POST_STATES[$s]['label'])?> — <?=e(POST_STATES[$s]['description'])?></option><?php endforeach ?></select></div>
  <?php elseif($value==='preparo'): ?><input type="hidden" name="etapa" value="rascunho">
  <?php elseif($value==='agendar'): ?>
  <div class="publish-extra" data-publish-extra="agendar"><label for="agendar_em">Data e hora (horário de Brasília)</label><input id="agendar_em" type="datetime-local" name="agendar_em" value="<?=e($when)?>" min="<?=e($min)?>" step="60"><small>Ex.: 15/12/2026 às 09:00. O blog confere a fila a cada poucos minutos para enviar a newsletter.</small></div>
  <?php endif ?>
 <?php endforeach ?>
 </div>
 <?php if($post && in_array($state,POST_PREPARING_STATES,true) && ($issues=post_publish_issues($post))): ?>
 <div class="publish-issues" role="note"><strong>Antes de publicar, falta:</strong><ul><?php foreach($issues as $issue): ?><li><?=e($issue)?></li><?php endforeach ?></ul></div>
 <?php endif ?>
 <div class="field publish-notes"><label for="observacoes">Observações internas <small>(não aparecem no blog)</small></label><textarea id="observacoes" name="observacoes" rows="2" maxlength="2000" placeholder="Ex.: conferir os números com a coordenação antes de publicar."><?=e($notes)?></textarea></div>
</fieldset>
<?php return ob_get_clean();
}
/** Prévia de rascunho ou post agendado: só para a administração, sem indexação nem métricas. */
function post_preview(array $p,array $posts): string {
 $state=post_state($p);
 $when=$state==='agendado'?' Entra no ar em '.br_datetime($p['createdAt']).' (horário de Brasília).':' Ainda não está no blog.';
 $banner='<div class="preview-banner" role="status"><div class="shell"><p>'.status_badge($state).' <strong>Prévia.</strong> Só a administração vê esta página.'.e($when).'</p><a class="btn btn--pequeno btn--escuro" href="'.MANAGE_URL.'?editar='.rawurlencode((string)$p['id']).'">Editar e publicar</a></div></div>';
 if ($p['image']==='') $p['image']='/assets/og-blog.jpg';
 $p['_preview']=true;
 $html=article($p,$posts);
 $html=preg_replace('~<main id="content" class="article-main">~',$banner.'$0',$html,1) ?? $html;
 return str_replace('</head>','<meta name="robots" content="noindex,nofollow"><link rel="stylesheet" href="/admin.css?v=5"></head>',$html);
}
