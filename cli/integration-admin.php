<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/tenant-write-lock.php';
require __DIR__.'/../private/integration-control.php';
try{
    $a=$argv[1]??'status';$db=central();
    if($a==='prepare'){
        if(count($argv)!==2)throw new InvalidArgumentException('Uso: prepare');
        schema($db,'integration-control-schema');
        echo "OK: controle central preparado. Nenhuma empresa habilitada automaticamente.\n";exit(0);
    }
    if($a==='status'){
        foreach(rows($db,'SELECT * FROM empresas ORDER BY id') as $e){
            $scope=integration_scope($e);
            $state=integration_control_state($db,$e);
            $ready=$scope?integration_ready(tenant($e),$e):false;
            echo $e['slug'].' | escopo: '.($scope?($e['slug']==='demo-segura'?'PILOTO':'CONTROLADO'):'BLOQUEADO').' | tabelas: '.($scope?($ready?'SIM':'INCOMPLETAS'):'N/A').' | habilitada: '.(integration_policy($e,$state)?'SIM':'NAO').PHP_EOL;
        }exit(0);
    }
    if($a==='history'){
        foreach(rows($db,'SELECT id,slug,anterior,nova,operador,criado FROM empresa_integracoes_auditoria ORDER BY id DESC LIMIT 50') as $r)
            echo $r['id'].' | '.$r['slug'].' | '.$r['anterior'].' -> '.$r['nova'].' | '.$r['operador'].' | '.$r['criado'].PHP_EOL;
        exit(0);
    }
    if(!in_array($a,['enable','disable'],true)||count($argv)!==4||($argv[3]??'')!=='--confirm='.($argv[2]??''))throw new InvalidArgumentException('Uso: status | prepare | history | enable SLUG --confirm=SLUG | disable SLUG --confirm=SLUG');
    $e=one($db,'SELECT * FROM empresas WHERE slug=?',[$argv[2]]);
    if(!integration_scope($e)||$e['slug']!==$argv[2]||$e['db_name']===config()['database'])throw new InvalidArgumentException('Empresa fora do escopo de liberação controlada.');
    $d=tenant($e);$key=tenant_write_lock($d,5);
    try{
        $ready=$a==='enable'?integration_ready($d,$e):false;
        $actor='CLI uid '.(function_exists('posix_geteuid')?(string)posix_geteuid():'indisponível');
        $changed=integration_set($db,$e,$a==='enable',$ready,$actor);
        echo $e['slug'].' | integrações '.($a==='enable'?'habilitadas':'desabilitadas').' | '.($changed?'mudança auditada':'sem mudança').PHP_EOL;
    }finally{tenant_write_unlock($d,$key);}
}catch(Throwable $ex){fwrite(STDERR,'FALHA: '.$ex->getMessage().PHP_EOL);exit(1);}
