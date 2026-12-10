# Design system do Blog EJN

Identidade visual do Blog EJN, extraída da arte **"Conte sua História" do PodJovens** (dezembro de 2026). Vale para todas as páginas do blog: listagem, post, busca, 404, login e administração. O cabeçalho e o rodapé institucionais continuam espelhando o site principal da Escola Jovens de Negócios, só com as cores ajustadas para contraste.

**Regra de ouro:** toda cor, fonte, tamanho, espaçamento, raio e sombra mora em [`tokens.css`](tokens.css). Para mudar a identidade, mude o token, nunca um valor solto em outra folha.

## 1. Arquivos

| Arquivo | O que tem | Onde carrega |
|---|---|---|
| `tokens.css` | Fontes (`@font-face`) e todas as variáveis CSS | Todas as páginas |
| `blog.css` | Base, componentes, cabeçalho/rodapé e páginas públicas | Todas as páginas |
| `admin.css` | Telas da administração e editor de blocos | `/criar/`, `/gerenciar/`, `/gerenciar/leitores/`, `/entrar/` |

Elas substituem as 8 folhas antigas (`styles.css`, `editorial.css`, `blog-2027.css`, `blocks.css`, `experience.css`, `create.css`, `management.css` e o `admin.css` anterior), que tinham duas paletas diferentes brigando entre si. Uma página pública agora baixa 2 folhas e uma página de administração baixa 3.

## 2. Paleta

Cores medidas na arte original e ajustadas para passar no WCAG AA.

| Token | Hex | Papel |
|---|---|---|
| `--c-verde-noite` | `#061A17` | Fundo escuro de base (hero, PodJovens, citações, cabeçalho de tabela, 404) |
| `--c-verde-950` | `#0B2621` | **Primária**: texto principal, botões escuros, foco em fundo claro |
| `--c-verde-800` | `#123A32` | Superfícies sobre fundo escuro |
| `--c-verde-700` | `#1E4A40` | Hover dos botões escuros |
| `--c-verde-100` | `#E4EDE9` | Realce suave (hover de linha, fundo de imagem carregando) |
| `--c-amarelo` | `#FDD31F` | **Destaque**: faixas atrás de títulos, badges, marcadores, botão principal |
| `--c-amarelo-600` | `#F2C200` | Hover do amarelo |
| `--c-laranja-300` | `#F5A524` | Meio do degradê |
| `--c-laranja-500` | `#E8891A` | Fim do degradê, arco decorativo, sublinhado de links no artigo |
| `--c-branco` | `#FFFFFF` | Fundo das páginas públicas e superfície elevada |
| `--c-papel` | `#F6F7F3` | Superfície clara (fundo da administração, painéis, rodapé) |
| `--c-cinza-900` | `#3A4A46` | Texto corrido |
| `--c-cinza-700` | `#56665F` | Texto secundário (datas, legendas, ajuda) |
| `--c-cinza-500` | `#7D8C87` | Borda de campos de formulário |
| `--c-cinza-200` | `#D7E0DC` | Bordas e divisórias |
| `--c-cinza-100` | `#ECF0EE` | Fundo de chips e linhas |
| `--c-claro-sobre-escuro` | `#B8C7C1` | Texto secundário sobre verde-noite |
| `--cor-sucesso` / `-fundo` | `#1B6E45` / `#E6F4EC` | Mensagem de sucesso |
| `--cor-erro` / `-fundo` | `#B42318` / `#FDECEA` | Erro, ação destrutiva |
| `--cor-alerta` / `-fundo` | `#6B4500` / `#FFF5CC` | Aviso |
| `--degrade-destaque` | `#FDD31F → #F5A524 → #E8891A` | Bloco de apoio (Catarse), barra de leitura, arco |

Use os **tokens de papel** (`--cor-primaria`, `--cor-destaque`, `--cor-texto`, `--cor-borda`…) nos componentes. Os tokens `--c-*` são a paleta crua.

### Contraste validado (WCAG AA)

| Texto sobre fundo | Contraste | Resultado |
|---|---|---|
| Branco sobre verde-noite | 17,98:1 | OK |
| Amarelo sobre verde-noite | 12,43:1 | OK |
| Verde-noite sobre amarelo | 12,43:1 | OK |
| Verde-noite sobre laranja `#E8891A` | 6,87:1 | OK |
| Verde 950 sobre branco | 15,99:1 | OK |
| Cinza 900 (corpo) sobre branco | 9,34:1 | OK |
| Cinza 700 (suave) sobre branco / papel | 6,07:1 / 5,64:1 | OK |
| Claro-sobre-escuro sobre verde-noite | 10,26:1 | OK |
| Erro sobre branco / fundo de erro | 6,57:1 / 5,75:1 | OK |
| Sucesso sobre fundo de sucesso | 5,51:1 | OK |
| Alerta sobre fundo de alerta | 7,75:1 | OK |
| Borda de campo sobre branco (não texto, mínimo 3:1) | 3,00:1 | OK |
| **Amarelo sobre branco** | **1,45:1** | **Proibido para texto** |

O axe-core (regra `color-contrast`) não encontrou nenhuma falha nas 9 telas testadas, em 1440 px e em 375 px. A versão anterior tinha de 1 a 6 falhas por tela, entre elas o botão "DOE PARA O EJN" com texto branco sobre laranja (1,97:1).

## 3. Tipografia

| Uso | Fonte | Peso | Por quê |
|---|---|---|---|
| Títulos pesados e compactos ("Conte sua", "Investimento") | **Poppins** | 800, espaçamento `-0.045em` | Comparada lado a lado com a arte, a Poppins ExtraBold com espaçamento negativo reproduz o título. Já estava no projeto (OFL, gratuita). |
| Títulos em faixa ("BRONZE", "OURO") | **Poppins** | 800, caixa alta | A arte usa uma display estilizada que não foi identificada. A Poppins 800 em caixa alta mantém o peso e a leitura. |
| Palavra manuscrita de destaque ("História") | **Yellowtail** | 400 | Gratuita (Google Fonts, Apache 2.0) e a mais parecida com o pincel da arte entre as testadas (Kaushan Script e Damion ficaram mais grossas). Tem todos os acentos do português. |
| Corpo | **Poppins** | 400 e 600 | Geométrica e leve como a da arte. A fonte exata do corpo, com o "v" arredondado, não foi identificada. |
| Cabeçalho e rodapé institucionais | Reaktif | 700 | Já usada no site principal; mantida para não destoar dele. |

**Carregamento:** os arquivos ficam em `assets/` (sem Google Fonts externo, então nenhum dado do leitor vai para terceiros), com `font-display: swap`. Só 5 arquivos são declarados (Poppins 400/600/800, Yellowtail e Reaktif 700) e o navegador só baixa os que a página usa. A Poppins 400 e a 800 recebem `preload`. Os arquivos `Poppins-Medium`, `Poppins-Bold`, `Reaktif-Medium` e `StretchPro` não são mais usados e podem ser apagados quando for conveniente.

### Escala (fluida de 375 px a 1440 px)

| Token | Tamanho | Peso | Altura de linha | Uso |
|---|---|---|---|---|
| `--fs-display` | 42 → 76 px | 800 | 1,02 | Hero da listagem, 404 |
| `--fs-h1` | 32 → 52 px | 800 | 1,12 | Título de página e do post (o post usa até 56 px) |
| `--fs-h2` | 26 → 36 px | 800 | 1,12 | Seções, faixas de título |
| `--fs-h3` | 20 → 24 px | 800 | 1,3 | Título de card, subseções |
| `--fs-h4` | 18 px | 600 | 1,3 | Títulos de formulário |
| `--fs-h5` | 16 px | 800, caixa alta | 1,4 | Rótulos de bloco |
| `--fs-h6` | 14 px | 600, caixa alta | 1,4 | Sobretítulos |
| `--fs-leitura` | 17 → 19 px | 400 | 1,78 | Corpo do artigo (coluna de 760 px, cerca de 65 a 72 caracteres por linha) |
| `--fs-lead` | 18 → 21 px | 400 | 1,6 | Primeiro parágrafo, subtítulo do post |
| `--fs-corpo` | 16 px | 400 | 1,65 | Texto geral |
| `--fs-pequeno` | 14 px | 400/600 | 1,5 | Rótulos, ajuda, tabelas |
| `--fs-legenda` | 13 px | 400 | 1,5 | Datas, legendas (mínimo absoluto: 12 px) |
| `--fs-botao` | 15 px | 600 | 1,25 | Botões |
| `--fs-faixa` | 12 px | 800, caixa alta | 1,35 | Badges de categoria |

## 4. Espaçamento, raios e sombras

- Espaçamento base 4 px: `--esp-1` 4 · `--esp-2` 8 · `--esp-3` 12 · `--esp-4` 16 · `--esp-5` 24 · `--esp-6` 32 · `--esp-7` 48 · `--esp-8` 64 · `--esp-9` 96.
- Largura máxima: `--largura-max` 1400 px (cabeçalho, listagem, post, administração e rodapé), com margem lateral fluida `--margem-lateral` de 16 a 48 px. **Para alargar ou estreitar o blog, mude só `--largura-max` em `tokens.css`.**
- Medidas do post: `--largura-leitura` 760 px (texto corrido, cerca de 65 a 72 caracteres por linha), `--largura-midia` 1200 px (imagem de destaque) e `--largura-destaque` 960 px (imagens, vídeos e citações dentro do texto, a partir de 1100 px de tela).
- Grade de cards: 3 colunas a partir de 1025 px, 2 colunas até 1024 px e 1 coluna até 640 px.
- Controles da busca: `--altura-controle` 52 px, igual para o campo, as datas e o botão "Buscar".
- Raios: a arte é reta, então os raios são pequenos. `--raio-0` (faixas e badges), `--raio-1` 4 px (botões, cards, campos), `--raio-2` 8 px (painéis e tabelas), `--raio-pill` (chips de filtro e compartilhar).
- Sombras: `--sombra-1` (painéis da administração), `--sombra-2` (menus e diálogos), `--sombra-faixa` (sombra amarela sólida de 6 px, usada no hover dos cards e no formulário do hero).

## 5. Elementos gráficos

| Elemento | Como usar | Classe ou token |
|---|---|---|
| Faixa amarela atrás do título | Texto verde-noite sobre faixa amarela. Para títulos de seção. | `.faixa-titulo > span` |
| Palavra manuscrita | Uma ou duas palavras por título, nunca a frase inteira. Em fundo claro, aparece numa caixa verde-noite inclinada (como "História" na arte); em fundo escuro, só o amarelo. | `.destaque-manuscrito` |
| Marcador quadrado amarelo | Listas de tópicos, listas do artigo | `.lista-marcador`, `ul` dentro de `.article-body` |
| Textura halftone | Pontos amarelos discretos em fundos escuros, sempre com degradê de máscara | `--textura-halftone`, `.halftone` |
| Arco em degradê | Anéis amarelo-laranja no canto do hero e do bloco PodJovens | pseudoelementos `::after` com `--degrade-destaque` |
| Barra amarela | Acima de cada H2 do artigo, na aba ativa da administração e no topo de painéis especiais | 6 px de `--c-amarelo` |

### Logo em formato adesivo (padrão da marca desde 12/2026)

A logo do EJN é usada como **adesivo**: o arquivo oficial do EJN Hub, com contorno branco em volta de toda a marca (balões e texto), usado exatamente como veio, sem borda, sombra ou placa extra. Não use mais a logo dentro de uma placa ou quadrado branco. Exceção: o **cabeçalho** e o **ícone do navegador** seguem o padrão do site inteiro (escolajovensdenegocios.com) e mantêm a logo institucional (`assets/logo.webp`, `ejn-icon-*`).

| Arquivo | Uso |
|---|---|
| `assets/logo-adesivo.webp` | Rodapé do blog |
| `assets/logo-adesivo.png` | Cards de compartilhamento (Stories e feed), slides do carrossel e prévia `/og/{slug}.jpg` |
| `assets/logo-email-adesivo.png` | Topo dos e-mails (PNG, porque o Outlook não lê WebP) |
| `assets/og-blog.jpg` | Prévia da página inicial do blog ao compartilhar o link |

No escuro e sobre fotos o contorno branco destaca a marca. Não aplique outra borda, fundo ou sombra por cima.

### Carrossel de imagens (`carousel.js`)

Opção "Carrossel · todas as imagens" no modal de compartilhar (botão "Carrossel de imagens" nos posts que têm imagens no corpo, e na "Prévia dos cards" do painel). Junta a capa e as imagens do texto, na ordem em que aparecem, sem repetir o mesmo arquivo.

- Tamanho único: **1080 × 1350 px (4:5)**. É o padrão do carrossel do Instagram (até 20 slides, e o primeiro define o formato dos demais) e fica dentro do que o LinkedIn aceita em publicação com várias imagens (até 20, entre 3:1 e 4:5). Conferido em 10/12/2026.
- Slide 1 é o próprio card de feed (`IEJNSharing.render(data,'feed')`), sem mudar texto nem fontes. Os slides de foto têm a logo adesivo no canto, a legenda da figura (opcional) e a faixa amarelo → laranja na base. O último slide convida a ler a matéria no blog.
- Enquadramento por foto: **Preencher** (padrão, recorta como nos cards), **Foto inteira** (sem cortes, sobre o verde-noite) ou ajuste livre no editor (`IEJNSharing.editFrame`): arrastar e zoom de 20% a 300%, em que 100% = preencher. O mesmo editor serve aos cards de Stories e feed (botão "Enquadrar foto"). Abaixo de 100% a sobra é verde-noite; nada de foto sobre versão desfocada dela mesma.
- Entregas: ZIP com `01-capa.jpg`, `02-imagem.jpg`… `NN-leia-no-blog.jpg`; PDF com uma página por slide para o "Adicionar documento" do LinkedIn; download de cada slide; e "Compartilhar imagens…" no celular quando o aparelho aceita vários arquivos. As redes não aceitam carrossel por link, então nada é publicado automaticamente.

## 6. Componentes

Cada componente tem uma classe só, reutilizada em todas as páginas. Alguns nomes antigos continuam valendo como sinônimos porque o JavaScript do editor ainda cria elementos com eles.

| Componente | Classe canônica | Variantes | Sinônimos aceitos |
|---|---|---|---|
| Botão | `.btn` | `--destaque` (amarelo, ação principal), `--escuro`, `--secundario` (contorno), `--perigo`, `--perigo-contorno`, `--pequeno` | `.donate` = destaque, `.r-button` = destaque, `.r-button.r-secondary` e `.management-button` = secundário, `.management-danger` = perigo |
| Link de ação | `.link-acao` | — | `.cancel-link`, `.r-text-button` |
| Badge de categoria | `.badge` | `--escuro`, `--neutro` | — |
| Faixa de título | `.faixa-titulo` | — | — |
| Campo | `.field` (rótulo + campo + ajuda) ou `.campo` no próprio input | estados: foco, `aria-invalid="true"`, desativado | `.r-field`, campos dentro de `.management-panel` |
| Aviso | `.alerta` | `--sucesso`, `--erro`, `--aviso` | `.r-notice`, `.form-feedback`, `.management-notice`, `.management-error` |
| Tabela | `.table` dentro de `.table-wrap` | `.table--posts` vira lista de cartões abaixo de 760 px | `.r-table-wrap table` |
| Card de post | `.card` | — | — |
| Chip de filtro | `.category-filter` | `.active` | — |
| Painel | `.painel` | — | `.management-panel`, `.r-admin-section`, `.create-form` |

**Estrutura do card de post:** imagem 3:2 → badge da categoria (sobrepondo a borda da imagem) → título (até 3 linhas) → resumo (até 3 linhas) → data e tempo de leitura → "Leia mais".

### Modais

Todo modal do blog (compartilhar, política de privacidade, prévia da matéria, link do editor, cancelar/reativar a newsletter) fecha por um **X redondo** no canto superior direito (`.modal-close`, 44 × 44 px, `aria-label` descrevendo a ação). Ele fica preso ao topo enquanto o conteúdo rola, então está sempre visível. Não use botão de texto "Fechar" no topo; botões de ação no fim do modal (ex.: "Voltar ao blog", "Cancelar") continuam permitidos.

## 7. Onde a identidade aparece com mais força

- **Páginas públicas** (listagem, post, busca, 404): hero verde-noite com halftone e arco, título com palavra manuscrita, faixas amarelas nos títulos de seção, destaque do PodJovens na listagem e chamada para o podcast no fim de cada post.
- **Administração** (criar, gerenciar, leitores, login): mesmos tokens, botões, campos, badges e tabelas, sobre fundo papel e sem halftone, arco nem manuscrita. A única marca é a barra amarela da aba ativa e o badge "Administração".

## 8. Faça e não faça

**Faça**
- Use amarelo como **fundo** de destaque, sempre com texto verde-noite.
- Use a manuscrita em **uma ou duas palavras** de títulos grandes (hero, chamadas, 404).
- Mantenha um botão de destaque (amarelo) por bloco. As outras ações são `--secundario` ou link.
- Escreva rótulos visíveis em todo campo e diga o erro em texto, não só com a cor vermelha.
- Teste qualquer novo par de cores com um verificador de contraste (mínimo 4,5:1 em texto normal, 3:1 em texto grande e bordas).
- Garanta área de toque de pelo menos 44 × 44 px em botões e links de ação.

**Não faça**
- Amarelo como cor de **texto** sobre fundo claro (1,45:1, ilegível).
- Manuscrita em parágrafos, botões, rótulos, menus ou tabelas.
- Valores hex soltos fora de `tokens.css`.
- Halftone, arco ou manuscrita nas telas de administração.
- Textos informativos menores que 12 px.
- Remover o contorno de foco (`:focus-visible`) sem colocar outro equivalente.

## 9. Responsividade

Testado em 375 px, 768 px e 1440 px, sem rolagem lateral em nenhuma tela. Pontos de quebra: 1200 px (cabeçalho compacto), 1024 px (2 colunas de cards, hero em coluna única), 860 px (menu sanfona, filtros empilhados), 760 px (tabela de posts vira cartões), 640 px (1 coluna, botões de largura total) e 360 px (datas empilhadas). Com `prefers-reduced-motion`, as animações são desligadas.
