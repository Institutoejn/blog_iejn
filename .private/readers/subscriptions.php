<?php
declare(strict_types=1);

function r_channel_live(string $channel): bool {
    if($channel!=='email')return false;
    return r_setting('live_'.$channel)==='1' && r_provider($channel)!==null;
}
function r_enqueue(string $key,string $kind,string $channel,?string $subscriber,?string $campaign,int $generation,array $payload): void {
    r_query('INSERT IGNORE INTO iejn_r_queue (job_key,subscriber_id,campaign_id,kind,channel,generation,payload,available_at,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)',[
        hash('sha256',$key),$subscriber,$campaign,$kind,$channel,$generation,r_encrypt($payload),r_now(),r_now(),r_now()
    ]);
}
/** Chamado em transação, com a linha do leitor bloqueada. */
function r_challenge(array $s,string $purpose='confirm'): ?string {
    if($s['state']==='suppressed'||str_starts_with($s['contact'],'hmac:'))return null;
    if($s['last_challenge_at']&&strtotime($s['last_challenge_at'].' UTC')>time()-900)return null;
    $token=bin2hex(random_bytes(32));
    r_query('UPDATE iejn_r_tokens SET consumed_at=? WHERE subscriber_id=? AND consumed_at IS NULL',[r_now(),$s['id']]);
    r_query('INSERT INTO iejn_r_tokens (token_hash,subscriber_id,purpose,generation,expires_at) VALUES (?,?,?,?,?)',[
        hash('sha256',$token),$s['id'],$purpose,$s['generation'],gmdate('Y-m-d H:i:s',time()+86400)
    ]);
    r_query('UPDATE iejn_r_subscribers SET last_challenge_at=?,updated_at=? WHERE id=?',[r_now(),r_now(),$s['id']]);
    if($s['channel']==='email')r_enqueue('challenge:'.$s['id'].':'.hash('sha256',$token),'confirm','email',$s['id'],null,(int)$s['generation'],['token'=>$token,'purpose'=>$purpose]);
    r_audit('confirmation_requested',$s['id'],$purpose,'reader');
    return $token;
}
function r_subscribe(array $input,string $source): array {
    if(($input['choose_whatsapp'] ?? '')==='1')throw new InvalidArgumentException('Esta versão recebe inscrições somente por e-mail.');
    $channels=[];
    foreach(['email'] as $channel)if(($input['choose_'.$channel] ?? '')==='1'){
        $value=$input[$channel] ?? '';
        if(!is_string($value))throw new InvalidArgumentException('Confira os contatos informados.');
        $channels[$channel]=$channel==='email'?r_email($value):r_phone($value);
    }
    if(!$channels)throw new InvalidArgumentException('Escolha pelo menos um canal para receber.');
    $waToken=bin2hex(random_bytes(32));$live=[];
    foreach($channels as $channel=>$contact)$live[$channel]=r_channel_live($channel);
    if(r_limit('ip:'.($_SERVER['REMOTE_ADDR'] ?? 'unknown'),8))throw new OverflowException('Muitas tentativas. Aguarde 15 minutos.');
    foreach($channels as $channel=>$contact)if(r_limit('contact:'.$channel.':'.$contact,4,3600)){
        // Resposta idêntica, sem revelar existência nem provocar novos envios.
        return r_signup_result($channels,$live,$waToken);
    }
    db()->beginTransaction();
    try {
        foreach($channels as $channel=>$contact){
            $tombstone='hmac:'.r_hash('tombstone:'.$channel.':'.$contact);
            $old=r_query('SELECT * FROM iejn_r_subscribers WHERE channel=? AND contact IN (?,?) FOR UPDATE',[$channel,$contact,$tombstone])->fetch();
            if(!$old){
                $id=r_id();$now=r_now();
                r_query('INSERT INTO iejn_r_subscribers (id,channel,contact,frequency,source,consent_version,consent_at,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)',[
                    $id,$channel,$contact,$channel==='email'?'each':'daily',$source,R_CONSENT_VERSION,$now,$now,$now
                ]);
                $s=r_subscriber($id,true);
                r_audit('consent_recorded',$id,json_encode(['version'=>R_CONSENT_VERSION,'text'=>$channel==='email'?R_CONSENT_EMAIL:R_CONSENT_WHATSAPP,'source'=>$source,'frequency'=>$s['frequency']],JSON_UNESCAPED_UNICODE),'reader');
            } else {
                $s=$old;
                // Uma nova inscrição nunca reativa, nem altera preferências já confirmadas.
                // Um contato cancelado só volta após nova confirmação de posse.
                if($s['state']==='unsubscribed'&&!str_starts_with($s['contact'],'hmac:')){
                    if(!$s['last_challenge_at']||strtotime($s['last_challenge_at'].' UTC')<=time()-900){
                        r_query('UPDATE iejn_r_subscribers SET consent_version=?,consent_at=?,source=?,updated_at=? WHERE id=?',[R_CONSENT_VERSION,r_now(),$source,r_now(),$s['id']]);
                        $s=r_subscriber($s['id'],true);
                        r_audit('resubscription_requested',$s['id'],R_CONSENT_VERSION,'reader');
                    }
                }
            }
            if($live[$channel]&&$s['state']!=='active'&&$s['state']!=='suppressed'){
                $token=r_challenge($s,'confirm');if($channel==='whatsapp'&&$token)$waToken=$token;
            }
        }
        db()->commit();
    } catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
    return r_signup_result($channels,$live,$waToken);
}
function r_signup_result(array $channels,array $live,string $waToken): array {
    $message='Solicitação registrada. ';
    if(isset($channels['email']))$message.=$live['email']?'Se houver uma confirmação necessária, enviaremos um link válido por 24 horas ao e-mail informado. ':'E-mail em lista de interesse: os envios ainda não estão ativos. ';
    if(isset($channels['whatsapp']))$message.=$live['whatsapp']?'Para confirmar seu WhatsApp, envie a mensagem de confirmação pelo botão abaixo. ':'WhatsApp em lista de interesse: os envios ainda não estão ativos. ';
    $result=['ok'=>true,'state'=>'pending','message'=>trim($message)];
    if(isset($channels['whatsapp'])&&$live['whatsapp']){
        $link=r_provider('whatsapp')->confirmationLink('CONFIRMAR '.$waToken);
        if(!preg_match('~^https://wa\.me/[1-9][0-9]{7,14}\?text=~D',$link))throw new RuntimeException('Link de confirmação do provedor inválido.');
        $result['whatsapp_confirmation']=$link;
    }
    return $result;
}
function r_confirm_token(string $token,?string $verifiedPhone=null): ?array {
    if(!preg_match('/^[a-f0-9]{64}$/D',$token))return null;
    db()->beginTransaction();
    try {
        $t=r_query('SELECT * FROM iejn_r_tokens WHERE token_hash=? FOR UPDATE',[hash('sha256',$token)])->fetch();
        if(!$t||$t['consumed_at']||$t['expires_at']<r_now()){db()->rollBack();return null;}
        $s=r_subscriber($t['subscriber_id'],true);
        if(!$s||$s['state']==='suppressed'||(int)$s['generation']!==(int)$t['generation']||
            ($s['channel']==='whatsapp'&&($verifiedPhone===null||!hash_equals($s['contact'],$verifiedPhone)))||
            ($s['channel']==='email'&&$verifiedPhone!==null)){db()->rollBack();return null;}
        if($t['purpose']==='confirm'){
            r_query("UPDATE iejn_r_subscribers SET state='active',confirmed_at=?,ended_at=NULL,end_reason=NULL,updated_at=? WHERE id=?",[r_now(),r_now(),$s['id']]);
            r_audit('contact_confirmed',$s['id'],$s['channel'],'reader');
            if($s['channel']==='email')r_enqueue('welcome:'.$s['id'].':'.$s['generation'],'welcome','email',$s['id'],null,(int)$s['generation'],[]);
        }
        r_query('UPDATE iejn_r_tokens SET consumed_at=? WHERE token_hash=?',[r_now(),$t['token_hash']]);
        $s=r_subscriber($s['id']);db()->commit();return $s;
    } catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function r_end_subscription(string $id,string $state='unsubscribed',string $reason='reader_request'): void {
    if(!in_array($state,['unsubscribed','suppressed'],true))throw new InvalidArgumentException('Estado inválido.');
    $own=!db()->inTransaction();if($own)db()->beginTransaction();
    try {
        $s=r_subscriber($id,true);
        if($s){
            // Supressão permanente não pode ser desfeita pelo descadastro comum.
            if($s['state']==='suppressed')$state='suppressed';
            r_query('UPDATE iejn_r_subscribers SET state=?,ended_at=?,end_reason=?,generation=generation+1,last_challenge_at=NULL,updated_at=? WHERE id=?',[$state,r_now(),$reason,r_now(),$id]);
            r_query("UPDATE iejn_r_queue SET state='cancelled',payload='',failure_code='contact_ineligible',updated_at=? WHERE subscriber_id=? AND state='pending'",[r_now(),$id]);
            r_query('UPDATE iejn_r_tokens SET consumed_at=? WHERE subscriber_id=? AND consumed_at IS NULL',[r_now(),$id]);
            r_audit($state,$id,$reason);
        }
        if($own)db()->commit();
    } catch(Throwable $e){if($own&&db()->inTransaction())db()->rollBack();throw $e;}
}
function r_request_access(string $channel,string $contact): void {
    if($channel!=='email')throw new InvalidArgumentException('Esta versão usa somente e-mail.');
    $contact=$channel==='email'?r_email($contact):r_phone($contact);
    if(r_limit('access-ip:'.($_SERVER['REMOTE_ADDR'] ?? 'unknown'),5)||r_limit('access:'.$channel.':'.$contact,3,3600))return;
    if(!r_channel_live($channel))return;
    db()->beginTransaction();
    try {
        $s=r_query("SELECT * FROM iejn_r_subscribers WHERE channel=? AND contact=? AND state='active' FOR UPDATE",[$channel,$contact])->fetch();
        if($s&&$channel==='email')r_challenge($s,'access');
        // WhatsApp usa a mensagem PREFERENCIAS enviada pelo próprio titular.
        db()->commit();
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function r_pending_confirmations(): void {
    if(!r_channel_live('email'))return;
    $rows=r_query("SELECT id FROM iejn_r_subscribers WHERE channel='email' AND state='pending' AND last_challenge_at IS NULL AND consent_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 30 DAY) ORDER BY id LIMIT 25")->fetchAll();
    foreach($rows as $row){
        db()->beginTransaction();
        try{$s=r_subscriber($row['id'],true);if($s&&$s['state']==='pending'&&$s['last_challenge_at']===null)r_challenge($s);db()->commit();}
        catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
    }
}
