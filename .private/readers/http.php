<?php
declare(strict_types=1);

function readers_dispatch(string $path,string $method): void {
    try {readers_endpoints($path,$method);}
    catch(Throwable $error){
        $reference=bin2hex(random_bytes(6));
        // A mensagem de uma exceção SQL/provedor pode conter contatos ou tokens.
        error_log('BLOG EJN leitores ref='.$reference.' type='.get_class($error));
        http_response_code(503);
        if(request_wants_json())json_response(['ok'=>false,'message'=>'Não foi possível concluir agora. Tente novamente mais tarde.','reference'=>$reference],503);
        echo r_page('Não foi possível concluir','<p>Tente novamente mais tarde. Referência de atendimento: '.e($reference).'.</p>');exit;
    }
}

function r_public_error(Throwable $e,bool $json): never {
    $status=$e instanceof InvalidArgumentException?422:($e instanceof OverflowException?429:503);
    if($status===429)header('Retry-After: 900');
    $message=$status===503?'Não foi possível registrar sua solicitação agora. Tente novamente mais tarde.':$e->getMessage();
    if($json)json_response(['ok'=>false,'message'=>$message],$status);
    http_response_code($status);echo r_page('Não foi possível concluir','<p role="alert">'.e($message).'</p>');exit;
}
function readers_endpoints(string $path,string $method): void {
    $path=rtrim($path,'/');
    if($path==='/blog/leitores'||str_starts_with($path,'/blog/leitores/'))$path=substr($path,5);
    if(in_array($path,['/gerenciar/leitores','/blog/gerenciar/leitores'],true)){r_admin($method);exit;}
    if(!str_starts_with($path,'/leitores'))return;
    header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow');
    if($path==='/leitores/privacidade'&&$method!=='POST'){echo r_privacy();exit;}
    if(!r_installed()){http_response_code(503);echo r_page('Inscrições em preparação','<p>Este serviço ainda está em configuração. Explore as matérias do blog enquanto isso.</p>');exit;}
    if(preg_match('~^/leitores/webhook/(email)$~D',$path,$m)){
        $provider=r_configured_provider($m[1]);if(!$provider){http_response_code(503);exit;}
        if($method==='GET'&&$provider instanceof EjnWebhookVerification){
            $answer=$provider->verifyChallenge($_GET,function_exists('getallheaders')?getallheaders():[]);
            if($answer===null||!preg_match('/^[a-zA-Z0-9_-]{1,256}$/D',$answer)){http_response_code(403);exit;}
            header('Content-Type: text/plain; charset=utf-8');echo $answer;exit;
        }
        if($method!=='POST'){http_response_code(405);header('Allow: POST');exit;}
        $size=(int)($_SERVER['CONTENT_LENGTH'] ?? 0);if($size>1024*1024){http_response_code(413);exit;}
        $body=file_get_contents('php://input',false,null,0,1024*1024+1);if(strlen($body)>1024*1024){http_response_code(413);exit;}
        $headers=function_exists('getallheaders')?getallheaders():[];
        $events=$provider->webhook($body,$headers);if($events===null){http_response_code(401);exit;}
        r_provider_events($m[1],$events);http_response_code(204);exit;
    }
    if($method==='POST'&&(int)($_SERVER['CONTENT_LENGTH'] ?? 0)>8192){
        if(request_wants_json())json_response(['ok'=>false,'message'=>'O formulário excedeu o tamanho permitido.'],413);
        http_response_code(413);echo r_page('Formulário muito grande','<p>Envie somente os campos solicitados.</p>');exit;
    }
    if($path==='/leitores/inscrever'){
        $json=request_wants_json();
        try {
            if($method!=='POST'){header('Allow: POST');http_response_code(405);exit;}
            if(!r_public_ready())throw new RuntimeException('Inscrições indisponíveis.');
            if(!csrf_valid()){if($json)json_response(['ok'=>false,'message'=>'Sua sessão expirou. Recarregue a página e tente novamente.'],403);http_response_code(403);echo r_page('Sessão expirada','<p>Recarregue o formulário para tentar novamente.</p>');exit;}
            if(input('website',200)!=='')throw new InvalidArgumentException('Não foi possível validar esta solicitação.');
            if(($stampError=r_form_stamp_error(input('started',60)))!==null)throw new InvalidArgumentException($stampError);
            $source=in_array(input('source',16),['article','listing'],true)?input('source',16):'listing';
            $result=r_subscribe($_POST,$source);
            if($json)json_response($result,202);
            $body='<p role="status">'.e($result['message']).'</p>';
            echo r_page('Solicitação registrada',$body);exit;
        }catch(Throwable $e){r_public_error($e,$json);}
    }
    $queryToken=is_string($_GET['token'] ?? null)?substr($_GET['token'],0,301):'';
    $token=$method==='POST'?(input('token',300) ?: $queryToken):$queryToken;
    if($path==='/leitores/confirmar'){
        if($method==='POST'){
            if(!csrf_valid()){http_response_code(403);echo r_page('Sessão expirada','<p>Abra novamente o link recebido.</p>');exit;}
            $s=r_confirm_token($token);
            if(!$s){http_response_code(410);echo r_page('Link expirado ou já utilizado','<p>Solicite uma nova confirmação no formulário do blog. Nenhum canal foi ativado por este link.</p>');exit;}
            // O GET inicial não consome tokens: scanners de e-mail não ativam contas.
            echo r_preferences($s,r_manage_token($s),$s['state']==='active'?'Contato confirmado. Você controla sua inscrição abaixo.':'Acesso confirmado.');exit;
        }
        echo r_page('Confirme sua solicitação','<p>Para confirmar que foi você, continue abaixo. O link vale por 24 horas e só pode ser utilizado uma vez.</p><form method="post" action="/leitores/confirmar/">'.csrf_input().'<input type="hidden" name="token" value="'.e($token).'"><button class="r-button" type="submit">Confirmar e continuar</button></form>');exit;
    }
    if($path==='/leitores/preferencias'){
        $s=r_verify_link($token,'preferences');if(!$s){http_response_code(410);echo r_page('Link indisponível','<p>Este link expirou ou foi substituído. <a href="/leitores/acesso/">Solicite um novo acesso.</a></p>');exit;}
        $notice='';
        if($method==='POST'){
            if(!csrf_valid()){http_response_code(403);echo r_page('Sessão expirada','<p>Reabra o link de preferências e tente novamente.</p>');exit;}
            if(input('action',20)==='unsubscribe'){
                r_end_subscription($s['id'],'unsubscribed','reader_request',true);echo r_page('Inscrição cancelada','<p>Você não vai mais receber os novos posts. Enviamos um e-mail confirmando o cancelamento.</p>');exit;
            }
            $frequency=$s['channel']==='email'?input('frequency',16):'daily';
            if(!in_array($frequency,['each','daily'],true)||$s['state']!=='active'){http_response_code(422);$notice='Não foi possível alterar esta preferência.';}
            else{
                db()->beginTransaction();
                try{$s=r_subscriber($s['id'],true);if($s['state']!=='active')throw new InvalidArgumentException('Este canal não está ativo.');
                    r_query('UPDATE iejn_r_subscribers SET frequency=?,updated_at=? WHERE id=?',[$frequency,r_now(),$s['id']]);r_audit('frequency_changed',$s['id'],$frequency,'reader');db()->commit();
                }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
                $s=r_subscriber($s['id']);$notice='Preferências salvas.';
            }
        }
        echo r_preferences($s,$token,$notice);exit;
    }
    if($path==='/leitores/cancelar'){
        // Link do rodapé dos e-mails: abre um modal sobre o próprio blog. O GET nunca cancela,
        // porque antivírus e filtros de e-mail abrem os links sozinhos; é preciso tocar em "Sim, cancelar".
        $s=r_verify_link($token,'unsubscribe',false);
        if($method==='POST'){
            $oneClick=($_POST['List-Unsubscribe'] ?? '')==='One-Click';
            if($oneClick){
                // RFC 8058 (botão "Cancelar inscrição" do Gmail): cancela sem tela e sem e-mail extra.
                if(!$s){http_response_code(410);exit;}
                if(in_array($s['state'],['active','pending'],true))r_end_subscription($s['id'],'unsubscribed','one_click');
                http_response_code(204);exit;
            }
            if(!$s)r_modal_exit(r_modal_invalid(),410);
            if(!csrf_valid())r_modal_exit(r_modal_expired(),403);
            if(in_array($s['state'],['active','pending'],true))r_end_subscription($s['id'],'unsubscribed','reader_request',true);
            $s=r_subscriber($s['id']);
            r_modal_exit(r_modal_cancelled($s,true));
        }
        if(!$s)r_modal_exit(r_modal_invalid(),410);
        if($s['state']==='suppressed')r_modal_exit(r_modal_suppressed());
        if($s['state']==='unsubscribed')r_modal_exit(r_modal_cancelled($s,false));
        r_modal_exit(r_modal_confirm_cancel($s,$token));
    }
    if($path==='/leitores/reativar'){
        $s=r_verify_link($token,'reactivate');
        if(!$s)r_modal_exit(r_modal_invalid(true),410);
        if($method==='POST'){
            if(!csrf_valid())r_modal_exit(r_modal_expired(),403);
            try{$s=r_reactivate($s['id'],'reader');}
            catch(DomainException){r_modal_exit(r_modal_suppressed());}
            r_modal_exit(r_modal_reactivated($s));
        }
        if($s['state']==='active')r_modal_exit(r_modal_reactivated($s,false));
        if($s['state']==='suppressed')r_modal_exit(r_modal_suppressed());
        r_modal_exit(r_modal_confirm_reactivate($s,$token));
    }
    if($path==='/leitores/acesso'){
        $notice='';
        if($method==='POST'){
            try{if(!csrf_valid())throw new InvalidArgumentException('Sua sessão expirou. Tente novamente.');r_request_access(input('channel',16),input('contact',254));$notice='Se o contato tiver uma inscrição elegível e os envios estiverem ativos, enviaremos o acesso por e-mail. Enquanto os envios estiverem em preparação, procure o contato de privacidade.';}
            catch(Throwable $e){r_public_error($e,false);}
        }
        $contact=r_config()['privacy_contact'];
        echo r_page('Acessar preferências',($notice?'<p class="r-notice" role="status">'.e($notice).'</p>':'').'<form method="post" action="/leitores/acesso/" class="r-settings-form">'.csrf_input().'<div class="r-field"><label for="channel">Canal</label><select id="channel" name="channel"><option value="email">E-mail</option></select></div><div class="r-field"><label for="contact">Seu e-mail</label><input id="contact" name="contact" maxlength="254" required></div><button class="r-button">Solicitar acesso</button></form><p>Se o canal ainda não estiver ativo, solicite atendimento em <a href="mailto:'.e($contact).'">'.e($contact).'</a>.</p>');exit;
    }
    http_response_code(404);echo r_page('Página não encontrada','<p>Confira o endereço ou volte ao blog.</p>');exit;
}
