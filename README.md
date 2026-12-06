# Blog EJN — Conhecimento que move

Blog da Escola Jovens de Negócios (EJN). PHP 8.2+ próprio (sem framework) com MySQL, hospedado na Hostinger em `public_html/blog`.

- Endereço oficial: https://escolajovensdenegocios.com/blog/
- Contato: contato@escolajovensdenegocios.com
- Guia de uso e instalação: [LEIA-ME.md](LEIA-ME.md)

## Configuração

O arquivo `.private/config.php` **não fica no repositório**: ele tem a senha do banco e a chave de instalação. Para um ambiente novo, copie `.private/config.example.php` para `.private/config.php` e preencha.

Também ficam fora do Git, só no servidor:

- `.private/readers-config.php`, `.private/readers-secrets.php` e os arquivos `*.secret.txt` (módulo de leitores/newsletter);
- `.private/uploads/` (fotos, vídeos e áudios enviados pela administração). Esses arquivos entram no backup do servidor, não aqui.

## Publicação

Ainda não há deploy automático. Ao publicar no servidor, nunca substitua a pasta `.private` inteira: preserve `config.php`, `readers-*`, `data/` e `uploads/`.
