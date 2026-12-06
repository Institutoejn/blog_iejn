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
 <?php if(!$available): ?><p class="r-notice">As inscrições estão em preparação. Enquanto isso, explore as matérias abaixo.</p><?php elseif(!$live['email']): ?><p class="r-notice">Estamos preparando os envios por e-mail. Você pode entrar na lista de interesse e confirmar seu endereço quando o serviço estiver disponível.</p><?php endif ?>
 <form class="r-signup-form" method="post" action="/leitores/inscrever/" data-readers-form data-state="idle">
  <?=csrf_input()?><input type="hidden" name="source" value="<?=$compact?'article':'listing'?>">
  <div class="r-honeypot" aria-hidden="true"><label>Deixe vazio<input name="website" tabindex="-1" autocomplete="off"></label></div>
  <div class="r-field"><label for="r-email-<?=$id?>">E-mail</label><input id="r-email-<?=$id?>" name="email" type="email" inputmode="email" maxlength="254" placeholder="Seu melhor e-mail" autocomplete="email"<?=$available?'':' disabled'?>></div>
  <fieldset class="r-choices"><legend>Inscrição gratuita</legend>
   <label class="r-check" for="r-choose-email-<?=$id?>"><input id="r-choose-email-<?=$id?>" type="checkbox" name="choose_email" value="1"<?=$available?'':' disabled'?>> <span><?=e(R_CONSENT_EMAIL)?></span></label>
  </fieldset>
  <button class="r-button r-submit" type="submit"<?=$available?'':' disabled'?>><span>Quero receber</span><span aria-hidden="true"><?=ARROW?></span></button>
  <p class="r-form-feedback" role="status" aria-live="polite" tabindex="-1"></p>
  <p class="r-fineprint">Inscrição gratuita. Você pode cancelar quando quiser. <a href="/leitores/privacidade/" data-privacy-open>Política de privacidade</a>.</p>
 </form></div>
</section>
<?php return ob_get_clean();
}
function r_page(string $title,string $body): string {
    return document($title,'<main id="content" class="shell r-page"><a class="back-link" href="/blog/">← Voltar para o blog</a><p class="r-kicker">BLOG EJN · LEITORES</p><h1>'.e($title).'</h1>'.$body,'Gerencie sua inscrição no BLOG EJN.',r_url(),'<meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">');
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
    }else{$body.='<p>Este link não reativa uma inscrição. Para uma nova solicitação, use o formulário do blog e confirme novamente seu contato. Contatos suprimidos por falha permanente ou reclamação exigem análise do Instituto.</p>';}
    return r_page('Suas preferências',$body);
}
