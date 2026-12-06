<?php
// Copie este arquivo para .private/readers-config.php. Não altere o config.php do banco.
return [
    'privacy_contact'=>'contato@escolajovensdenegocios.com',
    'smtp'=>[
        'enabled'=>true,
        'password_file'=>__DIR__.'/readers-smtp.secret.txt',
        'plan_limit_confirmed'=>false, // true depois de conferir o limite no hPanel.
        'domain_authenticated'=>false, // true depois de conferir SPF, DKIM e DMARC.
        'budget_24h'=>0, // Ex.: 80 SOMENTE se o plano permitir 100 e a margem for suficiente.
    ],
    'brevo'=>['enabled'=>false],
    'test_recipients'=>['email'=>['contato@escolajovensdenegocios.com']],
];
