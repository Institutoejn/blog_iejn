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
/**
 * Inscrição direta (desde 08/12/2026): sem confirmação dupla. O endereço fica ativo na hora
 * e recebe um único e-mail de boas-vindas, com o link de cancelar no rodapé.
 * Proteções leves no lugar da confirmação: honeypot, tempo mínimo de preenchimento,
 * limites por IP, por endereço e global, e no máximo 2 boas-vindas por endereço em 24 h.
 */
function r_subscribe(array $input,string $source): array {
    if(($input['choose_whatsapp'] ?? '')==='1')throw new InvalidArgumentException('Esta versão recebe inscrições somente por e-mail.');
    if(($input['choose_email'] ?? '')!=='1')throw new InvalidArgumentException('Marque a autorização para receber as matérias por e-mail.');
    $value=$input['email'] ?? '';
    if(!is_string($value))throw new InvalidArgumentException('Confira o e-mail informado.');
    $contact=r_email($value);$live=r_channel_live('email');
    if(r_limit('ip:'.($_SERVER['REMOTE_ADDR'] ?? 'unknown'),8))throw new OverflowException('Muitas tentativas. Aguarde 15 minutos.');
    // Resposta idêntica, sem revelar se o endereço já existe nem provocar novos envios.
    if(r_limit('contact:email:'.$contact,4,3600))return r_signup_result($live);
    // Teto global: protege a cota diária da caixa de envio contra rajadas de robôs.
    if(r_limit('signup-global',(int)(r_config()['signup_hourly_limit'] ?? 40),3600))throw new OverflowException('Recebemos muitas inscrições agora. Tente novamente em alguns minutos.');
    db()->beginTransaction();
    try {
        $tombstone='hmac:'.r_hash('tombstone:email:'.$contact);
        $old=r_query('SELECT * FROM iejn_r_subscribers WHERE channel=? AND contact IN (?,?) FOR UPDATE',['email',$contact,$tombstone])->fetch();
        $consent=json_encode(['version'=>R_CONSENT_VERSION,'text'=>R_CONSENT_EMAIL,'source'=>$source,'frequency'=>'each'],JSON_UNESCAPED_UNICODE);
        if(!$old){
            $id=r_id();$now=r_now();
            r_query("INSERT INTO iejn_r_subscribers (id,channel,contact,state,frequency,source,consent_version,consent_at,confirmed_at,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)",[
                $id,'email',$contact,$live?'active':'pending','each',$source,R_CONSENT_VERSION,$now,$live?$now:null,$now,$now
            ]);
            r_audit('consent_recorded',$id,$consent,'reader');
            if($live){r_audit('subscription_activated',$id,'Inscrição direta, sem confirmação dupla.','reader');r_queue_welcome(r_subscriber($id,true),$contact,false);}
        } elseif($old['state']==='suppressed'){
            // Falha permanente ou reclamação: nunca volta sozinho. Exige análise do Instituto.
            r_audit('signup_blocked_suppressed',$old['id'],$source,'reader');
        } elseif($old['state']!=='active'&&$live){
            // Pendente do fluxo antigo, cancelado ou com contato pseudonimizado: a nova inscrição reativa.
            r_query("UPDATE iejn_r_subscribers SET contact=?,state='active',confirmed_at=?,ended_at=NULL,end_reason=NULL,consent_version=?,consent_at=?,source=?,last_challenge_at=NULL,updated_at=? WHERE id=?",[
                $contact,r_now(),R_CONSENT_VERSION,r_now(),$source,r_now(),$old['id']
            ]);
            r_audit('consent_recorded',$old['id'],$consent,'reader');
            r_audit('subscription_reactivated',$old['id'],'Nova inscrição pelo formulário.','reader');
            r_queue_welcome(r_subscriber($old['id'],true),$contact,$old['state']==='unsubscribed');
        }
        // Já ativo: nada muda e nenhum e-mail sai.
        db()->commit();
    } catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
    return r_signup_result($live);
}
/** Chamado em transação. No máximo 2 boas-vindas por endereço a cada 24 h, para não virar canal de spam. */
function r_queue_welcome(array $s,string $contact,bool $returning): bool {
    if(r_limit('welcome:email:'.$contact,2,86400))return false;
    r_enqueue('welcome:'.$s['id'].':'.$s['generation'].':'.r_id(),'welcome','email',$s['id'],null,(int)$s['generation'],['returning'=>$returning]);
    return true;
}
function r_signup_result(bool $live): array {
    return $live
        ?['ok'=>true,'state'=>'active','message'=>'Pronto, inscrição feita! Enviamos um e-mail de boas-vindas. A partir de agora, cada novo post do blog chega na sua caixa de entrada.']
        :['ok'=>true,'state'=>'pending','message'=>'E-mail na lista de interesse: os envios ainda não estão ativos.'];
}
/**
 * Reativa uma inscrição cancelada (pelo leitor, pelo link do e-mail de cancelamento, ou pela equipe no Hub).
 * Também ativa um pendente do fluxo antigo. Endereços suprimidos ou apagados não voltam.
 * Devolve o estado final ou lança InvalidArgumentException com o motivo.
 */
function r_reactivate(string $id,string $actor,bool $notify=true): array {
    $own=!db()->inTransaction();if($own)db()->beginTransaction();
    try {
        $s=r_subscriber($id,true);
        if(!$s)throw new InvalidArgumentException('Inscrição não encontrada.');
        if($s['state']==='suppressed')throw new DomainException('Este endereço foi bloqueado por falha permanente de entrega ou reclamação de spam e não pode ser reativado.');
        if(str_starts_with($s['contact'],'hmac:'))throw new DomainException('O endereço desta inscrição já foi apagado pela rotina de privacidade. A pessoa precisa se inscrever de novo no blog.');
        if($s['state']!=='active'){
            $returning=$s['state']==='unsubscribed';
            r_query("UPDATE iejn_r_subscribers SET state='active',confirmed_at=?,ended_at=NULL,end_reason=NULL,last_challenge_at=NULL,updated_at=? WHERE id=?",[r_now(),r_now(),$id]);
            r_query('UPDATE iejn_r_tokens SET consumed_at=? WHERE subscriber_id=? AND consumed_at IS NULL',[r_now(),$id]);
            r_audit('subscription_reactivated',$id,$actor==='reader'?'Reativada pelo leitor.':'Reativada pela equipe.',$actor);
            $s=r_subscriber($id,true);
            $s['_notified']=$notify&&r_channel_live('email')&&r_queue_welcome($s,$s['contact'],$returning);
        }
        if($own)db()->commit();return $s;
    } catch(Throwable $e){if($own&&db()->inTransaction())db()->rollBack();throw $e;}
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
/** Devolve true se o e-mail de cancelamento entrou na fila. */
function r_end_subscription(string $id,string $state='unsubscribed',string $reason='reader_request',bool $notify=false): bool {
    $queued=false;
    if(!in_array($state,['unsubscribed','suppressed'],true))throw new InvalidArgumentException('Estado inválido.');
    $own=!db()->inTransaction();if($own)db()->beginTransaction();
    try {
        $s=r_subscriber($id,true);
        if($s){
            // Supressão permanente não pode ser desfeita pelo descadastro comum.
            if($s['state']==='suppressed')$state='suppressed';
            $wasActive=$s['state']==='active';
            r_query('UPDATE iejn_r_subscribers SET state=?,ended_at=?,end_reason=?,generation=generation+1,last_challenge_at=NULL,updated_at=? WHERE id=?',[$state,r_now(),$reason,r_now(),$id]);
            r_query("UPDATE iejn_r_queue SET state='cancelled',payload='',failure_code='contact_ineligible',updated_at=? WHERE subscriber_id=? AND state='pending'",[r_now(),$id]);
            r_query('UPDATE iejn_r_tokens SET consumed_at=? WHERE subscriber_id=? AND consumed_at IS NULL',[r_now(),$id]);
            r_audit($state,$id,$reason);
            // E-mail de cancelamento: só quando alguém pediu (leitor ou equipe), nunca em falha de entrega.
            if($notify&&$wasActive&&$state==='unsubscribed'&&!str_starts_with($s['contact'],'hmac:')&&r_channel_live('email')&&!r_limit('goodbye:email:'.$s['contact'],2,86400)){
                r_enqueue('goodbye:'.$id.':'.((int)$s['generation']+1),'goodbye','email',$id,null,(int)$s['generation']+1,['by'=>$reason]);$queued=true;
            }
        }
        if($own)db()->commit();return $queued;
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
/** Desde a inscrição direta, não há mais e-mails de confirmação a reenviar. Mantida por compatibilidade. */
function r_pending_confirmations(): void {}
