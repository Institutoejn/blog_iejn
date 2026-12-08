<?php
declare(strict_types=1);

/*
 * E-mails no design system do blog (tokens.css): verde-noite #061A17, verde-950 #0B2621,
 * amarelo #FDD31F, papel #F6F7F3, texto corrido #3A4A46, texto suave #56665F.
 * Clientes de e-mail não leem CSS externo nem fontes locais: tudo inline, em tabelas,
 * com Poppins quando instalada e Arial como alternativa. Logo em PNG (o WebP falha no Outlook).
 */
const R_MAIL_FONT="Poppins,'Segoe UI',Arial,Helvetica,sans-serif";
function r_mail_layout(string $title,string $body,string $footer,string $kicker='Blog EJN',string $preheader=''): string {
    $logo=r_asset_url('/assets/logo-email-adesivo.png?v=2');$font=R_MAIL_FONT;$home=blog_canonical();
    $hidden=$preheader!==''?'<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;mso-hide:all">'.e($preheader).str_repeat('&#8199;&#65279;&#847; ',20).'</div>':'';
    return '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light"><title>'.e($title).'</title></head>'
        .'<body style="margin:0;padding:0;background:#F6F7F3;color:#0B2621;font-family:'.$font.';-webkit-text-size-adjust:100%">'.$hidden
        .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#F6F7F3"><tr><td align="center" style="padding:24px 12px">'
        .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background:#FFFFFF;border-radius:16px;overflow:hidden;border:1px solid #D7E0DC">'
        .'<tr><td style="height:6px;line-height:6px;font-size:0;background:#FDD31F">&nbsp;</td></tr>'
        .'<tr><td style="padding:24px 28px 8px"><a href="'.e($home).'"><img src="'.e($logo).'" width="170" height="71" alt="Escola Jovens de Negócios" style="display:block;border:0;width:170px;height:auto"></a></td></tr>'
        .'<tr><td style="padding:16px 28px 8px"><p style="margin:0 0 14px"><span style="display:inline-block;background:#FDD31F;color:#061A17;font-family:'.$font.';font-size:12px;font-weight:bold;letter-spacing:.08em;text-transform:uppercase;padding:4px 10px">'.e($kicker).'</span></p>'
        .'<h1 style="margin:0 0 18px;font-family:'.$font.';font-size:28px;line-height:1.2;font-weight:800;letter-spacing:-.02em;color:#0B2621">'.e($title).'</h1>'.$body.'</td></tr>'
        .'<tr><td style="padding:22px 28px;background:#061A17;font-family:'.$font.';font-size:12px;line-height:1.7;color:#B8C7C1">'.$footer.'</td></tr>'
        .'</table></td></tr></table></body></html>';
}
function r_mail_button(string $url,string $label): string {
    return '<table role="presentation" cellspacing="0" cellpadding="0" style="margin:24px 0"><tr><td style="background:#FDD31F;border-radius:999px"><a href="'.e($url).'" style="display:inline-block;padding:14px 26px;font-family:'.R_MAIL_FONT.';font-size:15px;font-weight:bold;color:#061A17;text-decoration:none;border-radius:999px">'.e($label).' &rarr;</a></td></tr></table>';
}
function r_mail_text(string $html): string {
    return '<p style="margin:0 0 14px;font-family:'.R_MAIL_FONT.';font-size:16px;line-height:1.7;color:#3A4A46">'.$html.'</p>';
}
function r_template(string $kind,array $s,array $payload=[],array $items=[]): array {
    $preferences=r_url('preferencias/?token='.rawurlencode(r_manage_token($s)));
    // O link de cancelar precisa continuar válido em e-mails antigos.
    $unsubscribe=r_url('cancelar/?token='.rawurlencode(r_manage_token($s,'unsubscribe',730)));
    $link='color:#FDD31F;text-decoration:underline';
    $footer='<p style="margin:0 0 8px">Você recebe este e-mail porque se inscreveu no Blog EJN. <a href="'.e($preferences).'" style="'.$link.'">Gerenciar preferências</a> · <a href="'.e($unsubscribe).'" style="'.$link.'">Cancelar inscrição</a></p><p style="margin:0">Instituto Escola Jovens de Negócios · São José do Rio Preto, SP</p>';
    $textFooter="\n\n---\nPreferências: $preferences\nCancelar inscrição: $unsubscribe\nBlog EJN · Instituto Escola Jovens de Negócios";
    $headers=['List-Unsubscribe'=>'<'.$unsubscribe.'>','List-Unsubscribe-Post'=>'List-Unsubscribe=One-Click'];
    if($kind==='confirm'){
        $access=($payload['purpose'] ?? '')==='access';$title=$access?'Suas preferências no Blog EJN':'Confirme sua inscrição no Blog EJN';
        $url=r_url('confirmar/?token='.rawurlencode($payload['token']));
        $body=r_mail_text($access?'Abra o link abaixo para gerenciar sua inscrição.':'Falta só um passo: confirme que este e-mail é seu para começar a receber cada novo post do blog.').r_mail_button($url,$access?'Gerenciar preferências':'Confirmar meu e-mail').r_mail_text('<span style="font-size:14px">O link vale por 24 horas e só pode ser usado uma vez. Se você não fez esta solicitação, é só ignorar esta mensagem.</span>');
        return ['subject'=>$title,'html'=>r_mail_layout($title,$body,'<p style="margin:0">Nenhum post será enviado sem a sua confirmação.</p>',$access?'Preferências':'Confirmação','Confirme seu e-mail para receber os novos posts.'),'text'=>"$title\n\n$url\n\nLink válido por 24 horas. Se não fez a solicitação, ignore.",'headers'=>[]];
    }
    if($kind==='welcome'){
        $title='Você está no Blog EJN!';$body=r_mail_text('Inscrição confirmada. A partir de agora, cada novo post do blog chega aqui no seu e-mail: empreendedorismo, mercado de trabalho, tecnologia, oportunidades e histórias reais de jovens que fazem acontecer.').r_mail_button(blog_canonical(),'Explorar o blog');
        return ['subject'=>'Bem-vindo ao Blog EJN','html'=>r_mail_layout($title,$body,$footer,'Boas-vindas','Sua inscrição no Blog EJN foi confirmada.'),'text'=>"Sua inscrição no Blog EJN foi confirmada. Cada novo post vai chegar no seu e-mail.\n".blog_canonical().$textFooter,'headers'=>$headers];
    }
    if($kind==='preferences'){
        $title='Escolha como receber o Blog EJN';$body=r_mail_text('Você controla a frequência e pode cancelar quando quiser.').r_mail_button($preferences,'Gerenciar preferências');
        return ['subject'=>$title,'html'=>r_mail_layout($title,$body,$footer,'Preferências'),'text'=>$title."\n".$preferences.$textFooter,'headers'=>$headers];
    }
    if(!$items)throw new InvalidArgumentException('Não há matérias nesta edição.');
    $digest=$kind==='digest';$title=$digest?'Seu resumo do Blog EJN':$items[0]['title'];$body='';$text=($digest?$title:'Novo post no Blog EJN: '.$title)."\n";
    foreach($items as $i=>$item){
        $url=blog_canonical($item['slug'].'/');
        if($digest)$body.=($i?'<hr style="border:0;border-top:1px solid #D7E0DC;margin:8px 0 24px">':'').'<h2 style="margin:0 0 14px;font-family:'.R_MAIL_FONT.';font-size:22px;line-height:1.3;font-weight:800;color:#0B2621">'.e($item['title']).'</h2>';
        $image=$item['image'];if(str_starts_with($image,'/'))$image=r_asset_url($image);
        if(preg_match('~^https://~i',$image))$body.='<a href="'.e($url).'"><img src="'.e($image).'" width="544" alt="'.e($item['title']).'" style="display:block;width:100%;max-width:544px;height:auto;border:0;border-radius:12px;margin:0 0 18px"></a>';
        $body.=r_mail_text(e($item['excerpt'])).r_mail_button($url,'Ler o post completo');
        $text.="\n".$item['title']."\n".$item['excerpt']."\n".$url."\n";
    }
    $subject=$digest?'Seu resumo do Blog EJN':'Novo post: '.$title;
    return ['subject'=>$subject,'html'=>r_mail_layout($title,$body,$footer,$digest?'Resumo do dia':'Novo post no Blog EJN',$digest?'Os posts de hoje no Blog EJN.':$items[0]['excerpt']),'text'=>$text.$textFooter,'headers'=>$headers];
}
function r_whatsapp_text(array $items,bool $digest=true): string {
    if(!$items)throw new InvalidArgumentException('Resumo vazio.');
    $text=$digest?"*Seu resumo do BLOG EJN*\n":"*BLOG EJN*\n";
    foreach($items as $p)$text.="\n*".$p['title']."*\n".mb_substr($p['excerpt'],0,160)."\n".blog_canonical($p['slug'].'/')."\n";
    return trim($text)."\n\nPara cancelar, responda SAIR. Para gerenciar este canal, responda PREFERENCIAS.";
}
