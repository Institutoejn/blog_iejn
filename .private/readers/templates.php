<?php
declare(strict_types=1);

function r_mail_layout(string $title,string $body,string $footer): string {
    $logo=r_asset_url('/assets/logo.webp');
    return '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.e($title).'</title></head><body style="margin:0;background:#F5F4F0;color:#10352E;font-family:Arial,sans-serif"><table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td style="padding:24px 12px"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;margin:auto;background:white;border-top:6px solid #FFBF00"><tr><td style="padding:28px"><img src="'.e($logo).'" width="115" alt="Escola Jovens de Negócios" style="max-width:115px;height:auto"><p style="font-size:12px;letter-spacing:2px;font-weight:bold">BLOG EJN</p><h1 style="font-size:28px;line-height:1.25">'.e($title).'</h1>'.$body.'<hr style="border:0;border-top:1px solid #DCE8E1;margin:28px 0"><div style="font-size:12px;line-height:1.7;color:#40584e">'.$footer.'</div></td></tr></table></td></tr></table></body></html>';
}
function r_mail_button(string $url,string $label): string {
    return '<p style="margin:24px 0"><a href="'.e($url).'" style="display:inline-block;padding:14px 22px;background:#FFBF00;color:#10352E;text-decoration:none;font-weight:bold;border-radius:6px">'.e($label).'</a></p>';
}
function r_template(string $kind,array $s,array $payload=[],array $items=[]): array {
    $preferences=r_url('preferencias/?token='.rawurlencode(r_manage_token($s)));
    $unsubscribe=r_url('cancelar/?token='.rawurlencode(r_manage_token($s,'unsubscribe')));
    $footer='<p>Você escolheu receber o BLOG EJN. <a href="'.e($preferences).'">Gerenciar preferências</a> · <a href="'.e($unsubscribe).'">Cancelar inscrição</a></p><p>Instituto Escola Jovens de Negócios · São José do Rio Preto, SP</p>';
    $textFooter="\n\nPreferências: $preferences\nCancelar inscrição: $unsubscribe\nBLOG EJN · Instituto Escola Jovens de Negócios";
    $headers=['List-Unsubscribe'=>'<'.$unsubscribe.'>','List-Unsubscribe-Post'=>'List-Unsubscribe=One-Click'];
    if($kind==='confirm'){
        $access=($payload['purpose'] ?? '')==='access';$title=$access?'Suas preferências no BLOG EJN':'Confirme sua inscrição no BLOG EJN';
        $link=r_url('confirmar/?token='.rawurlencode($payload['token']));
        $body='<p style="font-size:16px;line-height:1.7">'.($access?'Abra o link para gerenciar seu canal.':'Confirme que este e-mail é seu para começar a receber as matérias.').'</p><p>O link vale por 24 horas e só pode ser usado uma vez. Se você não fez a solicitação, ignore esta mensagem.</p>'.r_mail_button($link,$access?'Gerenciar preferências':'Confirmar meu e-mail');
        return ['subject'=>$title,'html'=>r_mail_layout($title,$body,'Nenhuma publicação será enviada sem sua confirmação.'),'text'=>"$title\n\n$link\n\nLink válido por 24 horas. Se não fez a solicitação, ignore.",'headers'=>[]];
    }
    if($kind==='welcome'){
        $title='Você está no BLOG EJN';$body='<p style="font-size:16px;line-height:1.7">Sua inscrição foi confirmada. Empreendedorismo, tecnologia, oportunidades e histórias reais vão chegar ao seu e-mail.</p>'.r_mail_button(blog_canonical(),'Explorar o blog');
        return ['subject'=>'Bem-vindo ao BLOG EJN','html'=>r_mail_layout($title,$body,$footer),'text'=>"Sua inscrição no BLOG EJN foi confirmada.\n".blog_canonical().$textFooter,'headers'=>$headers];
    }
    if($kind==='preferences'){
        $title='Escolha como receber o BLOG EJN';$body='<p>Você controla a frequência deste canal e pode cancelar quando quiser.</p>'.r_mail_button($preferences,'Gerenciar preferências');
        return ['subject'=>$title,'html'=>r_mail_layout($title,$body,$footer),'text'=>$title."\n".$preferences.$textFooter,'headers'=>$headers];
    }
    if(!$items)throw new InvalidArgumentException('Não há matérias nesta edição.');
    $digest=$kind==='digest';$title=$digest?'Seu resumo do BLOG EJN':$items[0]['title'];$body='';$text=$title."\n";
    foreach($items as $item){
        $url=blog_canonical($item['slug'].'/');
        if($digest)$body.='<h2 style="font-size:22px;line-height:1.35">'.e($item['title']).'</h2>';
        $image=$item['image'];if(str_starts_with($image,'/'))$image=r_asset_url($image);
        if(preg_match('~^https://~i',$image))$body.='<img src="'.e($image).'" width="544" alt="" style="display:block;width:100%;max-width:544px;height:auto;border-radius:4px">';
        $body.='<p style="font-size:16px;line-height:1.7">'.e($item['excerpt']).'</p>'.r_mail_button($url,'Ler matéria completa').'<p style="font-size:12px;word-break:break-word"><a href="'.e($url).'">'.e($url).'</a></p>';
        $text.="\n".$item['title']."\n".$item['excerpt']."\n".$url."\n";
    }
    return ['subject'=>'[BLOG EJN] '.$title,'html'=>r_mail_layout($title,$body,$footer),'text'=>$text.$textFooter,'headers'=>$headers];
}
function r_whatsapp_text(array $items,bool $digest=true): string {
    if(!$items)throw new InvalidArgumentException('Resumo vazio.');
    $text=$digest?"*Seu resumo do BLOG EJN*\n":"*BLOG EJN*\n";
    foreach($items as $p)$text.="\n*".$p['title']."*\n".mb_substr($p['excerpt'],0,160)."\n".blog_canonical($p['slug'].'/')."\n";
    return trim($text)."\n\nPara cancelar, responda SAIR. Para gerenciar este canal, responda PREFERENCIAS.";
}
