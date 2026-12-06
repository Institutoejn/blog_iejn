<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
ini_set('display_errors','0');ini_set('log_errors','1');
require __DIR__.'/../bootstrap.php';require __DIR__.'/../blocks.php';require __DIR__.'/../editorial.php';require __DIR__.'/../views.php';require __DIR__.'/../readers.php';
try{
    if(in_array('--maintenance',$argv,true)){r_retention();echo "Manutenção concluída.\n";}
    else{echo json_encode(r_worker(30),JSON_THROW_ON_ERROR)."\n";}
}catch(Throwable $e){fwrite(STDERR,'BLOG EJN: falha no processamento ('.get_class($e)."). Confira a configuração e o banco; nenhum segredo foi registrado.\n");exit(1);}
