<?php
declare(strict_types=1);

const R_CONSENT_VERSION='blog-ejn-2027-email-v3';
const R_CONSENT_EMAIL='Quero receber as novas matérias por e-mail.';
const R_CONSENT_WHATSAPP='Quero receber o resumo diário pelo WhatsApp, nos dias com publicações.';

function r_config(): array {
    static $c;
    if ($c===null) {
        $c=require __DIR__.'/config.example.php';
        if (is_file(__DIR__.'/../readers-config.php')) $c=array_replace_recursive($c,require __DIR__.'/../readers-config.php');
        if(($c['smtp']['enabled'] ?? false)&&($c['brevo']['enabled'] ?? false))throw new RuntimeException('Escolha apenas um serviço de e-mail.');
        if(!$c['email_provider'] && ($c['smtp']['enabled'] ?? false))$c['email_provider']=new EjnHostingerSMTP($c['smtp']);
        if(!$c['email_provider'] && ($c['brevo']['enabled'] ?? false))$c['email_provider']=new EjnBrevoEmail($c['brevo']);
    }
    $result=$c;$result['secret']=is_file(__DIR__.'/../readers-secrets.php') ? (require __DIR__.'/../readers-secrets.php') : '';
    return $result;
}
function r_now(): string {return gmdate('Y-m-d H:i:s');}
function r_id(): string {return bin2hex(random_bytes(16));}
function r_query(string $sql,array $params=[]): PDOStatement {$q=db()->prepare($sql);$q->execute($params);return $q;}
function r_setting(string $key,string $default=''): string {
    $value=r_query('SELECT setting_value FROM iejn_r_settings WHERE setting_key=?',[$key])->fetchColumn();
    return $value===false ? $default : (string)$value;
}
function r_set(string $key,string $value): void {r_query('INSERT INTO iejn_r_settings VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)',[$key,$value]);}
function r_installed(): bool {
    try {return in_array(r_setting('schema'),['1','2'],true) && strlen(r_config()['secret'])===64;}
    catch (PDOException $e) {if (($e->errorInfo[0] ?? '')==='42S02')return false;throw $e;}
}
function r_public_ready(): bool {return r_installed() && r_setting('public_enabled')==='1';}
function r_install(): void {
    $secretPath=__DIR__.'/../readers-secrets.php';
    if (!is_file($secretPath)) {
        $handle=fopen($secretPath,'x');
        if (!$handle) throw new RuntimeException('Não foi possível criar o segredo privado. Confira a permissão da pasta .private.');
        try {
            if (fwrite($handle,"<?php\nreturn '".bin2hex(random_bytes(32))."';\n")===false)throw new RuntimeException('Falha ao gravar o segredo.');
        } finally {fclose($handle);chmod($secretPath,0600);}
    }
    foreach(explode(';',file_get_contents(__DIR__.'/schema.sql')) as $sql)if(trim($sql)!=='')db()->exec($sql);
    r_query('INSERT IGNORE INTO iejn_r_seen (post_id,seen_at) SELECT id,UTC_TIMESTAMP() FROM iejn_posts WHERE '.post_visible_sql());
    foreach(['schema'=>'2','public_enabled'=>'0','automatic'=>'0','digest_enabled'=>'0','digest_time'=>'18:00','installed_at'=>r_now()] as $k=>$v) {
        r_query('INSERT IGNORE INTO iejn_r_settings VALUES (?,?)',[$k,$v]);
    }
    r_set('schema','2');r_set('live_whatsapp','0');
    r_audit('module_installed','readers','Cadastros e automações inicialmente desligados.');
}
function r_audit(string $event,string $subject,string $detail='',?string $actor=null): void {
    $actor??=isset($_SESSION['admin_id'])?'admin:'.(int)$_SESSION['admin_id']:'system';
    r_query('INSERT INTO iejn_r_audit (actor,event,subject,detail,created_at) VALUES (?,?,?,?,?)',[$actor,$event,$subject,$detail,r_now()]);
}
function r_hash(string $value): string {
    $key=r_config()['secret'];if(strlen($key)!==64)throw new RuntimeException('Configure o módulo de leitores na administração.');
    return hash_hmac('sha256',$value,hex2bin($key));
}
function r_encrypt(array $payload): string {
    $iv=random_bytes(12);$tag='';$plain=json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    $cipher=openssl_encrypt($plain,'aes-256-gcm',hex2bin(r_config()['secret']),OPENSSL_RAW_DATA,$iv,$tag,'BLOG-EJN-READERS');
    if ($cipher===false)throw new RuntimeException('Falha de criptografia.');
    return base64_encode($iv.$tag.$cipher);
}
function r_decrypt(string $value): array {
    $raw=base64_decode($value,true);if($raw===false||strlen($raw)<29)throw new RuntimeException('Payload inválido.');
    $plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',hex2bin(r_config()['secret']),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),'BLOG-EJN-READERS');
    if($plain===false)throw new RuntimeException('Payload inválido.');
    return json_decode($plain,true,32,JSON_THROW_ON_ERROR);
}
function r_email(string $value): string {
    $value=strtolower(trim($value));
    if(strlen($value)>254||!filter_var($value,FILTER_VALIDATE_EMAIL)||preg_match('/[^\x21-\x7e]/',$value))throw new InvalidArgumentException('Informe um e-mail válido.');
    return $value;
}
function r_phone(string $value): string {
    $value=trim($value);
    if(!preg_match('/^\+?[0-9 ().-]+$/D',$value))throw new InvalidArgumentException('Informe um WhatsApp válido com DDD.');
    $digits=preg_replace('/\D/','',$value);
    if(!str_starts_with($value,'+') && in_array(strlen($digits),[10,11],true))$digits='55'.$digits;
    if(!preg_match('/^[1-9][0-9]{7,14}$/D',$digits)||preg_match('/^(\d)\1+$/D',$digits))throw new InvalidArgumentException('Informe o WhatsApp no formato internacional ou com DDD brasileiro.');
    if(str_starts_with($digits,'55')) {
        $ddd=substr($digits,2,2);$number=substr($digits,4);
        $validDDD=['11','12','13','14','15','16','17','18','19','21','22','24','27','28','31','32','33','34','35','37','38','41','42','43','44','45','46','47','48','49','51','53','54','55','61','62','63','64','65','66','67','68','69','71','73','74','75','77','79','81','82','83','84','85','86','87','88','89','91','92','93','94','95','96','97','98','99'];
        if(!in_array($ddd,$validDDD,true)||!preg_match('/^(?:9[0-9]{8}|[2-5][0-9]{7})$/D',$number))throw new InvalidArgumentException('Confira o DDD e o número do WhatsApp.');
    }
    return '+'.$digits;
}
function r_mask(string $contact,string $channel): string {
    if(str_starts_with($contact,'hmac:'))return 'Contato removido';
    if($channel==='whatsapp')return substr($contact,0,3).' ••••• '.substr($contact,-4);
    [$local,$domain]=explode('@',$contact,2);return substr($local,0,1).'•••@'.$domain;
}
function r_limit(string $subject,int $limit=8,int $window=900): bool {
    $key=r_hash('rate:'.$subject);$now=time();
    r_query('INSERT INTO iejn_r_limits VALUES (?,1,?) ON DUPLICATE KEY UPDATE attempts=IF(expires_at < ?,1,attempts+1), expires_at=IF(expires_at < ?,?,expires_at)',[$key,$now+$window,$now,$now,$now+$window]);
    return (int)r_query('SELECT attempts FROM iejn_r_limits WHERE bucket=?',[$key])->fetchColumn()>$limit;
}
function r_subscriber(string $id,bool $lock=false): ?array {
    return r_query('SELECT * FROM iejn_r_subscribers WHERE id=?'.($lock?' FOR UPDATE':''),[$id])->fetch() ?: null;
}
function r_manage_token(array $s,string $purpose='preferences',int $days=90): string {
    $data=$s['id'].'.'.$s['generation'].'.'.(time()+$days*86400).'.'.$purpose;
    return $data.'.'.r_hash('link:'.$data);
}
/**
 * Confere um link assinado. Por padrão o link morre quando a inscrição muda de geração
 * (cancelar invalida os links antigos). O link de cancelar dos e-mails ignora a geração:
 * precisa continuar funcionando em e-mails antigos, mesmo depois de cancelar e reativar.
 */
function r_verify_link(string $token,string $purpose,bool $sameGeneration=true): ?array {
    if(!preg_match('/^([a-f0-9]{32})\.(\d+)\.(\d+)\.([a-z]+)\.([a-f0-9]{64})$/D',$token,$m)||$m[4]!==$purpose||(int)$m[3]<time())return null;
    $body=implode('.',array_slice($m,1,4));
    if(!hash_equals(r_hash('link:'.$body),$m[5]))return null;
    $s=r_subscriber($m[1]);if(!$s)return null;
    return !$sameGeneration||(int)$s['generation']===(int)$m[2] ? $s : null;
}
function r_url(string $path=''): string {return blog_canonical('leitores/'.ltrim($path,'/'));}
function r_asset_url(string $path): string {
    $host=parse_url(origin(),PHP_URL_HOST);
    return in_array($host,['blog.escolajovensdenegocios.com','escolajovensdenegocios.com'],true)?blog_canonical(ltrim($path,'/')):origin().public_path($path);
}
function r_read_private_secret(string $path): string {
    $real=realpath($path);$root=realpath(__DIR__.'/..');
    if($real===false||$root===false||!str_starts_with($real,$root.DIRECTORY_SEPARATOR)||!is_file($real)||filesize($real)>1024)return '';
    return rtrim(file_get_contents($real),"\r\n");
}
function r_reserve_provider_budget(string $subject,int $budget): ?string {
    if(!db()->inTransaction()||$budget<1)throw new RuntimeException('Reserva de envio inválida.');
    $key=r_hash('send-budget:'.$subject);
    $window=r_query('SELECT COUNT(*) total,MIN(attempted_at) first_attempt FROM iejn_r_provider_attempts WHERE provider_key=? AND attempted_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 24 HOUR)',[$key])->fetch();
    if((int)$window['total']>=$budget)return gmdate('Y-m-d H:i:s',strtotime($window['first_attempt'].' UTC')+86460);
    r_query('INSERT INTO iejn_r_provider_attempts (provider_key,attempted_at) VALUES (?,?)',[$key,r_now()]);return null;
}
function r_release_provider_budget(string $subject): void {
    r_query('DELETE FROM iejn_r_provider_attempts WHERE provider_key=? ORDER BY attempted_at DESC LIMIT 1',[r_hash('send-budget:'.$subject)]);
}
function r_post_snapshot(array $p): array {
    return ['id'=>(string)$p['id'],'title'=>$p['title'],'excerpt'=>summary($p),'slug'=>$p['slug'],'image'=>$p['image'],'hash'=>hash('sha256',json_encode([$p['title'],$p['excerpt'],$p['content'],$p['slug'],$p['image'],$p['createdAt']],JSON_THROW_ON_ERROR))];
}
function r_current_post(string $id): ?array {foreach(all_posts() as $p)if((string)$p['id']===$id&&pubtime($p)<=microtime(true))return $p;return null;}
function r_snapshot_valid(array $items): bool {
    if(!$items)return false;
    foreach($items as $item){$p=r_current_post($item['id']);if(!$p||!hash_equals(r_post_snapshot($p)['hash'],$item['hash']))return false;}
    return true;
}
