<?php
declare(strict_types=1);
// Curtidas dos posts, com ícone escolhido por post (padrão: coração).
// Sem cookies e sem login: o navegador guarda um código aleatório no localStorage e o servidor
// grava só o hash desse código (com a chave da instalação), uma curtida por código e por post.
// Para frear abuso, conta as ações por hora de cada IP já transformado em hash diário (igual às métricas).

const LIKE_DEFAULT_ICON = 'coracao';
const LIKE_RATE_PER_HOUR = 120; // ações (curtir/descurtir) por IP por hora; escolas dividem o mesmo IP

/**
 * Ícones disponíveis. SVG 24×24 em traço (mesmo estilo dos ícones do blog).
 * Elementos com class="like-fill" ganham preenchimento quando a pessoa curte;
 * class="like-solid" é sempre preenchido (ex.: o pentágono da bola).
 */
const LIKE_ICONS = [
 'coracao'=>['label'=>'Coração','svg'=>'<path class="like-fill" d="M12 20.5s-7.5-4.6-9.2-9.4C1.6 7.6 3.9 4 7.4 4c2 0 3.6 1.1 4.6 2.8C13 5.1 14.6 4 16.6 4c3.5 0 5.8 3.6 4.6 7.1-1.7 4.8-9.2 9.4-9.2 9.4z"/>'],
 'bola'=>['label'=>'Bola de futebol','svg'=>'<circle class="like-fill" cx="12" cy="12" r="9.2"/><path class="like-solid" d="M12 8.3l3.5 2.5-1.3 4.1H9.8l-1.3-4.1z"/><path d="M12 8.3V2.8M15.5 10.8l5.2-1.6M14.2 14.9l3.2 4.5M9.8 14.9l-3.2 4.5M8.5 10.8 3.3 9.2"/>'],
 'estrela'=>['label'=>'Estrela','svg'=>'<path class="like-fill" d="M12 2.8l2.8 5.9 6.4.7-4.8 4.4 1.4 6.4-5.8-3.3-5.8 3.3 1.4-6.4-4.8-4.4 6.4-.7z"/>'],
 'foguete'=>['label'=>'Foguete','svg'=>'<path class="like-fill" d="M12 2.5c3.2 2.2 5 5.8 5 9.8v4.2H7v-4.2c0-4 1.8-7.6 5-9.8z"/><circle cx="12" cy="10" r="1.9"/><path d="M7 13.2l-3 3v3.3l3-1.5M17 13.2l3 3v3.3l-3-1.5M10 19.3c0 1.4.9 2.4 2 3 1.1-.6 2-1.6 2-3"/>'],
 'lampada'=>['label'=>'Ideia (lâmpada)','svg'=>'<path class="like-fill" d="M9 17h6v-1.4c0-1.3.6-2.3 1.6-3.3a6 6 0 1 0-9.2 0c1 1 1.6 2 1.6 3.3z"/><path d="M9.5 20h5M10.5 22.5h3M12 13.5v-3"/>'],
 'fogo'=>['label'=>'Fogo','svg'=>'<path class="like-fill" d="M12 21.5c-4 0-7-2.7-7-6.6 0-3.7 2.6-5.6 3.5-8.9.4 1.8 1.4 3 2.6 3.6.3-3.2 1.8-5.7 3.9-7.1-.3 3 1.5 4.7 2.8 6.6 1 1.4 1.2 3 1.2 4.6 0 4.6-3 7.8-7 7.8z"/><path d="M12 21.5c-1.7 0-3-1.2-3-3 0-1.7 1.3-2.6 2-4.1.9 1.5 4 2.3 4 4.4 0 1.6-1.3 2.7-3 2.7z"/>'],
 'trofeu'=>['label'=>'Troféu','svg'=>'<path class="like-fill" d="M7 3.5h10v5a5 5 0 0 1-10 0z"/><path d="M7 5.5H4.5V7a3.5 3.5 0 0 0 3.1 3.5M17 5.5h2.5V7a3.5 3.5 0 0 1-3.1 3.5M12 13.5V17M8.5 20.5h7l-.8-3.5H9.3z"/>'],
 'joinha'=>['label'=>'Joinha','svg'=>'<path class="like-fill" d="M7 10.5l3.8-7.2c1.4 0 2.6 1.3 2.3 2.8l-.6 3.4h5.6a2 2 0 0 1 2 2.4l-1.3 6.8a2 2 0 0 1-2 1.8H7z"/><path d="M7 10.5v10H4a1 1 0 0 1-1-1v-8a1 1 0 0 1 1-1z"/>'],
 'microfone'=>['label'=>'Microfone','svg'=>'<rect class="like-fill" x="9" y="2.5" width="6" height="11" rx="3"/><path d="M5.5 11a6.5 6.5 0 0 0 13 0M12 17.5V21M8.5 21h7"/>'],
 'livro'=>['label'=>'Livro','svg'=>'<path class="like-fill" d="M12 6.5C10.3 5 7.8 4.3 3 4.5v14c4.8-.2 7.3.5 9 2 1.7-1.5 4.2-2.2 9-2v-14c-4.8-.2-7.3.5-9 2z"/><path d="M12 6.5v14"/>'],
 'formatura'=>['label'=>'Formatura','svg'=>'<path class="like-fill" d="M12 4 1.8 9 12 14l10.2-5z"/><path d="M6 11.2v4.3c1.5 1.6 3.7 2.5 6 2.5s4.5-.9 6-2.5v-4.3M21 9.5V15"/>'],
 'dinheiro'=>['label'=>'Dinheiro','svg'=>'<circle class="like-fill" cx="12" cy="12" r="9.2"/><path d="M14.8 9c-.5-1-1.6-1.6-2.8-1.6-1.6 0-2.8.9-2.8 2.2 0 3 5.8 1.6 5.8 4.8 0 1.3-1.3 2.4-3 2.4-1.3 0-2.5-.6-3-1.7M12 5.6v1.8M12 16.8v1.7"/>'],
 'raio'=>['label'=>'Raio','svg'=>'<path class="like-fill" d="M13.5 2.5 4.5 13.5H11l-1 8 9-11h-6.5z"/>'],
 'musica'=>['label'=>'Música','svg'=>'<path d="M9 18V5.5L20 3v12.5"/><circle class="like-fill" cx="6.5" cy="18" r="2.6"/><circle class="like-fill" cx="17.5" cy="15.5" r="2.6"/>'],
 'game'=>['label'=>'Videogame','svg'=>'<path class="like-fill" d="M7 7.5h10a4.5 4.5 0 0 1 4.4 5.4l-1 4.6a2.4 2.4 0 0 1-4.1 1.2L14 16.5h-4l-2.3 2.2a2.4 2.4 0 0 1-4.1-1.2l-1-4.6A4.5 4.5 0 0 1 7 7.5z"/><path d="M7.5 10.5v3M6 12h3M15.5 11h.01M17.5 13h.01"/>'],
 'robo'=>['label'=>'Robô (tecnologia e IA)','svg'=>'<rect class="like-fill" x="4.5" y="7.5" width="15" height="11" rx="3"/><path d="M12 7.5V5M2.5 11.5v3M21.5 11.5v3M9.5 15.8h5"/><circle cx="12" cy="3.8" r="1.2"/><circle class="like-solid" cx="9.2" cy="12.2" r="1.1"/><circle class="like-solid" cx="14.8" cy="12.2" r="1.1"/>'],
];

function like_icon_key(?string $key): string {
 return is_string($key) && isset(LIKE_ICONS[$key]) ? $key : LIKE_DEFAULT_ICON;
}
function like_icon_svg(?string $key,string $class='like-icon'): string {
 return '<svg class="'.e($class).'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.LIKE_ICONS[like_icon_key($key)]['svg'].'</svg>';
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
  .'<span class="like-icon-wrap">'.like_icon_svg($icon).'</span>'
  .'<span class="like-text">Curtir</span><span class="like-count" data-like-count'.($n?'':' hidden').'>'.e(number_format($n,0,',','.')).'</span></button>';
}

/** Seletor de ícone usado em Criar e Editar. */
function like_icon_picker(?string $selected=null): string {
 $selected=like_icon_key($selected);
 $out='<fieldset class="like-picker" data-like-picker><legend>Ícone da curtida</legend><p class="like-picker-help">É o botão que o leitor toca para curtir o post. Se não escolher, fica o coração.</p><div class="like-picker-grid">';
 foreach (LIKE_ICONS as $key=>$icon) {
  $out.='<label class="like-option" title="'.e($icon['label']).'"><input type="radio" name="icone_curtida" value="'.e($key).'"'.($key===$selected?' checked':'').'><span class="like-option-icon">'.like_icon_svg($key).'</span><span class="like-option-label">'.e($icon['label']).($key===LIKE_DEFAULT_ICON?' <small>(padrão)</small>':'').'</span></label>';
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
