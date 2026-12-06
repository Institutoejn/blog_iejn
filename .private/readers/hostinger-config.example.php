<?php
// Envio de e-mails do Blog EJN pela caixa contato@escolajovensdenegocios.com (Hostinger).
// COMO USAR: copie este arquivo para .private/readers-config.php (no servidor, nunca no Git).
// A SENHA NÃO VAI AQUI: ela fica só em .private/readers-smtp.secret.txt (uma linha, só a senha).
// Depois abra /blog/gerenciar/leitores/ e veja a lista "Envio automático por e-mail".
return [
    'privacy_contact'=>'contato@escolajovensdenegocios.com',
    'smtp'=>[
        'enabled'=>true,
        // Dados do hPanel > E-mails > Configurar dispositivos (SMTP): smtp.hostinger.com, porta 465, SSL.
        'host'=>'smtp.hostinger.com', 'port'=>465, 'encryption'=>'ssl',
        'username'=>'contato@escolajovensdenegocios.com',
        'from_email'=>'contato@escolajovensdenegocios.com', 'from_name'=>'Blog EJN',
        'reply_to'=>'contato@escolajovensdenegocios.com',
        'password_file'=>__DIR__.'/readers-smtp.secret.txt',
        // Mude para true depois de ver o limite diário da caixa no hPanel (E-mails > Caixas > Ver limites).
        'plan_limit_confirmed'=>false,
        // Quantos e-mails o blog pode mandar em 24 h. Deixe folga para o atendimento:
        // se o limite da caixa for 100/dia, use 80. Acima disso, os envios continuam no dia seguinte.
        'budget_24h'=>80,
        // Mude para true depois de conferir SPF e DKIM do domínio (hPanel > E-mails > Configurações de DNS).
        'domain_authenticated'=>false,
    ],
    'brevo'=>['enabled'=>false],
    // Quem recebe o botão "Enviar teste configurado" (até 5 endereços).
    'test_recipients'=>['email'=>['contato@escolajovensdenegocios.com']],
    // Minutos de espera entre publicar um post e começar o envio automático (para pequenos ajustes).
    'automatic_delay_minutes'=>10,
];
