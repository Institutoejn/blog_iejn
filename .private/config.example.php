<?php
declare(strict_types=1);
// Modelo de configuração. Copie este arquivo para .private/config.php no servidor
// e preencha com os valores reais. Nunca envie config.php ao GitHub.
return [
    // Só esquema e domínio, sem caminho (o código recusa "/blog" aqui).
    'site_url' => 'https://blog.escolajovensdenegocios.com',
    'db_host' => 'localhost',
    'db_port' => 3306,
    'db_name' => 'NOME_DO_BANCO',
    'db_user' => 'USUARIO_DO_BANCO',
    'db_password' => 'SENHA_DO_BANCO',
    // Chave aleatória de pelo menos 32 caracteres, pedida só na instalação inicial.
    // Gere com: php -r "echo bin2hex(random_bytes(24));"
    'installation_key' => 'TROQUE_POR_UMA_CHAVE_ALEATORIA_DE_32_CARACTERES',
    'force_https' => true,
    // Chave da ponte com o EJN Hub (mínimo 32 caracteres). A mesma chave vai na variável
    // BLOG_HUB_TOKEN do projeto ejnhub na Vercel. Sem ela, /api/hub/* responde 503.
    // Gere com: php -r "echo bin2hex(random_bytes(32));"
    'hub_api_token' => '',
];
