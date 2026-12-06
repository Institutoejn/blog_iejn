# Plano de melhorias de UX do Blog EJN

Ordem de execução: primeiro o que tem ganho alto e esforço baixo. Os números entre parênteses são os itens da [AUDITORIA-UX-UI-BLOG.md](AUDITORIA-UX-UI-BLOG.md). **Nada aqui foi implementado**: cada etapa espera sua aprovação. Itens marcados com "decisão" dependem de uma resposta sua (lista no fim da auditoria).

Esforço: P (até 1 h), M (meio dia), G (1 dia ou mais). Risco: chance de quebrar algo que já funciona.

## Etapa 0 — já feita (Parte 1)

Botão "Fechar" do modal, busca alinhada com rótulos persistentes e layout mais largo com variável única. Está no branch `claude/project-thread-6w0vby`, aguardando sua revisão.

## Etapa 1 — ganho alto, esforço baixo (cerca de 1 dia no total)

| Ordem | Melhoria | Itens | Esforço | Risco | Como testar |
|---|---|---|---|---|---|
| 1.1 | Rodapé: e-mail contato@escolajovensdenegocios.com no texto e no link; doação com um só endereço (/doe/) (decisão 1 e 2) | 1, 2 | P | Baixo: só `chrome.json` | Clicar no e-mail e nos dois botões de doação em todas as páginas |
| 1.2 | Chips de categoria em uma linha com rolagem horizontal no celular | 5 | P | Baixo: só CSS | 360 e 390 px: chips numa linha, rolam com o dedo e com Tab; filtro continua funcionando |
| 1.3 | Ocultar categorias com 0 posts no filtro (decisão 3) | 8 | P | Baixo: só marcação | Categoria vazia não aparece; volta a aparecer quando ganhar um post |
| 1.4 | Nomes distintos para a faixa PodJovens e a seção da categoria (decisão 4) | 10 | P | Baixo | Leitor de tela lista regiões com nomes diferentes; axe sem "landmark-unique" |
| 1.5 | `fetchpriority="high"` na imagem de destaque do post | 16 | P | Muito baixo | Lighthouse do post: LCP menor que antes |
| 1.6 | Lote de 6 posts e "Ver mais" só no clique; contador "Mostrando 6 de 24" | 6, 7 | P | Médio: mexe no `app.js` da listagem | Filtrar, buscar e limpar; contar cards; rodapé alcançável sem carregar tudo |
| 1.7 | Áreas de toque de 44 px (badge do post, "Voltar", botão do menu, link da política no rodapé, barra do editor) | 15, 19, 20, 27 | P | Baixo: só CSS | Medir com o script de alvos em 390 px |
| 1.8 | Limpar `<br>` no início de blocos do artigo | 13 | P | Baixo | Conferir 3 posts antigos: sem espaços duplos |

## Etapa 2 — ganho alto, esforço médio (cerca de 2 dias)

| Ordem | Melhoria | Itens | Esforço | Risco | Como testar |
|---|---|---|---|---|---|
| 2.1 | Hero mais baixo com inscrição em 1 linha e posts logo abaixo; formulário completo depois do primeiro bloco (decisão 6) | 3, 24 | M | Médio: mexe no formulário de leitores (só marcação; o envio continua igual) | Primeiro card visível na primeira tela em 1440 px e na segunda em 390 px; inscrição funciona nos dois lugares |
| 2.2 | Feed único "Mais recentes" com chips como filtro; seções por categoria só ao filtrar (decisão 5) | 4 | M | Médio: mexe em `views.php` e `app.js` | Mesmos resultados de busca e filtro de antes; sem cards órfãos; URLs ?categoria= continuam valendo |
| 2.3 | 4 colunas no desktop com lote de 4 ou 8 (decisão 7) | 6 | P | Baixo, depois do 1.6 | 1440 e 1920 px: linhas completas |
| 2.4 | Mapa do rodapé carregado só no clique (decisão 9) | 17 | P | Baixo | Nenhuma requisição ao Google até clicar em "Ver no mapa" |
| 2.5 | Imagem de destaque inteira quando tiver texto gravado | 12 | P | Baixo | Posts com arte de "História de Transformação" sem texto cortado |

## Etapa 3 — ganho médio

| Ordem | Melhoria | Itens | Esforço | Risco | Como testar |
|---|---|---|---|---|---|
| 3.1 | Modal da política como resumo + link para a página completa (decisão 8) | 18 | M | Baixo: o texto da política não muda | Modal cabe em 2 telas no celular; Esc e foco continuam funcionando |
| 3.2 | Fim do post reorganizado (compartilhar → relacionados → newsletter → PodJovens) e "Próximo post" | 14 | M | Baixo | Conferir a ordem em 3 categorias; teclado percorre tudo |
| 3.3 | Estado vazio com sugestões | 22 | P | Baixo | Buscar "zzzz": aparecem 3 posts recentes |
| 3.4 | "Leia mais" só visual (um link por card) | 11 | P | Médio: muda a navegação por Tab nos cards | Tab passa uma vez por card; leitor de tela lê o título |

## Etapa 4 — administração (função antes do visual)

| Ordem | Melhoria | Itens | Esforço | Risco | Como testar |
|---|---|---|---|---|---|
| 4.1 | h1 "Editar publicação" na tela de edição | 25 | P | Muito baixo | Título da aba e h1 corretos |
| 4.2 | Filtro por categoria e paginação na tabela de posts | 26 | M | Médio: tela com ações de excluir | Excluir e editar continuam pedindo confirmação e funcionando |
| 4.3 | Reauditar Leitores depois do PR 4 e com o módulo ativo | 28 | P | — | Tabela legível no celular; contatos mascarados |

## Como testar qualquer etapa

1. Rodar localmente (PHP + MariaDB, passo a passo na memória do projeto) com os 24 posts de teste.
2. Prints antes e depois em 1440, 768 e 390 px.
3. Script de verificação: rolagem horizontal = 0 em 360, 390, 768, 1024, 1440 e 1920 px; axe-core sem falhas novas; alvos de toque ≥ 44 px nos itens alterados.
4. Teclado: Tab por toda a página, Esc em modal e menu.
5. PR em rascunho; só vai para a `main` com sua aprovação (a Hostinger publica a `main` na hora).
