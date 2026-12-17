<?php
declare(strict_types=1);
// Ponte entre o blog e o EJN Hub (https://ejnhub.escolajovensdenegocios.com).
// Só o servidor do Hub conhece a chave `hub_api_token` (config.php); ela nunca vai ao navegador.
// Rotas:
//   GET  /api/hub/stats        indicadores (posts, assinantes, audiência)
//   GET  /api/hub/subscribers  lista de assinantes (dados pessoais: só para quem tem o módulo Blog no Hub); ?since=ISO filtra os novos
//   POST /api/hub/subscribers/{id}/cancel      cancela a inscrição (e-mail de cancelamento, salvo {"notify":false})
//   POST /api/hub/subscribers/{id}/reactivate  reativa uma inscrição cancelada (e-mail de reativação, salvo {"notify":false})
//   POST /api/hub/posts        publica ou agenda um post preparado no Hub (JSON)
// stats.posts.items/scheduledItems nunca incluem rascunhos do blog; posts.drafts traz só a contagem.

const HUB_MAX_JSON_BYTES = 6 * 1024 * 1024;
const HUB_COVER_MAX_BYTES = 3 * 1024 * 1024;

function hub_token_valid(): bool {
 $token=(string)(config()['hub_api_token'] ?? '');
 if (strlen($token)<32) return false;
 $header=(string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
 $given=preg_match('/^Bearer\s+(\S+)$/D',trim($header),$m) ? $m[1] : (string)($_SERVER['HTTP_X_HUB_TOKEN'] ?? '');
 return $given!=='' && hash_equals($token,$given);
}

function hub_endpoints(string $path,string $method): void {
 if ($path==='/api/metrics/ping') {
  if ($method!=='POST') {header('Allow: POST');http_response_code(405);exit;}
  metrics_ping();
 }
 if (!str_starts_with($path,'/api/hub/')) return;
 header('Cache-Control: no-store');header('X-Robots-Tag: noindex');
 if (strlen((string)(config()['hub_api_token'] ?? ''))<32) json_response(['error'=>'A integração com o Hub não está configurada neste blog.','code'=>'HUB_NOT_CONFIGURED'],503);
 if (!hub_token_valid()) json_response(['error'=>'Chave do Hub inválida.','code'=>'HUB_UNAUTHORIZED'],401);
 $route=rtrim($path,'/');
 if ($route==='/api/hub/stats') {if($method!=='GET'){header('Allow: GET');json_response(['error'=>'Método não permitido.'],405);}json_response(hub_stats());}
 if ($route==='/api/hub/subscribers') {if($method!=='GET'){header('Allow: GET');json_response(['error'=>'Método não permitido.'],405);}json_response(hub_subscribers());}
 if (preg_match('~^/api/hub/subscribers/([a-f0-9]{32})/(cancel|reactivate)$~D',$route,$m)) {if($method!=='POST'){header('Allow: POST');json_response(['error'=>'Método não permitido.'],405);}hub_subscriber_action($m[1],$m[2]);}
 if ($route==='/api/hub/posts') {if($method!=='POST'){header('Allow: POST');json_response(['error'=>'Método não permitido.'],405);}hub_create_post();}
 json_response(['error'=>'Rota do Hub não encontrada.','code'=>'ROUTE_NOT_FOUND'],404);
}

function hub_iso(string $utc): string {
 return (new DateTimeImmutable($utc,new DateTimeZone('UTC')))->format(DATE_ATOM);
}

/** Lê uma consulta de métrica; se as tabelas ainda não existem, devolve null (ainda não medido). */
function hub_metric_query(callable $read): mixed {
 try {return $read();}
 catch (PDOException $ex) {if (($ex->errorInfo[0] ?? '')==='42S02') return null; throw $ex;}
}

function hub_stats(): array {
 $now=new DateTimeImmutable('now',new DateTimeZone('UTC'));
 $all=all_posts(true);
 $published=array_values(array_filter($all,fn($p)=>pubtime($p)<=microtime(true)));
 $scheduled=array_values(array_filter($all,fn($p)=>pubtime($p)>microtime(true)));
 $cats=categories();
 $byCategory=[];foreach ($cats as $slug=>$c) $byCategory[$slug]=['slug'=>$slug,'label'=>$c['label'],'count'=>0];
 $byMonth=[];$last30=0;$limit30=microtime(true)-30*86400;
 foreach ($published as $p) {
  $slug=category($p);$byCategory[$slug]['count']=($byCategory[$slug]['count'] ?? 0)+1;
  $month=substr($p['date'],0,7);$byMonth[$month]=($byMonth[$month] ?? 0)+1;
  if (pubtime($p)>=$limit30) $last30++;
 }
 krsort($byMonth);$months=[];foreach (array_slice($byMonth,0,12,true) as $m=>$n) $months[]=['month'=>$m,'count'=>$n];
 // Curtidas por post (tabela criada na primeira visita; vazia = 0).
 $likesById=like_counts();
 $card=fn(array $p,?int $views=null)=>['id'=>(string)$p['id'],'title'=>$p['title'],'slug'=>$p['slug'],'url'=>blog_canonical($p['slug'].'/'),'category'=>category($p),'categoryLabel'=>$cats[category($p)]['label'] ?? '','publishedAt'=>$p['createdAt'],'image'=>str_starts_with($p['image'],'/')?blog_canonical(ltrim($p['image'],'/')):$p['image'],'excerpt'=>summary($p),'views'=>$views,'likes'=>$likesById[(string)$p['id']] ?? 0,'likeIcon'=>post_like_icon($p)];

 // Audiência
 $traffic=hub_metric_query(function() use ($published,$card): array {
  $today=metrics_today();
  $q=fn(string $sql,array $args=[])=>(function() use ($sql,$args){$s=db()->prepare($sql);$s->execute($args);return $s;})();
  $views=[
   'today'=>(int)$q('SELECT COALESCE(SUM(views),0) FROM iejn_metrics_daily WHERE day=?',[$today])->fetchColumn(),
   'last7d'=>(int)$q('SELECT COALESCE(SUM(views),0) FROM iejn_metrics_daily WHERE day>=? - INTERVAL 6 DAY',[$today])->fetchColumn(),
   'last30d'=>(int)$q('SELECT COALESCE(SUM(views),0) FROM iejn_metrics_daily WHERE day>=? - INTERVAL 29 DAY',[$today])->fetchColumn(),
   'total'=>(int)$q('SELECT COALESCE(SUM(views),0) FROM iejn_metrics_daily')->fetchColumn(),
  ];
  $visitors=[
   'today'=>(int)$q('SELECT COUNT(*) FROM iejn_metrics_visitors WHERE day=?',[$today])->fetchColumn(),
   'last30dDaily'=>(int)$q('SELECT COUNT(*) FROM iejn_metrics_visitors WHERE day>=? - INTERVAL 29 DAY',[$today])->fetchColumn(),
  ];
  $online=(int)$q('SELECT COUNT(*) FROM iejn_metrics_presence WHERE last_seen>=UTC_TIMESTAMP() - INTERVAL '.METRICS_ONLINE_SECONDS.' SECOND')->fetchColumn();
  $daily=[];
  foreach ($q('SELECT d.day,SUM(d.views) views,(SELECT COUNT(*) FROM iejn_metrics_visitors v WHERE v.day=d.day) visitors FROM iejn_metrics_daily d WHERE d.day>=? - INTERVAL 29 DAY GROUP BY d.day ORDER BY d.day',[$today])->fetchAll() as $r) $daily[]=['date'=>$r['day'],'views'=>(int)$r['views'],'visitors'=>(int)$r['visitors']];
  $byId=[];foreach ($published as $p) $byId[(string)$p['id']]=$p;
  $top=[];
  foreach ($q("SELECT post_id,SUM(views) views FROM iejn_metrics_daily WHERE post_id<>'' GROUP BY post_id ORDER BY views DESC LIMIT 20")->fetchAll() as $r) {
   if (isset($byId[$r['post_id']])) $top[]=$card($byId[$r['post_id']],(int)$r['views']);
   if (count($top)>=5) break;
  }
  $firstDay=$q('SELECT MIN(day) FROM iejn_metrics_daily')->fetchColumn();
  return ['enabled'=>true,'since'=>$firstDay ?: null,'views'=>$views,'visitors'=>$visitors,'onlineNow'=>$online,'onlineWindowSeconds'=>METRICS_ONLINE_SECONDS,'daily'=>$daily,'topPosts'=>$top];
 }) ?? ['enabled'=>false,'since'=>null,'views'=>null,'visitors'=>null,'onlineNow'=>null,'onlineWindowSeconds'=>METRICS_ONLINE_SECONDS,'daily'=>[],'topPosts'=>[]];

 $viewsById=[];
 if ($traffic['enabled']) {
  $rows=hub_metric_query(fn()=>db()->query("SELECT post_id,SUM(views) views FROM iejn_metrics_daily WHERE post_id<>'' GROUP BY post_id")->fetchAll()) ?? [];
  foreach ($rows as $r) $viewsById[$r['post_id']]=(int)$r['views'];
 }

 // Assinantes (módulo de leitores pode não estar instalado)
 $subscribers=['available'=>false,'total'=>null,'active'=>null,'pending'=>null,'ended'=>null,'last30d'=>null];
 try {
  $rows=db()->query("SELECT state,COUNT(*) n,SUM(created_at>=UTC_TIMESTAMP() - INTERVAL 30 DAY) recent FROM iejn_r_subscribers WHERE channel='email' GROUP BY state")->fetchAll();
  $subscribers=['available'=>true,'total'=>0,'active'=>0,'pending'=>0,'ended'=>0,'last30d'=>0];
  foreach ($rows as $r) {
   $n=(int)$r['n'];$subscribers['total']+=$n;$subscribers['last30d']+=(int)$r['recent'];
   if ($r['state']==='active') $subscribers['active']+=$n;
   elseif (in_array($r['state'],['pending','challenge'],true)) $subscribers['pending']+=$n;
   else $subscribers['ended']+=$n;
  }
 } catch (PDOException $ex) {if (($ex->errorInfo[0] ?? '')!=='42S02') throw $ex;}

 $categories=[];foreach ($cats as $slug=>$c) $categories[]=['slug'=>$slug,'label'=>$c['label']];
 return [
  'generatedAt'=>$now->format(DATE_ATOM),
  'blogUrl'=>blog_canonical(),
  'createUrl'=>blog_canonical('criar/'),
  'categories'=>$categories,
  'posts'=>[
   'total'=>count($published),
   'scheduled'=>count($scheduled),
   // Posts em preparo direto no blog (rascunho, em revisão, pronto). Nunca aparecem em items.
   'drafts'=>posts_schema_ready()?(int)db()->query("SELECT COUNT(*) FROM iejn_posts WHERE status<>'publicado'")->fetchColumn():0,
   'last30d'=>$last30,
   'lastPublishedAt'=>$published[0]['createdAt'] ?? null,
   'byCategory'=>array_values($byCategory),
   'byMonth'=>$months,
   'items'=>array_map(fn($p)=>$card($p,$traffic['enabled'] ? ($viewsById[(string)$p['id']] ?? 0) : null),array_slice($published,0,100)),
   'scheduledItems'=>array_map(fn($p)=>$card($p),$scheduled),
  ],
  'likes'=>['enabled'=>likes_schema_ready(),'total'=>array_sum($likesById),'last30d'=>likes_schema_ready()?(int)db()->query('SELECT COUNT(*) FROM iejn_post_likes WHERE created_at>=UTC_TIMESTAMP() - INTERVAL 30 DAY')->fetchColumn():0],
  'subscribers'=>$subscribers,
  'traffic'=>$traffic,
 ];
}

function hub_subscriber_item(array $r): array {
 $erased=str_starts_with((string)$r['contact'],'hmac:');
 return [
  'id'=>$r['id'],'email'=>$erased?null:$r['contact'],'erased'=>$erased,'state'=>$r['state'],'frequency'=>$r['frequency'],'source'=>mb_substr((string)$r['source'],0,120),
  'createdAt'=>hub_iso($r['created_at']),'confirmedAt'=>$r['confirmed_at']?hub_iso($r['confirmed_at']):null,'endedAt'=>$r['ended_at']?hub_iso($r['ended_at']):null,
  'endReason'=>$r['end_reason'],'updatedAt'=>hub_iso($r['updated_at']),
  'canCancel'=>in_array($r['state'],['active','pending'],true),
  'canReactivate'=>in_array($r['state'],['unsubscribed','pending'],true)&&!$erased,
 ];
}
/**
 * Lista os assinantes de e-mail. `?since=2026-12-08T00:00:00Z` devolve só os criados depois dessa data
 * (o Hub usa para o aviso "Novo usuário se cadastrou no blog"); `newCount` traz quantos são.
 */
function hub_subscribers(): array {
 $since=is_string($_GET['since'] ?? null)?trim($_GET['since']):'';
 $sinceUtc=null;
 if ($since!=='') {
  try {$sinceUtc=(new DateTimeImmutable($since))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');}
  catch (Exception) {json_response(['error'=>'Parâmetro since inválido. Use ISO 8601, ex.: 2026-12-08T00:00:00Z.','code'=>'INVALID_SINCE'],400);}
 }
 try {
  $sql="SELECT id,contact,state,frequency,source,created_at,confirmed_at,ended_at,end_reason,updated_at FROM iejn_r_subscribers WHERE channel='email'".($sinceUtc?' AND created_at>?':'').' ORDER BY created_at DESC LIMIT 5000';
  $q=db()->prepare($sql);$q->execute($sinceUtc?[$sinceUtc]:[]);$rows=$q->fetchAll();
 } catch (PDOException $ex) {
  if (($ex->errorInfo[0] ?? '')==='42S02') return ['available'=>false,'items'=>[]];
  throw $ex;
 }
 return ['available'=>true,'serverTime'=>(new DateTimeImmutable('now',new DateTimeZone('UTC')))->format(DATE_ATOM),'flow'=>'direct','newCount'=>$sinceUtc?count($rows):null,'items'=>array_map('hub_subscriber_item',$rows)];
}
/** POST /api/hub/subscribers/{id}/cancel | reactivate  — corpo JSON opcional: {"notify":true} */
function hub_subscriber_action(string $id,string $action): never {
 if (!function_exists('r_installed') || !r_installed()) json_response(['error'=>'O módulo de leitores não está instalado no blog.','code'=>'READERS_NOT_INSTALLED'],503);
 $raw=(string)file_get_contents('php://input',false,null,0,4097);
 $data=[];
 if (trim($raw)!=='') {try {$data=json_decode($raw,true,4,JSON_THROW_ON_ERROR);} catch (JsonException) {json_response(['error'=>'JSON inválido.','code'=>'INVALID_JSON'],400);}}
 $notify=!is_array($data) || !array_key_exists('notify',$data) || $data['notify']!==false;
 $actor='hub';
 if (is_array($data) && is_string($data['actor'] ?? null) && preg_match('/^[\p{L}\p{N} @._-]{1,40}$/u',$data['actor'])) $actor='hub:'.$data['actor'];
 $s=r_subscriber($id);
 if (!$s || $s['channel']!=='email') json_response(['error'=>'Inscrição não encontrada.','code'=>'NOT_FOUND'],404);
 if ($action==='cancel') {
  if ($s['state']==='suppressed') json_response(['error'=>'Este endereço já está bloqueado por falha de entrega ou reclamação.','code'=>'SUPPRESSED','item'=>hub_subscriber_item($s)],409);
  $sent=false;
  if (in_array($s['state'],['active','pending'],true)) {$sent=r_end_subscription($id,'unsubscribed','team_request',$notify);r_audit('hub_cancelled',$id,$sent?'Com e-mail de cancelamento.':'Sem e-mail.',$actor);}
  json_response(['ok'=>true,'changed'=>in_array($s['state'],['active','pending'],true),'notified'=>$sent,'item'=>hub_subscriber_item(r_subscriber($id))]);
 }
 try {$r=r_reactivate($id,$actor,$notify);}
 catch (DomainException $e) {json_response(['error'=>$e->getMessage(),'code'=>$s['state']==='suppressed'?'SUPPRESSED':'CONTACT_ERASED','item'=>hub_subscriber_item($s)],409);}
 json_response(['ok'=>true,'changed'=>$s['state']!=='active','notified'=>(bool)($r['_notified'] ?? false),'item'=>hub_subscriber_item(r_subscriber($id))]);
}

function hub_json_body(): array {
 $length=(int)($_SERVER['CONTENT_LENGTH'] ?? 0);
 if ($length<=0 || $length>HUB_MAX_JSON_BYTES) json_response(['error'=>'O envio deve ter até 6 MB.','code'=>'BODY_SIZE'],413);
 $raw=file_get_contents('php://input',false,null,0,HUB_MAX_JSON_BYTES+1);
 try {$data=json_decode((string)$raw,true,32,JSON_THROW_ON_ERROR);} catch (JsonException) {json_response(['error'=>'JSON inválido.'],400);}
 if (!is_array($data)) json_response(['error'=>'JSON inválido.'],400);
 return $data;
}

function hub_text(array $data,string $key,int $max): string {
 $value=$data[$key] ?? '';
 return is_string($value) ? trim(mb_substr($value,0,$max+1)) : '';
}

/** Grava a capa enviada em base64 com as mesmas regras do formulário do blog. */
function hub_store_cover(string $base64): array {
 $bytes=base64_decode($base64,true);
 if ($bytes===false || $bytes==='' || strlen($bytes)>HUB_COVER_MAX_BYTES) throw new InvalidArgumentException('A capa deve ser uma imagem de até 3 MB.');
 $mime=(new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);$info=@getimagesizefromstring($bytes);
 $types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
 if (!$info || !isset($types[$mime]) || ($info['mime'] ?? '')!==$mime || $info[0]*$info[1]>40000000) throw new InvalidArgumentException('Use uma capa JPG, PNG, WebP ou GIF com até 40 megapixels.');
 $key=bin2hex(random_bytes(16)).'.'.$types[$mime];$target=__DIR__.'/uploads/'.$key;
 if (file_put_contents($target,$bytes,LOCK_EX)===false) throw new RuntimeException('UPLOAD_WRITE_FAILED');
 chmod($target,0640);
 return [$key,$target];
}

function hub_create_post(): never {
 $data=hub_json_body();
 $title=hub_text($data,'title',180);$subtitle=hub_text($data,'subtitle',300);$cat=hub_text($data,'category',64);
 $submission=hub_text($data,'submissionId',64);$html=is_string($data['contentHtml'] ?? null) ? $data['contentHtml'] : '';
 if ($title==='' || mb_strlen($title)>180) json_response(['error'=>'Informe um título de até 180 caracteres.','field'=>'title'],422);
 if (mb_strlen($subtitle)>300) json_response(['error'=>'O subtítulo deve ter até 300 caracteres.','field'=>'subtitle'],422);
 if (!isset(categories()[$cat])) json_response(['error'=>'Selecione uma categoria que exista no blog.','field'=>'category'],422);
 if (!preg_match('/^[a-f0-9]{32}$/D',$submission)) json_response(['error'=>'Identificador de envio inválido.','field'=>'submissionId'],422);

 $find=db()->prepare('SELECT id,slug,published_at FROM iejn_posts WHERE submission_id=?');$find->execute([$submission]);
 if ($existing=$find->fetch()) json_response(['id'=>$existing['id'],'slug'=>$existing['slug'],'url'=>blog_canonical($existing['slug'].'/'),'publishedAt'=>hub_iso($existing['published_at']),'duplicate'=>true]);

 $now=new DateTimeImmutable('now',new DateTimeZone('UTC'));$when=$now;
 if (is_string($data['publishAt'] ?? null) && $data['publishAt']!=='') {
  try {$when=(new DateTimeImmutable($data['publishAt']))->setTimezone(new DateTimeZone('UTC'));}
  catch (Exception) {json_response(['error'=>'Data de publicação inválida.','field'=>'publishAt'],422);}
  if ($when<$now) $when=$now;
  if ($when>$now->modify('+2 years')) json_response(['error'=>'Agende para no máximo 2 anos à frente.','field'=>'publishAt'],422);
 }

 $target=null;
 try {
  $content=editorial_html($html);
  if (trim(text_plain($content))==='') throw new InvalidArgumentException('O texto do post está vazio.');
  [$key,$target]=hub_store_cover(is_string($data['coverBase64'] ?? null) ? $data['coverBase64'] : '');
 } catch (InvalidArgumentException $error) {
  if ($target) @unlink($target);
  json_response(['error'=>$error->getMessage()],422);
 }
 $id=bin2hex(random_bytes(16));
 $base=trim(preg_replace('/[^a-z0-9]+/','-',normalize($title)),'-');
 $slug=substr($base ?: 'publicacao',0,120).'-'.substr($id,0,12);
 try {
  db()->prepare('INSERT INTO iejn_posts (id,slug,title,excerpt,content,image,category,published_at,submission_id) VALUES (?,?,?,?,?,?,?,?,?)')
   ->execute([$id,$slug,$title,$subtitle ?: mb_substr(text_plain($content),0,400),$content,'/media/'.$key,$cat,$when->format('Y-m-d H:i:s.u'),$submission]);
 } catch (Throwable $ex) {
  @unlink($target);
  $find->execute([$submission]);
  if ($previous=$find->fetch()) json_response(['id'=>$previous['id'],'slug'=>$previous['slug'],'url'=>blog_canonical($previous['slug'].'/'),'publishedAt'=>hub_iso($previous['published_at']),'duplicate'=>true]);
  throw $ex;
 }
 // Ícone da curtida opcional (likeIcon); ausente ou desconhecido = coração.
 try{save_post_like_icon($id,like_icon_key(hub_text($data,'likeIcon',24)));}catch(Throwable $ex){error_log('IEJN Blog: ícone da curtida (Hub) não gravado ['.get_class($ex).'] '.$ex->getMessage());}
 json_response(['id'=>$id,'slug'=>$slug,'url'=>blog_canonical($slug.'/'),'publishedAt'=>$when->format(DATE_ATOM),'scheduled'=>$when>$now],201);
}
