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
| `GET /api/hub/stats` | Posts publicados, agendados, por categoria e por mês; assinantes por situação; audiência (visualizações, visitantes únicos diários, online agora, últimos 30 dias, posts mais vistos) e categorias. |
| `GET /api/hub/subscribers` | Assinantes do canal e-mail (e-mail, situação, frequência, datas). Dado pessoal: o Hub só mostra a quem tem o módulo Blog. |
| `POST /api/hub/posts` | Cria um post a partir do Hub (JSON: `submissionId` 32 hex, `title`, `subtitle`, `category`, `contentHtml`, `coverBase64`, `publishAt` opcional). Mesmas regras do formulário `/criar/`: HTML passa pelo `editorial_html`, capa até 3 MB. Repetir o mesmo `submissionId` devolve o post já criado. |

## Agendamento

`publishAt` no futuro grava `published_at` no futuro. Até essa hora o post não aparece na listagem, no sitemap, na página do post (404) nem no envio por e-mail (o worker já filtra `published_at <= agora`). Na tela Gerenciar ele aparece normalmente. Limite: 2 anos à frente.

## Medição de audiência

- Tabelas `iejn_metrics_daily`, `iejn_metrics_visitors` e `iejn_metrics_presence` (`.private/metrics.sql`), criadas sozinhas na primeira visita.
- Conta uma visualização a cada carregamento da página inicial ou de um post (método GET). Robôs, prévias de link, pré-carregamento e a administração logada não contam.
- Visitante único = hash SHA-256 de data + chave da instalação + IP + navegador. Muda todo dia, não guarda IP nem cookie.
- "Online agora" = visitantes com sinal nos últimos 5 minutos. O `metrics.js` envia um sinal a cada 60 s enquanto a aba está visível.
- Limpeza automática: presença com mais de 1 dia e visitantes com mais de 90 dias. As contagens diárias ficam.
- A medição começa no dia da publicação desta versão; não existe histórico anterior.
