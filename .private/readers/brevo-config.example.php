<?php
// Copie este arquivo para .private/readers-config.php SOMENTE se escolher Brevo.
return [
    'privacy_contact'=>'contato@escolajovensdenegocios.com',
    'smtp'=>['enabled'=>false],
    'brevo'=>[
        'enabled'=>true,'api_key_file'=>__DIR__.'/readers-brevo.secret.txt',
        'domain_authenticated'=>false,'account_approved'=>false,
        'per_contact_consent_enabled'=>false,
        'budget_24h'=>270, // Margem abaixo de 300; confirmar o plano e outros usos da conta.
    ],
    'test_recipients'=>['email'=>['contato@escolajovensdenegocios.com']],
];
