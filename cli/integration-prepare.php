<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/tenant-write-lock.php';
require __DIR__.'/../private/integration-prepare.php';
try{
    $mode=$argv[1]??'';$slug=$argv[2]??'';
    if(!in_array($mode,['plan','apply'],true)||($mode==='plan'&&count($argv)!==3)||($mode==='apply'&&(count($argv)!==5||$argv[3]!=='--confirm='.$slug||!str_starts_with($argv[4],'--backup='))))throw new InvalidArgumentException('Uso: plan SLUG | apply SLUG --confirm=SLUG --backup=ID');
    $db=central();$e=prepare_integration_company($db,$slug);$d=tenant($e);
    if($mode==='plan'){
        $p=prepare_integration_snapshot($d,$e['db_name']);
        echo 'Empresa: '.$slug.PHP_EOL;
        foreach($p['missing'] as $t)echo 'CRIAR: '.$t.PHP_EOL;
        foreach($p['blocked'] as $b)echo 'BLOQUEIO: '.$b.PHP_EOL;
        echo "Plano somente leitura. Integrações permanecem bloqueadas.\n";
        exit($p['blocked']?1:0);
    }
    $key=tenant_write_lock($d,5);
    try{
        $current=prepare_integration_company($db,$slug);
        if((int)$current['id']!==(int)$e['id']||$current['db_name']!==$e['db_name']||$current['db_user']!==$e['db_user']||$current['db_secret']!==$e['db_secret'])throw new InvalidArgumentException('Identidade alterada durante a preparação.');
        prepare_integration_backup(substr($argv[4],9),[config()['database'],$e['db_name']]);
        $created=prepare_integration_apply($d,$e['db_name']);
        foreach($created as $t)echo 'CRIADA: '.$t.PHP_EOL;
        if(!$created)echo "Nenhuma tabela nova necessária.\n";
        echo "OK: estrutura preparada; nenhuma integração habilitada.\n";
    }finally{tenant_write_unlock($d,$key);}
}catch(InvalidArgumentException $ex){fwrite(STDERR,'FALHA: '.$ex->getMessage().PHP_EOL);exit(1);}
catch(Throwable $ex){fwrite(STDERR,"Preparação interrompida. Execute o diagnóstico; DDL pode ter sido parcialmente aplicado. Nenhuma tabela será removida automaticamente.\n");exit(1);}
