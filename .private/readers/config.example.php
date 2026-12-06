<?php
// Copie para .private/readers-config.php apenas para configurar operadores reais.
// Os segredos locais são gerados pela instalação autenticada do módulo.
return [
    'privacy_contact' => 'contato@escolajovensdenegocios.com',
    'operators' => ['Hostinger — hospedagem e banco do blog'],
    'email_provider' => null, // Instância de EjnEmailProvider, após escolher e homologar o serviço.
    'smtp' => [
        'enabled'=>false,
        'host'=>'smtp.hostinger.com', 'port'=>465, 'encryption'=>'ssl',
        'username'=>'contato@escolajovensdenegocios.com', 'password'=>'',
        'password_file'=>__DIR__.'/../readers-smtp.secret.txt',
        'from_email'=>'contato@escolajovensdenegocios.com', 'from_name'=>'BLOG EJN',
        'reply_to'=>'contato@escolajovensdenegocios.com',
        'plan_limit_confirmed'=>false, 'domain_authenticated'=>false,
        'budget_24h'=>0, // Definir após conferir o limite real; reserve margem para o atendimento.
        'one_click_dkim_verified'=>false, // Só true após comprovar assinatura DKIM dos cabeçalhos RFC 8058.
    ],
    'brevo'=>[
        'enabled'=>false, 'api_key'=>'', 'api_key_file'=>__DIR__.'/../readers-brevo.secret.txt',
        'from_email'=>'contato@escolajovensdenegocios.com','from_name'=>'BLOG EJN',
        'reply_to'=>'contato@escolajovensdenegocios.com',
        'domain_authenticated'=>false,'account_approved'=>false,
        'per_contact_consent_enabled'=>false,'budget_24h'=>270,
        'one_click_dkim_verified'=>false,
    ],
    'test_recipients' => ['email' => []],
    'automatic_delay_minutes' => 10, // Espera entre publicar e iniciar o envio automático.
    'export_admin_ids' => [], // Permissão específica; vazia impede exportações.
    'retention' => ['pending_days'=>30, 'history_days'=>180, 'audit_days'=>365, 'suppression_days'=>730],
    // Cadastros cancelados conservam apenas canal + HMAC após 180 dias,
    // para impedir reativação involuntária. Valide os prazos institucionalmente.
];
