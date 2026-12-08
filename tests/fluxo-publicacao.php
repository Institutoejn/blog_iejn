<?php
declare(strict_types=1);
/*
 * Teste de ponta a ponta de rascunho, agendamento e publicação (SOMENTE AMBIENTE LOCAL).
 * Cria, altera e apaga posts de teste no banco configurado em .private/config.php.
 * Nunca rode contra o banco do site no ar.
 *
 * Uso: php tests/fluxo-publicacao.php http://localhost:8080 email@admin senha
 * Requer o servidor local (php -S) e, para a parte da newsletter, o módulo de leitores
 * instalado com um provedor de captura em .private/readers-config.php.
 */
if (PHP_SAPI!=='cli') exit(1);
[$self,$base,$email,$password]=$argv+[null,'http://localhost:8080','',''];
require __DIR__.'/../.private/bootstrap.php';
require __DIR__.'/../.private/blocks.php';
if (!preg_match('~^https?://(localhost|127\.0\.0\.1)(:\d+)?$~',(string)$base) || !preg_match('~^(localhost|127\.0\.0\.1)$~',(string)config()['db_host'])) {fwrite(STDERR,"Recusado: este teste só roda em servidor e banco locais.\n");exit(1);}

$fails=0;
function check(bool $ok,string $message): void {global $fails;echo ($ok?'OK   ':'FALHA ').$message."\n";if(!$ok)$fails++;}
$jar=tempnam(sys_get_temp_dir(),'iejn');
function http(string $method,string $path,array $fields=[],array $headers=[],bool $cookies=true,bool $multipart=false): array {
 global $base,$jar;
 $ch=curl_init($base.$path);
 curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_FOLLOWLOCATION=>false]);
 if ($cookies) curl_setopt_array($ch,[CURLOPT_COOKIEJAR=>$jar,CURLOPT_COOKIEFILE=>$jar]);
 if ($method==='POST') curl_setopt($ch,CURLOPT_POSTFIELDS,$multipart?$fields:http_build_query($fields));
 $raw=(string)curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$size=curl_getinfo($ch,CURLINFO_HEADER_SIZE);curl_close($ch);
 return ['code'=>$code,'headers'=>substr($raw,0,$size),'body'=>substr($raw,$size),'json'=>json_decode(substr($raw,$size),true)];
}
function csrf_from(string $html): string {preg_match('/name="csrf" value="([a-f0-9]{64})"/',$html,$m);return $m[1] ?? '';}
function blocks(string $text): string {return json_encode($text===''?[['type'=>'text','text'=>'']]:[['type'=>'text','text'=>$text]]);}
function cover(): CURLFile {
 $path=sys_get_temp_dir().'/iejn-capa-teste.jpg';
 if (!is_file($path)) {$img=imagecreatetruecolor(1200,800);imagefill($img,0,0,imagecolorallocate($img,253,211,31));imagejpeg($img,$path,80);}
 return new CURLFile($path,'image/jpeg','capa.jpg');
}
function row(string $title): ?array {$q=db()->prepare('SELECT * FROM iejn_posts WHERE title=?');$q->execute([$title]);return $q->fetch() ?: null;}
function anonymous(string $path): array {return http('GET',$path,[],[],false);}
function public_everywhere(array $row): array {
 $list=anonymous('/blog/')['body'];$search=anonymous('/blog/?q='.rawurlencode($row['title']))['body'];
 return ['listagem'=>str_contains($list,'/'.$row['slug'].'/'),'busca'=>str_contains($search,'/'.$row['slug'].'/'),'sitemap'=>str_contains(anonymous('/sitemap.xml')['body'],'/'.$row['slug'].'/'),'pagina'=>anonymous('/'.$row['slug'].'/')['code']===200,'og'=>anonymous('/og/'.$row['slug'].'.jpg')['code']===200,'capa'=>$row['image']!==''&&anonymous($row['image'])['code']===200];
}
function hidden_everywhere(array $row,string $label): void {
 foreach (public_everywhere($row) as $place=>$visible) check(!$visible,"$label: não aparece para o público ($place)");
}
function visible_everywhere(array $row,string $label): void {
 foreach (public_everywhere($row) as $place=>$visible) check($visible,"$label: aparece para o público ($place)");
}
$hub=fn(string $method,string $path,array $json=[])=>(function() use($method,$path,$json){global $base;$ch=curl_init($base.$path);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.config()['hub_api_token'],'Content-Type: application/json','Accept: application/json']]);if($json)curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($json));$body=(string)curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);return ['code'=>$code,'json'=>json_decode($body,true)];})();

$suffix=bin2hex(random_bytes(3));
$titles=['rascunho'=>"Teste rascunho $suffix",'agendado'=>"Teste agendado $suffix",'agora'=>"Teste publicado agora $suffix",'hub'=>"Teste hub agendado $suffix",'retirado'=>"Teste tirado do ar $suffix"];

// ---------- Entrar ----------
$login=http('GET','/entrar/');
$r=http('POST','/entrar/',['csrf'=>csrf_from($login['body']),'email'=>$email,'senha'=>$password]);
check($r['code']===303,'Login da administração');
$csrf=csrf_from(http('GET','/blog/criar/')['body']);
check($csrf!=='','Página /criar/ abre com o formulário');
$create=fn(array $fields)=>http('POST','/api/posts',$fields+['csrf'=>$csrf,'submissionId'=>bin2hex(random_bytes(16))],['Accept: application/json'],true,true);

// ---------- Rascunho: só título ----------
$r=$create(['titulo'=>$titles['rascunho'],'categoria'=>'','blocks'=>blocks(''),'publicacao'=>'preparo','etapa'=>'rascunho','observacoes'=>'Conferir dados']);
check($r['code']===201 && str_ends_with((string)($r['json']['url'] ?? ''),'/gerenciar/'),'Rascunho salvo só com título volta ao painel');
$draft=row($titles['rascunho']);
check($draft && $draft['status']==='rascunho' && $draft['image']==='' && $draft['notes']==='Conferir dados','Rascunho gravado com situação, sem capa e com observação');
hidden_everywhere($draft,'Rascunho');
check(str_contains(anonymous('/'.$draft['slug'].'/')['body'],'Página não') ,'Rascunho dá 404 para visitante');
$preview=http('GET','/'.$draft['slug'].'/');
check($preview['code']===200 && str_contains($preview['body'],'preview-banner') && str_contains($preview['body'],'noindex'),'Administração vê a prévia do rascunho com aviso e noindex');
$panel=http('GET','/blog/gerenciar/?situacao=preparo')['body'];
check(str_contains($panel,$titles['rascunho']) && str_contains($panel,'status-badge--rascunho'),'Painel lista o rascunho em "Em preparo"');

// ---------- Publicar sem requisitos é recusado ----------
$edit=http('GET','/blog/gerenciar/?editar='.$draft['id'])['body'];
preg_match('/name="revision" value="([a-f0-9]{64})"/',$edit,$rev);
check(str_contains($edit,'Antes de publicar, falta'),'Edição mostra o que falta para publicar');
$r=http('POST','/blog/gerenciar/',['csrf'=>$csrf,'action'=>'save','id'=>$draft['id'],'revision'=>$rev[1] ?? '','titulo'=>$titles['rascunho'],'resumo'=>'','categoria'=>'empreendedorismo','blocks'=>blocks('Texto curto'),'publicacao'=>'agora','ajax'=>'1','operation'=>bin2hex(random_bytes(16))],['Accept: application/json'],true,true);
check($r['code']===422 && str_contains((string)($r['json']['error'] ?? ''),'falta'),'Publicar sem capa e sem texto é recusado com o motivo');
check(row($titles['rascunho'])['status']==='rascunho','Rascunho continua em preparo depois da recusa');

// ---------- Rascunho -> revisão -> publicar agora ----------
$text='Este é um texto completo de teste para publicação, com mais de vinte caracteres.';
$r=http('POST','/blog/gerenciar/',['csrf'=>$csrf,'action'=>'save','id'=>$draft['id'],'revision'=>$rev[1] ?? '','titulo'=>$titles['rascunho'],'resumo'=>'Resumo','categoria'=>'empreendedorismo','blocks'=>blocks($text),'publicacao'=>'preparo','etapa'=>'revisao','observacoes'=>'','foto'=>cover(),'ajax'=>'1','operation'=>bin2hex(random_bytes(16))],['Accept: application/json'],true,true);
$draft=row($titles['rascunho']);
check($r['code']===200 && $draft['status']==='revisao' && $draft['image']!=='' && $draft['notes']===null,'Rascunho vai para "Em revisão" com capa e texto');
hidden_everywhere($draft,'Em revisão');
check(http('GET',$draft['image'])['code']===200 && anonymous($draft['image'])['code']===404,'Capa de post em preparo só abre para a administração');

// ---------- Criar agendado ----------
$future=(new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo')))->modify('+2 days')->format('Y-m-d\TH:i');
$past=(new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo')))->modify('-1 hour')->format('Y-m-d\TH:i');
$r=$create(['titulo'=>$titles['agendado'],'categoria'=>'empreendedorismo','blocks'=>blocks($text),'publicacao'=>'agendar','agendar_em'=>$past,'foto'=>cover()]);
check($r['code']===422 && ($r['json']['field'] ?? '')==='agendar_em','Agendar no passado é recusado');
$r=$create(['titulo'=>$titles['agendado'],'categoria'=>'empreendedorismo','blocks'=>blocks($text),'publicacao'=>'agendar','agendar_em'=>$future,'foto'=>cover()]);
$scheduled=row($titles['agendado']);
check($r['code']===201 && $scheduled && $scheduled['status']==='publicado','Post agendado criado');
$expectedUtc=(new DateTimeImmutable($future,new DateTimeZone('America/Sao_Paulo')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i');
check(substr((string)$scheduled['published_at'],0,16)===$expectedUtc,'Horário de Brasília convertido para UTC no banco');
hidden_everywhere($scheduled,'Agendado');
check(str_contains(http('GET','/blog/gerenciar/?situacao=agendados')['body'],$titles['agendado']),'Painel lista o agendado em "Agendados"');

// ---------- Publicar agora direto ----------
$r=$create(['titulo'=>$titles['agora'],'categoria'=>'empreendedorismo','blocks'=>blocks($text),'publicacao'=>'agora','foto'=>cover()]);
$now=row($titles['agora']);
check($r['code']===201 && str_contains((string)($r['json']['url'] ?? ''),'/'.$now['slug'].'/'),'Publicar agora devolve o endereço do post');
visible_everywhere($now,'Publicado agora');

// ---------- Hub: estatísticas não contam rascunhos ----------
$stats=$hub('GET','/api/hub/stats');
$ids=array_column($stats['json']['posts']['items'] ?? [],'id');$sched=array_column($stats['json']['posts']['scheduledItems'] ?? [],'id');
check($stats['code']===200 && !in_array($draft['id'],$ids,true) && !in_array($draft['id'],$sched,true),'Hub não recebe o rascunho na lista de posts');
check(in_array($scheduled['id'],$sched,true) && !in_array($scheduled['id'],$ids,true),'Hub vê o agendado só em scheduledItems');
check(($stats['json']['posts']['drafts'] ?? -1)>=1,'Hub recebe a contagem de rascunhos');
$hubPost=$hub('POST','/api/hub/posts',['title'=>$titles['hub'],'subtitle'=>'Do Hub','category'=>'empreendedorismo','submissionId'=>bin2hex(random_bytes(16)),'contentHtml'=>'<p>'.$text.'</p>','coverBase64'=>base64_encode((string)file_get_contents(sys_get_temp_dir().'/iejn-capa-teste.jpg')),'publishAt'=>(new DateTimeImmutable('+3 days'))->format(DATE_ATOM)]);
$fromHub=row($titles['hub']);
check($hubPost['code']===201 && ($hubPost['json']['scheduled'] ?? false)===true && $fromHub['status']==='publicado','Agendamento vindo do Hub continua funcionando');
hidden_everywhere($fromHub,'Agendado pelo Hub');

// ---------- Hora do agendamento chega ----------
if (function_exists('r_installed') || is_file(__DIR__.'/../.private/readers.php')) require_once __DIR__.'/../.private/readers.php';
$readers=false;try{$readers=r_installed()&&r_setting('automatic')==='1'&&r_channel_live('email');}catch(Throwable){}
$mailsBefore=$readers?(int)db()->query("SELECT COUNT(*) FROM iejn_r_queue WHERE kind='each'")->fetchColumn():0;
db()->prepare('UPDATE iejn_posts SET published_at=UTC_TIMESTAMP(6) - INTERVAL 1 SECOND WHERE id=?')->execute([$scheduled['id']]);
$scheduled=row($titles['agendado']);
visible_everywhere($scheduled,'Agendado depois da hora');
if ($readers) {
 $worker=fn()=>shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/../.private/readers/worker.php').' 2>&1');
 $worker();$worker();
 $campaign=r_query("SELECT COUNT(*) FROM iejn_r_campaigns WHERE JSON_UNQUOTE(JSON_EXTRACT(snapshot,'$[0].id'))=?",[$scheduled['id']])->fetchColumn();
 $draftCampaign=r_query("SELECT COUNT(*) FROM iejn_r_campaigns WHERE JSON_UNQUOTE(JSON_EXTRACT(snapshot,'$[0].id')) IN (?,?)",[$draft['id'],$fromHub['id']])->fetchColumn();
 check((int)$campaign===1,'Newsletter do agendado é criada quando a hora chega');
 check((int)$draftCampaign===0,'Rascunho e agendado futuro não geram newsletter');
 $sent=(int)db()->query("SELECT COUNT(*) FROM iejn_r_queue WHERE kind='each'")->fetchColumn();
 check($sent>$mailsBefore,'E-mail do post entra na fila e é processado pelo worker');
} else echo "AVISO módulo de leitores não está ativo aqui: parte da newsletter não testada.\n";

// ---------- Revisão -> publicar agora pela edição ----------
$draftRow=row($titles['rascunho']);
$edit=http('GET','/blog/gerenciar/?editar='.$draftRow['id'])['body'];preg_match('/name="revision" value="([a-f0-9]{64})"/',$edit,$rev);
$r=http('POST','/blog/gerenciar/',['csrf'=>$csrf,'action'=>'save','id'=>$draftRow['id'],'revision'=>$rev[1] ?? '','titulo'=>$titles['rascunho'],'resumo'=>'Resumo','categoria'=>'empreendedorismo','blocks'=>json_encode(array_values(article_blocks($draftRow['content']))),'publicacao'=>'agora','ajax'=>'1','operation'=>bin2hex(random_bytes(16))],['Accept: application/json'],true,true);
$draftRow=row($titles['rascunho']);
check($r['code']===200 && $draftRow['status']==='publicado' && strtotime($draftRow['published_at'].' UTC')<=time()+1,'Rascunho revisado publicado agora pela edição');
visible_everywhere($draftRow,'Ex-rascunho publicado');

// ---------- Tirar do ar ----------
$edit=http('GET','/blog/gerenciar/?editar='.$draftRow['id'])['body'];preg_match('/name="revision" value="([a-f0-9]{64})"/',$edit,$rev);
$r=http('POST','/blog/gerenciar/',['csrf'=>$csrf,'action'=>'save','id'=>$draftRow['id'],'revision'=>$rev[1] ?? '','titulo'=>$titles['rascunho'],'resumo'=>'Resumo','categoria'=>'empreendedorismo','blocks'=>json_encode(array_values(article_blocks($draftRow['content']))),'publicacao'=>'preparo','etapa'=>'rascunho','ajax'=>'1','operation'=>bin2hex(random_bytes(16))],['Accept: application/json'],true,true);
$draftRow=row($titles['rascunho']);
check($r['code']===200 && $draftRow['status']==='rascunho','Post no ar volta para rascunho ("tirar do ar")');
hidden_everywhere($draftRow,'Post tirado do ar');

// ---------- Tirado do ar antes de o e-mail sair ----------
if ($readers) {
 $r=$create(['titulo'=>$titles['retirado'],'categoria'=>'empreendedorismo','blocks'=>blocks($text),'publicacao'=>'agora','foto'=>cover()]);
 $gone=row($titles['retirado']);
 r_scan_future_posts(); // o Cron viu o post no ar e marcou o envio com a espera de alguns minutos
 db()->prepare("UPDATE iejn_r_campaigns SET scheduled_at=UTC_TIMESTAMP() + INTERVAL 10 MINUTE WHERE JSON_UNQUOTE(JSON_EXTRACT(snapshot,'$[0].id'))=? AND expanded=0")->execute([$gone['id']]);
 $edit=http('GET','/blog/gerenciar/?editar='.$gone['id'])['body'];preg_match('/name="revision" value="([a-f0-9]{64})"/',$edit,$rev);
 http('POST','/blog/gerenciar/',['csrf'=>$csrf,'action'=>'save','id'=>$gone['id'],'revision'=>$rev[1] ?? '','titulo'=>$titles['retirado'],'resumo'=>'','categoria'=>'empreendedorismo','blocks'=>json_encode(array_values(article_blocks($gone['content']))),'publicacao'=>'preparo','etapa'=>'rascunho','ajax'=>'1','operation'=>bin2hex(random_bytes(16))],['Accept: application/json'],true,true);
 $states=r_query("SELECT state FROM iejn_r_campaigns WHERE JSON_UNQUOTE(JSON_EXTRACT(snapshot,'$[0].id'))=?",[$gone['id']])->fetchAll(PDO::FETCH_COLUMN);
 check($states===[] && !r_query('SELECT 1 FROM iejn_r_seen WHERE post_id=?',[$gone['id']])->fetchColumn(),'Post tirado do ar antes do envio: e-mail pendente descartado');
 $gone=row($titles['retirado']);$edit=http('GET','/blog/gerenciar/?editar='.$gone['id'])['body'];preg_match('/name="revision" value="([a-f0-9]{64})"/',$edit,$rev);
 $r=http('POST','/blog/gerenciar/',['csrf'=>$csrf,'action'=>'save','id'=>$gone['id'],'revision'=>$rev[1] ?? '','titulo'=>$titles['retirado'],'resumo'=>'','categoria'=>'empreendedorismo','blocks'=>json_encode(array_values(article_blocks($gone['content']))),'publicacao'=>'agora','ajax'=>'1','operation'=>bin2hex(random_bytes(16))],['Accept: application/json'],true,true);
 r_scan_future_posts();
 $states=r_query("SELECT state FROM iejn_r_campaigns WHERE JSON_UNQUOTE(JSON_EXTRACT(snapshot,'$[0].id'))=? ORDER BY created_at",[$gone['id']])->fetchAll(PDO::FETCH_COLUMN);
 check($states===['approved'],'Ao voltar ao ar, o post ganha um novo envio aos assinantes');
 check(str_contains((string)($r['json']['message'] ?? ''),'Os assinantes recebem'),'Aviso de publicação fala do e-mail que vai sair');
 // Post que já foi enviado: tirar do ar e republicar não manda de novo
 $sentPost=row($titles['agendado']);
 $edit=http('GET','/blog/gerenciar/?editar='.$sentPost['id'])['body'];preg_match('/name="revision" value="([a-f0-9]{64})"/',$edit,$rev);
 http('POST','/blog/gerenciar/',['csrf'=>$csrf,'action'=>'save','id'=>$sentPost['id'],'revision'=>$rev[1] ?? '','titulo'=>$titles['agendado'],'resumo'=>'','categoria'=>'empreendedorismo','blocks'=>json_encode(array_values(article_blocks($sentPost['content']))),'publicacao'=>'preparo','etapa'=>'rascunho','ajax'=>'1','operation'=>bin2hex(random_bytes(16))],['Accept: application/json'],true,true);
 check((bool)r_query('SELECT 1 FROM iejn_r_seen WHERE post_id=?',[$sentPost['id']])->fetchColumn(),'Post já enviado e tirado do ar continua marcado como enviado');
 $sentPost=row($titles['agendado']);$edit=http('GET','/blog/gerenciar/?editar='.$sentPost['id'])['body'];preg_match('/name="revision" value="([a-f0-9]{64})"/',$edit,$rev);
 $r=http('POST','/blog/gerenciar/',['csrf'=>$csrf,'action'=>'save','id'=>$sentPost['id'],'revision'=>$rev[1] ?? '','titulo'=>$titles['agendado'],'resumo'=>'','categoria'=>'empreendedorismo','blocks'=>json_encode(array_values(article_blocks($sentPost['content']))),'publicacao'=>'agora','ajax'=>'1','operation'=>bin2hex(random_bytes(16))],['Accept: application/json'],true,true);
 r_scan_future_posts();
 check((int)r_query("SELECT COUNT(*) FROM iejn_r_campaigns WHERE JSON_UNQUOTE(JSON_EXTRACT(snapshot,'$[0].id'))=?",[$sentPost['id']])->fetchColumn()===1 && str_contains((string)($r['json']['message'] ?? ''),'não recebe de novo'),'Republicar post já enviado não manda e-mail de novo e avisa isso');
}

// ---------- Conflito de edição ----------
$r=http('POST','/blog/gerenciar/',['csrf'=>$csrf,'action'=>'save','id'=>$draftRow['id'],'revision'=>$rev[1] ?? '','titulo'=>'x','categoria'=>'empreendedorismo','blocks'=>blocks($text),'publicacao'=>'preparo','ajax'=>'1','operation'=>bin2hex(random_bytes(16))],['Accept: application/json'],true,true);
check($r['code']===409,'Salvar com versão antiga é bloqueado (conflito)');

// ---------- Limpeza ----------
foreach ($titles as $title) if ($p=row($title)) {
 $page=http('GET','/blog/gerenciar/?excluir='.$p['id']);
 http('POST','/blog/gerenciar/',['csrf'=>$csrf,'action'=>'delete','id'=>$p['id']]);
}
check(!row($titles['rascunho']) && !row($titles['agendado']),'Posts de teste removidos');
@unlink($jar);
echo $fails?"\n$fails verificação(ões) falharam.\n":"\nFluxo de rascunho, agendamento e publicação aprovado.\n";
exit($fails?1:0);
