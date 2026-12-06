<?php
declare(strict_types=1);
// Medição de audiência própria, sem cookies e sem guardar IP.
// O visitante vira um hash diário (data + chave da instalação + IP + navegador),
// que muda todo dia e não pode ser revertido. Robôs, prévias e a administração não contam.

const METRICS_ONLINE_SECONDS = 300;   // "online agora" = sinal nos últimos 5 minutos
const METRICS_VISITOR_DAYS = 90;      // visitantes únicos diários guardados por 90 dias
const METRICS_BOT_PATTERN = '~bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|telegram|discord|embedly|curl|wget|python|httpclient|headless|lighthouse|monitor|uptime~i';

function metrics_install(): void {
 $sql=file_get_contents(__DIR__.'/metrics.sql');
 foreach (explode(';',$sql) as $statement) if (trim($statement)!=='') db()->exec($statement);
}

/** Executa uma escrita de métrica criando as tabelas na primeira vez. Nunca derruba a página. */
function metrics_write(callable $write): void {
 try {
  try {$write();}
  catch (PDOException $ex) {
   if (($ex->errorInfo[0] ?? '')!=='42S02') throw $ex;
   metrics_install();$write();
  }
 } catch (Throwable $ex) {
  error_log('IEJN Blog metrics ['.get_class($ex).'] '.$ex->getMessage());
 }
}

function metrics_should_count(): bool {
 if (($_SERVER['REQUEST_METHOD'] ?? 'GET')==='HEAD') return false;
 $ua=(string)($_SERVER['HTTP_USER_AGENT'] ?? '');
 if ($ua==='' || preg_match(METRICS_BOT_PATTERN,$ua)) return false;
 $purpose=strtolower((string)($_SERVER['HTTP_SEC_PURPOSE'] ?? $_SERVER['HTTP_PURPOSE'] ?? ''));
 if (str_contains($purpose,'prefetch') || str_contains($purpose,'prerender')) return false;
 // Só consulta a sessão quando o navegador já tem o cookie da administração.
 if (isset($_COOKIE['iejn_blog_session'])) {try {if (admin()) return false;} catch (Throwable) {}}
 return true;
}

function metrics_visitor(): string {
 $key=(string)(config()['installation_key'] ?? '');
 $day=(new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
 return hash('sha256',$day.'|'.$key.'|'.($_SERVER['REMOTE_ADDR'] ?? '').'|'.($_SERVER['HTTP_USER_AGENT'] ?? ''));
}

function metrics_today(): string {
 return (new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
}

/** Conta uma visualização de página (post_id vazio = página inicial do blog). */
function metrics_record_view(string $postId=''): void {
 if (!metrics_should_count()) return;
 $postId=substr($postId,0,64);$visitor=metrics_visitor();$day=metrics_today();
 metrics_write(function() use ($postId,$visitor,$day): void {
  db()->prepare('INSERT INTO iejn_metrics_daily (day,post_id,views) VALUES (?,?,1) ON DUPLICATE KEY UPDATE views=views+1')->execute([$day,$postId]);
  db()->prepare('INSERT IGNORE INTO iejn_metrics_visitors (day,visitor) VALUES (?,?)')->execute([$day,$visitor]);
  db()->prepare('INSERT INTO iejn_metrics_presence (visitor,post_id,last_seen) VALUES (?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE post_id=VALUES(post_id),last_seen=VALUES(last_seen)')->execute([$visitor,$postId]);
 });
}

/** Sinal de presença enviado pelo metrics.js enquanto a aba está visível. Não soma visualização. */
function metrics_ping(): never {
 http_response_code(204);header('Cache-Control: no-store');
 if (metrics_should_count()) {
  $postId=is_string($_POST['post'] ?? null) ? substr($_POST['post'],0,64) : '';
  if (!preg_match('/^[A-Za-z0-9_-]*$/D',$postId)) $postId='';
  $visitor=metrics_visitor();
  metrics_write(function() use ($visitor,$postId): void {
   db()->prepare('INSERT INTO iejn_metrics_presence (visitor,post_id,last_seen) VALUES (?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE post_id=VALUES(post_id),last_seen=VALUES(last_seen)')->execute([$visitor,$postId]);
   // Limpeza leve e ocasional: presença de mais de 1 dia e visitantes de mais de 90 dias.
   if (random_int(1,50)===1) {
    db()->exec('DELETE FROM iejn_metrics_presence WHERE last_seen < UTC_TIMESTAMP() - INTERVAL 1 DAY');
    db()->exec('DELETE FROM iejn_metrics_visitors WHERE day < CURRENT_DATE - INTERVAL '.METRICS_VISITOR_DAYS.' DAY');
   }
  });
 }
 exit;
}

/** Acrescenta o script de presença ao HTML de páginas públicas. */
function metrics_attach(string $html,string $postId=''): string {
 $tag='<script src="'.e(public_path('/metrics.js?v=1')).'" data-post="'.e($postId).'" defer></script>';
 $at=strrpos($html,'</body>');
 return $at===false ? $html.$tag : substr($html,0,$at).$tag.substr($html,$at);
}
