# Rascunhos e agendamento de posts

Fluxo igual ao do módulo Blog do EJN Hub (`src/lib/blog.ts`, `BLOG_STATUS_META`), aplicado ao painel do blog enquanto a criação completa acontece aqui.

## Situações

| Situação | Onde aparece | Como chega lá |
| --- | --- | --- |
| Rascunho | Só no painel | "Salvar em preparo", etapa Rascunho |
| Em revisão | Só no painel | Etapa Em revisão |
| Pronto | Só no painel | Etapa Pronto (revisado, falta publicar) |
| Agendado | Só no painel até a hora | "Agendar publicação" (data e hora de Brasília) ou `publishAt` do Hub |
| Publicado | Blog inteiro | "Publicar agora" ou a hora do agendamento chegou |

- Em preparo o post pode ficar sem foto, sem categoria e sem texto. Para publicar ou agendar, o blog exige título, categoria, texto (ou mídia) e foto de capa, e mostra a lista do que falta na edição.
- Agendar: mínimo 1 minuto à frente, máximo 2 anos (mesmo limite do Hub). O horário digitado é de Brasília e o banco guarda UTC.
- Post no ar pode voltar para preparo ("Tirar do ar"). Quem já recebeu o e-mail não recebe outro quando ele for republicado.
- Prévia: a administração abre o endereço do post em preparo ou agendado e vê a página com uma faixa "Prévia" (sem indexação, sem contar visita). Visitantes recebem 404.
- Observações internas: campo livre que nunca aparece no blog.

## O que fica escondido até publicar

Listagem, busca, filtros por categoria e data, página do post, sitemap, imagem de prévia `/og/{slug}.jpg`, arquivos de mídia (`/media/…`, liberados só para a administração), seletor de links internos do editor, estatísticas do Hub e a newsletter.

## Newsletter

Não há tarefa nova no servidor. O Cron que já roda a cada 5 minutos (`.private/readers/worker.php`) procura posts que entraram no ar e ainda não foram vistos; agora considera só `status='publicado'` com `published_at <= agora`. Por isso:

- rascunhos nunca disparam e-mail;
- o agendado dispara quando a hora chega (até 5 minutos de espera do Cron + `automatic_delay_minutes`, padrão 10);
- "Publicar agora" um rascunho dispara normalmente, pois a data de publicação passa a ser o momento da publicação.
- Tirar do ar durante a espera, antes de o e-mail sair: o envio pendente é descartado e sai quando o post voltar ao ar (`r_release_unsent_post`). Se o e-mail já saiu, republicar não manda de novo, e o aviso diz isso.
- Teste em tempo real (08/12/2026, banco igual ao do ar): post agendado pelo painel para 01:21 entrou no ar 01:21, o Cron o viu às 01:21:55 e os e-mails saíram às 01:23:55 (espera configurada de 2 minutos no teste; no ar é 10).

## Banco de dados (migração)

Aplicada sozinha na primeira visita depois do deploy (`posts_schema_ready()` em `.private/bootstrap.php`):

```sql
ALTER TABLE iejn_posts
  ADD COLUMN status VARCHAR(16) NOT NULL DEFAULT 'publicado',
  ADD COLUMN notes TEXT NULL,
  ADD COLUMN updated_at DATETIME(6) NULL;
ALTER TABLE iejn_posts ADD INDEX iejn_status_date (status, published_at);
```

- Só adiciona colunas e um índice: nenhum dado é alterado ou apagado. Todos os posts existentes ficam `publicado` pelo valor padrão, então o que está no ar continua igual.
- É idempotente: confere as colunas antes (`SHOW COLUMNS`) e não repete.
- Se o usuário do banco não puder alterar tabelas, o blog continua funcionando como antes (sem rascunhos) e o Gerenciar mostra um aviso. Nesse caso, rode o SQL acima no phpMyAdmin da Hostinger.
- Voltar atrás, se um dia for preciso: `ALTER TABLE iejn_posts DROP INDEX iejn_status_date, DROP COLUMN status, DROP COLUMN notes, DROP COLUMN updated_at;` (antes, publique ou apague os rascunhos, senão eles aparecem no blog).
- O código antigo continua compatível com o banco migrado (ele não usa as colunas novas), caso seja preciso reverter só o código.
