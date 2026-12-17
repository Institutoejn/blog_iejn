<?php
declare(strict_types=1);
ini_set('display_errors','0');ini_set('log_errors','1');
$GLOBALS['iejn_response_base']=ob_get_level();ob_start();
header('Content-Type: text/html; charset=utf-8');header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: SAMEORIGIN');header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
try {
 require __DIR__.'/.private/bootstrap.php';
 require __DIR__.'/.private/transport.php';
 require __DIR__.'/.private/blocks.php';
 require __DIR__.'/.private/editorial.php';
 require __DIR__.'/.private/readers.php';
 require __DIR__.'/.private/views.php';
 require __DIR__.'/.private/auth.php';
 require __DIR__.'/.private/manage.php';
 require __DIR__.'/.private/metrics.php';
 require __DIR__.'/.private/likes.php';
 require __DIR__.'/.private/hub.php';
 $c=config();$path=parse_url($_SERVER['REQUEST_URI'] ?? '/',PHP_URL_PATH) ?: '/';
 $https=isset($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off';
 if (($c['force_https'] ?? true) && !$https) redirect((mount_path()?'https://'.substr((string)parse_url(origin(),PHP_URL_HOST),5).$path:origin().$path).(!empty($_SERVER['QUERY_STRING'])?'?'.$_SERVER['QUERY_STRING']:''),308);
 // Retire o prefixo físico somente no acesso pelo domínio principal.
 $base=mount_path();
 if ($base && ($path===$base || str_starts_with($path,$base.'/'))) $path=substr($path,strlen($base)) ?: '/';
 $method=$_SERVER['REQUEST_METHOD'] ?? 'GET';
 if (!in_array($method,['GET','HEAD','POST'],true)) {header('Allow: GET, HEAD, POST');if(request_wants_json())json_response(['error'=>'Método não permitido.','code'=>'METHOD_NOT_ALLOWED'],405);http_response_code(405);exit;}
 reject_bad_post();
 if ($path==='/instalar/' || $path==='/instalar') {
  echo install_page();exit;
 }
 if (!installed()) {if(request_wants_json())json_response(['error'=>'O blog está em configuração.','code'=>'NOT_INSTALLED'],503);http_response_code(503);header('Retry-After: 3600');echo document('Blog em preparação','<main id="content" class="status-page"><div class="shell"><span class="badge">Em breve</span><h1>Nosso blog está em <span class="destaque-manuscrito">preparação</span></h1><p>Voltaremos em breve com novas histórias.</p></div></main>');exit;}
 if ($path==='/sitemap.xml' || $path==='/blog/sitemap.xml') {
  if ($method==='POST') {header('Allow: GET, HEAD');if(request_wants_json())json_response(['error'=>'O endereço de salvamento não corresponde a uma rota válida do blog. Confira os arquivos da atualização.','code'=>'INVALID_SAVE_ROUTE'],405);http_response_code(405);exit;}
  $urls=[blog_canonical()];
  foreach (all_posts() as $post) $urls[]=blog_canonical($post['slug'].'/');
  header('Content-Type: application/xml; charset=utf-8');
  echo '<?xml version="1.0" encoding="UTF-8"?>', "\n", '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
  foreach ($urls as $url) echo '<url><loc>',htmlspecialchars($url,ENT_XML1|ENT_QUOTES,'UTF-8'),'</loc></url>';
  echo '</urlset>';
  exit;
 }
 hub_endpoints($path,$method);
 likes_endpoints($path,$method);
 readers_dispatch($path,$method);
 transport_endpoints($path,$method);
 editorial_endpoints($path,$method);
 if ($path==='/api/posts' || $path==='/api/posts/') {
  if ($method!=='POST') {header('Allow: POST');json_response(['error'=>'Método não permitido.'],405);}save_post();
 }
 if (preg_match('~^/og/([a-z0-9-]{1,190})\.jpg$~D',$path,$m)) {if($method==='POST'){http_response_code(405);exit;}serve_og_image($m[1]);}
 if (preg_match('~^/media/([^/]+)$~D',$path,$m)) {if($method==='POST'){http_response_code(405);exit;}serve_media($m[1]);}
 if (in_array($path,['/entrar/','/entrar'],true)) {echo login_page();exit;}
 if (in_array($path,['/sair/','/sair'],true)) {
  if ($method!=='POST' || !csrf_valid()) {http_response_code(403);exit;}
  $_SESSION=[];session_destroy();setcookie(session_name(),'', ['expires'=>time()-3600,'path'=>mount_path() ?: '/','secure'=>str_starts_with(origin(),'https://'),'httponly'=>true,'samesite'=>'Strict']);redirect('/entrar/');
 }
 if (in_array(rtrim($path,'/'), ['/gerenciar','/blog/gerenciar'], true)) {manage_blog($method);}
 if ($method==='POST') {header('Allow: GET, HEAD');if(request_wants_json())json_response(['error'=>'O endereço de salvamento não corresponde a uma rota válida do blog. Confira os arquivos da atualização.','code'=>'INVALID_SAVE_ROUTE'],405);http_response_code(405);exit;}
 if (in_array($path,['/blog/criar/','/blog/criar','/criar/','/criar'],true)) {if(!admin())redirect('/entrar/');echo creator();exit;}
 $posts=all_posts();
 if (in_array($path,['/','/blog','/blog/'],true)) {metrics_record_view();echo metrics_attach(listing($posts));exit;}
 $slug=trim($path,'/');
 // Compatibilidade com links antigos /blog/slug/ e com os novos /slug/.
 if (str_starts_with($slug,'blog/')) $slug=substr($slug,5);
 foreach($posts as $post) if($post['slug']===$slug) {if($path!=='/'.$slug.'/')redirect('/'.$slug.'/',301);metrics_record_view((string)$post['id']);echo metrics_attach(article($post,$posts),(string)$post['id']);exit;}
 // Prévia de rascunho ou post agendado: só com sessão de administração (sem métricas e sem indexação).
 if (isset($_COOKIE['iejn_blog_session']) && preg_match('~^[a-z0-9-]{1,190}$~D',$slug) && admin()) {
  $q=db()->prepare('SELECT * FROM iejn_posts WHERE slug=? LIMIT 1');$q->execute([$slug]);
  if ($row=$q->fetch()) {if($path!=='/'.$slug.'/')redirect('/'.$slug.'/',301);header('X-Robots-Tag: noindex, nofollow');echo post_preview(post_from_row($row),$posts);exit;}
 }
 if(request_wants_json())json_response(['error'=>'Esta rota não existe nesta versão do blog. Confira se todos os arquivos da atualização foram copiados.','code'=>'ROUTE_NOT_FOUND'],404);
 http_response_code(404);echo document('Página não encontrada','<main id="content" class="status-page"><div class="shell"><span class="badge">Erro 404</span><h1>Página não <span class="destaque-manuscrito">encontrada</span></h1><p>O endereço pode ter mudado ou a publicação saiu do ar. Que tal voltar para o blog e descobrir outras histórias?</p><a class="btn btn--destaque" href="/blog/">Voltar ao blog</a></div></main>');
} catch(Throwable $ex) {
 if(function_exists('transport_error') && function_exists('document'))transport_error($ex);
 error_log('IEJN Blog bootstrap ['.get_class($ex).'] '.$ex->getMessage());
 while(ob_get_level()>($GLOBALS['iejn_response_base'] ?? 0))ob_end_clean();
 http_response_code(503);
 if(str_contains(strtolower($_SERVER['HTTP_ACCEPT'] ?? ''),'application/json') || str_contains($_SERVER['REQUEST_URI'] ?? '','/api/')){
  header('Content-Type: application/json; charset=utf-8');echo '{"error":"Os arquivos do blog precisam estar completos e na mesma versão. Confira o pacote de atualização.","code":"BOOTSTRAP_FAILED"}';exit;
 }
 echo '<!doctype html><html lang="pt-BR"><meta charset="utf-8"><title>Blog EJN</title><p>O blog está temporariamente indisponível. Confira os arquivos da atualização.</p></html>';
}
