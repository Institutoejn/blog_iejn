<?php
declare(strict_types=1);
// Execute SOMENTE por SSH: php recuperar-senha.php /caminho/absoluto/do/site
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
$root=$argv[1] ?? __DIR__.'/site';
require rtrim($root,'/').'/.private/bootstrap.php';
fwrite(STDOUT,"Cole a nova senha e pressione Enter (a entrada não é exibida pelo script).\n");
// Use redirecionamento seguro de stdin no SSH, com `read -s`, conforme o guia.
$password=rtrim((string)fgets(STDIN),"\r\n");
if(strlen($password)<12 || strlen($password)>72){fwrite(STDERR,"Use entre 12 e 72 bytes.\n");exit(1);}
$q=db()->prepare('UPDATE iejn_users SET password_hash=?,auth_version=? WHERE id=1');
$q->execute([password_hash($password,PASSWORD_DEFAULT),bin2hex(random_bytes(32))]);
if($q->rowCount()!==1){fwrite(STDERR,"Conta não encontrada.\n");exit(1);}
echo "Senha redefinida. As sessões anteriores foram revogadas.\n";
