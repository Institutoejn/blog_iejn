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
// Posts agendados (published_at no futuro) só aparecem para a administração e para o Hub.
function all_posts(bool $includeScheduled=false): array {
 $rows=db()->query('SELECT * FROM iejn_posts'.($includeScheduled?'':' WHERE published_at<=UTC_TIMESTAMP(6)').' ORDER BY published_at DESC,id DESC')->fetchAll();
 return array_map(function(array $r): array {
  $dt=new DateTimeImmutable($r['published_at'],new DateTimeZone('UTC'));
  return ['id'=>$r['id'],'slug'=>$r['slug'],'title'=>$r['title'],'date'=>$dt->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('Y-m-d'),'createdAt'=>$dt->format('Y-m-d\TH:i:s.uP'),'excerpt'=>$r['excerpt'],'content'=>$r['content'],'image'=>$r['image'],'alt'=>$r['title'],'category'=>$r['category']];
 },$rows);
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
 $title=input('titulo',180);$subtitle=input('subtitulo',300);$body=input('texto',100000);$cat=input('categoria',64);$submission=input('submissionId',64);
 if ($title==='' || mb_strlen($title)>180) json_response(['error'=>'Informe um título de até 180 caracteres.','field'=>'titulo'],422);
 if (mb_strlen($subtitle)>300) json_response(['error'=>'O subtítulo deve ter até 300 caracteres.','field'=>'subtitulo'],422);
 if (input('blocks',500000)==='' && ($body==='' || mb_strlen($body)>100000)) json_response(['error'=>'Informe o texto, com até 100.000 caracteres.','field'=>'texto'],422);
 if (!isset(categories()[$cat])) json_response(['error'=>'Selecione uma categoria válida.','field'=>'categoria'],422);
 if (!preg_match('/^[a-f0-9]{32}$/D',$submission)) json_response(['error'=>'Formulário inválido. Recarregue a página.'],422);
 $find=db()->prepare('SELECT slug FROM iejn_posts WHERE submission_id=?');$find->execute([$submission]);
 if ($slug=$find->fetchColumn()) json_response(['url'=>public_path('/'.$slug.'/')]);
 $created=[];
 try {
  $content=input('blocks',500000)!==''?build_article_blocks(null,$created):($subtitle!==''?'<p>'.e($subtitle).'</p>':'').plain_html($body);
  [$key,$target]=store_cover($_FILES['foto'] ?? null);
 } catch (Throwable $error) {
  foreach ($created as $file) @unlink($file);
  if ($error instanceof InvalidArgumentException) json_response(['error'=>$error->getMessage()],422);
  throw $error;
 }
 $id=bin2hex(random_bytes(16));
 $base=trim(preg_replace('/[^a-z0-9]+/','-',normalize($title)),'-');
 $slug=substr($base ?: 'publicacao',0,120).'-'.substr($id,0,12);
 try {
  $q=db()->prepare('INSERT INTO iejn_posts (id,slug,title,excerpt,content,image,category,published_at,submission_id) VALUES (?,?,?,?,?,?,?,?,?)');
  $q->execute([$id,$slug,$title,$subtitle ?: mb_substr(text_plain($content),0,400),$content,'/media/'.$key,$cat,(new DateTimeImmutable('now',new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),$submission]);
 } catch(Throwable $ex) {
  @unlink($target);foreach ($created as $file) @unlink($file);
  $find->execute([$submission]);
  if ($previous=$find->fetchColumn()) json_response(['url'=>public_path('/'.$previous.'/')]);
  throw $ex;
 }
 json_response(['url'=>public_path('/'.$slug.'/')],201);
}
function serve_media(string $key): never {
 if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|gif|mp4|webm|mp3|ogg|wav)$/D',$key,$m)) {http_response_code(404);exit;}
 $q=db()->prepare('SELECT id FROM iejn_posts WHERE image=? OR content LIKE ? LIMIT 1');$q->execute(['/media/'.$key,'%src="/media/'.$key.'"%']);
 $path=__DIR__.'/uploads/'.$key;
 if (!$q->fetchColumn() || !is_file($path)) {http_response_code(404);exit;}
 header('Content-Type: '.['jpg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','gif'=>'image/gif','mp4'=>'video/mp4','webm'=>'video/webm','mp3'=>'audio/mpeg','ogg'=>'audio/ogg','wav'=>'audio/wav'][$m[1]]);
 header('Cache-Control: public, max-age=86400');header('Accept-Ranges: bytes');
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
// Imagem de prévia (Open Graph) para WhatsApp, LinkedIn e Facebook: 1200 × 630 px, JPEG leve,
// recortada com foco um pouco acima do centro. Gerada uma vez e guardada em uploads/og/.
// Se o servidor não conseguir gerar (GD ausente, formato sem suporte, memória), redireciona para a capa original.
function og_source_path(string $image): ?string {
 if (preg_match('~^/media/([a-f0-9]{32}\.(?:jpg|png|webp|gif))$~D',$image,$m)) $path=__DIR__.'/uploads/'.$m[1];
 elseif (preg_match('~^/assets/([A-Za-z0-9._-]+\.(?:jpe?g|png|webp|gif))$~Di',$image,$m)) $path=dirname(__DIR__).'/assets/'.$m[1];
 else return null;
 return is_file($path) ? $path : null;
}
function og_image_url(array $p): string {
 if (!og_source_path((string)$p['image'])) return str_starts_with((string)$p['image'],'/') ? blog_canonical($p['image']) : (string)$p['image'];
 return blog_canonical('og/'.$p['slug'].'.jpg').'?v='.substr(hash('sha256',(string)$p['image']),0,10);
}
function og_render(string $source,string $target): bool {
 if (!function_exists('imagecreatetruecolor')) return false;
 $info=@getimagesize($source);if(!$info || $info[0]<1 || $info[1]<1 || $info[0]*$info[1]>40000000) return false;
 @ini_set('memory_limit','256M');
 $src=match($info[2]){IMAGETYPE_JPEG=>@imagecreatefromjpeg($source),IMAGETYPE_PNG=>@imagecreatefrompng($source),IMAGETYPE_WEBP=>function_exists('imagecreatefromwebp')?@imagecreatefromwebp($source):false,IMAGETYPE_GIF=>@imagecreatefromgif($source),default=>false};
 if (!$src) return false;
 [$w,$h]=[1200,630];[$sw,$sh]=[$info[0],$info[1]];
 $ratio=max($w/$sw,$h/$sh);$cw=(int)round($w/$ratio);$ch=(int)round($h/$ratio);
 $sx=(int)round(($sw-$cw)/2);$sy=(int)round(max(0,min($sh-$ch,($sh-$ch)*.4)));
 $dst=imagecreatetruecolor($w,$h);imagefill($dst,0,0,imagecolorallocate($dst,6,26,23));
 $ok=imagecopyresampled($dst,$src,0,0,$sx,$sy,$w,$h,$cw,$ch);imagedestroy($src);
 if (!$ok) {imagedestroy($dst);return false;}
 if (!is_dir(dirname($target))) @mkdir(dirname($target),0750,true);
 $tmp=$target.'.'.bin2hex(random_bytes(4)).'.tmp';imageinterlace($dst,true);
 $ok=imagejpeg($dst,$tmp,82);imagedestroy($dst);
 if (!$ok || !@rename($tmp,$target)) {@unlink($tmp);return false;}
 @chmod($target,0640);return true;
}
function serve_og_image(string $slug): never {
 $q=db()->prepare('SELECT image FROM iejn_posts WHERE slug=? AND published_at<=UTC_TIMESTAMP(6) LIMIT 1');$q->execute([$slug]);$image=$q->fetchColumn();
 if (!is_string($image)) {http_response_code(404);exit;}
 $source=og_source_path($image);
 if (!$source) {if(preg_match('~^https://~i',$image))redirect_external($image);http_response_code(404);exit;}
 $target=__DIR__.'/uploads/og/'.hash('sha256',$slug.'|'.$image).'.jpg';
 if (!is_file($target) && !og_render($source,$target)) {header('Cache-Control: public, max-age=3600');redirect(str_starts_with($image,'/')?$image:'/blog/',302);}
 while (ob_get_level()>($GLOBALS['iejn_response_base'] ?? 0)) ob_end_clean();
 header('Content-Type: image/jpeg');header('Cache-Control: public, max-age=604800');header('Content-Length: '.filesize($target));
 if (($_SERVER['REQUEST_METHOD'] ?? '')!=='HEAD') readfile($target);
 exit;
}
function redirect_external(string $url): never {header('Location: '.$url,true,302);exit;}
