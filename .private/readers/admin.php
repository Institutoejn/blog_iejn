<?php
declare(strict_types=1);

function r_admin_routes(): array {
    $routes=$_POST['routes'] ?? [];return is_array($routes)?array_values(array_filter($routes,'is_string')):[];
}
function r_save_settings(): void {
    $public=input('public_enabled',1)==='1';
    if($public&&input('privacy_reviewed',1)!=='1')throw new InvalidArgumentException('Registre que o Instituto revisou a finalidade, a base legal, os cuidados com adolescentes, o aviso e os prazos antes de abrir as inscrições.');
    $digest=input('digest_time',5);if(!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D',$digest))throw new InvalidArgumentException('Informe um horário válido.');
    foreach(['email'] as $ch)if(input('live_'.$ch,1)==='1'&&!r_provider($ch))throw new InvalidArgumentException('O provedor de '.$ch.' precisa estar configurado e homologado antes da ativação.');
    $routes=r_admin_routes();$allowed=['email_each','email_daily'];
    foreach($routes as $route)if(!in_array($route,$allowed,true))throw new InvalidArgumentException('Canal automático inválido.');
    $automatic=input('automatic',1)==='1';if($automatic&&!$routes)throw new InvalidArgumentException('Selecione os canais do modo automático.');
    db()->beginTransaction();
    try {
        $oldAuto=r_setting('automatic');
        if($automatic&&$oldAuto!=='1'){
            r_query('INSERT IGNORE INTO iejn_r_seen (post_id,seen_at) SELECT id,UTC_TIMESTAMP() FROM iejn_posts WHERE '.post_visible_sql());
            r_set('automatic_since',r_now());
        }
        foreach(['public_enabled'=>$public?'1':'0','privacy_reviewed'=>$public?'1':'0','automatic'=>$automatic?'1':'0','automatic_routes'=>json_encode(array_values(array_unique($routes))),
            'digest_enabled'=>input('digest_enabled',1)==='1'?'1':'0','digest_time'=>$digest,'live_email'=>input('live_email',1)==='1'?'1':'0','live_whatsapp'=>'0'] as $key=>$value)r_set($key,$value);
        r_audit('settings_updated','readers',json_encode(['public'=>$public,'automatic'=>$automatic,'routes'=>$routes,'daily'=>input('digest_enabled',1)==='1','time'=>$digest,'privacy_reviewed'=>$public],JSON_UNESCAPED_UNICODE));
        db()->commit();
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function r_test_campaign(string $postId,string $channel): void {
    if($channel!=='email')throw new InvalidArgumentException('Esta versão usa somente e-mail.');
    if(!r_channel_live($channel))throw new InvalidArgumentException('Este canal ainda não está conectado e ativado. Nenhum teste foi enviado.');
    $p=r_current_post($postId);if(!$p)throw new InvalidArgumentException('Selecione uma matéria publicada.');
    $recipients=r_config()['test_recipients'][$channel] ?? [];
    if(!$recipients)throw new InvalidArgumentException('Cadastre os destinatários autorizados de teste no arquivo privado de configuração.');
    if(count($recipients)>5)throw new InvalidArgumentException('Configure no máximo cinco destinatários por teste.');
    if(r_limit('admin-test:'.(int)$_SESSION['admin_id'],5,3600))throw new OverflowException('Limite de cinco testes por hora.');
    foreach($recipients as $contact){$contact=$channel==='email'?r_email($contact):r_phone($contact);r_enqueue('test:'.r_id(),'test',$channel,null,null,0,['recipient'=>$contact,'items'=>[r_post_snapshot($p)],'template_kind'=>$channel==='email'?'each':'digest']);}
    r_audit('test_queued',$postId,'Canal '.$channel.'; destinatários configurados: '.count($recipients).'.');
}
function r_export(): never {
    if(!in_array((int)$_SESSION['admin_id'],r_config()['export_admin_ids'],true)){http_response_code(403);echo r_page('Exportação não autorizada','<p>Esta conta não tem permissão específica para exportar contatos.</p>');exit;}
    r_audit('contacts_exported','readers','Exportação CSV solicitada com permissão específica.');
    header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="blog-ejn-leitores.csv"');header('Cache-Control: no-store');
    $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,['id','canal','contato','estado','frequencia','autorizacao_utc','confirmacao_utc','versao'],',','"','');
    $q=r_query('SELECT id,channel,contact,state,frequency,consent_at,confirmed_at,consent_version FROM iejn_r_subscribers ORDER BY id');
    while($row=$q->fetch(PDO::FETCH_NUM)){$row=array_map(fn($v)=>is_string($v)&&preg_match('/^[=+@\-\t\r\n]/',$v)?"'".$v:$v,$row);fputcsv($out,$row,',','"','');}fclose($out);exit;
}
function r_reconcile(string $id,string $outcome,string $evidence,string $providerId): void {
    if(!ctype_digit($id)||!in_array($outcome,['accepted','not_accepted'],true)||mb_strlen($evidence)<15||mb_strlen($evidence)>300)throw new InvalidArgumentException('Informe a conferência feita no provedor (15 a 300 caracteres) e seu resultado.');
    db()->beginTransaction();
    try{
        $job=r_query("SELECT * FROM iejn_r_queue WHERE id=? AND state='unknown' FOR UPDATE",[$id])->fetch();if(!$job)throw new InvalidArgumentException('Somente respostas incertas podem ser reconciliadas.');
        if($outcome==='accepted'){
            if(!preg_match('/^[\x21-\x7e]{1,190}$/D',$providerId))throw new InvalidArgumentException('Informe o identificador real da mensagem no provedor.');
            r_query("UPDATE iejn_r_queue SET state='accepted',provider_id=?,payload='',failure_code='manually_reconciled',updated_at=? WHERE id=?",[$providerId,r_now(),$id]);
        }else{
            if($job['payload']===''||(int)$job['attempts']>=3)throw new InvalidArgumentException('Este trabalho não pode ser reenviado. Refaça o fluxo correspondente após análise.');
            r_query("UPDATE iejn_r_queue SET state='pending',available_at=?,failure_code='verified_not_accepted',updated_at=? WHERE id=?",[r_now(),r_now(),$id]);
        }
        r_audit('uncertain_reconciled','job:'.$id,$outcome.': '.$evidence);db()->commit();
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function r_admin(string $method): void {
    if(!admin())redirect('/entrar/');
    $error='';$notice='';
    if($method==='POST'){
        if(!csrf_valid()){http_response_code(403);echo r_page('Sessão expirada','<p>Recarregue a administração e tente novamente.</p>');return;}
        try {
            $action=input('action',40);
            if($action==='install'){r_install();redirect('/gerenciar/leitores/');}
            if(!r_installed())throw new InvalidArgumentException('Instale o módulo antes de continuar.');
            if($action==='settings'){r_save_settings();$notice='Configurações salvas. Nenhum envio é realizado nesta tela.';}
            elseif($action==='approve'){
                $ids=r_approve(input('post_id',64),r_admin_routes(),input('schedule',16),input('reason',300),input('correction',1)==='1',null,input('approval_operation',32));
                $notice='Aprovação registrada. Uma edição já existente mantém seu estado; confira o histórico. A fila depende do cron, de canal ativo, de contato elegível e de matéria validada.';
            }elseif(in_array($action,['pause','resume','cancel'],true)){r_campaign_action(input('campaign_id',32),$action);$notice='Campanha atualizada. Se já houver um resumo montado, a ação afeta esse resumo completo.';}
            elseif($action==='test'){r_test_campaign(input('post_id',64),input('channel',16));$notice='Teste colocado na fila para os destinatários configurados. Ainda não significa entrega.';}
            elseif($action==='export'){r_export();}
            elseif($action==='unsubscribe'){$sent=r_end_subscription(input('subscriber_id',32),'unsubscribed','team_request',true);$notice='Inscrição cancelada e fila pendente bloqueada.'.($sent?' A pessoa vai receber um e-mail confirmando o cancelamento.':' Nenhum e-mail de aviso foi enviado (limite de 2 por dia ou envio desligado).');}
            elseif($action==='reactivate'){$before=r_subscriber(input('subscriber_id',32));$wasPending=($before['state'] ?? '')==='pending';try{$r=r_reactivate(input('subscriber_id',32),'admin:'.(int)$_SESSION['admin_id']);}catch(DomainException $e){throw new InvalidArgumentException($e->getMessage());}$notice=$wasPending?'Inscrição ativada. Este e-mail já recebe os próximos posts.'.(($r['_notified'] ?? false)?' A pessoa vai receber o e-mail de boas-vindas.':''):'Inscrição reativada.'.(($r['_notified'] ?? false)?' A pessoa vai receber um e-mail avisando que voltou a receber os posts.':'');}
            elseif($action==='reconcile'){r_reconcile(input('queue_id',20),input('outcome',20),input('evidence',300),input('provider_id',190));$notice='Resultado da conferência registrado.';}
            else throw new InvalidArgumentException('Ação desconhecida.');
        }catch(InvalidArgumentException|OverflowException $e){http_response_code(422);$error=$e->getMessage();}
    }
    ob_start(); ?>
<main id="content" class="r-admin"><div class="shell"><div class="admin-toolbar"><a class="back-link" href="/blog/">← Voltar para o blog</a><?=admin_navigation('gerenciar/leitores')?></div>
<header class="r-admin-heading admin-heading"><p class="admin-kicker"><span class="badge">Administração</span></p><h1>Leitores e distribuição</h1><p>Uma publicação informa. A distribuição começa com autorização.</p></header>
<?php if($error): ?><p class="r-notice r-error" role="alert"><?=e($error)?></p><?php endif ?>
<?php if($notice): ?><p class="r-notice" role="status"><?=e($notice)?></p><?php endif ?>
<?php if(!r_installed()): ?>
<section class="r-admin-section"><h2>Preparar o módulo</h2><p>Cria somente as tabelas de leitores e distribuição, gera o segredo privado e registra os posts existentes para impedir disparos retroativos. As inscrições públicas e os envios começam desligados. Não altera os artigos, os usuários ou as categorias.</p><form method="post"><?=csrf_input()?><button class="r-button" name="action" value="install">Instalar módulo de leitores</button></form></section>
<?php else:
 $stats=r_query('SELECT channel,state,COUNT(*) total FROM iejn_r_subscribers WHERE channel=\'email\' GROUP BY channel,state')->fetchAll();
 $totals=['pending'=>0,'active'=>0,'unsubscribed'=>0,'suppressed'=>0];foreach($stats as $s)$totals[$s['state']]=(int)$s['total']+($totals[$s['state']] ?? 0);
 $queueStats=r_query('SELECT state,COUNT(*) total FROM iejn_r_queue WHERE channel=\'email\' GROUP BY state')->fetchAll();$qs=array_column($queueStats,'total','state');
 $posts=all_posts();$selected=is_string($_GET['post'] ?? null)?$_GET['post']:($posts[0]['id'] ?? '');$post=r_current_post($selected);
 $campaigns=r_query('SELECT * FROM iejn_r_campaigns WHERE channel=\'email\' ORDER BY created_at DESC,id DESC LIMIT 30')->fetchAll();
 $readers=r_query('SELECT * FROM iejn_r_subscribers WHERE channel=\'email\' ORDER BY created_at DESC,id DESC LIMIT 50')->fetchAll();
 $jobs=r_query('SELECT id,kind,channel,state,attempts,failure_code,updated_at,provider_id FROM iejn_r_queue WHERE channel=\'email\' ORDER BY id DESC LIMIT 50')->fetchAll();
 $audits=r_query('SELECT actor,event,subject,detail,created_at FROM iejn_r_audit ORDER BY id DESC LIMIT 20')->fetchAll();
 $autoRoutes=json_decode(r_setting('automatic_routes','[]'),true) ?: [];
?>
<?php if(r_setting('schema')!=='2'): ?><form method="post" class="r-notice"><?=csrf_input()?><p>Atualize a estrutura do módulo para habilitar o SMTP e sua proteção de volume.</p><button class="r-button" name="action" value="install">Atualizar estrutura de leitores</button></form><?php endif ?>
<?=r_email_checklist_html()?>
<div class="r-admin-jump"><a href="#r-status">Situação do envio</a><a href="#r-audience">Leitores</a><a href="#r-distribution">Preparar distribuição</a><a href="#r-history">Histórico e fila</a><a href="#r-settings">Configurações</a></div>
<div class="r-metrics"><?php foreach(['active'=>'E-mails ativos','pending'=>'Pendentes','unsubscribed'=>'Descadastrados','suppressed'=>'Suprimidos'] as $key=>$label): ?><div><strong><?=$totals[$key]?></strong><span><?=$label?></span></div><?php endforeach ?></div>
<p class="r-fineprint">Contagem de endereços de e-mail, sem vincular inscrições de outros serviços.</p>
<section class="r-admin-section" id="r-audience"><h2>Leitores</h2><p>Últimos 50 cadastros. Os contatos ficam mascarados nesta tela.</p><div class="r-table-wrap"><table><thead><tr><th>Canal / contato</th><th>Estado</th><th>Frequência</th><th>Autorização / ativação (UTC)</th><th>Ação</th></tr></thead><tbody>
<?php foreach($readers as $s): ?><tr><td><?=e($s['channel'])?><br><?=e(r_mask($s['contact'],$s['channel']))?></td><td><?=e(r_state_label($s['state']))?></td><td><?=e($s['frequency']==='each'?'Por matéria':'Diária')?></td><td><?=e($s['consent_at'])?><br><?=e($s['confirmed_at'] ?? 'Não confirmada')?></td><td><?php if($s['state']==='pending'&&!str_starts_with($s['contact'],'hmac:')): ?><form method="post"><?=csrf_input()?><input type="hidden" name="subscriber_id" value="<?=e($s['id'])?>"><button class="r-text-button" name="action" value="reactivate" title="Inscrição do tempo da confirmação por e-mail: ativa sem pedir confirmação">Ativar inscrição</button></form><?php endif ?><?php if(in_array($s['state'],['active','pending'],true)): ?><form method="post"><?=csrf_input()?><input type="hidden" name="subscriber_id" value="<?=e($s['id'])?>"><button class="r-text-button" name="action" value="unsubscribe">Cancelar inscrição</button></form><?php elseif($s['state']==='unsubscribed'&&!str_starts_with($s['contact'],'hmac:')): ?><form method="post"><?=csrf_input()?><input type="hidden" name="subscriber_id" value="<?=e($s['id'])?>"><button class="r-text-button" name="action" value="reactivate">Reativar</button></form><?php endif ?></td></tr><?php endforeach ?>
<?php if(!$readers): ?><tr><td colspan="5">Ainda não há inscrições.</td></tr><?php endif ?></tbody></table></div>
<?php if(in_array((int)$_SESSION['admin_id'],r_config()['export_admin_ids'],true)): ?><form method="post"><?=csrf_input()?><button class="r-button r-secondary" name="action" value="export">Exportar contatos com registro de auditoria</button></form><?php endif ?></section>
<section class="r-admin-section" id="r-distribution"><h2>Preparar distribuição</h2><form method="get" class="r-inline-form"><div class="r-field"><label for="r-post">Matéria publicada</label><select id="r-post" name="post"><?php foreach($posts as $p): ?><option value="<?=e((string)$p['id'])?>"<?=$selected===(string)$p['id']?' selected':''?>><?=e($p['title'])?></option><?php endforeach ?></select></div><button class="r-button r-secondary">Carregar prévias</button></form>
<?php if($post): $item=r_post_snapshot($post);$demo=['id'=>str_repeat('0',32),'generation'=>0];$mail=r_template('each',$demo,[],[$item]); ?>
<details open class="r-preview"><summary>Prévia do e-mail — <?=e($mail['subject'])?></summary><p class="r-fineprint">Prévia de composição. Os links de preferências desta demonstração não correspondem a um leitor.</p><iframe title="Prévia do e-mail" sandbox="" referrerpolicy="no-referrer" srcdoc="<?=e($mail['html'])?>"></iframe><details><summary>Versão em texto</summary><pre><?=e($mail['text'])?></pre></details></details>
<div class="r-admin-columns"><form method="post" class="r-settings-form"><?=csrf_input()?><input type="hidden" name="approval_operation" value="<?=r_id()?>"><input type="hidden" name="post_id" value="<?=e((string)$post['id'])?>"><h3>Autorizar canais</h3><?=r_routes_fields([],'campaign')?><div class="r-field"><label for="schedule">Agendar (horário de Brasília)</label><input id="schedule" type="datetime-local" name="schedule"><small>Vazio: disponível para o próximo processamento autorizado.</small></div><label class="r-check"><input type="checkbox" name="correction" value="1"><span>Aprovar uma correção relevante como nova edição.</span></label><div class="r-field"><label for="reason">Motivo da correção, se aplicável</label><textarea id="reason" name="reason" maxlength="300" rows="3"></textarea></div><button class="r-button" name="action" value="approve">Aprovar distribuição</button><p class="r-fineprint">Aprovar novamente a mesma edição não duplica o envio. Editar conteúdo aprovado interrompe os pendentes e exige nova aprovação de correção.</p></form>
<form method="post" class="r-settings-form"><?=csrf_input()?><input type="hidden" name="post_id" value="<?=e((string)$post['id'])?>"><h3>Teste antes de distribuir</h3><div class="r-field"><label for="test-channel">Canal de teste</label><select name="channel" id="test-channel"><option value="email">E-mail</option></select></div><p>Usa somente os destinatários autorizados no arquivo privado. Exige canal conectado e ativo. O processamento ocorre pela fila.</p><button class="r-button r-secondary" name="action" value="test">Enviar teste configurado</button><p class="r-notice">Sem provedor e destinatário configurados, o botão retorna uma pendência. Nenhum envio é simulado.</p></form></div>
<?php endif ?></section>
<section class="r-admin-section" id="r-history"><h2>Histórico de campanhas</h2><div class="r-table-wrap"><table><thead><tr><th>Campanha</th><th>Canal / modalidade</th><th>Estado</th><th>Agendamento (UTC)</th><th>Controle</th></tr></thead><tbody>
<?php foreach($campaigns as $c): $items=json_decode($c['snapshot'],true); ?><tr><td><?=e($items[0]['title'] ?? 'Resumo diário')?><br><small>Edição <?=$c['edition']?> · <?=e(substr($c['id'],0,8))?></small></td><td><?=e($c['channel'])?><br><?=e($c['kind'])?></td><td><?=e(r_state_label($c['state']))?></td><td><?=e($c['scheduled_at'])?></td><td><?php if(!in_array($c['state'],['cancelled','stale'],true)): ?><form method="post" class="r-table-actions"><?=csrf_input()?><input name="campaign_id" type="hidden" value="<?=e($c['id'])?>"><?php if($c['state']==='paused'): ?><button name="action" value="resume">Retomar</button><?php else: ?><button name="action" value="pause">Pausar</button><?php endif ?><button name="action" value="cancel">Cancelar</button></form><?php endif ?></td></tr><?php endforeach ?>
<?php if(!$campaigns): ?><tr><td colspan="5">Nenhuma distribuição aprovada. Instalar o módulo não envia matérias antigas.</td></tr><?php endif ?></tbody></table></div>
<h3>Fila e retornos reais</h3><p>Provedor aceitou: <strong><?=(int)($qs['accepted'] ?? 0)?></strong> · Entrega confirmada: <strong><?=(int)($qs['delivered'] ?? 0)?></strong> · Respostas incertas: <strong><?=(int)($qs['unknown'] ?? 0)?></strong>.</p><p class="r-fineprint">“Aceito” não significa “entregue”. Cliques: não instrumentados. Aberturas: não coletadas. Nenhum desses números mede leitura.</p>
<div class="r-table-wrap"><table><thead><tr><th>ID / tipo</th><th>Canal</th><th>Estado</th><th>Tentativas</th><th>Retorno / atualização UTC</th></tr></thead><tbody><?php foreach($jobs as $job): ?><tr><td><?=$job['id']?> · <?=e($job['kind'])?></td><td><?=e($job['channel'])?></td><td><?=e(r_state_label($job['state']))?></td><td><?=$job['attempts']?></td><td><?php if(($job['failure_code'] ?? '')!==''): ?><?=e(r_failure_label($job['failure_code']))?><br><?php endif ?><?=e($job['updated_at'])?></td></tr><?php endforeach ?><?php if(!$jobs): ?><tr><td colspan="5">A fila está vazia.</td></tr><?php endif ?></tbody></table></div>
<details><summary>Reconciliar uma resposta incerta</summary><p>Confira a mensagem no painel ou API do provedor antes de agir. Não repita uma chamada apenas porque houve timeout.</p><form method="post" class="r-settings-form"><?=csrf_input()?><div class="r-field"><label>ID da fila<input name="queue_id" inputmode="numeric" required></label></div><div class="r-field"><label>Resultado da conferência<select name="outcome"><option value="accepted">Provedor confirmou aceite</option><option value="not_accepted">Provedor comprovou que NÃO aceitou</option></select></label></div><div class="r-field"><label>ID real da mensagem, se aceita<input name="provider_id" maxlength="190"></label></div><div class="r-field"><label>Evidência da conferência<textarea name="evidence" minlength="15" maxlength="300" required></textarea></label></div><button class="r-button r-secondary" name="action" value="reconcile">Registrar reconciliação</button></form></details>
</section>
<section class="r-admin-section" id="r-settings"><h2>Configurações e autorizações</h2><p>Provedores: <?php foreach(['email'=>'E-mail'] as $ch=>$label): $provider=r_provider($ch); ?><strong><?=e($label)?></strong>: <?=e($provider?$provider->name():'não conectado')?>. <?php endforeach ?></p>
<form method="post" class="r-settings-form"><?=csrf_input()?><label class="r-check"><input name="public_enabled" value="1" type="checkbox"<?=r_setting('public_enabled')==='1'?' checked':''?>><span>Abrir o formulário público de inscrição / lista de interesse.</span></label><label class="r-check"><input name="privacy_reviewed" value="1" type="checkbox"<?=r_setting('privacy_reviewed')==='1'?' checked':''?>><span>O Instituto revisou o aviso, a finalidade, a base legal, a retenção e o fluxo para o público adolescente.</span></label>
<?php foreach(['email'=>'e-mail'] as $ch=>$label): ?><label class="r-check"><input type="checkbox" name="live_<?=$ch?>" value="1"<?=r_setting('live_'.$ch)==='1'?' checked':''?><?=r_provider($ch)?'':' disabled'?>><span>Ativar processamento real de <?=$label?> após homologação do provedor.</span></label><?php endforeach ?>
<label class="r-check"><input name="digest_enabled" value="1" type="checkbox"<?=r_setting('digest_enabled')==='1'?' checked':''?>><span>Habilitar a montagem diária das matérias aprovadas para resumo.</span></label><div class="r-field"><label for="digest-time">Horário diário — America/Sao_Paulo</label><input id="digest-time" name="digest_time" type="time" value="<?=e(r_setting('digest_time','18:00'))?>" required></div>
<label class="r-check"><input name="automatic" value="1" type="checkbox"<?=r_setting('automatic')==='1'?' checked':''?>><span>Autorizar distribuição automática SOMENTE de futuras publicações. Esta autorização será registrada.</span></label><?=r_routes_fields($autoRoutes,'automatic')?><button class="r-button" name="action" value="settings">Salvar configurações</button></form>
<p class="r-notice">Os envios saem pelo Cron Job da Hostinger (a cada 5 minutos), nunca ao salvar uma matéria ou abrir uma página. Comando: <code>php <?=e(realpath(__DIR__.'/worker.php') ?: '.private/readers/worker.php')?></code></p></section>
<section class="r-admin-section"><h2>Auditoria recente</h2><div class="r-table-wrap"><table><thead><tr><th>Data UTC</th><th>Responsável</th><th>Evento</th><th>Referência / detalhe</th></tr></thead><tbody><?php foreach($audits as $a): ?><tr><td><?=e($a['created_at'])?></td><td><?=e($a['actor'])?></td><td><?=e($a['event'])?></td><td><?=e($a['subject'])?><br><small><?=e($a['detail'])?></small></td></tr><?php endforeach ?></tbody></table></div></section>
<?php endif ?><?=admin_logout()?></div></main>
<?php echo document('Leitores e distribuição',ob_get_clean(),'Administração dos leitores e distribuição do BLOG EJN.',blog_canonical('gerenciar/leitores/'),'<meta name="robots" content="noindex,nofollow"><link rel="stylesheet" href="/admin.css?v=4">');
}
/** Situação do envio por e-mail, item a item, sem revelar senha nem contatos. */
function r_email_checklist(): array {
    $c=r_config();$smtp=$c['smtp'] ?? [];
    $password=(string)($smtp['password'] ?? '');
    if($password===''&&!empty($smtp['password_file']))$password=r_read_private_secret((string)$smtp['password_file']);
    $passwordOk=$password!==''&&!str_contains($password,'PREENCHA')&&!str_contains($password,'COLE_A_');
    $last=r_setting('worker_last_run');$lastTs=$last!==''?strtotime($last.' UTC'):0;
    $routes=json_decode(r_setting('automatic_routes','[]'),true) ?: [];$authFailed=r_setting('smtp_auth_failed_at');
    $local=fn(string $utc)=>(new DateTimeImmutable($utc,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('d/m/Y H:i');
    return [
        ['Arquivo .private/readers-config.php no servidor',is_file(__DIR__.'/../readers-config.php'),'Copie .private/readers/hostinger-config.example.php para .private/readers-config.php.'],
        ['SMTP da Hostinger ligado',(bool)($smtp['enabled'] ?? false),"'enabled'=>true no bloco smtp."],
        ['Senha da caixa de e-mail encontrada',$passwordOk,'Crie .private/readers-smtp.secret.txt só com a senha da caixa contato@.'],
        ['Hostinger aceitando a senha da caixa',$authFailed==='',$authFailed!==''?'A Hostinger recusou a senha em '.$local($authFailed).' (Brasília). A senha da caixa contato@ mudou: cole a senha atual em .private/readers-smtp.secret.txt. Os e-mails que estão esperando saem sozinhos em até 15 minutos.':''],
        ['Remetente igual ao usuário SMTP',filter_var($smtp['username'] ?? '',FILTER_VALIDATE_EMAIL)&&($smtp['username'] ?? '')===($smtp['from_email'] ?? ''),'username e from_email precisam ser o mesmo endereço.'],
        ['Limite diário do plano conferido',(bool)($smtp['plan_limit_confirmed'] ?? false)&&(int)($smtp['budget_24h'] ?? 0)>0,"plan_limit_confirmed=>true e budget_24h abaixo do limite do hPanel."],
        ['SPF e DKIM do domínio conferidos',(bool)($smtp['domain_authenticated'] ?? false),'Confira no hPanel em E-mails > Configurações de DNS; depois domain_authenticated=>true.'],
        ['Extensão OpenSSL do PHP',extension_loaded('openssl'),'Ative em Avançado > Configuração do PHP.'],
        ['Envio real de e-mail ativado',r_channel_live('email'),'Marque "Ativar processamento real de e-mail" em Configurações.'],
        ['Formulário de inscrição aberto',r_setting('public_enabled')==='1','Marque "Abrir o formulário público de inscrição".'],
        ['Envio automático de cada novo post',r_setting('automatic')==='1'&&in_array('email_each',$routes,true),'Marque a distribuição automática e "E-mail: a cada matéria aprovada".'],
        ['Cron processando a fila',$lastTs>time()-1200,$lastTs?'Último processamento: '.$local($last).' (Brasília). Confira o Cron Job no hPanel.':'Nenhum processamento registrado. Crie o Cron Job no hPanel (a cada 5 minutos).',$lastTs?'Último processamento: '.$local($last).' (Brasília).':''],
    ];
}
function r_email_checklist_html(): string {
    $items=r_email_checklist();$done=count(array_filter($items,fn($i)=>$i[1]));
    $html='<section class="r-admin-section r-status" id="r-status"><h2>Envio automático por e-mail: '.$done.' de '.count($items).' itens prontos</h2><p>Quando todos estiverem prontos, cada post novo é enviado sozinho aos leitores ativos, alguns minutos depois de publicado.</p><ul class="r-checklist">';
    foreach($items as $i){$ok=(bool)$i[1];$note=$ok?($i[3] ?? ''):$i[2];$html.='<li class="'.($ok?'is-ok':'is-pending').'"><span class="r-check-icon" aria-hidden="true">'.($ok?'✓':'!').'</span><span><strong>'.e($i[0]).'</strong><span class="sr-only">: '.($ok?'pronto':'pendente').'</span>'.($note!==''?'<small>'.e($note).'</small>':'').'</span></li>';}
    return $html.'</ul></section>';
}
function r_routes_fields(array $selected,string $prefix): string {
    $labels=['email_each'=>'E-mail: a cada matéria aprovada','email_daily'=>'E-mail: resumo diário'];$html='<fieldset class="r-choices"><legend>Canais e frequências</legend>';
    foreach($labels as $value=>$label)$html.='<label class="r-check" for="'.e($prefix.'-'.$value).'"><input id="'.e($prefix.'-'.$value).'" type="checkbox" name="routes[]" value="'.$value.'"'.(in_array($value,$selected,true)?' checked':'').'><span>'.e($label).'</span></label>';
    return $html.'</fieldset>';
}
function r_failure_label(string $code): string {
    return ['smtp_auth_failed'=>'Senha da caixa recusada: aguardando correção','auth_recovered'=>'Devolvido à fila após senha recusada','local_budget_wait'=>'Aguardando o limite diário','smtp_accepted'=>'Aceito pela Hostinger'][$code] ?? $code;
}
function r_state_label(string $state): string {
    return ['pending'=>'Pendente','active'=>'Ativo','unsubscribed'=>'Descadastrado','suppressed'=>'Suprimido','approved'=>'Aprovada','paused'=>'Pausada','cancelled'=>'Cancelado','completed'=>'Processamento concluído','stale'=>'Conteúdo alterado','sending'=>'Em chamada ao provedor','accepted'=>'Aceito pelo provedor','delivered'=>'Entrega confirmada','unknown'=>'Resposta incerta','failed'=>'Falha','bounced'=>'Falha permanente','complained'=>'Reclamação'][$state] ?? $state;
}
