<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/tenant-write-lock.php';
require __DIR__.'/../private/client-merge.php';
require __DIR__.'/../private/merge-pilot.php';
try{
    $action=$argv[1]??'status';
    if($action==='status'){
        foreach(rows(central(),'SELECT * FROM empresas ORDER BY id') as $e){
            $d=tenant($e);
            echo $e['slug'].' | tabela: '.(merge_ready($d)?'SIM':'NAO').' | habilitada: '.(merge_pilot($e)?'SIM':'NAO').PHP_EOL;
        }
        exit(0);
    }
    if(!in_array($action,['prepare','enable','disable'],true))throw new InvalidArgumentException('Uso: status | prepare SLUG | enable SLUG --confirm=SLUG | disable SLUG');
    $e=one(central(),'SELECT * FROM empresas WHERE slug=?',[$argv[2]??'']);
    if(!$e||$e['db_name']===config()['database'])throw new InvalidArgumentException('Empresa inválida.');
    $marker=merge_marker($e);
    if($marker===null)throw new RuntimeException('Identificação inválida.');
    $d=tenant($e);$key=tenant_write_lock($d,5);
    try{
        if($action==='prepare'){
            merge_schema($d);
            if(!merge_ready($d))throw new RuntimeException('Tabela indisponível.');
            echo 'Tabela preparada: '.$e['slug'].'. Habilitação não alterada.'.PHP_EOL;
        }elseif($action==='enable'){
            if(($argv[3]??'')!=='--confirm='.$e['slug'])throw new InvalidArgumentException('Confirme explicitamente a empresa com --confirm=SLUG.');
            if(!$e['ativo']||!merge_ready($d))throw new InvalidArgumentException('Empresa inativa ou tabela não preparada.');
            if(trim((string)file_get_contents(__DIR__.'/../VERSION'))!=='1.0.0-rc.5.1')throw new InvalidArgumentException('Instale primeiro a RC.5.1.');
            umask(0077);
            if(!is_file($marker)&&!touch($marker))throw new RuntimeException('Falha ao criar marcador.');
            if(!chmod($marker,0600))throw new RuntimeException('Falha ao proteger marcador.');
            echo 'Unificação habilitada: '.$e['slug'].PHP_EOL;
        }else{
            if(merge_ready($d)&&one($d,'SELECT id FROM cliente_unificacoes WHERE revertido IS NULL LIMIT 1'))throw new InvalidArgumentException('Há unificações ativas; desabilitação bloquearia a reversão. Revise o histórico antes.');
            if(is_file($marker)&&!unlink($marker))throw new RuntimeException('Não foi possível desabilitar.');
            $old=__DIR__.'/../private/merge-pilot.enabled';
            if($e['slug']==='demo-segura'&&is_file($old)&&!unlink($old))throw new RuntimeException('Não foi possível desabilitar piloto antigo.');
            echo 'Unificação desabilitada: '.$e['slug'].PHP_EOL;
        }
    }finally{tenant_write_unlock($d,$key);}
}catch(Throwable $ex){fwrite(STDERR,'FALHA: '.$ex->getMessage().PHP_EOL);exit(1);}
