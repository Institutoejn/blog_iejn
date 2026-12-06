<?php
declare(strict_types=1);
// Testes sem mutações no banco. Requer site/.private/config.php configurado.
require __DIR__.'/../site/.private/bootstrap.php';
require __DIR__.'/../site/.private/views.php';
function check(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);echo 'OK '.$message."\n";}
$posts=json_decode(file_get_contents(__DIR__.'/../site/.private/data/posts.json'),true,512,JSON_THROW_ON_ERROR);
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
check(str_contains($article,'content="'.e(origin().'/'.$posts[0]['slug'].'/').'"'),'URL canônica usa o domínio próprio');
check(!preg_match('/chatgpt\.site|signin-with-chatgpt|oai-authenticated|cloudflare:workers/i',$html.$article),'Páginas independentes da hospedagem anterior');
if(isset($argv[1]))file_put_contents($argv[1],$html);
echo "Verificações de renderização concluídas.\n";
