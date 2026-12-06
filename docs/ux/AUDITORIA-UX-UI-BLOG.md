# Auditoria de UX/UI do Blog EJN

Data: 6 de dezembro de 2026 · Escopo: escolajovensdenegocios.com/blog/ (listagem, post, categorias, busca, estado vazio, 404, política de privacidade em modal e em página, login, /blog/criar/, /blog/gerenciar/, edição de post e /blog/gerenciar/leitores/).

## Como foi feita

- **Tudo foi visto renderizado**, inclusive as telas de administração: o blog rodou localmente (PHP 8.3 + MariaDB) com o código da `main`, 24 posts e as 13 categorias que aparecem no site no ar (os 14 posts extras são cópias dos 10 originais, só para reproduzir a quantidade).
- Testes automáticos com Playwright em 360, 390, 768, 1024, 1440 e 1920 px: rolagem horizontal, altura dos alvos de toque, número de h1, imagens sem alt e axe-core 4 (WCAG 2.0, 2.1 e 2.2 AA + boas práticas) em 11 telas, em 390 e 1440 px.
- **O que não consegui ver:** o site no ar (o ambiente de trabalho bloqueia o acesso a escolajovensdenegocios.com), então itens que dependem dele foram conferidos pelos seus prints e pelo código. A tela de Leitores só foi vista no estado "Preparar o módulo" (checklist), porque o módulo de envio não está configurado no ambiente local; a tabela de inscritos e a fila não foram vistas renderizadas. O texto "Deixe vazio" (item 9) não aparece na versão local.

## Resumo executivo

O blog já tem uma base boa: identidade forte, contraste aprovado em todas as telas, um h1 por página, foco visível, modal acessível e administração funcional. Os maiores problemas são de **organização da listagem** e **consistência de informação**, não de visual. Os 5 maiores ganhos possíveis:

1. **Levar os posts para mais perto do topo** da listagem (hoje o hero com a newsletter ocupa a primeira tela inteira; no celular o primeiro post só aparece depois de mais de 3 telas).
2. **Enxugar a listagem por categoria**: 13 seções, várias com 1 ou 2 posts, deixam buracos na grade e uma página muito longa. Um feed único "Mais recentes" com os chips de categoria como filtro resolve.
3. **Chips de categoria no celular**: 13 chips viram 12 linhas empilhadas antes do primeiro post. Rolagem horizontal ou um seletor resolvem.
4. **Padronizar contato e doação** (e-mail visível ≠ e-mail do link, dois botões de doação com URLs diferentes): é confiança, e o esforço é baixo.
5. **Desempenho do post**: imagem de destaque sem prioridade de carregamento e mapa do Google no rodapé de todas as páginas.

## Parte 1 já implementada (branch `claude/project-thread-6w0vby`)

| Ajuste | O que mudou |
|---|---|
| Modal "Política de privacidade" | Botão mostra só "Fechar". Continua com nome acessível "Fechar política de privacidade", foco visível, fecha com Esc e devolve o foco a quem abriu (testado com teclado). O modal é um só para todas as páginas (`r_privacy_modal()`), então a correção vale em todas. |
| "Encontre uma publicação" | Campo de busca, "Publicado a partir de", "Publicado até" e o botão "Buscar" numa grade única, todos com 52 px de altura e alinhados pela base (medido: diferença de 0 px em 1024, 1440 e 1920). O botão saiu de dentro do campo. Rótulos visíveis e persistentes em todos os campos. No tablet, busca na primeira linha e datas + botão na segunda; no celular, tudo empilhado em largura total. |
| Largura do conteúdo | `--largura-max` passou de 1200 para 1400 px e a margem lateral para `clamp(16px, 4vw, 48px)`, numa variável só em `tokens.css`. Texto do post em 760 px (cerca de 65 a 72 caracteres por linha), imagem de destaque até 1200 px, imagens/vídeos/citações do texto podem ir até 960 px. Grade com 3 colunas no desktop, 2 no tablet, 1 no celular. Sem rolagem horizontal em nenhuma das 6 larguras. |

Sobre as colunas: a listagem carrega os posts de 3 em 3 (no PHP e no JavaScript). Com 4 colunas, a primeira tela mostraria 3 cards e um buraco. Por isso ficaram 3 colunas; ir para 4 exige mudar o lote para 4 (item 6 do plano).

## Tabela de problemas

Impacto: ALTO, MÉDIO ou BAIXO. Esforço: P (até 1 h), M (meio dia), G (1 dia ou mais).

| # | Página | Elemento | Problema | Princípio violado | Impacto | Correção sugerida | Esforço |
|---|---|---|---|---|---|---|---|
| 1 | Todas | Rodapé, "Contato" | Texto visível é escolajovensdenegocios.oficial@gmail.com, mas o link abre contato.ventureverse@gmail.com. A política cita contato@escolajovensdenegocios.com. **Confirmado no código** (`chrome.json`). | Consistência; Nielsen 4; confiança | ALTO | Usar contato@escolajovensdenegocios.com (já decidido como oficial) no texto e no link do rodapé e na linha "legal" | P |
| 2 | Todas | Cabeçalho e rodapé, doação | "Seja mantenedor" aponta para /doe/ e "DOE PARA O EJN" para /doe (sem barra). **Confirmado.** | Consistência | MÉDIO | Um único endereço (/doe/) e decidir se os dois botões continuam (ver decisões) | P |
| 3 | /blog/ | Hero "Conhecimento que move" + formulário | O hero ocupa quase toda a primeira tela no desktop (termina em 791 px de 900) e o primeiro card começa em 1.639 px. No celular (390 × 844) o primeiro card só aparece em 2.788 px, depois de mais de 3 telas de hero, formulário, busca e chips. Quem chega para ler não vê conteúdo. | Hierarquia; Nielsen 8 | ALTO | Hero mais baixo com 1 linha de inscrição (e-mail + botão) e os posts logo abaixo; formulário completo vai para depois do primeiro bloco de posts | M |
| 4 | /blog/ | Seções por categoria | 13 seções com faixa de título própria, várias com 1 ou 2 posts: a grade fica com 1 card e 2 colunas vazias (seu print de "Mercado de Trabalho"). Página muito longa para achar algo. | Hierarquia; Nielsen 8 | ALTO | Feed único "Mais recentes" ordenado por data, com chips como filtro; as seções por categoria viram página da categoria (/blog/?categoria=…) | M |
| 5 | /blog/ (celular) | Chips de categoria | 13 chips empilham em 12 linhas no celular (512 px de altura) antes do contador. | Hierarquia; ergonomia | ALTO | Chips em uma linha com rolagem horizontal (com indicação de "mais") ou um `<select>` no celular | P |
| 6 | /blog/ | "Ver mais publicações" + rolagem infinita | Lote de 3 posts e carregamento automático ao rolar: o rodapé fica "fugindo" até carregar os 24 posts. | Nielsen 3 (controle) | MÉDIO | Lote de 6 (ou 8 com 4 colunas) e carregar só ao clicar no botão; manter o contador | P |
| 7 | /blog/ | Contador "03 / 24" | Formato com zeros e barra não diz o que significa. | Nielsen 2 (linguagem do usuário) | BAIXO | "Mostrando 3 de 24 publicações" | P |
| 8 | /blog/ | Filtro "Juventude e Sociedade (0)" | Categoria vazia aparece como opção e leva a um estado vazio. | Nielsen 5 (prevenção de erro) | MÉDIO | Ocultar categorias com 0 posts no filtro (ou desativar o chip) — decisão sua | P |
| 9 | /blog/ e post | Formulário da newsletter, texto "Deixe vazio" | É o campo anti-spam. No código ele está escondido (1×1 px, `aria-hidden`), e não aparece na versão local. Se aparece no seu navegador, pode ser CSS em cache antigo, leitor de tela/modo leitura ou extensão. | Nielsen 8 | MÉDIO | Me mande um print com a URL e o navegador; reforço trocando o rótulo para "Não preencha" e escondendo também com `display:none` via classe dedicada | P |
| 10 | /blog/ | "PodJovens" duas vezes | A faixa de destaque (podcast no YouTube) e a seção da categoria PodJovens (posts do blog) têm o mesmo título. axe acusa "landmark-unique" na listagem. | Consistência; Nielsen 4 | MÉDIO | Faixa vira "Ouça o PodJovens no YouTube" e a seção fica "PodJovens no blog" (ou a faixa sai da listagem e fica só no fim do post) | P |
| 11 | /blog/ | Cards: imagem com `alt=""` e "Leia mais" | **Parcialmente confirmado.** A imagem é decorativa (o título ao lado já é link) e o "Leia mais" já tem `aria-label="Leia mais: título do post"`, então leitor de tela ouve o contexto. Mas cada card tem 3 links para o mesmo lugar (imagem escondida do teclado, título e Leia mais). | WCAG 2.4.4 (atendido); redundância | BAIXO | Manter o alt vazio; deixar só o título como link e transformar "Leia mais" em parte visual do card (o card inteiro já é clicável) | P |
| 12 | Post | Imagem de destaque | Recorte 16:9 com altura máxima corta texto que vem gravado nas artes (ex.: "História de Transformação (Nycoli Gabriele)" sai cortado). | Hierarquia; conteúdo | MÉDIO | Mostrar a arte inteira (sem `object-fit: cover`) quando ela tiver texto, ou orientar a arte em 16:9 com margem segura | P |
| 13 | Post | Corpo do texto | Posts importados do WordPress trazem `<br>` no começo de parágrafos e títulos (espaços duplos) e citações formatadas como título h2 ("Eu achava que era só eu…"), o que bagunça a hierarquia e o sumário de leitores de tela. O tamanho da fonte está consistente (21 px no primeiro parágrafo, 19 px nos demais). | Consistência; WCAG 1.3.1 | MÉDIO | No CSS, ignorar `<br>` no início de blocos; no conteúdo, converter citações em h2 para citação (`blockquote`) na próxima edição de cada post | P |
| 14 | Post | Fim do artigo | Não há "Próximo post"/"Anterior"; só 3 relacionados. A newsletter, os 2 blocos de compartilhar, o PodJovens, o Catarse e os relacionados ficam todos seguidos (5 chamadas). | Hierarquia; conversão | MÉDIO | Ordem sugerida: compartilhar → relacionados → newsletter → PodJovens; Catarse só em histórias de transformação | M |
| 15 | Post | Badge da categoria e "Voltar" | Badge clicável com 25 px de altura; links "Voltar" com 43 px. Atende o mínimo do WCAG 2.2 (24 px), mas fica abaixo dos 44 px do design system. | WCAG 2.5.8 (atendido); ergonomia | BAIXO | Aumentar a área de toque com padding, sem mudar o visual | P |
| 16 | Post | Desempenho (LCP) | A imagem de destaque, que é o maior elemento da tela, não tem `fetchpriority="high"` e o navegador a trata como imagem comum. | Core Web Vitals (LCP) | MÉDIO | Adicionar `fetchpriority="high"` e `decoding="async"` na imagem de destaque | P |
| 17 | Todas | Mapa do Google no rodapé | Já usa `loading="lazy"`, então não carrega antes da hora no desktop, mas carrega em toda página assim que o leitor chega perto do rodapé, e envia dados ao Google sem clique (a política já avisa). | Desempenho; LGPD (minimização) | MÉDIO | Trocar por uma imagem estática + botão "Ver no mapa" que carrega o iframe só no clique | P |
| 18 | Todas | Modal da política | 11 seções num modal: no celular são mais de 25 telas de rolagem. | Nielsen 8; ergonomia | MÉDIO | Modal vira resumo (5 tópicos + "Ler a política completa" levando à página /leitores/privacidade/, que já existe) | M |
| 19 | Todas | Link "Política de privacidade do blog" (rodapé) | Fora de qualquer região (axe "region") e com 19 px de altura. | WCAG 1.3.1 (boa prática); ergonomia | BAIXO | Colocar dentro do `<footer>` e dar 44 px de área de toque | P |
| 20 | Todas (celular) | Menu | O menu do celular abre com 4 itens e submenus em `<details>`; funciona com teclado e Esc. Ponto fraco: botão do menu com 42 px e "DOE PARA O EJN" com 40 px. | Ergonomia | BAIXO | Alvos de 44 px; manter a estrutura | P |
| 21 | Todas (desktop) | Menu | 7 itens + 2 dropdowns + 1 botão de doação: o blog não aparece como destaque e o "Blog" fica escondido em "Sobre o EJN". | Hierarquia | BAIXO | Como o cabeçalho espelha o site principal, não mexer agora; avaliar junto com o site principal | — |
| 22 | /blog/ | Busca sem resultado | Estado vazio claro, com botão para limpar. Falta sugerir caminhos. | Nielsen 9 | BAIXO | Mostrar 3 posts recentes ou as 3 categorias mais lidas abaixo da mensagem | P |
| 23 | /blog/ | Campos de data | O texto "dd/mm/aaaa" é sobreposto por CSS e o calendário nativo varia por navegador. | Consistência | BAIXO | Manter (funciona e tem rótulo); revisar se houver reclamação | — |
| 24 | /blog/ | Newsletter | Quando o envio não está ativo, o formulário aparece desativado com aviso amarelo no topo do hero, em toda visita. | Nielsen 1; conversão | MÉDIO | Esconder o formulário (ou mostrar só "em breve") enquanto o módulo não estiver pronto; depende da configuração no servidor | P |
| 25 | /blog/gerenciar/ | Edição de post | O h1 continua "Gerenciar blog" ao editar; o título da tarefa ("Editar publicação") é h2. | Nielsen 1 | BAIXO | h1 "Editar publicação" na tela de edição | P |
| 26 | /blog/gerenciar/ | Tabela de posts | 24 linhas sem filtro por categoria nem paginação; com o blog crescendo fica longa. Excluir tem tela de confirmação (bom). | Nielsen 7 | BAIXO | Filtro por categoria e paginação de 20 | M |
| 27 | /blog/criar/ e edição | Barra do editor | Botões do editor (↑, ↓, Remover, Negrito…) com 40 px. | Ergonomia | BAIXO | 44 px no celular | P |
| 28 | /blog/gerenciar/leitores/ | Lista de inscritos | Pelo código, contatos aparecem mascarados (`r_mask`) e exportar exige permissão: bom para LGPD. Não vi a tabela renderizada (módulo não configurado no ambiente local). O PR 4 mexe nessa tela. | LGPD | — | Reauditar depois do PR 4 e com o módulo ativo | — |
| 29 | Listagem | Animação dos cards | Cards entram com animação; com "reduzir movimento" ativado tudo é desligado. Bom. | WCAG 2.3.3 (atendido) | — | Manter | — |

## O que já está bom e deve ser mantido

- **Contraste:** axe-core não encontrou nenhuma falha de contraste nas 11 telas, em 390 e 1440 px. O amarelo só é usado como fundo.
- **Estrutura:** um h1 por página em todas as telas, skip link funcionando, `lang="pt-BR"`, títulos de seção em ordem.
- **Teclado e foco:** foco visível (verde em fundo claro, amarelo em fundo escuro), modal nativo com Esc e retorno do foco, menu fecha com Esc.
- **Movimento:** `prefers-reduced-motion` desliga animações e rolagem suave.
- **Imagens dos cards:** largura e altura definidas (sem salto de layout), as 3 primeiras carregam logo e as outras sob demanda.
- **Fontes:** locais, com `font-display: swap` e preload das duas principais; nenhum dado vai ao Google Fonts.
- **Scripts:** todos com `defer`.
- **Formulários:** rótulos visíveis, mensagens de erro em texto, consentimento desmarcado por padrão, prevenção de envio duplicado no "Publicar" (botão desativa e mostra "PUBLICANDO", e o servidor recusa o mesmo envio duas vezes).
- **Administração:** excluir pede confirmação em tela própria, a tabela vira lista de cartões no celular, contatos de leitores mascarados.
- **Identidade:** tokens únicos em `tokens.css`, faixas amarelas, manuscrita só em palavras de destaque.

## Decisões que dependem de você

1. **Rodapé com contato@escolajovensdenegocios.com.** Já está decidido que é o e-mail oficial. Como o cabeçalho e o rodapé do blog copiam os do site principal, trocar só no blog deixa os dois diferentes por um tempo. Posso trocar no blog agora?
2. **Doação:** manter os dois botões ("Seja mantenedor" e "DOE PARA O EJN") apontando para /doe/, ou deixar só um?
3. **Categoria vazia (Juventude e Sociedade):** ocultar do filtro enquanto não tiver posts, mostrar desativada, ou excluir a categoria?
4. **PodJovens:** renomear a faixa para "Ouça o PodJovens no YouTube" e manter a seção, ou tirar a faixa da listagem?
5. **Listagem:** trocar as 13 seções por categoria por um feed único "Mais recentes" com filtros? É a mudança com mais ganho e também a maior.
6. **Hero da listagem:** diminuir o hero e levar a inscrição completa para depois dos primeiros posts?
7. **4 colunas:** quer 4 colunas no desktop? Exige carregar os posts de 4 em 4 (ou 8 em 8).
8. **Política de privacidade:** modal como resumo com link para a página completa?
9. **Mapa do rodapé:** trocar o mapa embutido por imagem + botão "Ver no mapa"?
