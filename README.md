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

## Visual

A identidade visual (paleta, fontes, componentes e regras de uso) está em [DESIGN-SYSTEM-BLOG.md](DESIGN-SYSTEM-BLOG.md). Todas as cores, fontes e medidas ficam em `tokens.css`; as páginas usam `blog.css` e a administração também `admin.css`. Ao mudar uma dessas folhas, aumente o `?v=` correspondente em `.private/views.php`, `.private/manage.php` ou `.private/readers/admin.php`.

## Envio de novos posts por e-mail

Quem se inscreve no formulário do blog confirma o e-mail (duplo opt-in) e passa a receber cada post novo, alguns minutos depois da publicação (`automatic_delay_minutes`, padrão 10). O envio sai pela caixa contato@escolajovensdenegocios.com (SMTP da Hostinger), respeitando o limite diário configurado em `budget_24h`; o que passar do limite continua no dia seguinte.

Para funcionar no servidor são necessários: `.private/readers-config.php` (modelo em `.private/readers/hostinger-config.example.php`), a senha da caixa em `.private/readers-smtp.secret.txt`, o módulo instalado em `/blog/gerenciar/leitores/` e um Cron Job a cada 5 minutos rodando `php .private/readers/worker.php` (mais um diário com `--maintenance`). A tela de Leitores mostra a lista do que está pronto e do que falta. **Trocou a senha da caixa contato@?** Cole a senha nova em `.private/readers-smtp.secret.txt` (uma linha só). Enquanto a senha estiver errada, a tela de Leitores avisa "Hostinger aceitando a senha da caixa" com um alerta e os e-mails ficam esperando na fila; eles saem sozinhos até 15 minutos depois da correção.

## Integração com o EJN Hub

O módulo Blog do EJN Hub lê indicadores e publica posts por uma ponte protegida por chave. Detalhes, rotas, métricas e instalação em [docs/HUB.md](docs/HUB.md).

## Rascunhos e agendamento

Em `/blog/criar/` e na edição em `/blog/gerenciar/`, a caixa **Publicação** oferece: salvar **em preparo** (Rascunho, Em revisão ou Pronto), **publicar agora** ou **agendar** para uma data e hora de Brasília. É o mesmo fluxo de situações do módulo Blog do EJN Hub. Detalhes, regras e a migração do banco em [docs/RASCUNHOS-E-AGENDAMENTO.md](docs/RASCUNHOS-E-AGENDAMENTO.md).

## Testes (somente ambiente local)

- `php tests/renderizacao.php`: páginas e regras puras, sem gravar no banco.
- `php tests/fluxo-publicacao.php http://localhost:8080 EMAIL SENHA`: rascunho, agendamento, publicação, Hub e newsletter de ponta a ponta. Cria e apaga posts de teste e se recusa a rodar fora de `localhost`.

## Histórico de mudanças

- **Ícones da curtida do Iconsax** (em revisão): os ícones do botão de curtir passam a vir do [Iconsax](https://iconsax.io) (versão grátis, licença MIT), guardados no próprio blog (`.private/like-icons-iconsax.php`, gerado por `tools/iconsax/gerar-icones.py`): contorno antes de curtir e preenchido depois. 17 opções; a bola de futebol, que não existe no Iconsax grátis, foi desenhada no mesmo traço. Posts com robô, foguete ou fogo passam para tecnologia, estrela e raio.

- **Curtidas nos posts com ícone personalizável** (em revisão): botão "Curtir" antes dos botões de compartilhar (no topo e no fim do post), com contador e animação (o ícone pula e solta pequenas cópias dele ao redor; sem animação para quem pede movimento reduzido). Em Criar e Editar, a caixa "Ícone da curtida" oferece 16 ícones (coração é o padrão; bola de futebol, estrela, foguete, lâmpada, fogo, troféu, joinha, microfone, livro, formatura, dinheiro, raio, música, videogame e robô). Curtidas gravadas no banco (`iejn_post_likes`, uma por navegador e por post, sem cookies), coluna "Curtidas" no Gerenciar e totais no `/api/hub/stats`. Migração automática e aditiva (coluna `iejn_posts.like_icon` e duas tabelas novas) na primeira visita. Política de privacidade ganhou o parágrafo sobre curtidas.

- **Newsletter: senha da caixa recusada não perde mais o e-mail** (em revisão): desde 13/12 a Hostinger recusava o login da caixa contato@ (senha trocada) e cada envio virava "Falha" definitiva. Agora o login recusado deixa o envio esperando na fila (sem gastar tentativa nem o limite diário), o worker tenta um único login a cada 15 minutos para não bloquear a caixa, a tela de Leitores mostra o aviso com o que fazer e a fila mostra "Senha da caixa recusada". Os envios de posts e boas-vindas que falharam assim nos últimos 7 dias voltam à fila uma vez e saem quando a senha for corrigida.

- **Editor de enquadramento das imagens** (em revisão): botão "Enquadrar foto" nos cards de Stories e feed e "Enquadrar…" na capa e em cada foto do carrossel (também "Enquadrar este slide" embaixo da prévia). Abre um editor com a prévia do card ou slide de verdade: arrastar a foto (mouse ou dedo), zoom de 20% a 300% (controle, botões, roda do mouse ou teclado), atalhos Preencher, Foto inteira e Centralizar, e Voltar ao padrão. O enquadramento vale para o download e o compartilhamento daquela sessão; não altera a imagem do post.

- **Carrossel de imagens do post** (em revisão): nova opção "Carrossel · todas as imagens" no compartilhar (e botão "Carrossel de imagens" nos posts com imagens no corpo). Junta a capa e as imagens do texto na ordem da matéria, mostra a sequência como no Instagram, deixa marcar, desmarcar, reordenar (arrastar ou setas) e escolher Preencher ou Foto inteira por imagem. Gera tudo em 1080 × 1350 (4:5) e baixa em ZIP numerado, PDF para documento do LinkedIn ou um slide por vez; no celular, manda as imagens direto para o compartilhamento do aparelho. Limite de 20 slides do Instagram respeitado. Também funciona na "Prévia dos cards" do painel, inclusive com imagens novas ainda não salvas. Regras em `DESIGN-SYSTEM-BLOG.md`.

- **Rodada de testes pós-agendamento** (em revisão): post tirado do ar antes de o e-mail automático sair recebe a newsletter quando volta ao ar (antes ficava sem envio); republicar um post já enviado avisa que ninguém recebe de novo; aviso do agendamento em `/criar/` fala da newsletter; a data mínima do agendamento no navegador passou de 5 para 2 minutos (o servidor aceita a partir de 1); a página de privacidade e as páginas de leitores fechavam o conteúdo errado e o rodapé ficava espremido dentro dele.

- **Rascunhos e agendamento de posts** (em revisão): situações Rascunho, Em revisão, Pronto, Agendado e Publicado (iguais às do EJN Hub); salvar sem foto e sem texto enquanto está em preparo; lista do que falta para publicar; agendar em horário de Brasília; tirar do ar; prévia só para a administração; filtros por situação no Gerenciar; rascunhos e agendados fora da listagem, busca, sitemap, `/og/`, mídia pública, links internos, estatísticas do Hub e newsletter, que só sai quando o post entra no ar. Migração automática e aditiva da tabela `iejn_posts`. Correções da rodada de testes: login certo não zerava o limite de tentativas (6 entradas em 15 min travavam a conta), rádios dentro do painel herdavam o estilo de campo de texto, e `tests/renderizacao.php` voltou a rodar.

- **Newsletter sem confirmação dupla** (em revisão): a inscrição fica ativa na hora e sai um único e-mail de boas-vindas; o link "Cancelar inscrição" dos e-mails abre um modal no próprio blog (o cancelamento só acontece no toque em "Sim, cancelar", para filtros de e-mail não cancelarem sozinhos); depois sai um e-mail de cancelamento com botão para reativar em até 30 dias; o Hub ganha `POST /api/hub/subscribers/{id}/cancel` e `/reactivate` e o filtro `?since=`; proteções leves contra robôs (honeypot, tempo mínimo, limites por IP, por endereço e por hora). Política de privacidade atualizada (versão v3).
- **Foto preenchendo o topo dos cards** (08/12/2026): nos cards de Stories e feed a foto sempre preenche todo o topo e se funde ao degradê, sem a versão desfocada e o recorte que apareciam com fotos horizontais.
- **X padrão para fechar modais** (em revisão): compartilhar, política de privacidade, prévia da matéria e link do editor fecham por um X redondo sempre visível no canto superior direito.
- **Logo oficial do EJN Hub** (em revisão): cards, prévias de links, rodapé e e-mails passam a usar exatamente o arquivo oficial da logo adesivo; cabeçalho e favicon voltam ao padrão do site inteiro.
- **Logo em formato adesivo e prévia do LinkedIn no visual do feed** (em revisão): logo com contorno branco arredondado (padrão do EJN Hub) no cabeçalho, rodapé, ícones, e-mails e cards de Stories e feed, sem a placa branca; a prévia dos links (`/og/{slug}.jpg`, usada por LinkedIn, WhatsApp, Facebook e X) passa a ser um card 1200 × 630 com foto, categoria, título e assinatura, no mesmo visual do card de feed; a página inicial do blog ganha prévia própria (`assets/og-blog.jpg`).
- **Topo da listagem e faixa do PodJovens** (em revisão): hero mais baixo e enxuto no celular (primeiro post sobe de 2.770 para cerca de 1.990 px em 390 px de largura), hero em 2 colunas também no tablet, chips de categoria numa linha com rolagem no celular e faixa "Ouça o PodJovens" com link para os posts da categoria, sem repetir o título da seção.
- **Ponte com o EJN Hub e medição de audiência** (em revisão): rotas `/api/hub/stats`, `/api/hub/subscribers` e `/api/hub/posts` com a chave `hub_api_token`; contagem própria de visualizações, visitantes únicos diários e "online agora" sem cookies; posts agendados (data futura) ficam fora da listagem, do sitemap e do envio por e-mail até a hora marcada.

- **Ajustes de UX/UI, parte 1** (PR #5, mesclado em 06/12/2026): botão "Fechar" do modal da política sem o "×", busca "Encontre uma publicação" com campos e botão na mesma altura e rótulos visíveis, layout mais largo (`--largura-max` 1400 px) com texto do post em 760 px. Auditoria e plano em `docs/ux/`.
- **Envio automático de novos posts por e-mail** (em revisão): e-mails no visual PodJovens com logo em PNG, lista de situação na tela de Leitores (configuração, senha, limites, DNS, cron), espera de 10 minutos e envio da versão atual quando o post é ajustado logo depois de publicado, link de cancelar válido por 2 anos.
- **Redesign com a identidade PodJovens** (PR #2, mesclado em 06/12/2026): nova paleta verde-noite e amarelo, Poppins + Yellowtail, tokens centrais, 8 folhas de estilo antigas substituídas por 3, tabela no Gerenciar, destaque do PodJovens e contraste AA em todas as telas.
- **Layout da administração** (PR #1, mesclado em 06/12/2026): abas e área de conteúdo em largura total.
