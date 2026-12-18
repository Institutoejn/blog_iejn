# Ponte com o EJN Hub

O EJN Hub (React na Vercel + Supabase) não acessa o MySQL do blog. Ele conversa com o blog só pelo servidor, por três rotas protegidas por uma chave secreta.

## Configuração

1. Gere uma chave: `php -r "echo bin2hex(random_bytes(32));"`.
2. No servidor do blog, acrescente em `.private/config.php`: `'hub_api_token' => 'A_CHAVE',`.
3. Na Vercel, no projeto `ejnhub`, crie as variáveis de servidor `BLOG_API_URL=https://escolajovensdenegocios.com/blog` e `BLOG_HUB_TOKEN=A_CHAVE` (nunca com prefixo `VITE_`).
4. Publique os arquivos novos: `.private/hub.php`, `.private/metrics.php`, `.private/metrics.sql`, `metrics.js`, `.htaccess`, `index.php`, `.private/bootstrap.php` e `.private/manage.php`.

Sem a chave, `/api/hub/*` responde 503 (`HUB_NOT_CONFIGURED`). Chave errada responde 401.

A chave pode ir em `Authorization: Bearer …` ou em `X-Hub-Token: …` (a Hostinger às vezes remove o `Authorization`; o `.htaccess` repassa, e o segundo cabeçalho é a reserva).

## Rotas

| Rota | O que faz |
|---|---|
| `GET /api/hub/stats` | Posts publicados, agendados, por categoria e por mês; assinantes por situação; curtidas (`likes.total`, `likes.last30d` e, em cada item, `likes` e `likeIcon`); audiência (visualizações, visitantes únicos diários, online agora, últimos 30 dias, posts mais vistos) e categorias. |
| `GET /api/hub/subscribers` | Assinantes do canal e-mail: `id`, `email` (null se apagado pela rotina de privacidade), `state`, `frequency`, `source`, `createdAt`, `confirmedAt` (ativação), `endedAt`, `endReason`, `updatedAt`, `canCancel`, `canReactivate`. `?since=ISO` devolve só os criados depois da data e `newCount`. Dado pessoal: o Hub só mostra a quem tem o módulo Blog. |
| `POST /api/hub/subscribers/{id}/cancel` | Cancela a inscrição. Corpo JSON opcional: `{"notify":true,"actor":"Nome"}`. Com `notify` (padrão), a pessoa recebe o e-mail de cancelamento. Responde `{ok, changed, notified, item}`; 409 `SUPPRESSED` se o endereço já está bloqueado. |
| `POST /api/hub/subscribers/{id}/reactivate` | Reativa uma inscrição cancelada (ou um pendente do fluxo antigo). Mesmo corpo e resposta. Com `notify`, a pessoa recebe o e-mail "inscrição reativada". 409 `SUPPRESSED` (falha de entrega ou reclamação) ou `CONTACT_ERASED` (endereço já apagado). |
| `POST /api/hub/posts` | Cria um post a partir do Hub (JSON: `submissionId` 32 hex, `title`, `subtitle`, `category`, `contentHtml`, `coverBase64`, `publishAt` opcional, `likeIcon` opcional: `coracao` (padrão), `bola`, `estrela`, `joinha`, `lampada`, `raio`, `trofeu`, `medalha`, `microfone`, `livro`, `formatura`, `dinheiro`, `musica`, `game`, `tecnologia`, `festa` ou `esporte`). Mesmas regras do formulário `/criar/`: HTML passa pelo `editorial_html`, capa até 3 MB. Repetir o mesmo `submissionId` devolve o post já criado. |

## Agendamento

`publishAt` no futuro grava `published_at` no futuro. Até essa hora o post não aparece na listagem, no sitemap, na página do post (404) nem no envio por e-mail (o worker já filtra `published_at <= agora`). Na tela Gerenciar ele aparece como **Agendado**. Limite: 2 anos à frente.

Desde a versão com rascunhos no próprio blog (ver `docs/RASCUNHOS-E-AGENDAMENTO.md`), `iejn_posts` tem a coluna `status`. Posts criados pelo Hub entram como `publicado` (no ar ou agendado, conforme `publishAt`). Rascunhos feitos direto no blog (`rascunho`, `revisao`, `pronto`) nunca aparecem em `posts.items` nem em `posts.scheduledItems` de `/api/hub/stats`; o campo novo `posts.drafts` traz só a contagem.

## Medição de audiência

- Tabelas `iejn_metrics_daily`, `iejn_metrics_visitors` e `iejn_metrics_presence` (`.private/metrics.sql`), criadas sozinhas na primeira visita.
- Conta uma visualização a cada carregamento da página inicial ou de um post (método GET). Robôs, prévias de link, pré-carregamento e a administração logada não contam.
- Visitante único = hash SHA-256 de data + chave da instalação + IP + navegador. Muda todo dia, não guarda IP nem cookie.
- "Online agora" = visitantes com sinal nos últimos 5 minutos. O `metrics.js` envia um sinal a cada 60 s enquanto a aba está visível.
- Limpeza automática: presença com mais de 1 dia e visitantes com mais de 90 dias. As contagens diárias ficam.
- A medição começa no dia da publicação desta versão; não existe histórico anterior.

## Inscrição direta (desde 08/12/2026)

- Sem confirmação dupla: o formulário ativa o e-mail na hora (`state=active`) e envia um único e-mail de boas-vindas.
- Situações: `active` (recebe), `unsubscribed` (cancelado, pode reativar), `suppressed` (falha permanente ou reclamação, não reativa), `pending` (só inscrições antigas que nunca confirmaram, ou quando o envio está desligado; a rotina diária apaga depois de 30 dias).
- `endReason`: `reader_request` (pelo modal do e-mail), `one_click` (botão do Gmail), `team_request` (Hub ou administração), `bounced`, `complained`, `permanent_failure`.
- Os e-mails de boas-vindas e de cancelamento têm limite de 2 por endereço a cada 24 h; por isso `notified` pode vir `false`.
- Proteções contra robôs: honeypot, tempo mínimo de 2 s no formulário, 8 tentativas por IP a cada 15 min, 4 por endereço por hora e 40 inscrições novas por hora no total (`signup_hourly_limit` no readers-config).
