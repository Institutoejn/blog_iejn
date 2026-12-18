<?php
declare(strict_types=1);

const MANAGE_URL = '/blog/gerenciar/';

function management_result(string $message): never {
    $_SESSION['management_notice']=$message;
    if(request_wants_json())json_response(['ok'=>true,'url'=>public_path(MANAGE_URL),'message'=>$message]);
    redirect(MANAGE_URL);
}

function editable_body(string $html): string {
    $withBreaks = preg_replace('~<br\s*/?>|</(?:p|div|h[1-6]|li|blockquote)>~i', "\n\n", $html);
    return trim(str_replace(["\r\n","\r"],"\n",html_entity_decode(strip_tags($withBreaks ?? $html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

function manage_blog(string $method): never {
    if (!admin()) {if($method==='POST' && request_wants_json())json_response(['error'=>'Sua sessão expirou. Guarde o rascunho e entre novamente.'],401);redirect('/entrar/');}

    $queryId = $_GET['editar'] ?? $_GET['excluir'] ?? '';
    $id = $method === 'POST' ? input('id',64) : (is_string($queryId) ? $queryId : '');
    $post = null;
    $error = '';
    if ($id !== '') {
        $query = db()->prepare('SELECT * FROM iejn_posts WHERE id=?');
        $query->execute([$id]);
        $post = $query->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    if ($method === 'POST') {
        if (!csrf_valid()) {
            if(request_wants_json())json_response(['error'=>'Sua sessão expirou. Recarregue a página após guardar seu rascunho.'],403);
            http_response_code(403);
            echo auth_page('Envio não confirmado','Reabra a área de gestão e tente novamente.','<a href="'.MANAGE_URL.'">Voltar à gestão</a>');
            exit;
        }
        $action = input('action',32);
        try {
            if ($action === 'category') {
                $label = input('label',80);
                $description = input('description',200);
                $slug = trim(preg_replace('/[^a-z0-9]+/','-',normalize($label)) ?? '', '-');
                if ($slug === '' || $slug === 'todos' || strlen($slug)>64 || mb_strlen($label)>80 || mb_strlen($description)>200) {
                    throw new InvalidArgumentException('Informe um nome válido de até 80 caracteres e uma descrição de até 200.');
                }
                if (isset(categories()[$slug])) throw new InvalidArgumentException('Já existe uma categoria com esse nome.');
                try {
                    db()->query('SELECT slug FROM iejn_categories LIMIT 1');
                } catch (PDOException $exception) {
                    if (($exception->errorInfo[0] ?? '') !== '42S02') throw $exception;
                    db()->exec(file_get_contents(__DIR__.'/categories.sql'));
                }
                $query = db()->prepare('INSERT INTO iejn_categories (slug,label,description) VALUES (?,?,?)');
                try {
                    $query->execute([$slug,$label,$description]);
                } catch (PDOException $exception) {
                    if (($exception->errorInfo[0] ?? '') === '23000') throw new InvalidArgumentException('Já existe uma categoria com esse nome.');
                    throw $exception;
                }
                management_result('Categoria criada. Ela já está disponível no filtro do blog.');
            }
            if ($action === 'likes_reset') {
                // Zera todas as curtidas (apaga os registros). O botão e o ícone de cada post continuam.
                if (input('confirmar',8) !== 'sim') throw new InvalidArgumentException('Marque a confirmação para zerar as curtidas.');
                if (!likes_schema_ready()) throw new InvalidArgumentException('As curtidas ainda não estão disponíveis neste banco.');
                $removed = (int)db()->exec('DELETE FROM iejn_post_likes');
                error_log('IEJN Blog: curtidas zeradas pela administração ('.$removed.' registros).');
                management_result($removed ? 'Curtidas zeradas: '.number_format($removed,0,',','.').' '.($removed===1?'curtida apagada':'curtidas apagadas').'. Todos os posts voltam a mostrar 0.' : 'Não havia curtidas para zerar.');
            }
            if (!in_array($action,['delete','save'],true)) {
                http_response_code(400);
                throw new InvalidArgumentException('Ação inválida.');
            }
            if (!$post) {
                http_response_code(404);
                throw new InvalidArgumentException('Publicação não encontrada.');
            }
            if ($action === 'delete') {
                $query = db()->prepare('DELETE FROM iejn_posts WHERE id=?');
                $query->execute([$id]);
                management_result($query->rowCount() ? 'Publicação excluída.' : 'A publicação já foi removida.');
            }
            management_result(update_managed_post($post));
        } catch (InvalidArgumentException $exception) {
            if (http_response_code()===200 || !http_response_code()) http_response_code(422);
            if(request_wants_json())json_response(['error'=>$exception->getMessage(),'code'=>$exception instanceof PostSaveConflict?'SAVE_CONFLICT':'VALIDATION_FAILED'],$exception instanceof PostSaveConflict?409:422);
            $error = $exception->getMessage().(input('blocks',500000)!=='' ? ' Selecione novamente os arquivos novos antes de reenviar.' : '');
        }
    }

    if ($id !== '' && !$post && $error === '') {
        http_response_code(404);
        $error = 'Publicação não encontrada.';
    }
    $editing = $post && (isset($_GET['editar']) || ($method==='POST' && input('action',32)==='save'));
    $notice = $_SESSION['management_notice'] ?? '';
    unset($_SESSION['management_notice']);
    $search = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']),0,120) : '';
    ob_start();
    ?>
<main class="management" id="content"><div class="shell">
    <div class="admin-toolbar"><a class="back-link" href="/blog/">← Voltar para o blog</a><?=admin_navigation('gerenciar')?></div>
    <header class="create-heading admin-heading"><p class="admin-kicker"><span class="badge">Administração</span></p><h1>Gerenciar blog</h1><p>Edite, publique, agende, exclua e organize as publicações e as categorias.</p></header>
    <?php if ($notice): ?><p class="management-notice" role="status"><?=e($notice)?></p><?php endif ?>
    <?php if ($error): ?><p role="alert" class="management-error"><?=e($error)?></p><?php endif ?>
    <?php if (!posts_schema_ready()): ?><p role="alert" class="management-error">O banco ainda não recebeu as colunas de rascunho e agendamento. Os posts continuam no ar normalmente, mas salvar em preparo e agendar ficam indisponíveis. Peça à administração para conferir se o usuário do banco pode alterar tabelas (ALTER).</p><?php endif ?>
    <?php if ($editing): ?>
        <?php render_post_editor($post,$method==='POST'); ?>
    <?php elseif ($post && isset($_GET['excluir'])): ?>
        <section class="management-panel management-delete">
            <h2>Excluir publicação?</h2>
            <p>Você vai remover permanentemente <strong><?=e($post['title'])?></strong><?=in_array($post['status'] ?? 'publicado',POST_PREPARING_STATES,true)?' (em preparo, ainda fora do blog)':' das duas páginas do blog'?>. Esta ação não pode ser desfeita.</p>
            <form method="post" action="<?=MANAGE_URL?>">
                <?=csrf_input()?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?=e($post['id'])?>">
                <button class="management-danger" type="submit">Excluir publicação</button>
                <a class="cancel-link" href="<?=MANAGE_URL?>">Cancelar</a>
            </form>
        </section>
    <?php else: ?>
        <section class="management-panel management-category">
            <h2>Criar categoria</h2>
            <form method="post" action="<?=MANAGE_URL?>">
                <?=csrf_input()?>
                <input type="hidden" name="action" value="category">
                <label>Nome <input name="label" required maxlength="80" placeholder="Ex.: Projetos sociais"></label>
                <label>Descrição (opcional) <input name="description" maxlength="200"></label>
                <button class="btn btn--escuro" type="submit">Criar categoria</button>
            </form>
            <ul class="management-tags" aria-label="Categorias cadastradas"><?php foreach (categories() as $category): ?>
                <li class="badge"><?=e($category['label'])?></li>
            <?php endforeach ?></ul>
        </section>
        <?php if (likes_schema_ready()): $likesTotal = array_sum(like_counts()); ?>
        <section class="management-panel management-likes">
            <h2>Curtidas</h2>
            <p><?=$likesTotal ? 'O blog tem '.e(like_count_label($likesTotal)).' no total.' : 'Nenhuma curtida registrada.'?> Zerar apaga todas as curtidas de todos os posts e não tem volta. O botão de curtir e os ícones continuam.</p>
            <?php if ($likesTotal): ?>
            <form method="post" action="<?=MANAGE_URL?>" class="management-likes-form">
                <?=csrf_input()?>
                <input type="hidden" name="action" value="likes_reset">
                <label class="management-likes-confirm"><input type="checkbox" name="confirmar" value="sim" required> Confirmo que quero apagar todas as curtidas</label>
                <button class="btn btn--perigo-contorno" type="submit">Zerar curtidas</button>
            </form>
            <?php endif ?>
        </section>
        <?php endif ?>
        <section>
            <div class="management-list-heading">
                <h2>Publicações</h2>
                <form class="management-search" method="get" action="<?=MANAGE_URL?>" role="search">
                    <label class="sr-only" for="management-query">Buscar publicação pelo título</label>
                    <input type="search" id="management-query" class="campo" name="q" value="<?=e($search)?>" placeholder="Buscar pelo título" maxlength="120">
                    <button class="management-button" type="submit">Buscar</button>
                    <?php if ($search!==''): ?><a class="management-button" href="<?=MANAGE_URL?>">Limpar</a><?php endif ?>
                </form>
            </div>
            <?php
            $posts = all_posts(true,true);
            if ($search!=='') {
                $term = normalize($search);
                $posts = array_filter($posts,fn(array $item): bool => str_contains(normalize($item['title']),$term));
            }
            $groups = ['todos'=>['Todos',fn(string $s)=>true],'preparo'=>['Em preparo',fn(string $s)=>in_array($s,POST_PREPARING_STATES,true)],'agendados'=>['Agendados',fn(string $s)=>$s==='agendado'],'publicados'=>['Publicados',fn(string $s)=>$s==='publicado']];
            $filter = is_string($_GET['situacao'] ?? null) && isset($groups[$_GET['situacao']]) ? $_GET['situacao'] : 'todos';
            $states = [];foreach ($posts as $item) $states[$item['id']] = post_state($item);
            $counts = array_map(fn(array $g)=>count(array_filter($states,$g[1])),$groups);
            $posts = array_values(array_filter($posts,fn(array $item)=>$groups[$filter][1]($states[$item['id']])));
            // Em preparo e agendados primeiro (o que pede ação), depois o que está no ar.
            $rank = ['rascunho'=>0,'revisao'=>0,'pronto'=>0,'agendado'=>1,'publicado'=>2];
            usort($posts,function(array $x,array $y) use($rank,$states): int {
                $r = $rank[$states[$x['id']]] <=> $rank[$states[$y['id']]];
                if ($r) return $r;
                if ($states[$x['id']]==='agendado') return pubtime($x) <=> pubtime($y);
                if (in_array($states[$x['id']],POST_PREPARING_STATES,true)) return strcmp((string)$y['updatedAt'],(string)$x['updatedAt']);
                return pubtime($y) <=> pubtime($x);
            });
            $filterHref = function(string $key) use($search): string {$params=array_filter(['situacao'=>$key==='todos'?'':$key,'q'=>$search],fn($v)=>$v!=='');return MANAGE_URL.($params?'?'.http_build_query($params):'');};
            ?>
            <nav class="status-filters" aria-label="Filtrar por situação"><?php foreach ($groups as $key=>[$label]): ?><a class="status-filter<?=$filter===$key?' active':''?>" href="<?=e($filterHref($key))?>"<?=$filter===$key?' aria-current="true"':''?>><?=e($label)?> <span><?=$counts[$key]?></span></a><?php endforeach ?></nav>
            <?php if (!$posts): ?><p class="empty-state"><?=$filter==='preparo'?'Nenhum post em preparo. Crie um em "Criar post" e salve como rascunho.':($filter==='agendados'?'Nenhuma publicação agendada.':'Nenhuma publicação encontrada.')?></p><?php else: ?>
            <p class="table-count"><?=count($posts)?> <?=count($posts)===1?'publicação':'publicações'?></p>
            <?php $likeCounts = like_counts(); ?>
            <div class="table-wrap">
                <table class="table table--posts">
                    <caption class="sr-only">Publicações do blog</caption>
                    <thead><tr><th scope="col">Capa</th><th scope="col">Título</th><th scope="col">Categoria</th><th scope="col">Situação</th><th scope="col">Data</th><th scope="col">Curtidas</th><th scope="col">Ações</th></tr></thead>
                    <tbody>
                    <?php foreach ($posts as $post): $state = $states[$post['id']]; $public = $state==='publicado'; ?>
                        <tr class="row-<?=e($state)?>">
                            <td class="table-thumb-cell"><?php if ($post['image']!==''): ?><img class="table-thumb" src="<?=e($post['image'])?>" alt="" width="96" height="64" loading="lazy"><?php else: ?><span class="table-thumb table-thumb--vazia" aria-label="Sem capa">Sem capa</span><?php endif ?></td>
                            <td data-label="Título"><strong class="table-title"><?=e($post['title'])?></strong><?php if ($post['notes']!==''): ?><small class="table-note" title="Observação interna"><?=e(mb_strimwidth($post['notes'],0,90,'…'))?></small><?php endif ?></td>
                            <td data-label="Categoria"><?php if (isset(categories()[$post['category']])): ?><span class="badge"><?=e(categories()[$post['category']]['label'])?></span><?php else: ?><span class="badge badge--neutro">Sem categoria</span><?php endif ?></td>
                            <td data-label="Situação"><?=status_badge($state)?></td>
                            <td data-label="Data" class="table-date"><?php if ($state==='agendado'): ?><span>Entra no ar</span><time datetime="<?=e($post['createdAt'])?>"><?=e(br_datetime($post['createdAt']))?></time><?php elseif ($public): ?><span>Publicado</span><time datetime="<?=e($post['date'])?>"><?=implode('/',array_reverse(explode('-',$post['date'])))?></time><?php else: ?><span>Atualizado</span><time datetime="<?=e((string)($post['updatedAt'] ?? $post['createdAt']))?>"><?=e(br_datetime((string)($post['updatedAt'] ?? $post['createdAt'])))?></time><?php endif ?></td>
                            <td data-label="Curtidas" class="table-likes"><?php if ($public): ?><span class="table-likes-value" title="<?=e(LIKE_ICONS[post_like_icon($post)]['label'])?>"><?=like_icon_svg(post_like_icon($post),'table-like-icon')?><?=number_format($likeCounts[(string)$post['id']] ?? 0,0,',','.')?></span><?php else: ?><span class="table-likes-value table-likes-value--vazio" title="<?=e(LIKE_ICONS[post_like_icon($post)]['label'])?>"><?=like_icon_svg(post_like_icon($post),'table-like-icon')?>—</span><?php endif ?></td>
                            <td data-label="Ações"><div class="table-actions">
                                <a class="btn btn--pequeno btn--secundario" href="/<?=e($post['slug'])?>/" aria-label="<?=$public?'Ver post':'Pré-visualizar'?>: <?=e($post['title'])?>"><?=$public?'Ver post':'Prévia'?></a>
                                <a class="btn btn--pequeno btn--escuro" href="<?=MANAGE_URL?>?editar=<?=rawurlencode($post['id'])?>" aria-label="<?=$public?'Editar':'Editar e publicar'?>: <?=e($post['title'])?>"><?=$public?'Editar':'Editar e publicar'?></a>
                                <a class="btn btn--pequeno btn--perigo-contorno management-remove" href="<?=MANAGE_URL?>?excluir=<?=rawurlencode($post['id'])?>" aria-label="Excluir: <?=e($post['title'])?>">Excluir</a>
                            </div></td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
            <?php endif ?>
        </section>
    <?php endif ?>
    <?=admin_logout()?>
</div></main>
    <?php
    echo document('Gerenciar blog',ob_get_clean(),'','', '<meta name="robots" content="noindex,nofollow"><link rel="stylesheet" href="/admin.css?v=6">'.editorial_scripts((bool)$editing).'<script src="/video-embed.js?v=2" defer></script><script src="/blocks.js?v=4" defer></script>'.($editing?'<script src="/publish.js?v=1" defer></script>':''));
    exit;
}

function post_revision(array $post): string {
    return hash('sha256',serialize([$post['title'],$post['excerpt'],$post['content'],$post['category'],$post['image'],(string)($post['status'] ?? 'publicado'),(string)$post['published_at'],(string)($post['notes'] ?? '')]));
}

/**
 * Salva a edição e aplica a escolha de publicação:
 * preparo (rascunho/revisao/pronto), agora, agendar (data futura, horário de Brasília) ou manter.
 * Devolve a mensagem para o painel.
 */
function update_managed_post(array $post): string {
    $operation=input('operation',32);
    if($operation!==''&&!preg_match('/^[a-f0-9]{32}$/D',$operation))throw new InvalidArgumentException('Identificador de salvamento inválido. Reabra a edição em outra aba.');
    $requestHash=save_request_hash();$receipt=saved_receipt($post['content']);
    if($operation!==''&&($receipt['operation'] ?? '')===$operation){
        if(($receipt['requestHash'] ?? '')===$requestHash)return 'Alterações salvas.';
        throw new PostSaveConflict('Este envio já foi concluído com outros dados. Reabra a publicação antes de salvar.');
    }
    $expected=input('revision',64);
    if (!hash_equals(post_revision($post),$expected)) throw new PostSaveConflict('A publicação mudou durante a edição. Preserve seu rascunho e reabra o post em outra aba.');
    $schema=posts_schema_ready();
    $state=post_state(post_from_row($post));
    $mode=input('publicacao',16);
    $allowed=$state==='publicado'?['manter','preparo']:($state==='agendado'?['agendar','agora','preparo']:['preparo','agora','agendar']);
    if($mode==='')$mode=$state==='publicado'?'manter':($state==='agendado'?'agendar':'preparo');
    if(!in_array($mode,$allowed,true))throw new InvalidArgumentException('Escolha o que fazer com a publicação.');
    if(!$schema&&$mode!=='manter')throw new InvalidArgumentException('O banco ainda não aceita rascunhos e agendamentos. Peça à administração para conferir a estrutura do banco.');
    $stage=input('etapa',16);if(!in_array($stage,POST_PREPARING_STATES,true))$stage='rascunho';
    $preparing=$mode==='preparo';
    $title=input('titulo',180);$excerpt=input('resumo',2000);$body=str_replace(["\r\n","\r"],"\n",input('texto',100000));$category=input('categoria',64);$notes=input('observacoes',2000);
    if($title===''||mb_strlen($title)>180||mb_strlen($excerpt)>2000||mb_strlen($body)>100000)throw new InvalidArgumentException('Preencha o título e respeite os limites do formulário.');
    if(!$preparing&&input('blocks',500000)===''&&$body==='')throw new InvalidArgumentException('Escreva o texto do post antes de publicar.');
    if(mb_strlen($notes)>2000)throw new InvalidArgumentException('Use até 2.000 caracteres nas observações internas.');
    if(!isset(categories()[$category])&&!($preparing&&$category===''))throw new InvalidArgumentException('Selecione uma categoria válida.');
    $when=null;
    if($mode==='agendar')$when=schedule_from_input(input('agendar_em',16));
    if($mode==='agora')$when=new DateTimeImmutable('now',new DateTimeZone('UTC'));
    $created=[];$target=null;$pdo=db();$started=false;
    try {
        $content=input('blocks',500000)!==''?build_article_blocks($post['content'],$created,$preparing):($body===editable_body($post['content'])?$post['content']:plain_html($body));
        $content=stamp_save_receipt($content,$operation,$requestHash);$image=$post['image'];
        if(($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){[$key,$target]=store_cover($_FILES['foto']);$image='/media/'.$key;}
        if(!$preparing&&($issues=post_publish_issues(['title'=>$title,'category'=>$category,'content'=>$content,'image'=>$image])))throw new InvalidArgumentException('Para publicar, falta: '.implode(' ',$issues));
        // Bloqueio no MySQL: comparar a revisão exata em PHP evita depender da
        // collation do conteúdo ou transportar o HTML antigo em todo o WHERE.
        $pdo->beginTransaction();$started=true;
        $lock=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
        $query=$pdo->prepare('SELECT * FROM iejn_posts WHERE id=?'.$lock);$query->execute([$post['id']]);$current=$query->fetch(PDO::FETCH_ASSOC);
        if(!$current)throw new PostSaveConflict('Esta publicação foi removida enquanto você editava. Seu rascunho foi preservado.');
        if(!hash_equals(post_revision($current),$expected))throw new PostSaveConflict('A publicação mudou durante a edição. Preserve seu rascunho e reabra o post em outra aba.');
        if($schema){
            $status=$preparing?$stage:'publicado';
            $publishedAt=$when?$when->format('Y-m-d H:i:s.u'):$current['published_at'];
            // Ao voltar para preparo, a data guarda o momento da mudança (não é exibida ao público).
            if($preparing)$publishedAt=utc_now_sql();
            $query=$pdo->prepare('UPDATE iejn_posts SET title=?,excerpt=?,content=?,category=?,image=?,status=?,published_at=?,notes=?,updated_at=? WHERE id=?');
            $query->execute([$title,$excerpt,$content,$category,$image,$status,$publishedAt,$notes!==''?$notes:null,utc_now_sql(),$post['id']]);
        } else {
            $query=$pdo->prepare('UPDATE iejn_posts SET title=?,excerpt=?,content=?,category=?,image=? WHERE id=?');
            $query->execute([$title,$excerpt,$content,$category,$image,$post['id']]);
        }
        if(likes_schema_ready())$pdo->prepare('UPDATE iejn_posts SET like_icon=? WHERE id=?')->execute([($icon=like_icon_from_input())===LIKE_DEFAULT_ICON?null:$icon,$post['id']]);
        $pdo->commit();$started=false;
    } catch(Throwable $error){
        if($started&&$pdo->inTransaction())$pdo->rollBack();
        if($target!==null)@unlink($target);foreach($created as $file)@unlink($file);
        throw $error;
    }
    // Tirado do ar antes de o e-mail sair: o envio fica para quando ele voltar ao ar.
    if($schema&&$preparing&&$state==='publicado'&&function_exists('r_release_unsent_post')){
        try{r_release_unsent_post((string)$post['id']);}catch(Throwable $e){error_log('IEJN Blog: newsletter do post tirado do ar não liberada ['.get_class($e).'] '.$e->getMessage());}
    }
    $mail=newsletter_auto_on()?' Os assinantes recebem o e-mail automático alguns minutos depois de entrar no ar.':'';
    if($mode==='agora'&&$mail!==''&&newsletter_already_sent((string)$post['id']))$mail=' Quem já recebeu este post por e-mail não recebe de novo.';
    return match($mode){
        'preparo'=>$state==='publicado'?'Post tirado do ar e devolvido para preparo. '.post_stage_saved_message($stage):($state==='agendado'?'Agendamento cancelado. '.post_stage_saved_message($stage):post_stage_saved_message($stage)),
        'agora'=>'Post publicado. Ele já aparece no blog.'.$mail,
        'agendar'=>'Publicação agendada para '.br_datetime($when->format(DATE_ATOM)).' (horário de Brasília). Até lá ela não aparece no blog.'.$mail,
        default=>'Alterações salvas.',
    };
}

function render_post_editor(array $post,bool $submitted): void {
    $title = $submitted ? input('titulo',180) : $post['title'];
    $excerpt = $submitted ? input('resumo',2000) : $post['excerpt'];
    $body = $submitted ? input('texto',100000) : editable_body($post['content']);
    $selected = $submitted ? input('categoria',64) : (string)$post['category'];
    $view = post_from_row($post);
    ?>
<section class="management-panel">
    <h2>Editar publicação <?=status_badge(post_state($view))?></h2>
    <?php if (post_state($view)!=='publicado'): ?><p class="management-preview-link"><a href="/<?=e($post['slug'])?>/" target="_blank" rel="noopener">Abrir prévia em outra aba ↗</a> <small>Só a administração vê.</small></p><?php endif ?>
    <script type="application/json" id="authoring-post-data"><?=json_encode(editorial_post_data($post)+['legacyImages'=>legacy_images($post)],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE)?></script>
    <form method="post" action="<?=MANAGE_URL?>" enctype="multipart/form-data">
        <?=csrf_input()?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="revision" value="<?=e($submitted ? input('revision',64) : post_revision($post))?>">
        <input type="hidden" name="id" value="<?=e($post['id'])?>">
        <label>Título <input name="titulo" value="<?=e($title)?>" maxlength="180" required></label>
        <label>Resumo do card <textarea name="resumo" rows="3" maxlength="2000"><?=e($excerpt)?></textarea></label>
        <label>Categoria <select name="categoria" required>
            <?php if (!isset(categories()[$selected])): ?><option value="" selected>Selecione a seção do blog</option><?php endif ?>
            <?php foreach (categories() as $slug=>$category): ?>
                <option value="<?=e($slug)?>"<?=$selected===$slug?' selected':''?>><?=e($category['label'])?></option>
            <?php endforeach ?>
        </select></label>
        <?=blocks_editor($post['content'],$submitted)?>
        <?=likes_schema_ready()?like_icon_picker($submitted?input('icone_curtida',24):($post['like_icon'] ?? null)):''?>
        <label><?=$post['image']===''?'Foto de capa (obrigatória para publicar)':'Nova capa (opcional)'?> <input type="file" name="foto" accept="image/jpeg,image/png,image/webp,image/gif"></label>
        <?=publication_fieldset($view,$submitted)?>
        <button class="donate" type="submit" data-publish-submit>Salvar alterações</button>
        <a class="cancel-link" href="<?=MANAGE_URL?>">Cancelar</a>
    </form>
</section>
    <?php
}
