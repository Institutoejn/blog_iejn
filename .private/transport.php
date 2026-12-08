<?php
declare(strict_types=1);

class PostSaveConflict extends InvalidArgumentException {}

function request_wants_json(): bool {
 $accept=strtolower($_SERVER['HTTP_ACCEPT'] ?? '');
 $path=parse_url($_SERVER['REQUEST_URI'] ?? '/',PHP_URL_PATH) ?: '/';
 return str_contains($accept,'application/json') || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')==='xmlhttprequest' || (is_string($_POST['ajax'] ?? null) && $_POST['ajax']==='1') || (bool)preg_match('~/api/[^/]+~',$path);
}
function ini_bytes(string $value): int {
 $value=trim($value);if($value==='' || (float)$value<=0)return 0;
 $unit=strtolower(substr($value,-1));$factor=['k'=>1024,'m'=>1048576,'g'=>1073741824][$unit] ?? 1;
 return (int)min(PHP_INT_MAX,(float)$value*$factor);
}
function app_upload_limits(): array {
 $php=ini_bytes((string)ini_get('post_max_size'));
 return ['postBytes'=>min(60*1048576,$php>0?$php:PHP_INT_MAX),'fileBytes'=>ini_bytes((string)ini_get('upload_max_filesize')),'maxFiles'=>(int)ini_get('max_file_uploads')];
}
function reject_bad_post(): void {
 if(($_SERVER['REQUEST_METHOD'] ?? 'GET')!=='POST')return;
 $length=(int)($_SERVER['CONTENT_LENGTH'] ?? 0);$limit=app_upload_limits()['postBytes'];
 if($length>$limit){
  $message='O envio excede o limite ativo de '.number_format($limit/1048576,1,',','.').' MB da hospedagem. Reduza os arquivos ou ajuste post_max_size no painel PHP.';
  if(request_wants_json())json_response(['error'=>$message,'code'=>'POST_TOO_LARGE'],413);
  http_response_code(413);echo auth_page('Envio acima do limite',$message,'');exit;
 }
 $type=strtolower($_SERVER['CONTENT_TYPE'] ?? '');
 if($length>0 && !$_POST && !$_FILES && (str_starts_with($type,'multipart/form-data') || str_starts_with($type,'application/x-www-form-urlencoded'))){
  if(request_wants_json())json_response(['error'=>'O servidor não recebeu os campos do formulário. Confira os limites PHP e tente novamente sem arquivos novos.','code'=>'POST_EMPTY'],422);
 }
}
function save_request_hash(): string {
 $values=[];foreach(['id','revision','titulo','resumo','categoria','texto','blocks'] as $key)$values[$key]=is_string($_POST[$key] ?? null)?$_POST[$key]:'';
 $files=[];foreach($_FILES as $name=>$file){
  if(!is_array($file)||!is_string($file['tmp_name'] ?? null))continue;
  $files[$name]=['error'=>$file['error'] ?? -1,'sha256'=>is_uploaded_file($file['tmp_name'])?hash_file('sha256',$file['tmp_name']):''];
 }ksort($files);$values['files']=$files;
 return hash('sha256',serialize($values));
}
function saved_receipt(string $html): array {
 if(!preg_match('~^<!--IEJN-BLOCKS:([A-Za-z0-9+/=]+)-->~',$html,$m))return [];
 $metadata=json_decode(base64_decode($m[1],true) ?: '',true);
 return is_array($metadata['receipt'] ?? null)?$metadata['receipt']:[];
}
function stamp_save_receipt(string $html,string $operation,string $requestHash): string {
 if($operation==='')return $html;
 if(preg_match('~^<!--IEJN-BLOCKS:([A-Za-z0-9+/=]+)-->~',$html,$m)){
  $meta=json_decode(base64_decode($m[1],true) ?: '',true,512,JSON_THROW_ON_ERROR);$body=substr($html,strlen($m[0]));
 }else{$meta=['v'=>1,'blocks'=>[['type'=>'legacy','text'=>'Conteúdo original preservado','html'=>$html]]];$body=$html;}
 $meta['receipt']=['operation'=>$operation,'requestHash'=>$requestHash];
 return '<!--IEJN-BLOCKS:'.base64_encode(json_encode($meta,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)).'-->'.$body;
}
function transport_endpoints(string $path,string $method): void {
 if(!in_array($path,['/api/editor/save-status','/api/editor/create-status','/api/editor/health','/api/editor/session'],true))return;
 if($method!=='GET')json_response(['error'=>'Método não permitido.','code'=>'METHOD_NOT_ALLOWED'],405);
 if(!admin())json_response(['error'=>'Sua sessão expirou. Entre novamente para continuar.','code'=>'AUTH_REQUIRED'],401);
 if($path==='/api/editor/session')json_response(['csrf'=>csrf(),'limits'=>app_upload_limits(),'canFormat'=>class_exists('DOMDocument')]);
 if($path==='/api/editor/health'){
  $q=db()->query('SELECT id,slug,title,excerpt,content,image,category,published_at,submission_id FROM iejn_posts LIMIT 1');$q->fetch();
  $checks=['database'=>true,'dom'=>class_exists('DOMDocument'),'mbstring'=>extension_loaded('mbstring'),'fileinfo'=>class_exists('finfo'),'uploadsWritable'=>is_dir(__DIR__.'/uploads')&&is_writable(__DIR__.'/uploads')];
  json_response(['ready'=>!in_array(false,$checks,true),'checks'=>$checks,'limits'=>app_upload_limits()]);
 }
 if($path==='/api/editor/create-status'){
  $submission=is_string($_GET['submission'] ?? null)?$_GET['submission']:'';
  if(!preg_match('/^[a-f0-9]{32}$/D',$submission))json_response(['error'=>'Identificador de publicação inválido.','code'=>'INVALID_REQUEST'],422);
  $q=db()->prepare('SELECT slug FROM iejn_posts WHERE submission_id=? AND '.post_visible_sql());$q->execute([$submission]);$slug=$q->fetchColumn();
  if(!is_string($slug)){$q=db()->prepare('SELECT id FROM iejn_posts WHERE submission_id=?');$q->execute([$submission]);if($q->fetchColumn())json_response(['saved'=>true,'url'=>public_path(MANAGE_URL),'status'=>'preparo']);}
  json_response(['saved'=>is_string($slug),'url'=>is_string($slug)?public_path('/'.$slug.'/'):null]);
 }
 $id=is_string($_GET['id'] ?? null)?$_GET['id']:'';$operation=is_string($_GET['operation'] ?? null)?$_GET['operation']:'';
 if($id===''||strlen($id)>64||!preg_match('/^[a-f0-9]{32}$/D',$operation))json_response(['error'=>'Identificador de salvamento inválido.','code'=>'INVALID_REQUEST'],422);
 $q=db()->prepare('SELECT content FROM iejn_posts WHERE id=?');$q->execute([$id]);$content=$q->fetchColumn();
 if(!is_string($content))json_response(['error'=>'Esta publicação foi removida.','code'=>'POST_NOT_FOUND'],404);
 $receipt=saved_receipt($content);$confirmed=is_string($receipt['operation'] ?? null)&&hash_equals($receipt['operation'],$operation);
 json_response(['saved'=>$confirmed,'url'=>$confirmed?public_path(MANAGE_URL):null]);
}
function transport_error(Throwable $error): never {
 $reference=bin2hex(random_bytes(6));$code='SERVER_ERROR';$message='O servidor não concluiu a solicitação. Tente novamente. Se persistir, informe o código de atendimento.';
 if($error instanceof PDOException){
  $number=(int)($error->errorInfo[1] ?? 0);$code='DATABASE_ERROR';$message='Não foi possível gravar no banco agora. Suas alterações continuam no formulário.';
  if(in_array($number,[1054,1146],true)){$code='DATABASE_SCHEMA';$message='A estrutura do banco precisa ser conferida antes de salvar. Informe o código de atendimento à administração.';}
  elseif($number===1406){$code='DATABASE_FIELD_LIMIT';$message='O conteúdo excedeu o tamanho de um campo do banco. É preciso conferir a estrutura da tabela, sem apagar os posts.';}
  elseif(in_array($number,[1205,1213],true)){$code='DATABASE_BUSY';$message='O banco está ocupado com outra gravação. Aguarde alguns segundos e tente salvar novamente.';}
 }
 if(!class_exists('DOMDocument') && str_contains($error->getMessage(),'DOMDocument')){$code='PHP_DOM_REQUIRED';$message='A extensão DOM/XML do PHP precisa estar ativa na Hostinger para salvar o texto formatado.';}
 error_log('IEJN Blog ref='.$reference.' code='.$code.' ['.get_class($error).'] '.$error->getMessage());
 http_response_code(503);header('X-IEJN-Error-Reference: '.$reference);
 if(request_wants_json())json_response(['error'=>$message.' Código: '.$reference.'.','code'=>$code,'reference'=>$reference],503);
 try{echo document('Não foi possível concluir','<main id="content" class="status-page"><div class="shell"><span class="badge">Algo deu errado</span><h1>Não foi possível concluir</h1><p>'.e($message).'</p><p class="status-code">Código de atendimento: <strong>'.e($reference).'</strong></p><a class="btn btn--destaque" href="'.e(public_path(MANAGE_URL)).'">Voltar à administração</a></div></main>');}catch(Throwable){echo '<!doctype html><html lang="pt-BR"><meta charset="utf-8"><p>O blog está temporariamente indisponível. Código: '.htmlspecialchars($reference,ENT_QUOTES,'UTF-8').'</p></html>';}exit;
}
