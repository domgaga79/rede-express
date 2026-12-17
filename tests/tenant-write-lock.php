<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/tenant-write-lock.php';
try{
    $e=one(central(),'SELECT * FROM empresas WHERE slug=?',['demo-segura']);
    if(!$e)throw new RuntimeException('Empresa demonstrativa inexistente.');
    $a=tenant($e);$b=tenant($e);
    $key=tenant_write_lock($a,0);
    try{
        try{
            $other=tenant_write_lock($b,0);
            tenant_write_unlock($b,$other);
            throw new LogicException('Duas conexões obtiveram a mesma trava.');
        }catch(InvalidArgumentException){}
        $owner=one($a,'SELECT IS_USED_LOCK(?) AS owner, CONNECTION_ID() AS current_id',[$key]);
        if((string)$owner['owner']!==(string)$owner['current_id'])throw new RuntimeException('Proprietário incorreto.');
    }finally{tenant_write_unlock($a,$key);}
    $other=tenant_write_lock($b,0);
    tenant_write_unlock($b,$other);
    if((int)one($b,'SELECT IS_FREE_LOCK(?) AS free',[$key])['free']!==1)throw new RuntimeException('Trava não liberada.');
    echo "OK: exclusão mútua entre conexões e liberação da trava.\n";
}catch(Throwable $e){fwrite(STDERR,'FALHA: '.$e->getMessage().PHP_EOL);exit(1);}
