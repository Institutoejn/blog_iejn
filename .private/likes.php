<?php
declare(strict_types=1);
// Curtidas dos posts, com ícone escolhido por post (padrão: coração). Ícones do Iconsax, guardados no blog.
// Sem cookies e sem login: o navegador guarda um código aleatório no localStorage e o servidor
// grava só o hash desse código (com a chave da instalação), uma curtida por código e por post.
// Para frear abuso, conta as ações por hora de cada IP já transformado em hash diário (igual às métricas).

const LIKE_DEFAULT_ICON = 'coracao';
const LIKE_RATE_PER_HOUR = 120; // ações (curtir/descurtir) por IP por hora; escolas dividem o mesmo IP

/**
 * Ícones disponíveis. Vêm do Iconsax (https://iconsax.io, versão grátis, licença MIT), guardados no próprio
 * blog em like-icons-iconsax.php (gerado por tools/iconsax/gerar-icones.py): traço "linear" antes de curtir
 * e "bold" (preenchido) depois. A bola de futebol não existe no Iconsax grátis: foi desenhada no mesmo traço.
 */
const LIKE_ICONS = [
 'coracao'=>['label'=>'Coração','iconsax'=>'heart'],
 'bola'=>['label'=>'Bola de futebol','iconsax'=>null],
 'estrela'=>['label'=>'Estrela','iconsax'=>'star'],
 'joinha'=>['label'=>'Joinha','iconsax'=>'like-1'],
 'lampada'=>['label'=>'Ideia (lâmpada)','iconsax'=>'lamp-on'],
 'raio'=>['label'=>'Raio','iconsax'=>'flash'],
 'trofeu'=>['label'=>'Troféu','iconsax'=>'cup'],
 'medalha'=>['label'=>'Medalha','iconsax'=>'medal-star'],
 'microfone'=>['label'=>'Microfone','iconsax'=>'microphone-2'],
 'livro'=>['label'=>'Livro','iconsax'=>'book-open'],
 'formatura'=>['label'=>'Formatura','iconsax'=>'teacher'],
 'dinheiro'=>['label'=>'Dinheiro','iconsax'=>'dollar-circle'],
 'musica'=>['label'=>'Música','iconsax'=>'music'],
 'game'=>['label'=>'Videogame','iconsax'=>'game'],
 'tecnologia'=>['label'=>'Tecnologia e IA','iconsax'=>'cpu'],
 'festa'=>['label'=>'Festa','iconsax'=>'party-popper'],
 'esporte'=>['label'=>'Esporte (haltere)','iconsax'=>'weight'],
];
// Ícones da primeira versão que não existem no Iconsax grátis: o post passa a usar o mais próximo.
const LIKE_ICON_ALIASES = ['robo'=>'tecnologia','foguete'=>'estrela','fogo'=>'raio'];
/** Bola de futebol no traço do Iconsax (linha 1,5 e versão preenchida). */
const LIKE_BALL_SVG = [
 'linear'=>'<circle cx="12" cy="12" r="9.25" stroke="currentColor" stroke-width="1.5"/><path d="M12 8.4l3.4 2.47-1.3 4h-4.2l-1.3-4z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="M12 8.4V2.9M15.4 10.87l5.15-1.6M14.1 14.87l3.15 4.4M9.9 14.87l-3.15 4.4M8.6 10.87 3.45 9.27" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>',
 'bold'=>'<circle cx="12" cy="12" r="10" fill="currentColor"/><path d="M12 8.4l3.4 2.47-1.3 4h-4.2l-1.3-4z" fill="var(--like-recorte,#fff)"/><path d="M12 8.4V2.4M15.4 10.87l5.7-1.75M14.1 14.87l3.5 4.85M9.9 14.87l-3.5 4.85M8.6 10.87 2.9 9.12" stroke="var(--like-recorte,#fff)" stroke-width="1.5" stroke-linecap="round"/>',
];

function like_icon_key(?string $key): string {
 if (is_string($key) && isset(LIKE_ICON_ALIASES[$key])) $key=LIKE_ICON_ALIASES[$key];
 return is_string($key) && isset(LIKE_ICONS[$key]) ? $key : LIKE_DEFAULT_ICON;
}
/** Desenho do ícone em um estilo: linear (contorno) ou bold (preenchido). */
function like_icon_markup(string $key,string $style): string {
 static $iconsax=null;
 $name=LIKE_ICONS[like_icon_key($key)]['iconsax'];
 if ($name===null) return LIKE_BALL_SVG[$style];
 $iconsax??=require __DIR__.'/like-icons-iconsax.php';
 return $iconsax[$name][$style] ?? $iconsax['heart'][$style];
}
/** SVG do ícone. Com $both, traz as duas versões (a CSS mostra a preenchida quando a pessoa curte). */
function like_icon_svg(?string $key,string $class='like-icon',bool $both=false): string {
 $key=like_icon_key($key);
 $svg=fn(string $style,string $extra)=>'<svg class="'.e($class.$extra).'" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false">'.like_icon_markup($key,$style).'</svg>';
 return $both ? $svg('linear',' like-icon--linear').$svg('bold',' like-icon--bold') : $svg('linear','');
}

/**
 * Migração aditiva e idempotente: coluna iejn_posts.like_icon (NULL = coração) e tabelas de curtidas.
 * Se o banco recusar, o blog segue sem curtidas (o botão não aparece) e nada mais muda.
 */
function likes_schema_ready(): bool {
 static $ready=null;
 if ($ready!==null) return $ready;
 try {
  $columns=array_column(db()->query('SHOW COLUMNS FROM iejn_posts')->fetchAll(),'Field');
  if (!in_array('like_icon',$columns,true)) {db()->exec('ALTER TABLE iejn_posts ADD COLUMN like_icon VARCHAR(24) NULL');error_log('IEJN Blog: iejn_posts ganhou a coluna like_icon (curtidas).');}
  db()->exec('CREATE TABLE IF NOT EXISTS iejn_post_likes (
   post_id VARCHAR(64) NOT NULL,
   liker CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
   created_at DATETIME NOT NULL,
   PRIMARY KEY (post_id,liker),
   KEY iejn_likes_created (created_at)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
  db()->exec('CREATE TABLE IF NOT EXISTS iejn_post_like_rate (
   bucket CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
   hits INT UNSIGNED NOT NULL DEFAULT 0,
   expires_at DATETIME NOT NULL,
   KEY iejn_like_rate_expires (expires_at)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
  return $ready=true;
 } catch (PDOException $ex) {
  error_log('IEJN Blog: migração de curtidas não aplicada ['.($ex->errorInfo[1] ?? '?').'] '.$ex->getMessage());
  return $ready=false;
 }
}

/** Ícone gravado no post (linha do banco ou post já convertido). */
function post_like_icon(array $p): string {
 return like_icon_key($p['like_icon'] ?? $p['likeIcon'] ?? null);
}

/** Valor enviado pelo formulário: chave válida ou o padrão. */
function like_icon_from_input(): string {
 return like_icon_key(input('icone_curtida',24));
}

/** Grava o ícone de um post (chamado depois de criar ou editar). */
function save_post_like_icon(string $postId,string $icon): void {
 if (!likes_schema_ready()) return;
 db()->prepare('UPDATE iejn_posts SET like_icon=? WHERE id=?')->execute([$icon===LIKE_DEFAULT_ICON?null:like_icon_key($icon),$postId]);
}

function post_like_count(string $postId): int {
 static $cache=[];
 if (isset($cache[$postId])) return $cache[$postId];
 if (!likes_schema_ready()) return 0;
 $q=db()->prepare('SELECT COUNT(*) FROM iejn_post_likes WHERE post_id=?');$q->execute([$postId]);
 return $cache[$postId]=(int)$q->fetchColumn();
}

/** Curtidas de todos os posts: [post_id => total]. */
function like_counts(): array {
 if (!likes_schema_ready()) return [];
 $counts=[];
 foreach (db()->query('SELECT post_id,COUNT(*) n FROM iejn_post_likes GROUP BY post_id')->fetchAll() as $r) $counts[(string)$r['post_id']]=(int)$r['n'];
 return $counts;
}

function like_count_label(int $n): string {
 return $n===1?'1 curtida':number_format($n,0,',','.').' curtidas';
}

/** Botão de curtir do post (aparece ao lado dos botões de compartilhar). */
function like_button(array $p): string {
 if (!likes_schema_ready()) return '';
 $icon=post_like_icon($p);$n=post_like_count((string)$p['id']);$label=LIKE_ICONS[$icon]['label'];
 return '<button type="button" class="like-button" data-like data-like-post="'.e((string)$p['id']).'" data-like-icon="'.e($icon).'"'.(!empty($p['_preview'])?' data-like-preview':'').' aria-pressed="false" aria-label="Curtir esta publicação ('.e(like_count_label($n)).')" title="Curtir · '.e($label).'">'
  .'<span class="like-icon-wrap">'.like_icon_svg($icon,'like-icon',true).'</span>'
  .'<span class="like-text">Curtir</span><span class="like-count" data-like-count'.($n?'':' hidden').'>'.e(number_format($n,0,',','.')).'</span></button>';
}

/** Seletor de ícone usado em Criar e Editar. */
function like_icon_picker(?string $selected=null): string {
 $selected=like_icon_key($selected);
 $out='<fieldset class="like-picker" data-like-picker><legend>Ícone da curtida</legend><p class="like-picker-help">É o botão que o leitor toca para curtir o post. Se não escolher, fica o coração.</p><div class="like-picker-grid">';
 foreach (LIKE_ICONS as $key=>$icon) {
  $out.='<label class="like-option" title="'.e($icon['label']).'"><input type="radio" name="icone_curtida" value="'.e($key).'"'.($key===$selected?' checked':'').'><span class="like-option-icon">'.like_icon_svg($key,'like-icon',true).'</span><span class="like-option-label">'.e($icon['label']).($key===LIKE_DEFAULT_ICON?' <small>(padrão)</small>':'').'</span></label>';
 }
 return $out.'</div></fieldset>';
}

/** POST /api/curtidas  (post, token, acao=curtir|descurtir) → {liked,count} */
function likes_endpoints(string $path,string $method): void {
 if ($path!=='/api/curtidas' && $path!=='/api/curtidas/') return;
 header('Cache-Control: no-store');header('X-Robots-Tag: noindex');
 if ($method!=='POST') {header('Allow: POST');json_response(['error'=>'Método não permitido.'],405);}
 if (!likes_schema_ready()) json_response(['error'=>'As curtidas ainda não estão disponíveis.','code'=>'LIKES_UNAVAILABLE'],503);
 $post=is_string($_POST['post'] ?? null)?$_POST['post']:'';
 $token=is_string($_POST['token'] ?? null)?$_POST['token']:'';
 $action=($_POST['acao'] ?? '')==='descurtir'?'descurtir':'curtir';
 if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$post)) json_response(['error'=>'Publicação inválida.'],422);
 if (!preg_match('/^[a-f0-9]{32,64}$/D',$token)) json_response(['error'=>'Recarregue a página e tente de novo.'],422);
 // Só posts no ar recebem curtidas (rascunho, prévia e agendado, não).
 $q=db()->prepare('SELECT id FROM iejn_posts WHERE id=? AND '.post_visible_sql().' LIMIT 1');$q->execute([$post]);
 if (!$q->fetchColumn()) json_response(['error'=>'Publicação não encontrada.'],404);
 if (!likes_rate_ok()) json_response(['error'=>'Muitas curtidas em pouco tempo. Tente de novo mais tarde.','code'=>'RATE_LIMITED'],429);
 $liker=hash('sha256','like|'.(string)(config()['installation_key'] ?? '').'|'.$token);
 if ($action==='curtir') db()->prepare('INSERT IGNORE INTO iejn_post_likes (post_id,liker,created_at) VALUES (?,?,UTC_TIMESTAMP())')->execute([$post,$liker]);
 else db()->prepare('DELETE FROM iejn_post_likes WHERE post_id=? AND liker=?')->execute([$post,$liker]);
 $c=db()->prepare('SELECT COUNT(*) FROM iejn_post_likes WHERE post_id=?');$c->execute([$post]);
 json_response(['liked'=>$action==='curtir','count'=>(int)$c->fetchColumn()]);
}

/** Limite por IP (hash diário, sem guardar o IP) e por hora. */
function likes_rate_ok(): bool {
 $hour=(new DateTimeImmutable('now',new DateTimeZone('UTC')))->format('Y-m-d H');
 $bucket=hash('sha256','like-rate|'.(string)(config()['installation_key'] ?? '').'|'.$hour.'|'.($_SERVER['REMOTE_ADDR'] ?? ''));
 try {
  db()->prepare('INSERT INTO iejn_post_like_rate (bucket,hits,expires_at) VALUES (?,1,UTC_TIMESTAMP() + INTERVAL 1 HOUR) ON DUPLICATE KEY UPDATE hits=hits+1')->execute([$bucket]);
  $q=db()->prepare('SELECT hits FROM iejn_post_like_rate WHERE bucket=?');$q->execute([$bucket]);
  if (random_int(1,100)===1) db()->exec('DELETE FROM iejn_post_like_rate WHERE expires_at<UTC_TIMESTAMP()');
  return (int)$q->fetchColumn()<=LIKE_RATE_PER_HOUR;
 } catch (Throwable $ex) {
  error_log('IEJN Blog likes rate ['.get_class($ex).'] '.$ex->getMessage());
  return true;
 }
}
