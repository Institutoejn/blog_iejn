<?php
declare(strict_types=1);
function login_limited(string $email): bool {
 $now=time();$ip=$_SERVER['REMOTE_ADDR'] ?? 'unknown';$blocked=false;
 foreach(['ip:'.$ip,'email:'.$email] as $subject) {
  $key=hash('sha256',$subject);
  $q=db()->prepare('INSERT INTO iejn_login_attempts (attempt_key,attempts,window_start) VALUES (?,1,?) ON DUPLICATE KEY UPDATE attempts=IF(window_start < ?,1,attempts+1), window_start=IF(window_start < ?,?,window_start)');
  $q->execute([$key,$now,$now-900,$now-900,$now]);
  $q=db()->prepare('SELECT attempts FROM iejn_login_attempts WHERE attempt_key=?');$q->execute([$key]);
  if ((int)$q->fetchColumn()>5) $blocked=true;
 }
 if (random_int(1,20)===1) { $q=db()->prepare('DELETE FROM iejn_login_attempts WHERE window_start<?');$q->execute([$now-86400]); }
 return $blocked;
}
// Login certo zera a contagem: só erros seguidos bloqueiam (antes, entrar 6 vezes em 15 min travava a conta).
function login_reset(string $email): void {
 $q=db()->prepare('DELETE FROM iejn_login_attempts WHERE attempt_key IN (?,?)');
 $q->execute([hash('sha256','ip:'.($_SERVER['REMOTE_ADDR'] ?? 'unknown')),hash('sha256','email:'.$email)]);
}
function login_page(): string {
 if (admin()) redirect('/blog/criar/');
 $error='';$email='';
 if ($_SERVER['REQUEST_METHOD']==='POST') {
  $email=mb_strtolower(input('email',190));$password=password_input('senha');
  if (!csrf_valid()) {$error='A sessão expirou. Tente novamente.';http_response_code(403);}
  elseif (login_limited($email)) {$error='Muitas tentativas. Aguarde 15 minutos para tentar novamente.';http_response_code(429);header('Retry-After: 900');}
  else {
   $q=db()->prepare('SELECT * FROM iejn_users WHERE email=?');$q->execute([$email]);$user=$q->fetch();
   // Custo equivalente mesmo quando o e-mail não existe.
   $hash=$user['password_hash'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
   $valid=password_verify($password,$hash) && strlen($password)<=72;
   if ($user && $valid) {
    login_reset($email);session_regenerate_id(true);$_SESSION['admin_id']=(int)$user['id'];$_SESSION['auth_version']=$user['auth_version'];$_SESSION['csrf']=bin2hex(random_bytes(32));
    if (password_needs_rehash($hash,PASSWORD_DEFAULT)) {$update=db()->prepare('UPDATE iejn_users SET password_hash=? WHERE id=?');$update->execute([password_hash($password,PASSWORD_DEFAULT),$user['id']]);}
    redirect('/blog/criar/');
   }
   $error='E-mail ou senha incorretos.';http_response_code(401);
  }
 }
 $form='<form class="create-form" method="post" action="/entrar/">'.csrf_input().'<div class="field"><label for="email">E-mail</label><input id="email" name="email" type="email" required maxlength="190" autocomplete="username" value="'.e($email).'"></div><div class="field"><label for="senha">Senha</label><input id="senha" name="senha" type="password" required maxlength="256" autocomplete="current-password"></div><button class="donate form-submit" type="submit">ENTRAR PARA PUBLICAR</button></form>';
 return auth_page('Acesso da administração','Entre com o e-mail e a senha cadastrados para o blog.',$form,$error);
}
function install_page(): string {
 if (installed()) {http_response_code(410);return auth_page('Instalação concluída','O blog já foi instalado.','<a class="donate" href="/entrar/">ENTRAR PARA PUBLICAR</a>');}
 $c=config();$error='';
 $key=$c['installation_key'] ?? '';
 if (!is_string($key) || strlen($key)<32 || str_contains($key,'SUBSTITUA')) {
  http_response_code(503);return auth_page('Configure a instalação','Defina uma chave aleatória de pelo menos 32 caracteres no arquivo de configuração.','');
 }
 if ($_SERVER['REQUEST_METHOD']==='POST') {
  $email=mb_strtolower(input('email',190));$password=password_input('senha');
  if (!csrf_valid()) {$error='A sessão expirou. Tente novamente.';http_response_code(403);}
  elseif (!hash_equals($key,input('chave',256))) {$error='Chave de instalação inválida.';http_response_code(403);}
  elseif (!filter_var($email,FILTER_VALIDATE_EMAIL) || mb_strlen($email)>190) {$error='Informe um e-mail válido.';http_response_code(422);}
  elseif (strlen($password)<12 || strlen($password)>72) {$error='Use uma senha entre 12 e 72 bytes (caracteres com acento ocupam mais de um byte).';http_response_code(422);}
  elseif ($password!==password_input('confirmar')) {$error='As senhas precisam ser iguais.';http_response_code(422);}
  else {
   init_schema();$pdo=db();$pdo->beginTransaction();
   try {
    $version=bin2hex(random_bytes(32));
    $q=$pdo->prepare('INSERT INTO iejn_users (id,email,password_hash,auth_version) VALUES (1,?,?,?)');
    $q->execute([$email,password_hash($password,PASSWORD_DEFAULT),$version]);seed_posts($pdo);$pdo->commit();
    session_regenerate_id(true);$_SESSION['admin_id']=1;$_SESSION['auth_version']=$version;$_SESSION['csrf']=bin2hex(random_bytes(32));
    redirect('/blog/criar/');
   } catch(Throwable $ex) {$pdo->rollBack();throw $ex;}
  }
 }
 $form='<form class="create-form" method="post" action="/instalar/">'.csrf_input().'<div class="field"><label for="chave">Chave de instalação</label><input id="chave" name="chave" type="password" required maxlength="256" autocomplete="off"></div><div class="field"><label for="email">E-mail da administração</label><input id="email" name="email" type="email" value="escolajovensdenegocios.oficial@gmail.com" required maxlength="190" autocomplete="username"></div><div class="field"><label for="senha">Crie sua senha</label><input id="senha" name="senha" type="password" minlength="12" maxlength="72" required autocomplete="new-password"><small>Use uma senha exclusiva, com pelo menos 12 caracteres.</small></div><div class="field"><label for="confirmar">Confirme sua senha</label><input id="confirmar" name="confirmar" type="password" minlength="12" maxlength="72" required autocomplete="new-password"></div><p>Serão importados os 10 artigos originais e criada sua conta administrativa. Esta instalação só pode ser concluída uma vez.</p><button class="donate form-submit" type="submit">INSTALAR O BLOG</button></form>';
 return auth_page('Instalar o blog IEJN','Cadastre o acesso próprio para administrar suas publicações.',$form,$error);
}
