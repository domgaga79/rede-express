<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/tenant-write-lock.php';
require __DIR__.'/../private/consumption-pilot.php';
try{
    if(($argv[1]??'')!=='demo-segura')throw new RuntimeException('Somente demo-segura.');
    $e=one(central(),'SELECT * FROM empresas WHERE slug=?',['demo-segura']);
    if(!consumption_company($e))throw new RuntimeException('Banco não permitido.');
    $d=tenant($e);$key=tenant_write_lock($d);
    try{schema($d,'warranty-schema');}finally{tenant_write_unlock($d,$key);}
    echo "OK: tabela de garantias integradas preparadas na demonstração.\n";
}catch(Throwable $e){fwrite(STDERR,"FALHA: ".$e->getMessage().PHP_EOL);exit(1);}
