<?php
declare(strict_types=1);

const CATEGORIES = [
 'noticias-do-instituto' => ['label'=>'Notícias do Instituto','description'=>'Projetos, encontros e novidades de quem constrói o IEJN.'],
 'historias-de-transformacao' => ['label'=>'Histórias de Transformação','description'=>'Pessoas, caminhos e conquistas que dão sentido à nossa missão.'],
 'empreendedorismo' => ['label'=>'Empreendedorismo','description'=>'Aprendizados e iniciativas para transformar ideias em possibilidades.'],
];
function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function config(): array {
 static $config;
 if ($config === null) {
  $path=__DIR__.'/config.php';
  if (!is_file($path)) throw new RuntimeException('CONFIG_MISSING');
  $config=require $path;
  if (!is_array($config)) throw new RuntimeException('CONFIG_INVALID');
  $url=parse_url($config['site_url'] ?? '');
  if (!$url || !in_array($url['scheme'] ?? '', ['http','https'],true) || empty($url['host']) || !empty($url['user']) || !empty($url['pass']) || !empty($url['query']) || !empty($url['fragment']) || !in_array($url['path'] ?? '', ['', '/'],true)) throw new RuntimeException('CONFIG_INVALID');
  $config['site_url']=rtrim($config['site_url'],'/');
 }
 return $config;
}
function origin(): string { return config()['site_url']; }
// A mesma pasta é publicada na raiz do subdomínio e em /blog no domínio principal.
// O host só seleciona caminhos locais conhecidos, nunca destinos de redirecionamento arbitrários.
function mount_path(): string {
 $host=strtolower(explode(':',$_SERVER['HTTP_HOST'] ?? '')[0]);
 try {$primary=strtolower((string)parse_url(origin(),PHP_URL_HOST));} catch (Throwable) {return '';}
 $main=str_starts_with($primary,'blog.') ? substr($primary,5) : '';
 return $main!=='' && $host===$main ? '/blog' : '';
}
function public_path(string $path): string {
 $base=mount_path();
 if (!$base || !str_starts_with($path,'/') || str_starts_with($path,'//')) return $path;
 // /blog/ e /blog/criar/ já são rotas públicas compatíveis com os dois acessos.
 if ($path==='/blog' || str_starts_with($path,'/blog/') || str_starts_with($path,'/blog?')) return $path;
 return $base.$path;
}
function localize_html(string $html): string {
 return preg_replace_callback('~\b(href|src|action|data-share-url)=("|\x27)(/(?!/)[^"\x27]*)\2~i',fn($m)=>$m[1].'='.$m[2].public_path($m[3]).$m[2],$html) ?? $html;
}
function db(): PDO {
 static $pdo;
 if (!$pdo) {
  $c=config();
  $pdo=new PDO('mysql:host='.$c['db_host'].';port='.(int)($c['db_port'] ?? 3306).';dbname='.$c['db_name'].';charset=utf8mb4',$c['db_user'],$c['db_password'],[
   PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false,
  ]);
 }
 return $pdo;
}
function installed(): bool {
 try {return (bool)db()->query('SELECT id FROM iejn_users WHERE id=1')->fetchColumn();}
 catch (PDOException $ex) {if (($ex->errorInfo[1] ?? null)===1146) return false; throw $ex;}
}
function session_start_safe(): void {
 if (session_status()===PHP_SESSION_ACTIVE) return;
 ini_set('session.use_strict_mode','1');
 ini_set('session.use_only_cookies','1');
 session_name('iejn_blog_session');
 session_set_cookie_params(['lifetime'=>0,'path'=>mount_path() ?: '/','secure'=>str_starts_with(origin(),'https://'),'httponly'=>true,'samesite'=>'Strict']);
 if (!session_start()) throw new RuntimeException('SESSION_START_FAILED');
 if (isset($_SESSION['last_seen']) && time()-(int)$_SESSION['last_seen']>3600) {$_SESSION=[];session_regenerate_id(true);}
 $_SESSION['last_seen']=time();
}
function csrf(): string {session_start_safe(); return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));}
function csrf_input(): string {return '<input type="hidden" name="csrf" value="'.e(csrf()).'">';}
function csrf_valid(): bool {
 session_start_safe();
 $token=$_POST['csrf'] ?? '';
 return is_string($token) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'],$token);
}
function admin(): bool {
 session_start_safe();
 if (empty($_SESSION['admin_id']) || empty($_SESSION['auth_version'])) return false;
 $q=db()->prepare('SELECT auth_version FROM iejn_users WHERE id=?');$q->execute([$_SESSION['admin_id']]);
 $version=$q->fetchColumn();
 return is_string($version) && hash_equals($version,$_SESSION['auth_version']);
}
function redirect(string $path,int $status=303): never {header('Location: '.public_path($path),true,$status);exit;}
function json_response(array $data,int $status=200): never {
 if(isset($GLOBALS['iejn_response_base']))while(ob_get_level()>$GLOBALS['iejn_response_base'])ob_end_clean();
 http_response_code($status);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
 echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);exit;
}
function password_input(string $name): string {return is_string($_POST[$name] ?? null) ? substr($_POST[$name],0,257) : '';}
function input(string $name,int $max=100000): string {return is_string($_POST[$name] ?? null) ? mb_substr(trim($_POST[$name]),0,$max+1) : '';}
function text_plain(string $html): string {return trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags(preg_replace('~<(script|style)\b[^>]*>.*?</\1>~is',' ',$html)),ENT_QUOTES|ENT_HTML5,'UTF-8')) ?? '');}
function normalize(string $s): string {
 $s=mb_strtolower($s,'UTF-8');
 $s=strtr($s,['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e','í'=>'i','ì'=>'i','î'=>'i','ï'=>'i','ó'=>'o','ò'=>'o','ô'=>'o','õ'=>'o','ö'=>'o','ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c']);
 return trim(preg_replace('/\s+/u',' ',$s) ?? '');
}
function categories(): array {
 static $categories;
 if ($categories !== null) return $categories;
 try {
  $rows=db()->query('SELECT slug,label,description FROM iejn_categories ORDER BY slug')->fetchAll(PDO::FETCH_ASSOC);
 } catch (PDOException $error) {
  if (($error->errorInfo[0] ?? '') !== '42S02') throw $error;
  $rows=[];
 }
 $categories=CATEGORIES;
 foreach ($rows as $row) $categories[$row['slug']]=$row;
 return $categories;
}
function category(array $p): string {return isset(categories()[$p['category'] ?? '']) ? $p['category'] : 'noticias-do-instituto';}
function pubtime(array $p): float {try {return (float)(new DateTimeImmutable($p['createdAt'] ?? $p['date'].'T12:00:00-03:00'))->format('U.u');} catch (Exception) {return 0.0;}}
function minutes(string $html): int {return max(1,(int)ceil(count(preg_split('/\s+/u',text_plain($html),-1,PREG_SPLIT_NO_EMPTY))/200));}
function summary(array $p): string {
 $text=$p['excerpt'];
 if ($text === '' && preg_match('~<p[^>]*>(.*?)</p>~is',$p['content'],$m)) $text=$m[1];
 $text=text_plain($text);
 return mb_strlen($text)<=210 ? $text : preg_replace('/\s+\S*$/u','',mb_substr($text,0,210)).'…';
}
function valid_date(string $s): bool {
 $date=DateTimeImmutable::createFromFormat('!Y-m-d',$s);
 return $date!==false && $date->format('Y-m-d')===$s;
}
// Situação editorial de cada post (coluna status de iejn_posts).
// rascunho, revisao e pronto ficam só no painel; publicado com data futura = agendado.
const POST_PREPARING_STATES=['rascunho','revisao','pronto'];
const POST_STATES=[
 'rascunho'=>['label'=>'Rascunho','description'=>'Em escrita, ainda incompleto.'],
 'revisao'=>['label'=>'Em revisão','description'=>'Aguardando leitura de outra pessoa.'],
 'pronto'=>['label'=>'Pronto','description'=>'Revisado e pronto para publicar.'],
 'agendado'=>['label'=>'Agendado','description'=>'Entra no ar sozinho na data marcada.'],
 'publicado'=>['label'=>'Publicado','description'=>'No ar para todos.'],
];
/**
 * Garante as colunas de rascunho/agendamento (status, notes, updated_at).
 * Migração aditiva e idempotente: os posts existentes ficam como "publicado" pelo DEFAULT,
 * então o que está no ar não muda. Se o banco recusar o ALTER, o blog segue como antes
 * (sem rascunhos) e o painel avisa.
 */
function posts_schema_ready(): bool {
 static $ready=null;
 if ($ready!==null) return $ready;
 try {
  $columns=array_column(db()->query('SHOW COLUMNS FROM iejn_posts')->fetchAll(),'Field');
  $add=[];
  if (!in_array('status',$columns,true)) $add[]="ADD COLUMN status VARCHAR(16) NOT NULL DEFAULT 'publicado'";
  if (!in_array('notes',$columns,true)) $add[]='ADD COLUMN notes TEXT NULL';
  if (!in_array('updated_at',$columns,true)) $add[]='ADD COLUMN updated_at DATETIME(6) NULL';
  if ($add) {db()->exec('ALTER TABLE iejn_posts '.implode(', ',$add));error_log('IEJN Blog: iejn_posts migrada para rascunhos e agendamento.');}
  $index=db()->query("SHOW INDEX FROM iejn_posts WHERE Key_name='iejn_status_date'")->fetch();
  if (!$index) db()->exec('ALTER TABLE iejn_posts ADD INDEX iejn_status_date (status,published_at)');
  return $ready=true;
 } catch (PDOException $ex) {
  error_log('IEJN Blog: migração de rascunhos não aplicada ['.($ex->errorInfo[1] ?? '?').'] '.$ex->getMessage());
  return $ready=false;
 }
}
/** Condição SQL dos posts que o público pode ver agora (no ar). */
function post_visible_sql(string $alias=''): string {
 return (posts_schema_ready()?$alias."status='publicado' AND ":'').$alias.'published_at<=UTC_TIMESTAMP(6)';
}
/** Condição SQL dos posts liberados para publicação (no ar + agendados), sem rascunhos. */
function post_released_sql(string $alias=''): string {
 return posts_schema_ready()?$alias."status='publicado'":'1=1';
}
/** Situação exibida: rascunho, revisao, pronto, agendado ou publicado. */
function post_state(array $p): string {
 $status=(string)($p['status'] ?? 'publicado');
 if (in_array($status,POST_PREPARING_STATES,true)) return $status;
 return pubtime($p)>microtime(true) ? 'agendado' : 'publicado';
}
function post_is_public(array $p): bool {return post_state($p)==='publicado';}
/** O que falta para um post poder ir ao ar (mesmas regras do Hub). */
function post_publish_issues(array $row): array {
 $issues=[];
 $title=trim((string)($row['title'] ?? ''));
 if ($title==='') $issues[]='Informe o título.';
 if (!isset(categories()[(string)($row['category'] ?? '')])) $issues[]='Escolha uma categoria.';
 $content=(string)($row['content'] ?? '');
 $hasMedia=(bool)preg_match('~<(img|video|audio|iframe)\b|class="article-link"|class="shorts~i',preg_replace('~^<!--IEJN-BLOCKS:[^>]*-->~','',$content) ?? '');
 if (mb_strlen(text_plain($content))<20 && !$hasMedia) $issues[]='Escreva o texto do post.';
 if (trim((string)($row['image'] ?? ''))==='') $issues[]='Adicione a foto de capa.';
 return $issues;
}
/** Lê "AAAA-MM-DDTHH:MM" no horário de Brasília e devolve UTC, ou lança erro claro. */
function schedule_from_input(string $value): DateTimeImmutable {
 $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value,new DateTimeZone('America/Sao_Paulo'));
 if (!$date || $date->format('Y-m-d\TH:i')!==$value) throw new InvalidArgumentException('Informe a data e a hora do agendamento.');
 $utc=$date->setTimezone(new DateTimeZone('UTC'));$now=new DateTimeImmutable('now',new DateTimeZone('UTC'));
 if ($utc<=$now->modify('+1 minute')) throw new InvalidArgumentException('O agendamento precisa ser para uma data e hora futuras (horário de Brasília).');
 if ($utc>$now->modify('+2 years')) throw new InvalidArgumentException('Agende para no máximo 2 anos à frente.');
 return $utc;
}
function post_stage_saved_message(string $stage): string {
 return ['rascunho'=>'Rascunho salvo.','revisao'=>'Post salvo e marcado como em revisão.','pronto'=>'Post salvo e marcado como pronto para publicar.'][$stage].' Ele não aparece no blog até ser publicado.';
}
function utc_now_sql(): string {return (new DateTimeImmutable('now',new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');}
/**
 * Lista de posts. Padrão: só o que está no ar.
 * $includeScheduled: soma os agendados (Hub e administração). $includeDrafts: soma rascunhos (só administração).
 */
function all_posts(bool $includeScheduled=false,bool $includeDrafts=false): array {
 $where=$includeDrafts?'':' WHERE '.($includeScheduled?post_released_sql():post_visible_sql());
 $rows=db()->query('SELECT * FROM iejn_posts'.$where.' ORDER BY published_at DESC,id DESC')->fetchAll();
 return array_map('post_from_row',$rows);
}
/** Converte a linha de iejn_posts no formato usado pelas páginas. */
function post_from_row(array $r): array {
 $dt=new DateTimeImmutable($r['published_at'],new DateTimeZone('UTC'));
 $updated=!empty($r['updated_at'])?(new DateTimeImmutable($r['updated_at'],new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.uP'):null;
 return ['id'=>$r['id'],'slug'=>$r['slug'],'title'=>$r['title'],'date'=>$dt->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('Y-m-d'),'createdAt'=>$dt->format('Y-m-d\TH:i:s.uP'),'excerpt'=>$r['excerpt'],'content'=>$r['content'],'image'=>$r['image'],'alt'=>$r['title'],'category'=>$r['category'],'status'=>(string)($r['status'] ?? 'publicado'),'notes'=>(string)($r['notes'] ?? ''),'updatedAt'=>$updated,'likeIcon'=>$r['like_icon'] ?? null];
}
function init_schema(): void {
 $sql=file_get_contents(__DIR__.'/schema.sql');
 foreach (explode(';',$sql) as $statement) if (trim($statement)!=='') db()->exec($statement);
}
function seed_posts(PDO $pdo): void {
 $posts=json_decode(file_get_contents(__DIR__.'/data/posts.json'),true,512,JSON_THROW_ON_ERROR);
 $q=$pdo->prepare('INSERT INTO iejn_posts (id,slug,title,excerpt,content,image,category,published_at,submission_id) VALUES (?,?,?,?,?,?,?,?,?)');
 foreach ($posts as $p) {
  $dt=new DateTimeImmutable($p['createdAt'] ?? $p['date'].'T12:00:00-03:00');
  $q->execute([(string)$p['id'],$p['slug'],$p['title'],$p['excerpt'],$p['content'],$p['image'],category($p),$dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u'),'import-'.$p['id']]);
 }
}
function plain_html(string $body): string {
 return implode('',array_map(fn(string $p):string=>'<p>'.nl2br(e(trim($p)),false).'</p>',preg_split('/\n\s*\n/',$body,-1,PREG_SPLIT_NO_EMPTY)));
}
function store_cover(?array $photo): array {
 if (!is_array($photo) || !is_string($photo['tmp_name'] ?? null) || ($photo['error'] ?? UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) throw new InvalidArgumentException('Selecione uma foto válida de até 3 MB.');
 $tmp=$photo['tmp_name'];$size=filesize($tmp);
 if (!$size || $size>3*1024*1024 || !is_uploaded_file($tmp)) throw new InvalidArgumentException('A foto deve ter no máximo 3 MB.');
 $info=@getimagesize($tmp);$mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
 $types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
 if (!$info || !isset($types[$mime]) || ($info['mime'] ?? '')!==$mime || $info[0]*$info[1]>40000000) throw new InvalidArgumentException('Use uma imagem JPG, PNG, WebP ou GIF com até 40 megapixels.');
 $key=bin2hex(random_bytes(16)).'.'.$types[$mime];$target=__DIR__.'/uploads/'.$key;
 if (!move_uploaded_file($tmp,$target)) throw new RuntimeException('UPLOAD_WRITE_FAILED');
 chmod($target,0640);
 return [$key,$target];
}
function save_post(): never {
 if (!admin()) json_response(['error'=>'Entre novamente para publicar.'],401);
 if (!csrf_valid()) json_response(['error'=>'A sessão expirou. Recarregue a página e tente novamente.'],403);
 // publicacao: agora (padrão, compatível com versões anteriores), agendar ou preparo
 // (rascunho, em revisão ou pronto, escolhido em "etapa"). Preparo e agendado não aparecem no blog.
 $mode=input('publicacao',16);if($mode==='rascunho')$mode='preparo';if(!in_array($mode,['agora','agendar','preparo'],true))$mode='agora';
 $draft=$mode==='preparo';$stage=input('etapa',16);if(!in_array($stage,POST_PREPARING_STATES,true))$stage='rascunho';
 if ($mode!=='agora' && !posts_schema_ready()) json_response(['error'=>'O banco ainda não aceita rascunhos e agendamentos. Publique agora ou peça à administração para conferir a estrutura do banco.','code'=>'DATABASE_SCHEMA'],503);
 $title=input('titulo',180);$subtitle=input('subtitulo',300);$body=input('texto',100000);$cat=input('categoria',64);$submission=input('submissionId',64);$notes=input('observacoes',2000);
 if ($title==='' || mb_strlen($title)>180) json_response(['error'=>'Informe um título de até 180 caracteres.','field'=>'titulo'],422);
 if (mb_strlen($subtitle)>300) json_response(['error'=>'O subtítulo deve ter até 300 caracteres.','field'=>'subtitulo'],422);
 if (mb_strlen($notes)>2000) json_response(['error'=>'Use até 2.000 caracteres nas observações internas.','field'=>'observacoes'],422);
 if (!$draft && input('blocks',500000)==='' && ($body==='' || mb_strlen($body)>100000)) json_response(['error'=>'Informe o texto, com até 100.000 caracteres.','field'=>'texto'],422);
 if (mb_strlen($body)>100000) json_response(['error'=>'O texto deve ter até 100.000 caracteres.','field'=>'texto'],422);
 if (!isset(categories()[$cat]) && !($draft && $cat==='')) json_response(['error'=>'Selecione uma categoria válida.','field'=>'categoria'],422);
 if (!preg_match('/^[a-f0-9]{32}$/D',$submission)) json_response(['error'=>'Formulário inválido. Recarregue a página.'],422);
 $when=new DateTimeImmutable('now',new DateTimeZone('UTC'));
 if ($mode==='agendar') {try{$when=schedule_from_input(input('agendar_em',16));}catch(InvalidArgumentException $ex){json_response(['error'=>$ex->getMessage(),'field'=>'agendar_em'],422);}}
 $find=db()->prepare('SELECT id,slug'.(posts_schema_ready()?',status':'').' FROM iejn_posts WHERE submission_id=?');
 $answer=function(array $row,int $code=200): never {
  $status=(string)($row['status'] ?? 'publicado');
  // Rascunho e agendado voltam ao painel (o aviso fica na sessão); publicado abre o post.
  if ($status!=='publicado' || isset($row['scheduled'])) json_response(['url'=>public_path(MANAGE_URL),'status'=>isset($row['scheduled'])?'agendado':$status],$code);
  json_response(['url'=>public_path('/'.$row['slug'].'/'),'status'=>$status],$code);
 };
 $find->execute([$submission]);
 if ($row=$find->fetch()) {$q=db()->prepare('SELECT published_at FROM iejn_posts WHERE id=?');$q->execute([$row['id']]);if(new DateTimeImmutable((string)$q->fetchColumn(),new DateTimeZone('UTC'))>new DateTimeImmutable('now',new DateTimeZone('UTC')))$row['scheduled']=true;$answer($row);}
 $created=[];$target=null;
 try {
  $content=input('blocks',500000)!==''?build_article_blocks(null,$created,$draft):($subtitle!==''?'<p>'.e($subtitle).'</p>':'').plain_html($body);
  $image='';
  if (!$draft || ($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE) {[$key,$target]=store_cover($_FILES['foto'] ?? null);$image='/media/'.$key;}
 } catch (Throwable $error) {
  if ($target) @unlink($target);foreach ($created as $file) @unlink($file);
  if ($error instanceof InvalidArgumentException) json_response(['error'=>$error->getMessage()],422);
  throw $error;
 }
 $id=bin2hex(random_bytes(16));
 $base=trim(preg_replace('/[^a-z0-9]+/','-',normalize($title)),'-');
 $slug=substr($base ?: 'publicacao',0,120).'-'.substr($id,0,12);
 $excerpt=$subtitle ?: mb_substr(text_plain($content),0,400);
 try {
  if (posts_schema_ready()) {
   $q=db()->prepare('INSERT INTO iejn_posts (id,slug,title,excerpt,content,image,category,published_at,submission_id,status,notes,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
   $q->execute([$id,$slug,$title,$excerpt,$content,$image,$cat,$when->format('Y-m-d H:i:s.u'),$submission,$draft?$stage:'publicado',$notes!==''?$notes:null,utc_now_sql()]);
  } else {
   $q=db()->prepare('INSERT INTO iejn_posts (id,slug,title,excerpt,content,image,category,published_at,submission_id) VALUES (?,?,?,?,?,?,?,?,?)');
   $q->execute([$id,$slug,$title,$excerpt,$content,$image,$cat,$when->format('Y-m-d H:i:s.u'),$submission]);
  }
 } catch(Throwable $ex) {
  if ($target) @unlink($target);foreach ($created as $file) @unlink($file);
  $find->execute([$submission]);
  if ($previous=$find->fetch()) $answer($previous);
  throw $ex;
 }
 try{save_post_like_icon($id,like_icon_from_input());}catch(Throwable $ex){error_log('IEJN Blog: ícone da curtida não gravado ['.get_class($ex).'] '.$ex->getMessage());}
 $row=['id'=>$id,'slug'=>$slug,'status'=>$draft?$stage:'publicado'];if($mode==='agendar')$row['scheduled']=true;
 $_SESSION['management_notice']=$draft?post_stage_saved_message($stage):($mode==='agendar'?'Publicação agendada para '.$when->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('d/m/Y \à\s H:i').' (horário de Brasília). Até lá ela não aparece no blog.'.(newsletter_auto_on()?' Os assinantes recebem o e-mail automático alguns minutos depois de entrar no ar.':''):'');
 if ($mode==='agora') unset($_SESSION['management_notice']);
 $answer($row,201);
}
function serve_media(string $key): never {
 if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|gif|mp4|webm|mp3|ogg|wav)$/D',$key,$m)) {http_response_code(404);exit;}
 // Mídia de rascunho ou de post agendado só aparece para a administração (prévia).
 $q=db()->prepare('SELECT id FROM iejn_posts WHERE (image=? OR content LIKE ?) AND '.post_visible_sql().' LIMIT 1');$q->execute(['/media/'.$key,'%src="/media/'.$key.'"%']);
 $public=(bool)$q->fetchColumn();
 if (!$public && admin()) {$q=db()->prepare('SELECT id FROM iejn_posts WHERE image=? OR content LIKE ? LIMIT 1');$q->execute(['/media/'.$key,'%src="/media/'.$key.'"%']);$found=(bool)$q->fetchColumn();} else $found=$public;
 $path=__DIR__.'/uploads/'.$key;
 if (!$found || !is_file($path)) {http_response_code(404);exit;}
 header('Content-Type: '.['jpg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','gif'=>'image/gif','mp4'=>'video/mp4','webm'=>'video/webm','mp3'=>'audio/mpeg','ogg'=>'audio/ogg','wav'=>'audio/wav'][$m[1]]);
 header('Cache-Control: '.($public?'public, max-age=86400':'private, no-store'));header('Accept-Ranges: bytes');
 $size=filesize($path);$start=0;$end=$size-1;
 if (isset($_SERVER['HTTP_RANGE'])) {
  if (!preg_match('/^bytes=(\d*)-(\d*)$/D',$_SERVER['HTTP_RANGE'],$range) || ($range[1]==='' && $range[2]==='')) {http_response_code(416);header('Content-Range: bytes */'.$size);exit;}
  if ($range[1]==='') $start=max(0,$size-(int)$range[2]);
  else {$start=(int)$range[1];if($range[2]!=='')$end=min($end,(int)$range[2]);}
  if ($start>$end || $start>=$size) {http_response_code(416);header('Content-Range: bytes */'.$size);exit;}
  http_response_code(206);header('Content-Range: bytes '.$start.'-'.$end.'/'.$size);
 }
 header('Content-Length: '.($end-$start+1));if (($_SERVER['REQUEST_METHOD'] ?? '')==='HEAD') exit;
 $file=fopen($path,'rb');fseek($file,$start);$remaining=$end-$start+1;
 while ($remaining>0 && !feof($file)) {$chunk=fread($file,min(65536,$remaining));if($chunk===false || $chunk==='')break;echo $chunk;$remaining-=strlen($chunk);}fclose($file);exit;
}
// Imagem de prévia (Open Graph) para LinkedIn, WhatsApp, Facebook e X: 1200 × 630 px, JPEG leve.
// Segue o visual do card de feed do Instagram (share-cards.js): verde-noite, foto fundida ao fundo,
// logo em formato adesivo, faixa amarela da categoria, título em Poppins 800, "Conhecimento que move"
// em Yellowtail e o degradê amarelo → laranja na base. Gerada uma vez e guardada em uploads/og/.
// Sem FreeType (texto), cai para a versão só com a foto; se nem isso der, redireciona para a capa original.
const OG_CARD_VERSION='card-3';
function og_source_path(string $image): ?string {
 if (preg_match('~^/media/([a-f0-9]{32}\.(?:jpg|png|webp|gif))$~D',$image,$m)) $path=__DIR__.'/uploads/'.$m[1];
 elseif (preg_match('~^/assets/([A-Za-z0-9._-]+\.(?:jpe?g|png|webp|gif))$~Di',$image,$m)) $path=dirname(__DIR__).'/assets/'.$m[1];
 else return null;
 return is_file($path) ? $path : null;
}
function og_fingerprint(array $p): string {
 return hash('sha256',OG_CARD_VERSION.'|'.$p['slug'].'|'.$p['image'].'|'.$p['title'].'|'.($p['category'] ?? ''));
}
function og_image_url(array $p): string {
 if (!og_source_path((string)$p['image'])) return str_starts_with((string)$p['image'],'/') ? blog_canonical($p['image']) : (string)$p['image'];
 return blog_canonical('og/'.$p['slug'].'.jpg').'?v='.substr(og_fingerprint($p),0,10);
}
function og_open_image(string $source) {
 $info=@getimagesize($source);if(!$info || $info[0]<1 || $info[1]<1 || $info[0]*$info[1]>40000000) return false;
 @ini_set('memory_limit','256M');
 return match($info[2]){IMAGETYPE_JPEG=>@imagecreatefromjpeg($source),IMAGETYPE_PNG=>@imagecreatefrompng($source),IMAGETYPE_WEBP=>function_exists('imagecreatefromwebp')?@imagecreatefromwebp($source):false,IMAGETYPE_GIF=>@imagecreatefromgif($source),default=>false};
}
// Copia a imagem em modo "cover" para a área (x,y,w,h), com foco um pouco acima do centro.
function og_cover($dst,$src,int $x,int $y,int $w,int $h,float $focusY=.4): bool {
 [$sw,$sh]=[imagesx($src),imagesy($src)];$ratio=max($w/$sw,$h/$sh);$cw=(int)round($w/$ratio);$ch=(int)round($h/$ratio);
 $sx=(int)round(($sw-$cw)/2);$sy=(int)round(max(0,min($sh-$ch,($sh-$ch)*$focusY)));
 return imagecopyresampled($dst,$src,$x,$y,$sx,$sy,$w,$h,$cw,$ch);
}
function og_save($dst,string $target): bool {
 if (!is_dir(dirname($target))) @mkdir(dirname($target),0750,true);
 $tmp=$target.'.'.bin2hex(random_bytes(4)).'.tmp';imageinterlace($dst,true);
 $ok=imagejpeg($dst,$tmp,84);imagedestroy($dst);
 if (!$ok || !@rename($tmp,$target)) {@unlink($tmp);return false;}
 @chmod($target,0640);return true;
}
// Versão antiga, só com a foto recortada: usada quando o servidor não tem FreeType.
function og_render_photo(string $source,string $target): bool {
 $src=og_open_image($source);if(!$src) return false;
 $dst=imagecreatetruecolor(1200,630);imagefill($dst,0,0,imagecolorallocate($dst,6,26,23));
 $ok=og_cover($dst,$src,0,0,1200,630);imagedestroy($src);
 if (!$ok) {imagedestroy($dst);return false;}
 return og_save($dst,$target);
}
// Medidas em pixels: o GD recebe pontos e usa 96 dpi.
function og_pt(float $px): float {return $px*.75;}
function og_text_width(string $font,float $px,string $text,float $spacing=0): float {
 if ($spacing==0.0) {$b=imagettfbbox(og_pt($px),0,$font,$text);return $b[2]-$b[0];}
 $w=0;foreach (mb_str_split($text) as $ch) {$b=imagettfbbox(og_pt($px),0,$font,$ch);$w+=$b[2]-$b[0]+$spacing;}return $w-$spacing;
}
function og_draw_text($img,string $font,float $px,int $x,int $baseline,int $color,string $text,float $spacing=0): void {
 if ($spacing==0.0) {imagettftext($img,og_pt($px),0,$x,$baseline,$color,$font,$text);return;}
 foreach (mb_str_split($text) as $ch) {imagettftext($img,og_pt($px),0,(int)round($x),$baseline,$color,$font,$ch);$b=imagettfbbox(og_pt($px),0,$font,$ch);$x+=$b[2]-$b[0]+$spacing;}
}
function og_wrap(string $font,float $px,string $text,int $width): array {
 $rows=[];$line='';
 foreach (preg_split('/\s+/u',trim($text)) as $word) {
  $try=$line===''?$word:$line.' '.$word;
  if ($line!=='' && og_text_width($font,$px,$try)>$width) {$rows[]=$line;$line=$word;} else $line=$try;
 }
 if ($line!=='') $rows[]=$line;return $rows;
}
function og_fit_title(string $font,string $title,int $width,int $height,int $max,int $min,int $maxLines): array {
 for ($px=$max;$px>=$min;$px-=2) {
  $rows=og_wrap($font,$px,$title,$width);$tooWide=false;
  foreach ($rows as $r) if (og_text_width($font,$px,$r)>$width) $tooWide=true;
  if (!$tooWide && count($rows)<=$maxLines && count($rows)*$px*1.1<=$height) return [$rows,$px];
 }
 $rows=og_wrap($font,$min,$title,$width);
 if (count($rows)>$maxLines) {$rows=array_slice($rows,0,$maxLines);$last=$rows[$maxLines-1];while($last!=='' && og_text_width($font,$min,$last.'…')>$width)$last=preg_replace('/\s*\S+$/u','',$last);$rows[$maxLines-1]=($last!==''?$last:$rows[$maxLines-1]).'…';}
 return [$rows,$min];
}
function og_render(string $source,string $target,array $p=[]): bool {
 if (!function_exists('imagecreatetruecolor')) return false;
 $fonts=__DIR__.'/fonts/';$bold=$fonts.'Poppins-ExtraBold.ttf';$semi=$fonts.'Poppins-SemiBold.ttf';$hand=$fonts.'Yellowtail-Regular.ttf';
 if (!function_exists('imagettftext') || empty($p['title']) || !is_file($bold) || !is_file($semi) || !is_file($hand)) return og_render_photo($source,$target);
 $src=og_open_image($source);if(!$src) return false;
 [$W,$H,$PAD]=[1200,630,64];
 $img=imagecreatetruecolor($W,$H);imagealphablending($img,true);
 $noite=imagecolorallocate($img,6,26,23);imagefill($img,0,0,$noite);
 // Foto à direita em sangria, fundida ao verde-noite pela esquerda e pela base (como o card de feed, em paisagem).
 $photoX=440;if (!og_cover($img,$src,$photoX,0,$W-$photoX,$H)) {imagedestroy($src);imagedestroy($img);return false;}
 imagedestroy($src);
 $fade=380;
 for ($i=0;$i<$fade;$i++) {$t=$i/$fade;$a=(int)round(127*($t*$t*(3-2*$t)));imageline($img,$photoX+$i,0,$photoX+$i,$H,imagecolorallocatealpha($img,6,26,23,$a));}
 for ($y=0;$y<170;$y++) {$t=$y/170;imageline($img,$photoX,$H-1-$y,$W,$H-1-$y,imagecolorallocatealpha($img,6,26,23,(int)round(127*(.35+.65*$t))));}
 for ($y=0;$y<150;$y++) {$t=$y/150;imageline($img,0,$y,$W,$y,imagecolorallocatealpha($img,6,26,23,(int)round(127-127*.45*(1-$t))));}
 // Logo oficial em formato adesivo.
 $logoFile=dirname(__DIR__).'/assets/logo-adesivo.png';$logo=is_file($logoFile)?@imagecreatefrompng($logoFile):false;
 if ($logo) {$lh=104;$lw=(int)round(imagesx($logo)*$lh/imagesy($logo));imagecopyresampled($img,$logo,$PAD-10,34,0,0,$lw,$lh,imagesx($logo),imagesy($logo));imagedestroy($logo);}
 // Rodapé: frase manuscrita + endereço, ancorados embaixo.
 $amarelo=imagecolorallocate($img,253,211,31);$branco=imagecolorallocate($img,255,255,255);$claro=imagecolorallocate($img,184,199,193);
 $footerBase=$H-46;
 og_draw_text($img,$semi,19,$PAD,$footerBase,$claro,'Leia no Blog do EJN · escolajovensdenegocios.com/blog');
 og_draw_text($img,$hand,38,$PAD,$footerBase-36,$amarelo,'Conhecimento que move');
 // Título: maior tamanho que caiba na coluna de texto.
 $textW=600;$titleBottom=$footerBase-36-38-30;$titleTop=34+104+26+44+20;
 [$rows,$px]=og_fit_title($bold,(string)$p['title'],$textW,$titleBottom-$titleTop,58,34,4);
 $lineH=(int)round($px*1.1);$titleH=count($rows)*$lineH;$y0=$titleBottom-$titleH;
 foreach ($rows as $i=>$row) og_draw_text($img,$bold,$px,$PAD,(int)round($y0+$i*$lineH+$px*.86),$branco,$row);
 // Categoria em faixa amarela logo acima do título.
 $label=mb_strtoupper((string)($p['category_label'] ?? 'Blog do EJN'));$cpx=17;$sp=1.6;
 while (og_text_width($bold,$cpx,$label,$sp)>$textW-40 && mb_strlen($label)>3) $label=rtrim(mb_substr($label,0,-2)).'…';
 $stripH=40;$stripTop=$y0-20-$stripH;$lw=(int)round(og_text_width($bold,$cpx,$label,$sp))+36;
 imagefilledrectangle($img,$PAD,$stripTop,$PAD+$lw,$stripTop+$stripH,$amarelo);
 og_draw_text($img,$bold,$cpx,$PAD+18,$stripTop+(int)round($stripH/2+$cpx*.36),$noite,$label,$sp);
 // Degradê amarelo → laranja na base.
 for ($x=0;$x<$W;$x++) {$t=$x/$W;[$r,$g,$b]=$t<.55?[253+(245-253)*$t/.55,211+(165-211)*$t/.55,31+(36-31)*$t/.55]:[245+(232-245)*($t-.55)/.45,165+(137-165)*($t-.55)/.45,36+(26-36)*($t-.55)/.45];imageline($img,$x,$H-10,$x,$H,imagecolorallocate($img,(int)$r,(int)$g,(int)$b));}
 return og_save($img,$target);
}
function serve_og_image(string $slug): never {
 $q=db()->prepare('SELECT slug,title,image,category FROM iejn_posts WHERE slug=? AND '.post_visible_sql().' LIMIT 1');$q->execute([$slug]);$p=$q->fetch(PDO::FETCH_ASSOC);
 if (!$p || !is_string($p['image'])) {http_response_code(404);exit;}
 $image=$p['image'];$source=og_source_path($image);
 if (!$source) {if(preg_match('~^https://~i',$image))redirect_external($image);http_response_code(404);exit;}
 $p['category_label']=categories()[$p['category']]['label'] ?? 'Blog do EJN';
 $target=__DIR__.'/uploads/og/'.og_fingerprint($p).'.jpg';
 if (!is_file($target) && !og_render($source,$target,$p)) {header('Cache-Control: public, max-age=3600');redirect(str_starts_with($image,'/')?$image:'/blog/',302);}
 while (ob_get_level()>($GLOBALS['iejn_response_base'] ?? 0)) ob_end_clean();
 header('Content-Type: image/jpeg');header('Cache-Control: public, max-age=604800');header('Content-Length: '.filesize($target));
 if (($_SERVER['REQUEST_METHOD'] ?? '')!=='HEAD') readfile($target);
 exit;
}
function redirect_external(string $url): never {header('Location: '.$url,true,302);exit;}
