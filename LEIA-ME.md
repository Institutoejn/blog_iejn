# Blog IEJN — versão independente para Hostinger

Este pacote contém todo o código do blog em PHP, HTML, CSS e JavaScript. O banco de dados é MySQL, as imagens ficam na sua hospedagem e o acesso administrativo usa e-mail e senha próprios. A execução não usa conta, login, API, domínio nem hospedagem do ChatGPT. Não exige Node.js, npm, WordPress, Cloudflare Workers, D1 ou R2.

O pacote foi preparado para `https://blog.escolajovensdenegocios.com`, servido na raiz desse subdomínio. A pasta física pode continuar sendo `public_html/blog`. O caminho físico e a URL são coisas diferentes.

## O que está incluído

- Os 10 artigos originais completos, suas fotos e suas categorias, importados no MySQL na primeira instalação.
- Identidade institucional preservada, fontes e imagens locais, header, rodapé, mapa, links e ícones sociais.
- Favicon com somente o símbolo institucional.
- Três cards por fileira no desktop, adaptação para celular e revelação progressiva ao rolar.
- Busca por conteúdo, filtro por categoria e intervalo de datas combinados.
- Seções ordenadas pela publicação mais recente de cada categoria, inclusive após novos posts.
- Categoria, data, resumo e tempo de leitura nos cards.
- Página de leitura, progresso, compartilhamento e link do Catarse já informado.
- Criação de posts com categoria obrigatória, resumo opcional e foto de até 3 MB.
- Área administrativa com senha protegida por hash, sessão, CSRF e limitação de tentativas.
- Proteção de arquivos privados e uploads servidos como imagens, sem execução de scripts.

Edição, exclusão, rascunhos, recuperação de senha por e-mail e cadastro público não estão implementados. O acesso inicial é criado na instalação. A senha pode ser redefinida por SSH com o script incluído.

## Conteúdo do pacote

| Caminho | Finalidade |
|---|---|
| `site/` | Conteúdo que vai na raiz do subdomínio |
| `site/index.php` | Rotas públicas e administrativas |
| `site/.htaccess` | URLs amigáveis e proteção de arquivos |
| `site/.private/config.example.php` | Modelo de configuração do banco |
| `site/.private/bootstrap.php` | Banco, segurança, importação e publicação |
| `site/.private/auth.php` | Instalação e login próprios |
| `site/.private/views.php` | Layout e páginas |
| `site/.private/schema.sql` | Estrutura das três tabelas, criada pelo instalador |
| `site/.private/data/` | Conteúdo original e identidade institucional |
| `site/.private/uploads/` | Fotos das novas publicações |
| `site/assets/` | Fotos originais, fontes e favicons |
| `tests/renderizacao.php` | Verificações de filtros, conteúdo, categorias e HTML |
| `recuperar-senha.php` | Recuperação administrativa por SSH, fora da pasta pública |

**Inclua os arquivos que começam com ponto ao copiar ou extrair.** O gerenciador de arquivos deve estar configurado para exibi-los.

## Instalação na Hostinger

### 1. Faça uma cópia da situação atual

Baixe uma cópia da pasta atual do blog antes de substituir arquivos. Preserve o WordPress do domínio principal. Neste procedimento, trabalhe exclusivamente na pasta apontada para o subdomínio.

### 2. Confira os requisitos

Use PHP 8.2 ou superior, com `pdo_mysql`, `mbstring`, `fileinfo`, `session` e suporte a imagens (`getimagesize`). A hospedagem precisa de MySQL ou MariaDB compatível com MySQL e tabelas InnoDB. As URLs amigáveis e a proteção de arquivos usam `.htaccess`, compatível com Apache/LiteSpeed da hospedagem compartilhada.

Recomendado: PHP 8.3 ou superior, `upload_max_filesize` de pelo menos 4 MB e `post_max_size` de pelo menos 5 MB. O arquivo `.user.ini` já define esses limites. O painel pode impor valores diferentes. Depois de mudar o PHP, confira se o site WordPress principal continua compatível.

Referências oficiais: [MySQL e PDO na Hostinger](https://www.hostinger.com/support/which-databases-and-data-tools-are-supported-at-hostinger/) e [subdomínios](https://www.hostinger.com/support/1583405-how-to-create-and-delete-subdomains-in-hostinger/).

### 3. Crie o banco

No painel da Hostinger, localize o gerenciamento de bancos MySQL e crie um banco e um usuário exclusivos para o blog. Anote o nome completo do banco, o usuário, a senha e o servidor informado pelo painel. O prefixo da conta faz parte do nome do banco e do usuário.

O instalador cria as tabelas `iejn_users`, `iejn_posts` e `iejn_login_attempts`. Ele não usa nem altera as tabelas `wp_*` do WordPress. Não é necessário importar o SQL manualmente.

### 4. Envie os arquivos certos

Seu subdomínio foi configurado para esta pasta:

```text
/home/u490754049/domains/escolajovensdenegocios.com/public_html/blog
```

Coloque **o conteúdo de `site/`** diretamente nessa pasta. O resultado deve conter `public_html/blog/index.php`, `public_html/blog/.htaccess`, `public_html/blog/assets/` e `public_html/blog/.private/`.

Evite uma pasta extra como `public_html/blog/site/index.php`. O `index.php` precisa estar na raiz configurada para o subdomínio. Após o backup, retire somente dessa pasta os arquivos da versão anterior e eventuais páginas padrão `index.html` ou `default.php` que possam ocupar o lugar da nova página. Não misture as duas versões.

Mantenha os guias, `tests/` e `recuperar-senha.php` fora da pasta pública do site. Não use permissão 777. As permissões usuais são 755 para pastas e 644 para arquivos. A pasta `.private/uploads` precisa ser gravável pelo PHP. O `config.php` pode usar 600 ou 640, conforme o usuário do PHP na hospedagem.

### 5. Preencha a configuração

Dentro de `.private/`, copie `config.example.php` como `config.php` e edite:

```php
<?php
declare(strict_types=1);
return [
    'site_url' => 'https://blog.escolajovensdenegocios.com',
    'db_host' => 'localhost', // use o servidor exibido no painel
    'db_port' => 3306,
    'db_name' => 'NOME_COMPLETO_DO_BANCO',
    'db_user' => 'USUARIO_COMPLETO_DO_BANCO',
    'db_password' => 'SENHA_DO_BANCO',
    'installation_key' => 'SUA_CHAVE_ALEATORIA_COM_PELO_MENOS_32_CARACTERES',
    'force_https' => true,
];
```

Crie sua própria chave aleatória em um gerenciador de senhas. A chave não pode conter `SUBSTITUA`. Ela impede que alguém conclua a instalação antes de você. A senha do banco, a chave e a senha do administrador são três valores diferentes. Se um valor contiver apóstrofo ou barra invertida, escape-o corretamente em uma string PHP com aspas simples. Não publique `config.php` no GitHub nem compartilhe suas credenciais.

### 6. Corrija o DNS para a Hostinger

**O apontamento anterior para `custom-domains.chatgpt.site` não serve para esta versão.**

Depois que os arquivos e a configuração estiverem prontos:

1. No painel DNS responsável pelo domínio, remova o CNAME de nome exato `blog` que aponta para `custom-domains.chatgpt.site`.
2. Crie um registro **A**, nome **`blog`**, com o **IP da sua hospedagem informado pela Hostinger**. Não copie um IP de exemplo nem use os IPs da hospedagem anterior.
3. Não mantenha simultaneamente CNAME, ALIAS ou outros apontamentos conflitantes para o mesmo nome `blog`. Se houver um AAAA antigo, só o mantenha se a Hostinger confirmar o IPv6 correto dessa hospedagem.
4. Os TXT `_openai-site-verification.blog` e `_cf-custom-hostname.blog` serviam à vinculação anterior. Podem ser removidos quando você abandonar essa vinculação. Preserve os demais TXT, MX e registros do domínio principal e de outros subdomínios.
5. Mantenha o subdomínio `blog` cadastrado na Hostinger e apontado à pasta correta. Não exclua sua pasta.

Se os nameservers estiverem em outro provedor, as alterações devem ser feitas no DNS desse provedor. O registro A precisa chegar à sua hospedagem antes de a página nova aparecer. O DNS não envia arquivos nem configura o banco.

### 7. Ative o HTTPS e conclua a instalação

Quando o DNS apontar para a Hostinger, ative ou confira o certificado SSL para `blog.escolajovensdenegocios.com` no painel. Depois acesse:

```text
https://blog.escolajovensdenegocios.com/instalar/
```

Informe a chave de instalação definida no `config.php`, o e-mail administrativo e uma senha exclusiva de pelo menos 12 caracteres. O instalador importa os dez artigos e cria seu acesso em uma transação. Após a conclusão, a instalação fica bloqueada pelo banco. Você será levado ao formulário de criação.

Se aparecer uma página de preparação antes de concluir esse passo, isso é esperado. Não use a página de preparação como sinal de que a instalação terminou.

### 8. Confira o funcionamento

- Abra `https://blog.escolajovensdenegocios.com/` e teste busca, categorias e datas.
- Abra um artigo e confira foto, conteúdo completo, compartilhamento, Catarse e rodapé.
- Entre em `/blog/criar/`. Sem sessão, o endereço deve levar a `/entrar/`.
- Publique um artigo real ou um conteúdo previamente aprovado. Ele aparecerá imediatamente no blog e promoverá sua seção à primeira posição. Não existe botão de exclusão nesta versão.
- Saia da administração e confira que não é possível criar posts sem login.
- Tente abrir `/.private/data/posts.json` e `/.private/config.php`. Ambos precisam retornar acesso negado, sem conteúdo. Se algum deles ficar acessível, interrompa a instalação e peça à Hostinger para conferir a aplicação de `.htaccess`.
- Teste o subdomínio em uma janela anônima e no celular.

Depois de conferir o blog novo, atualize o link do menu do WordPress principal para `https://blog.escolajovensdenegocios.com/`. Os redirecionamentos dos artigos antigos no domínio principal precisam ser configurados no WordPress/servidor principal. Este pacote não altera automaticamente esse outro site.

## Endereços

| Uso | URL |
|---|---|
| Blog | `/` ou `/blog/` |
| Artigo | `/slug-do-artigo/` |
| Criar post | `/blog/criar/` |
| Entrar | `/entrar/` |
| Instalação inicial | `/instalar/` |
| Publicar | `POST /api/posts` |

As URLs dos artigos, os metadados e os links de compartilhamento usam o `site_url` configurado. O header e os links institucionais permanecem apontados aos destinos originais, com o item Blog apontado à versão instalada.

## Recuperar a senha por SSH

Mantenha `recuperar-senha.php` fora de `public_html`. No SSH, capture a nova senha sem exibi-la e passe-a por stdin, sem colocá-la no histórico ou nos argumentos:

```bash
read -r -s -p 'Nova senha: ' iejn_nova_senha
printf '\n'
printf '%s\n' "$iejn_nova_senha" | php /caminho/recuperar-senha.php /home/u490754049/domains/escolajovensdenegocios.com/public_html/blog
unset iejn_nova_senha
```

A senha precisa ter entre 12 e 72 bytes. O script atualiza o hash e revoga as sessões anteriores. Sem SSH, procure o suporte da hospedagem para executar esse procedimento, sem enviar sua senha em mensagens.

## Backups e atualizações

Faça backup conjunto do banco MySQL e da pasta `.private/uploads`, além dos arquivos de configuração. Fotos originais estão em `assets`. Um backup somente do código não preserva os posts novos. Em atualizações futuras, preserve o `config.php`, o banco e os uploads. Não execute novamente a instalação para atualizar código.

## Validação desta entrega

O código PHP foi verificado com PHP 8.2 em WebAssembly. Os testes de renderização verificam os artigos, a progressão inicial, categorias, promoção da seção mais recente, busca, datas, escape de HTML, metadados e Catarse. Também foram conferidos os arquivos locais e a ausência das integrações de execução anteriores.

Em uma cópia isolada com adaptador SQLite somente para testes, foram exercitados por requisições HTTP a instalação, importação, bloqueio de reinstalação, login, logout, limitação de tentativas, autorização, CSRF, categorias, upload de imagem, recusa de arquivo falso, publicação, idempotência, leitura e promoção da categoria. O pacote entregue usa MySQL. Esse teste não substitui uma validação com o banco e o servidor reais. A revisão visual em navegador não foi concluída neste ambiente porque o download do navegador retornou um arquivo inválido. Os estilos, fontes e imagens foram preservados da versão anterior.

O servidor e o banco da sua Hostinger não foram acessados nesta entrega. A conexão MySQL real, as permissões do servidor, o certificado, o DNS e a aplicação de `.htaccess` precisam ser confirmados na instalação. O pacote não configura esses serviços automaticamente.

Para executar as verificações de renderização em um ambiente com PHP e `config.php` preenchido, sem publicar nem alterar banco:

```bash
php tests/renderizacao.php
```

## Se algo não abrir

| Sintoma | Verificação |
|---|---|
| Página padrão da Hostinger | Pasta do subdomínio, index padrão e DNS |
| Página de outra hospedagem | CNAME antigo ainda ativo ou cache DNS |
| Blog em configuração / HTTP 503 | `config.php`, extensões, conexão e logs PHP |
| Blog em preparação | Finalize `/instalar/` |
| Raiz abre, outras URLs dão 404 | `.htaccess` ausente ou regras não aplicadas |
| Redirecionamento HTTPS repetido | Configuração SSL e detecção HTTPS na Hostinger |
| Foto não envia | Limite de 3 MB, limites PHP e permissão de uploads |
| Credenciais não entram | Conta criada na instalação, senha e limite de tentativas |

Os erros técnicos ficam no log PHP da hospedagem. A página pública não exibe senha, SQL nem detalhes internos.
