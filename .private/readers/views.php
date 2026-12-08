<?php
declare(strict_types=1);

function readers_signup(bool $compact=false): string {
    $available=false;$live=['email'=>false];
    try{$available=r_public_ready();if($available)foreach(array_keys($live) as $ch)$live[$ch]=r_channel_live($ch);}catch(Throwable){/* O feed continua acessível se o módulo estiver em configuração. */}
    $id=$compact?'article':'hero';ob_start(); ?>
<section class="r-signup <?=$compact?'r-signup-compact':'r-signup-hero shell'?>" aria-labelledby="r-title-<?=$id?>">
 <div class="r-signup-copy"><p class="r-kicker"><span class="badge"><?=$compact?'Newsletter':'Blog EJN'?></span><?=$compact?'':' <span class="r-kicker-text">O futuro começa com o que você sabe hoje</span>'?></p>
 <?php if($compact): ?><h2 id="r-title-<?=$id?>">Seu próximo passo começa com uma boa <span class="destaque-manuscrito">leitura</span></h2>
 <?php else: ?><h1 id="r-title-<?=$id?>">Conhecimento que <span class="destaque-manuscrito">move</span></h1><?php endif ?>
 <p class="r-description"><?=$compact?'Leve novas ideias para o seu dia. Receba as próximas matérias do Blog EJN no seu e-mail.':'Empreendedorismo, tecnologia, oportunidades e histórias reais de jovens que decidiram fazer acontecer. Receba as novas matérias do Blog EJN de graça, por e-mail.'?></p>
 <?php if(!$compact): ?><ul class="r-topic-line lista-marcador" aria-label="Temas do blog"><li>Ideias</li><li>Oportunidades</li><li>Histórias reais</li><li>PodJovens</li></ul><p class="r-hero-actions"><a class="btn btn--destaque" href="#publicacoes">Explorar publicações <?=ARROW?></a></p><?php endif ?>
 </div>
 <div class="r-form-panel"><p class="r-form-heading">Uma leitura. Novas possibilidades.</p>
 <?php if(!$available): ?><p class="r-notice">As inscrições estão em preparação. Enquanto isso, explore as matérias abaixo.</p><?php elseif(!$live['email']): ?><p class="r-notice">Estamos preparando os envios por e-mail. Você pode entrar na lista de interesse e começará a receber quando o serviço estiver disponível.</p><?php endif ?>
 <form class="r-signup-form" method="post" action="/leitores/inscrever/" data-readers-form data-state="idle">
  <?=csrf_input()?><input type="hidden" name="source" value="<?=$compact?'article':'listing'?>"><?php if($available): ?><input type="hidden" name="started" value="<?=e(r_form_stamp())?>"><?php endif ?>
  <div class="r-honeypot" aria-hidden="true"><label>Deixe vazio<input name="website" tabindex="-1" autocomplete="off"></label></div>
  <div class="r-field"><label for="r-email-<?=$id?>">E-mail</label><input id="r-email-<?=$id?>" name="email" type="email" inputmode="email" maxlength="254" placeholder="Seu melhor e-mail" autocomplete="email"<?=$available?'':' disabled'?>></div>
  <fieldset class="r-choices"><legend>Inscrição gratuita</legend>
   <label class="r-check" for="r-choose-email-<?=$id?>"><input id="r-choose-email-<?=$id?>" type="checkbox" name="choose_email" value="1"<?=$available?'':' disabled'?>> <span><?=e(R_CONSENT_EMAIL)?></span></label>
  </fieldset>
  <button class="r-button r-submit" type="submit"<?=$available?'':' disabled'?>><span>Quero receber</span><span aria-hidden="true"><?=ARROW?></span></button>
  <p class="r-form-feedback" role="status" aria-live="polite" tabindex="-1"></p>
  <p class="r-fineprint">Inscrição gratuita e imediata. Você pode cancelar quando quiser, pelo link no fim de cada e-mail. <a href="/leitores/privacidade/" data-privacy-open>Política de privacidade</a>.</p>
 </form></div>
</section>
<?php return ob_get_clean();
}
function r_page(string $title,string $body): string {
    return document($title,'<main id="content" class="shell r-page"><a class="back-link" href="/blog/">← Voltar para o blog</a><p class="r-kicker">BLOG EJN · LEITORES</p><h1>'.e($title).'</h1>'.$body.'</main>','Gerencie sua inscrição no BLOG EJN.',r_url(),'<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">');
}
function r_privacy(): string {return r_page('Política de privacidade',r_privacy_body());}
function r_preferences(array $s,string $token,string $message=''): string {
    $body='<p>Canal: <strong>'.e($s['channel']==='email'?'E-mail':'WhatsApp').'</strong> · '.e(r_mask($s['contact'],$s['channel'])).'</p>';
    if($message)$body.='<p class="r-notice" role="status">'.e($message).'</p>';
    $labels=['pending'=>'Pendente','active'=>'Ativo','unsubscribed'=>'Descadastrado','suppressed'=>'Suprimido'];
    $body.='<p>Estado: <strong>'.e($labels[$s['state']] ?? $s['state']).'</strong>.</p>';
    if($s['state']==='active'){
        $body.='<form method="post" action="/leitores/preferencias/" class="r-settings-form">'.csrf_input().'<input type="hidden" name="token" value="'.e($token).'">';
        if($s['channel']==='email')$body.='<div class="r-field"><label for="frequency">Frequência</label><select name="frequency" id="frequency"><option value="each"'.($s['frequency']==='each'?' selected':'').'>Novas matérias aprovadas</option><option value="daily"'.($s['frequency']==='daily'?' selected':'').'>Resumo diário, nos dias com publicações</option></select></div>';
        $body.='<button class="r-button" name="action" value="save">Salvar preferências</button> <button class="r-button r-secondary" name="action" value="unsubscribe">Cancelar este canal</button></form>';
    }else{$body.='<p>Para voltar a receber, use o botão "Reativar" do e-mail de cancelamento ou inscreva-se de novo no formulário do blog. Contatos suprimidos por falha permanente ou reclamação exigem análise do Instituto.</p>';}
    return r_page('Suas preferências',$body);
}

/*
 * Modal da inscrição (cancelar e reativar), aberto sobre a página inicial do blog
 * a partir dos links dos e-mails. Segue a regra de modais do DESIGN-SYSTEM-BLOG.md:
 * X redondo sempre visível no topo (.modal-close) e ações no fim.
 * Sem JavaScript o <dialog open> já aparece; com JavaScript vira modal de verdade (showModal).
 */
function r_modal_exit(string $modal,int $status=200): never {
    http_response_code($status);
    $page=listing(all_posts());
    $page=preg_replace('~</body>~',str_replace(['\\','$'],['\\\\','\\$'],$modal).'</body>',$page,1);
    echo $page;exit;
}
function r_modal(string $title,string $body,string $actions,string $tone='default'): string {
    $close='<a class="modal-close r-sub-close" href="'.e(blog_canonical()).'" data-r-sub-close aria-label="Fechar e voltar ao blog"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></a>';
    $icon=['done'=>'<path d="M5 12.5l4.5 4.5L19 7.5"/>','alert'=>'<path d="M12 7v6m0 4h.01"/>','default'=>'<path d="M4 7l8 6 8-6M4 7v10h16V7"/>'][$tone] ?? '';
    return '<dialog open id="r-sub-dialog" class="r-sub-dialog r-sub-'.e($tone).'" aria-labelledby="r-sub-title" data-r-sub-dialog>'.$close
        .'<span class="r-sub-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">'.$icon.'</svg></span>'
        .'<p class="r-kicker"><span class="badge">Newsletter do Blog EJN</span></p><h2 id="r-sub-title">'.$title.'</h2>'.$body
        .'<div class="r-sub-actions">'.$actions.'</div></dialog>';
}
function r_modal_back(string $label='Voltar ao blog',bool $primary=false): string {
    return '<a class="'.($primary?'r-button':'r-button r-secondary').'" href="'.e(blog_canonical()).'" data-r-sub-close>'.e($label).'</a>';
}
function r_modal_confirm_cancel(array $s,string $token): string {
    return r_modal('Cancelar sua <span class="destaque-manuscrito">inscrição</span>?',
        '<p>O e-mail <strong>'.e(r_mask($s['contact'],$s['channel'])).'</strong> vai parar de receber os novos posts do Blog EJN. O blog continua aberto para você ler quando quiser.</p>',
        '<form method="post" action="/leitores/cancelar/">'.csrf_input().'<input type="hidden" name="token" value="'.e($token).'"><button class="r-button" type="submit">Sim, cancelar inscrição</button></form>'.r_modal_back('Quero continuar recebendo'));
}
function r_modal_cancelled(array $s,bool $justNow): string {
    $reactivate=str_starts_with($s['contact'],'hmac:')?'':'<form method="post" action="/leitores/reativar/">'.csrf_input().'<input type="hidden" name="token" value="'.e(r_manage_token($s,'reactivate',1)).'"><button class="r-button r-secondary" type="submit">Mudei de ideia, reativar</button></form>';
    $text=$justNow
        ?'<p>Pronto. Você não vai mais receber os novos posts por e-mail. Enviamos uma mensagem para confirmar o cancelamento.</p>'
        :'<p>Este e-mail já não recebe os novos posts do Blog EJN. Nenhuma ação é necessária.</p>';
    return r_modal($justNow?'Inscrição <span class="destaque-manuscrito">cancelada</span>':'Sua inscrição já está cancelada',$text,r_modal_back('Voltar ao blog',true).$reactivate,'done');
}
function r_modal_confirm_reactivate(array $s,string $token): string {
    return r_modal('Voltar a receber o <span class="destaque-manuscrito">Blog EJN</span>?',
        '<p>O e-mail <strong>'.e(r_mask($s['contact'],$s['channel'])).'</strong> volta a receber cada novo post publicado no blog. Você pode cancelar de novo quando quiser.</p>',
        '<form method="post" action="/leitores/reativar/">'.csrf_input().'<input type="hidden" name="token" value="'.e($token).'"><button class="r-button" type="submit">Sim, reativar inscrição</button></form>'.r_modal_back('Agora não'));
}
function r_modal_reactivated(array $s,bool $justNow=true): string {
    return r_modal($justNow?'Que bom ter você de <span class="destaque-manuscrito">volta</span>!':'Sua inscrição está ativa',
        '<p>'.($justNow?'Inscrição reativada. Cada novo post volta a chegar no seu e-mail.':'Este e-mail já recebe os novos posts do Blog EJN.').'</p>',
        r_modal_back('Explorar o blog',true),'done');
}
function r_modal_invalid(bool $reactivate=false): string {
    $contact=e(r_config()['privacy_contact']);
    return r_modal('Link indisponível',
        $reactivate
            ?'<p>Este link de reativação expirou ou já foi usado. Para voltar a receber os posts, é só se inscrever de novo no formulário do blog.</p>'
            :'<p>Não conseguimos abrir este link de cancelamento. Use o link de um e-mail mais recente do Blog EJN ou escreva para <a href="mailto:'.$contact.'">'.$contact.'</a> que nós cancelamos para você.</p>',
        r_modal_back('Voltar ao blog',true),'alert');
}
function r_modal_expired(): string {
    return r_modal('Sessão expirada','<p>Abra de novo o link do e-mail e tente outra vez. Nada foi alterado.</p>',r_modal_back('Voltar ao blog',true),'alert');
}
function r_modal_suppressed(): string {
    $contact=e(r_config()['privacy_contact']);
    return r_modal('Este e-mail não recebe mais o Blog EJN','<p>Os envios para este endereço foram bloqueados (falha de entrega ou reclamação). Para rever isso, escreva para <a href="mailto:'.$contact.'">'.$contact.'</a>.</p>',r_modal_back('Voltar ao blog',true),'alert');
}

/** Carimbo assinado da hora em que o formulário foi exibido (armadilha de tempo contra robôs). */
function r_form_stamp(): string {$t=(string)time();return $t.'.'.substr(r_hash('form-stamp:'.$t),0,24);}
/** null se ok; senão a mensagem de erro. Robôs enviam em menos de 2 s; páginas com mais de 12 h pedem recarga. */
function r_form_stamp_error(string $stamp): ?string {
    if(!preg_match('/^(\d{10})\.([a-f0-9]{24})$/D',$stamp,$m)||!hash_equals(substr(r_hash('form-stamp:'.$m[1]),0,24),$m[2]))return 'Não foi possível validar esta solicitação. Recarregue a página e tente novamente.';
    $age=time()-(int)$m[1];
    if($age<2)return 'Não foi possível validar esta solicitação. Aguarde um instante e tente novamente.';
    if($age>43200)return 'Esta página ficou aberta por muito tempo. Recarregue e tente novamente.';
    return null;
}
