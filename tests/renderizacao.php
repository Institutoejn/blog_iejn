<?php
declare(strict_types=1);
// Testes sem mutações no banco. Requer .private/config.php configurado (ambiente local).
// Uso: php tests/renderizacao.php
foreach(['bootstrap','transport','blocks','editorial','readers','views','auth','manage','metrics','hub'] as $file)require_once __DIR__.'/../.private/'.$file.'.php';
$_SERVER['HTTP_HOST']='localhost';session_start_safe(); // a página usa CSRF; a sessão abre antes de qualquer saída
$fails=0;
function check(bool $ok,string $message): void {global $fails;echo ($ok?'OK    ':'FALHA ').$message."\n";if(!$ok)$fails++;}
$posts=json_decode(file_get_contents(__DIR__.'/../.private/data/posts.json'),true,512,JSON_THROW_ON_ERROR);
check(count($posts)===10,'Os dez artigos originais estão incluídos');
$_GET=[];$html=listing($posts);
check(substr_count($html,'class="card loaded"')===3,'Somente três cards começam visíveis com JavaScript');
check(substr_count($html,'data-index=')===10,'Todos os artigos estão disponíveis para busca e sem JavaScript');
check(substr_count($html,'data-section="')===3,'As três categorias têm seções próprias');
check(str_contains($html,'id="date-from"') && str_contains($html,'id="date-to"'),'Filtros por intervalo de datas');
check(str_contains($html,'/assets/ejn-icon-32.png'),'Favicon usa somente o ícone institucional');
check(normalize('HISTÓRIAS, transformação')==='historias, transformacao','Busca ignora acentos e caixa');
check(!valid_date('2026-02-30') && valid_date('2026-02-28'),'Validação de datas reais');
$_GET=['categoria'=>'empreendedorismo'];$filtered=listing($posts);
check((bool)preg_match('/class="card loaded"[^>]*data-category="empreendedorismo"[^>]*>/', $filtered),'Filtro de categoria aplicado no servidor');
$_GET=['de'=>'2026-12-31','ate'=>'2026-01-01'];$invalid=listing($posts);
check(str_contains($invalid,'A data final deve ser igual ou posterior à inicial.') && !str_contains($invalid,'class="card loaded"'),'Intervalo invertido mostra erro e não exibe resultados');
$_GET=['q'=>'zzzz-termo-inexistente'];$empty=listing($posts);
check(!str_contains($empty,'class="card loaded"') && str_contains($empty,'id="empty-results" class="empty-results">'),'Busca sem correspondência mostra estado vazio');
$_GET=[];$new=$posts[0];$new['id']='teste123';$new['category']='empreendedorismo';$new['createdAt']='2030-01-01T12:00:00Z';$new['date']='2030-01-01';$new['slug']='teste-novo';$new['title']='<script>alert(1)</script>';
$newHtml=listing(array_merge([$new],$posts));
preg_match('/data-section="([^"]+)"/',$newHtml,$first);
check(($first[1] ?? '')==='empreendedorismo','Categoria do post mais recente aparece primeiro');
check(!str_contains($newHtml,'<h3><a href="/teste-novo/"><script>'),'Título é escapado contra injeção de HTML');
$story=$new;$story['id']='teste124';$story['category']='historias-de-transformacao';$story['createdAt']='2030-01-02T12:00:00Z';
preg_match('/data-section="([^"]+)"/',listing(array_merge([$story,$new],$posts)),$next);
check(($next[1] ?? '')==='historias-de-transformacao','Nova história promove a seção de histórias');
check(plain_html('<script>alert(1)</script>')==='<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>','Novas publicações aceitam texto seguro');
$article=article($posts[0],$posts);
check(str_contains($article,'https://www.catarse.com.br/naodeixeessaportasefechar'),'Convite aponta para o Catarse informado');
check(str_contains($article,'class="copy-link') || str_contains($article,'copy-link"'),'Compartilhamento e cópia de link preservados');
check(str_contains($article,'<link rel="canonical" href="'.e(blog_canonical($posts[0]['slug'].'/')).'"'),'URL canônica usa o endereço oficial do blog');
check(!preg_match('/chatgpt\.site|signin-with-chatgpt|oai-authenticated|cloudflare:workers/i',$html.$article),'Páginas independentes da hospedagem anterior');
// Rascunhos e agendamento: regras puras, sem gravar no banco.
$base=$posts[0];$base['status']='publicado';
check(post_state($base)==='publicado','Post com data passada e status publicado está no ar');
check(post_state(['status'=>'publicado','createdAt'=>'2099-01-01T12:00:00+00:00']+$base)==='agendado','Data futura vira "agendado"');
foreach(POST_PREPARING_STATES as $s)check(post_state(['status'=>$s]+$base)===$s && !post_is_public(['status'=>$s]+$base),"Situação $s nunca é pública");
check(post_publish_issues(['title'=>'','category'=>'x','content'=>'','image'=>''])===['Informe o título.','Escolha uma categoria.','Escreva o texto do post.','Adicione a foto de capa.'],'Lista do que falta para publicar');
check(post_publish_issues(['title'=>'Ok','category'=>'empreendedorismo','content'=>'<p>Texto com mais de vinte caracteres.</p>','image'=>'/media/a.jpg'])===[],'Post completo pode ser publicado');
check(post_publish_issues(['title'=>'Ok','category'=>'empreendedorismo','content'=>'<figure class="article-media"><img src="/media/x.jpg" alt="x"></figure>','image'=>'/media/a.jpg'])===[],'Post só com mídia também pode ser publicado');
$future=(new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo')))->modify('+1 day')->setTime(9,0);
check(schedule_from_input($future->format('Y-m-d\TH:i'))->format('H:i')==='12:00','Agendamento 09:00 de Brasília vira 12:00 UTC');
foreach(['','2026-02-30T10:00','2020-01-01T10:00',(new DateTimeImmutable('+3 years'))->format('Y-m-d\TH:i')] as $bad){$ok=false;try{schedule_from_input($bad);}catch(InvalidArgumentException){$ok=true;}check($ok,'Agendamento inválido recusado: '.($bad ?: 'vazio'));}
$box=publication_fieldset();
check(str_contains($box,'value="preparo" checked') && str_contains($box,'value="agora"') && str_contains($box,'value="agendar"') && str_contains($box,'name="agendar_em"'),'Novo post abre em preparo com as opções de publicar e agendar');
$box=publication_fieldset(['status'=>'publicado']+$base);
check(str_contains($box,'value="manter" checked') && !str_contains($box,'value="agendar"'),'Post no ar oferece manter ou tirar do ar');
$box=publication_fieldset(['status'=>'publicado','createdAt'=>$future->format(DATE_ATOM)]+$base);
check(str_contains($box,'value="agendar" checked') && str_contains($box,'value="'.$future->format('Y-m-d\TH:i').'"'),'Post agendado mostra a data marcada em horário de Brasília');
$preview=post_preview(['status'=>'rascunho','image'=>'']+$base,$posts);
check(str_contains($preview,'preview-banner') && str_contains($preview,'noindex,nofollow') && str_contains($preview,'Só a administração'),'Prévia de rascunho tem aviso e não é indexada');
check(str_contains(post_visible_sql(),"status='publicado'") || !posts_schema_ready(),'Filtro público exige status publicado');
if(isset($argv[1]))file_put_contents($argv[1],$html);
echo $fails?"\n$fails verificação(ões) falharam.\n":"\nVerificações de renderização concluídas.\n";exit($fails?1:0);
