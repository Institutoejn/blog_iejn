<?php
declare(strict_types=1);

function r_approve(string $postId,array $routes,string $schedule='',string $reason='',bool $correction=false,?string $actor=null,?string $operation=null): array {
    $post=r_current_post($postId);if(!$post)throw new InvalidArgumentException('A matéria precisa estar publicada.');
    if(!$routes)throw new InvalidArgumentException('Escolha pelo menos um canal e uma frequência.');
    $allowed=['email_each'=>['email','each'],'email_daily'=>['email','digest_item']];
    foreach($routes as $route)if(!isset($allowed[$route]))throw new InvalidArgumentException('Canal de distribuição inválido.');
    $scheduled=r_now();
    if($schedule!==''){
        $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$schedule,new DateTimeZone('America/Sao_Paulo'));
        if(!$date||$date->format('Y-m-d\TH:i')!==$schedule||$date->getTimestamp()<time()-60||$date->getTimestamp()>time()+366*86400)throw new InvalidArgumentException('Escolha uma data futura válida, em horário de Brasília, até um ano à frente.');
        $scheduled=$date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
    if($correction&&mb_strlen(trim($reason))<10)throw new InvalidArgumentException('Descreva a correção relevante, com pelo menos 10 caracteres.');
    if(mb_strlen($reason)>300)throw new InvalidArgumentException('Use até 300 caracteres para o motivo.');
    $actor??='admin:'.(int)($_SESSION['admin_id'] ?? 0);$ids=[];
    db()->beginTransaction();
    try {
        // Serializa aprovações e edições para a mesma publicação.
        r_query('SELECT id FROM iejn_posts WHERE id=? FOR UPDATE',[$postId])->fetch();
        if($operation!==null){
            if(!preg_match('/^[a-f0-9]{32}$/D',$operation))throw new InvalidArgumentException('Identificador de aprovação inválido.');
            $previous=r_query('SELECT id,snapshot FROM iejn_r_campaigns WHERE operation_key=?',[$operation])->fetchAll();
            if($previous){if((json_decode($previous[0]['snapshot'],true)[0]['id'] ?? '')!==$postId)throw new InvalidArgumentException('Identificador de aprovação já utilizado.');db()->commit();return array_column($previous,'id');}
        }
        $edition=0;
        if($correction){
            $edition=1+(int)r_query("SELECT COALESCE(MAX(edition),0) FROM iejn_r_campaigns WHERE kind IN ('each','digest_item') AND JSON_UNQUOTE(JSON_EXTRACT(snapshot,'$[0].id'))=?",[$postId])->fetchColumn();
        }
        $snapshot=r_post_snapshot($post);$snapshot['edition']=$edition;
        foreach(array_unique($routes) as $route){
            [$channel,$kind]=$allowed[$route];$key=hash('sha256',$postId.':'.$edition.':'.$channel.':'.$kind);$id=r_id();
            r_query('INSERT IGNORE INTO iejn_r_campaigns (id,campaign_key,kind,channel,snapshot,reason,edition,approved_by,approved_at,scheduled_at,recipient_cutoff,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',[
                $id,$key,$kind,$channel,json_encode([$snapshot],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$reason,$edition,$actor,r_now(),$scheduled,r_now(),r_now()
            ]);
            $existing=r_query('SELECT id,state FROM iejn_r_campaigns WHERE campaign_key=?',[$key])->fetch();$ids[]=$existing['id'];
            if($operation!==null)r_query('UPDATE iejn_r_campaigns SET operation_key=? WHERE id=? AND operation_key IS NULL',[$operation,$existing['id']]);
            r_audit($correction?'correction_approved':'distribution_approved',$existing['id'],json_encode(['post'=>$postId,'channel'=>$channel,'kind'=>$kind,'edition'=>$edition,'schedule'=>$scheduled,'reason'=>$reason],JSON_UNESCAPED_UNICODE),$actor);
        }
        db()->commit();return $ids;
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
/**
 * Distribuição automática: a autorização vale para as futuras publicações, então um
 * ajuste feito depois de publicar (erro de digitação, capa trocada) não deve travar o envio.
 * Envia a versão atual da matéria, na mesma edição (os recibos impedem envio duplicado).
 * Aprovações manuais continuam exigindo nova aprovação de correção.
 */
function r_campaign_items(array $campaign,array $items): ?array {
    if(r_snapshot_valid($items))return $items;
    if(!str_starts_with((string)($campaign['approved_by'] ?? ''),'system:automatic')||!$items)return null;
    $fresh=[];
    foreach($items as $item){
        $p=r_current_post((string)$item['id']);if(!$p)return null;
        $snapshot=r_post_snapshot($p);$snapshot['edition']=(int)($item['edition'] ?? 0);$fresh[]=$snapshot;
    }
    return $fresh;
}
function r_campaign_action(string $id,string $action): void {
    if(!in_array($action,['pause','resume','cancel'],true))throw new InvalidArgumentException('Ação inválida.');
    db()->beginTransaction();
    try {
        $c=r_query('SELECT * FROM iejn_r_campaigns WHERE id=? FOR UPDATE',[$id])->fetch();if(!$c)throw new InvalidArgumentException('Campanha não encontrada.');
        if($c['parent_id']){$id=$c['parent_id'];$c=r_query('SELECT * FROM iejn_r_campaigns WHERE id=? FOR UPDATE',[$id])->fetch();}
        if($action==='resume'&&!in_array($c['state'],['paused'],true))throw new InvalidArgumentException('Somente campanhas pausadas podem ser retomadas. Uma campanha cancelada exige nova aprovação de correção.');
        $state=['pause'=>'paused','resume'=>'approved','cancel'=>'cancelled'][$action];
        if(in_array($c['state'],['cancelled','stale'],true))throw new InvalidArgumentException('Esta campanha já foi encerrada.');
        r_query('UPDATE iejn_r_campaigns SET state=? WHERE id=?',[$state,$id]);
        r_query('UPDATE iejn_r_campaigns SET state=? WHERE parent_id=? AND state NOT IN (\'cancelled\',\'stale\')',[$state,$id]);
        if($action==='cancel')r_query("UPDATE iejn_r_queue SET state='cancelled',payload='',updated_at=? WHERE (campaign_id=? OR campaign_id IN (SELECT id FROM iejn_r_campaigns WHERE parent_id=?)) AND state='pending'",[r_now(),$id,$id]);
        r_audit('campaign_'.$action,$id);db()->commit();
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function r_scan_future_posts(): void {
    $automatic=r_setting('automatic')==='1';$enabledAt=r_setting('automatic_since','9999-12-31 23:59:59');
    // Só posts no ar: rascunhos e agendados ficam fora até a hora da publicação.
    $rows=r_query('SELECT p.id,p.published_at FROM iejn_posts p LEFT JOIN iejn_r_seen s ON s.post_id=p.id WHERE s.post_id IS NULL AND '.post_visible_sql('p.').' ORDER BY p.published_at,p.id LIMIT 100')->fetchAll();
    foreach($rows as $row){
        if($automatic&&$row['published_at']>=$enabledAt){
            $routes=array_values(array_intersect(json_decode(r_setting('automatic_routes','[]'),true) ?: [],['email_each','email_daily']));
            if($routes){
                $ids=r_approve($row['id'],$routes,'','Autorização automática para futuras publicações.',false,'system:automatic');
                // Margem para pequenos ajustes logo depois de publicar.
                $grace=max(0,min(120,(int)(r_config()['automatic_delay_minutes'] ?? 10)));
                foreach($ids as $id)r_query("UPDATE iejn_r_campaigns SET scheduled_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL $grace MINUTE) WHERE id=? AND approved_by='system:automatic' AND expanded=0",[$id]);
            }
        }
        r_query('INSERT IGNORE INTO iejn_r_seen VALUES (?,?)',[$row['id'],r_now()]);
    }
}
function r_build_daily(): void {
    if(r_setting('digest_enabled')!=='1')return;
    $now=new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo'));$hour=r_setting('digest_time','18:00');
    if(!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D',$hour)||$now->format('H:i')<$hour)return;
    foreach(['email'] as $channel){
        if(!r_channel_live($channel))continue;
        $dayKey=hash('sha256','daily:'.$channel.':'.$now->format('Y-m-d'));
        if(r_query('SELECT id FROM iejn_r_campaigns WHERE campaign_key=?',[$dayKey])->fetchColumn())continue;
        $children=r_query("SELECT * FROM iejn_r_campaigns WHERE kind='digest_item' AND channel=? AND state='approved' AND parent_id IS NULL AND scheduled_at<=UTC_TIMESTAMP() ORDER BY scheduled_at,id",[$channel])->fetchAll();
        $items=[];$valid=[];
        foreach($children as $c){$snapshot=r_campaign_items($c,json_decode($c['snapshot'],true,32,JSON_THROW_ON_ERROR));if($snapshot===null){r_query("UPDATE iejn_r_campaigns SET state='stale' WHERE id=?",[$c['id']]);continue;}$items=array_merge($items,$snapshot);$valid[]=$c['id'];}
        if(!$items)continue;
        $id=r_id();db()->beginTransaction();
        try {
            r_query("INSERT INTO iejn_r_campaigns (id,campaign_key,kind,channel,snapshot,approved_by,approved_at,scheduled_at,recipient_cutoff,created_at) VALUES (?,?,'digest',?,?,'system:digest',?,?,?,?)",[$id,$dayKey,$channel,json_encode($items,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),r_now(),r_now(),r_now(),r_now()]);
            foreach($valid as $child)r_query('UPDATE iejn_r_campaigns SET parent_id=? WHERE id=?',[$id,$child]);
            r_audit('digest_assembled',$id,'Agrupadas '.count($items).' matérias aprovadas.');db()->commit();
        }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
    }
}
function r_expand_campaign(array $c,int $batch=100): void {
    if(!r_channel_live($c['channel']))return;
    $items=r_campaign_items($c,json_decode($c['snapshot'],true,64,JSON_THROW_ON_ERROR));
    if($items===null){
        r_query("UPDATE iejn_r_campaigns SET state='stale' WHERE id=?",[$c['id']]);
        r_query("UPDATE iejn_r_queue SET state='cancelled',payload='',failure_code='publication_changed',updated_at=? WHERE campaign_id=? AND state='pending'",[r_now(),$c['id']]);
        r_audit('publication_changed',$c['id'],'Distribuição interrompida; exige aprovação de correção.');return;
    }
    if($c['snapshot']!==json_encode($items,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))r_query('UPDATE iejn_r_campaigns SET snapshot=? WHERE id=?',[json_encode($items,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$c['id']]);
    $frequency=$c['kind']==='each'?'each':'daily';
    $subscribers=r_query("SELECT * FROM iejn_r_subscribers WHERE channel=? AND state='active' AND frequency=? AND confirmed_at<=? AND id>? ORDER BY id LIMIT ".max(1,min(100,$batch)),[$c['channel'],$frequency,$c['recipient_cutoff'],$c['cursor_id']])->fetchAll();
    foreach($subscribers as $s){
        db()->beginTransaction();
        try {
            $s=r_subscriber($s['id'],true);
            if($s['state']==='active'&&$s['frequency']===$frequency){
                $eligible=[];
                foreach($items as $item){$key=hash('sha256',$item['id'].':'.$item['edition'].':'.$s['id'].':'.$c['channel']);if(!r_query('SELECT item_key FROM iejn_r_receipts WHERE item_key=?',[$key])->fetchColumn())$eligible[$key]=$item;}
                if($eligible){
                    r_enqueue('campaign:'.$c['id'].':'.$s['id'],$c['kind'],$c['channel'],$s['id'],$c['id'],(int)$s['generation'],['items'=>array_values($eligible),'frequency'=>$frequency]);
                    $qid=r_query('SELECT id FROM iejn_r_queue WHERE job_key=?',[hash('sha256','campaign:'.$c['id'].':'.$s['id'])])->fetchColumn();
                    foreach($eligible as $key=>$unused)r_query('INSERT IGNORE INTO iejn_r_receipts VALUES (?,?,?)',[$key,$qid,r_now()]);
                }
            }
            r_query('UPDATE iejn_r_campaigns SET cursor_id=? WHERE id=?',[$s['id'],$c['id']]);db()->commit();
        }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
    }
    if(count($subscribers)<$batch){r_query('UPDATE iejn_r_campaigns SET expanded=1 WHERE id=?',[$c['id']]);}
}
const R_AUTH_RETRY_SECONDS=900;
/**
 * Até 15/12/2026 um login recusado pela Hostinger virava "Falha" definitiva e o e-mail
 * do post se perdia. Devolve à fila, uma única vez, esses envios dos últimos 7 dias
 * (posts e boas-vindas), refazendo o conteúdo a partir da campanha. Também devolve ao
 * limite diário as reservas feitas depois do último envio aceito, já que nenhuma saiu.
 */
function r_recover_auth_failures(): void {
    if(r_setting('auth_recovery_v1')==='1')return;
    $codes="'smtp_not_accepted','smtp_rejected_530','smtp_rejected_534','smtp_rejected_535'";
    $jobs=r_query("SELECT * FROM iejn_r_queue WHERE state='failed' AND channel='email' AND kind IN ('each','digest','welcome') AND failure_code IN ($codes) AND updated_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 7 DAY) ORDER BY id")->fetchAll();
    if($jobs){
        $lastAccepted=r_query("SELECT MAX(started_at) FROM iejn_r_queue WHERE state IN ('accepted','delivered','unknown')")->fetchColumn();
        r_query('DELETE FROM iejn_r_provider_attempts WHERE attempted_at>?',[$lastAccepted ?: '1970-01-01 00:00:00']);
    }
    foreach($jobs as $job){
        $payload=null;
        if($job['kind']==='welcome')$payload=['returning'=>false];
        elseif($job['campaign_id']){
            $c=r_query('SELECT * FROM iejn_r_campaigns WHERE id=?',[$job['campaign_id']])->fetch();
            $items=$c?r_campaign_items($c,json_decode($c['snapshot'],true,64,JSON_THROW_ON_ERROR)):null;
            if($items)$payload=['items'=>$items,'frequency'=>$job['kind']==='each'?'each':'daily'];
        }
        if($payload===null)continue;
        r_query("UPDATE iejn_r_queue SET state='pending',attempts=0,started_at=NULL,available_at=?,failure_code='auth_recovered',payload=?,updated_at=? WHERE id=? AND state='failed'",[r_now(),r_encrypt($payload),r_now(),$job['id']]);
        if($job['campaign_id'])r_query("UPDATE iejn_r_campaigns SET state='approved' WHERE id=? AND state='completed'",[$job['campaign_id']]);
        r_audit('auth_failure_recovered',(string)$job['id'],'Envio devolvido à fila após senha recusada.');
    }
    r_set('auth_recovery_v1','1');
}
/** Um processo por banco. Sem chamadas ao provedor na requisição de publicação. */
function r_worker(int $max=30): array {
    if(!r_installed())throw new RuntimeException('Instale o módulo pela administração.');
    $lock='ejn-readers:'.substr(hash('sha256',config()['db_name']),0,32);
    if((int)r_query('SELECT GET_LOCK(?,0)',[$lock])->fetchColumn()!==1)return ['busy'=>true];
    $counts=['processed'=>0,'accepted'=>0,'unknown'=>0,'skipped'=>0];
    try {
        // Processo interrompido após o início não pode ser reenviado sem reconciliação.
        r_query("UPDATE iejn_r_queue SET state='unknown',failure_code='worker_interrupted',updated_at=? WHERE state='sending' AND started_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 10 MINUTE)",[r_now()]);
        r_pending_confirmations();
        r_scan_future_posts();r_build_daily();
        $campaigns=r_query("SELECT * FROM iejn_r_campaigns WHERE state='approved' AND kind IN ('each','digest') AND expanded=0 AND scheduled_at<=UTC_TIMESTAMP() ORDER BY scheduled_at,id LIMIT 5")->fetchAll();
        foreach($campaigns as $c)r_expand_campaign($c);
        r_recover_auth_failures();
        // Com a senha recusada, testa de novo só a cada 15 minutos e com um único login,
        // para não bloquear a caixa contato@ por excesso de tentativas.
        $authFailedAt=r_setting('smtp_auth_failed_at');
        $jobs=$authFailedAt!==''&&strtotime($authFailedAt.' UTC')>time()-R_AUTH_RETRY_SECONDS?[]:r_query("SELECT id FROM iejn_r_queue WHERE state='pending' AND available_at<=UTC_TIMESTAMP() ORDER BY id LIMIT ".max(1,min(100,$max)))->fetchAll();
        foreach($jobs as $row){$state=r_process_job((int)$row['id']);$counts['processed']++;if(isset($counts[$state]))$counts[$state]++;if($state==='auth_failed'){$counts['auth_failed']=1;break;}}
        r_set('worker_last_run',r_now());
        r_query("UPDATE iejn_r_campaigns c SET state='completed' WHERE c.state='approved' AND c.expanded=1 AND c.kind IN ('each','digest') AND NOT EXISTS (SELECT 1 FROM iejn_r_queue q WHERE q.campaign_id=c.id AND q.state IN ('pending','sending'))");
        return $counts;
    }finally{r_query('SELECT RELEASE_LOCK(?)',[$lock]);}
}
function r_process_job(int $id): string {
    db()->beginTransaction();$started=false;
    try {
        $job=r_query('SELECT * FROM iejn_r_queue WHERE id=? FOR UPDATE',[$id])->fetch();
        if(!$job||$job['state']!=='pending'||$job['available_at']>r_now()){db()->rollBack();return 'skipped';}
        if(!r_channel_live($job['channel'])){db()->rollBack();return 'skipped';}
        $payload=r_decrypt($job['payload']);$s=$job['subscriber_id']?r_subscriber($job['subscriber_id'],true):null;
        $eligible=true;$campaign=null;$renewChallenge=false;
        if($job['kind']!=='test'){
            $eligible=$s&&(int)$s['generation']===(int)$job['generation']&&!str_starts_with($s['contact'],'hmac:');
            if($job['kind']==='confirm'){
                $token=r_query('SELECT * FROM iejn_r_tokens WHERE token_hash=?',[hash('sha256',$payload['token'] ?? '')])->fetch();
                // Um desafio nunca tentado pode ter esperado a janela de quota.
                // Renove somente após conseguir reservar capacidade, antes do primeiro envio.
                $renewChallenge=$token&&!$token['consumed_at']&&$token['expires_at']<r_now()&&(int)$job['attempts']===0;
                $eligible=$eligible&&$s['state']!=='suppressed'&&$token&&!$token['consumed_at']&&($token['expires_at']>=r_now()||$renewChallenge);
                // Inscrição direta: confirmações antigas que ainda estavam na fila não saem mais.
                if(($payload['purpose'] ?? 'confirm')==='confirm')$eligible=false;
            }elseif($job['kind']==='goodbye'){$eligible=$eligible&&$s['state']==='unsubscribed';}
            else{$eligible=$eligible&&$s['state']==='active';}
            if($job['campaign_id']){
                $campaign=r_query('SELECT * FROM iejn_r_campaigns WHERE id=? FOR UPDATE',[$job['campaign_id']])->fetch();
                if($campaign&&$campaign['state']==='paused'){db()->rollBack();return 'skipped';}
                $freshItems=$campaign?r_campaign_items($campaign,$payload['items'] ?? []):null;
                if($freshItems!==null)$payload['items']=$freshItems;
                $eligible=$eligible&&$campaign&&in_array($campaign['state'],['approved','completed'],true)&&$s['frequency']===($payload['frequency'] ?? '')&&$freshItems!==null;
            }
        }
        if(!$eligible){r_query("UPDATE iejn_r_queue SET state='cancelled',payload='',failure_code='ineligible',updated_at=? WHERE id=?",[r_now(),$id]);db()->commit();return 'skipped';}
        $contact=$s['contact'] ?? $payload['recipient'];
        $items=$payload['items'] ?? [];
        if($job['channel']==='email'){
            $renderSubscriber=$s ?? ['id'=>str_repeat('0',32),'generation'=>0];
            $message=r_template($job['kind']==='test'?($payload['template_kind'] ?? 'each'):$job['kind'],$renderSubscriber,$payload,$items);
            if($job['kind']==='test'){$message['subject']='[TESTE] '.$message['subject'];$message['headers']=[];}
        }else{$message=['text'=>$job['kind']==='preferences'?"BLOG EJN — suas preferências: ".r_url('preferencias/?token='.rawurlencode(r_manage_token($s)))."\nPara cancelar, responda SAIR.":r_whatsapp_text($items,$job['kind']!=='each'),'kind'=>$job['kind'],'items'=>$items];}
        $provider=r_provider($job['channel']);
        if($provider instanceof EjnRateLimitedProvider){
            $nextWindow=$provider->reserveSend();
            if($nextWindow!==null){r_query('UPDATE iejn_r_queue SET available_at=?,failure_code=\'local_budget_wait\',updated_at=? WHERE id=?',[$nextWindow,r_now(),$id]);db()->commit();return 'skipped';}
        }
        if($renewChallenge)r_query('UPDATE iejn_r_tokens SET expires_at=? WHERE token_hash=? AND consumed_at IS NULL',[gmdate('Y-m-d H:i:s',time()+86400),hash('sha256',$payload['token'])]);
        $message['key']=$job['job_key'];
        r_query("UPDATE iejn_r_queue SET state='sending',attempts=attempts+1,started_at=?,updated_at=? WHERE id=?",[r_now(),r_now(),$id]);
        db()->commit();$started=true;
        // O estado sending foi persistido ANTES da chamada externa. Em interrupção,
        // nenhum worker repetirá a chamada automaticamente.
        // Revalidação curta e lock do titular até a resposta: descadastro pendente
        // impede o envio; um envio já em curso pode ter sido aceito pelo operador.
        db()->beginTransaction();
        if($s){$fresh=r_subscriber($s['id'],true);if(!$fresh||(int)$fresh['generation']!==(int)$s['generation']||$fresh['state']==='suppressed'||($job['kind']==='goodbye'?$fresh['state']!=='unsubscribed':($job['kind']!=='confirm'&&$fresh['state']!=='active'))){
            r_query("UPDATE iejn_r_queue SET state='cancelled',payload='',failure_code='contact_ineligible',updated_at=? WHERE id=?",[r_now(),$id]);db()->commit();return 'skipped';
        }}
        if($campaign){$freshCampaign=r_query('SELECT * FROM iejn_r_campaigns WHERE id=? FOR UPDATE',[$campaign['id']])->fetch();
            foreach($items as $item)r_query('SELECT id FROM iejn_posts WHERE id=? FOR UPDATE',[$item['id']])->fetch();
            if(!$freshCampaign||!in_array($freshCampaign['state'],['approved','completed'],true)||r_campaign_items($freshCampaign,$items)===null){
                r_query("UPDATE iejn_r_queue SET state='cancelled',payload='',failure_code='publication_changed',updated_at=? WHERE id=?",[r_now(),$id]);db()->commit();return 'skipped';
            }
        }
        $result=r_provider($job['channel'])->send($contact,$message);
        if(($result['config_failure'] ?? false)===true){
            // Nada foi enviado: volta para a fila sem gastar tentativa nem limite diário.
            r_query("UPDATE iejn_r_queue SET state='pending',attempts=GREATEST(attempts-1,0),started_at=NULL,available_at=?,failure_code=?,updated_at=? WHERE id=?",[gmdate('Y-m-d H:i:s',time()+R_AUTH_RETRY_SECONDS),substr(preg_replace('/[^a-zA-Z0-9_-]/','',(string)($result['code'] ?? 'config_failure')),0,80),r_now(),$id]);
            if(method_exists($provider,'releaseSend'))$provider->releaseSend();
            r_set('smtp_auth_failed_at',r_now());
            db()->commit();return 'auth_failed';
        }
        $status=$result['status'] ?? 'unknown';
        if($status==='accepted'&&r_setting('smtp_auth_failed_at')!=='')r_set('smtp_auth_failed_at','');
        if(!in_array($status,['accepted','retry','failed','unknown'],true))$status='unknown';
        $providerId=isset($result['id'])?(string)$result['id']:null;
        if($providerId!==null&&(!preg_match('/^[\x21-\x7e]{1,190}$/D',$providerId)))$providerId=null;
        if($status==='accepted'&&!$providerId)$status='unknown';
        $state=$status;$next=r_now();$attempts=1+(int)$job['attempts'];
        if($status==='retry'){
            $state=$attempts>=3?'failed':'pending';$next=gmdate('Y-m-d H:i:s',time()+min(3600,60*(2**$attempts)));
        }
        $code=preg_replace('/[^a-zA-Z0-9_-]/','',(string)($result['code'] ?? $status));
        r_query('UPDATE iejn_r_queue SET state=?,available_at=?,provider_id=?,failure_code=?,payload=?,updated_at=? WHERE id=?',[$state,$next,$providerId,substr($code,0,80),in_array($state,['pending','unknown'],true)?$job['payload']:'',r_now(),$id]);
        if(($result['permanent_contact_failure'] ?? false)===true&&$s)r_end_subscription($s['id'],'suppressed','permanent_failure');
        db()->commit();return $status;
    }catch(Throwable $e){
        if(db()->inTransaction())db()->rollBack();
        if($started){r_query("UPDATE iejn_r_queue SET state='unknown',failure_code='provider_uncertain',updated_at=? WHERE id=? AND state='sending'",[r_now(),$id]);return 'unknown';}
        throw $e;
    }
}
function r_provider_events(string $channel,array $events): void {
    foreach(array_slice($events,0,100) as $event){
        if(!is_array($event)||!is_string($event['id'] ?? null)||strlen($event['id'])>300)continue;
        if(($event['type'] ?? '')==='inbound'&&$channel==='whatsapp'){
            try{$phone=r_phone($event['from'] ?? '');}catch(InvalidArgumentException){continue;}
            $text=trim($event['text'] ?? '');
            if(preg_match('/^CONFIRMAR ([a-f0-9]{64})$/Di',$text,$m))r_confirm_token(strtolower($m[1]),$phone);
            elseif(mb_strtoupper($text)==='SAIR'){
                $s=r_query('SELECT id FROM iejn_r_subscribers WHERE channel=\'whatsapp\' AND contact=?',[$phone])->fetch();if($s)r_end_subscription($s['id']);
            }elseif(in_array(mb_strtoupper($text),['PREFERENCIAS','PREFERÊNCIAS'],true)){
                $s=r_query("SELECT * FROM iejn_r_subscribers WHERE channel='whatsapp' AND contact=? AND state='active'",[$phone])->fetch();
                if($s&&!r_limit('wa-preferences:'.$s['id'],3,3600)){
                    r_enqueue('wa-preferences:'.$event['id'],'preferences','whatsapp',$s['id'],null,(int)$s['generation'],[]);
                    r_audit('preferences_requested',$s['id'],'Resposta depende da janela e política verificadas pelo provedor oficial.','provider');
                }
            }
            continue;
        }
        $type=$event['type'] ?? '';if(!in_array($type,['delivered','bounced','complained','failed'],true)||!is_string($event['message_id'] ?? null))continue;
        $q=r_query('SELECT * FROM iejn_r_queue WHERE channel=? AND provider_id=?',[$channel,$event['message_id']])->fetch();if(!$q)continue;
        db()->beginTransaction();
        try {
            $insert=r_query('INSERT IGNORE INTO iejn_r_events VALUES (?,?,?,?)',[hash('sha256',$channel.':'.$event['id']),$q['id'],$type,r_now()]);
            if($insert->rowCount()){
                if($type==='delivered')r_query("UPDATE iejn_r_queue SET state='delivered',updated_at=? WHERE id=? AND state IN ('accepted','unknown')",[r_now(),$q['id']]);
                else{
                    r_query('UPDATE iejn_r_queue SET state=?,updated_at=? WHERE id=?',[$type,r_now(),$q['id']]);
                    if($q['subscriber_id']&&in_array($type,['bounced','complained'],true))r_end_subscription($q['subscriber_id'],'suppressed',$type);
                }
            }
            db()->commit();
        }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
    }
}
/**
 * Post tirado do ar antes de o e-mail automático sair: descarta o envio pendente e libera o post
 * para ser tratado como novo quando voltar ao ar. Se algum e-mail dele já saiu (campanha expandida,
 * concluída ou já agrupada no resumo diário), nada muda: quem recebeu não recebe outro.
 * Post sem campanha nenhuma (anterior à newsletter) também não muda, para não disparar e-mail antigo.
 */
function r_release_unsent_post(string $postId): bool {
    if(!r_installed())return false;
    db()->beginTransaction();
    try {
        $campaigns=r_query("SELECT id,state,expanded,parent_id,approved_by FROM iejn_r_campaigns WHERE kind IN ('each','digest_item') AND JSON_UNQUOTE(JSON_EXTRACT(snapshot,'$[0].id'))=? FOR UPDATE",[$postId])->fetchAll();
        $sent=array_filter($campaigns,fn($c)=>(int)$c['expanded']===1||$c['state']==='completed'||$c['parent_id']!==null||!str_starts_with((string)$c['approved_by'],'system:automatic'));
        if(!$campaigns||$sent){db()->commit();return false;}
        // Nenhuma dessas campanhas chegou a gerar e-mails (não foram expandidas). Apagar libera a
        // chave da campanha, para que a volta ao ar crie um envio novo com a versão atual do post.
        foreach($campaigns as $c){r_query("DELETE FROM iejn_r_queue WHERE campaign_id=? AND state IN ('pending','cancelled')",[$c['id']]);r_query('DELETE FROM iejn_r_campaigns WHERE id=?',[$c['id']]);}
        r_query('DELETE FROM iejn_r_seen WHERE post_id=?',[$postId]);
        r_audit('campaign_released',$postId,'Post tirado do ar antes do envio; o e-mail sai quando ele voltar ao ar.','system:automatic');
        db()->commit();return true;
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function r_retention(): void {
    $c=r_config()['retention'];$pending=max(1,(int)$c['pending_days']);$history=max(1,(int)$c['history_days']);$audit=max(1,(int)$c['audit_days']);$suppression=max($history,(int)($c['suppression_days'] ?? 730));
    r_query("DELETE FROM iejn_r_subscribers WHERE state='pending' AND consent_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL $pending DAY)");
    $ended=r_query("SELECT id,channel,contact FROM iejn_r_subscribers WHERE state IN ('unsubscribed','suppressed') AND ended_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL $history DAY) AND contact NOT LIKE 'hmac:%' LIMIT 200")->fetchAll();
    foreach($ended as $s)r_query('UPDATE iejn_r_subscribers SET contact=?,source=\'retention\',last_challenge_at=NULL WHERE id=?',['hmac:'.r_hash('tombstone:'.$s['channel'].':'.$s['contact']),$s['id']]);
    r_query("DELETE FROM iejn_r_subscribers WHERE state IN ('unsubscribed','suppressed') AND ended_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL $suppression DAY)");
    r_query('DELETE FROM iejn_r_provider_attempts WHERE attempted_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 2 DAY)');
    r_query("DELETE t FROM iejn_r_tokens t WHERE t.expires_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY) AND NOT EXISTS (SELECT 1 FROM iejn_r_queue q WHERE q.subscriber_id=t.subscriber_id AND q.generation=t.generation AND q.kind='confirm' AND q.state='pending' AND q.attempts=0)");
    r_query('DELETE FROM iejn_r_limits WHERE expires_at<UNIX_TIMESTAMP()');
    r_query("DELETE FROM iejn_r_events WHERE created_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL $history DAY)");
    r_query("DELETE FROM iejn_r_queue WHERE state NOT IN ('pending','sending') AND updated_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL $history DAY)");
    r_query("DELETE FROM iejn_r_audit WHERE created_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL $audit DAY)");
}
