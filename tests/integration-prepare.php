<?php
declare(strict_types=1);
require __DIR__.'/../private/integration-prepare.php';
function ip_ok(bool $v,string $msg):void{if(!$v)throw new LogicException($msg);}
$m=[];
foreach(readiness_spec() as $t=>$s){
    if($s['group']!=='base')continue;
    $fk=[];foreach($s['fk'] as $col=>$ref)$fk[$col]=[$ref];
    $m[$t]=['engine'=>'InnoDB','columns'=>$s['columns'],'primary'=>['id'],'unique'=>[],'fk'=>$fk];
}
$p=prepare_integration_plan($m);
ip_ok(count($p['missing'])===5&&!$p['blocked'],'Plano inicial');
ip_ok(array_keys(prepare_integration_sql())===$p['missing'],'DDL restrito às cinco tabelas');
$m['clientes']['engine']='MyISAM';$m['instalacao_consumos']=['engine'=>'InnoDB','columns'=>['id'],'primary'=>['id']];
$p=prepare_integration_plan($m);
ip_ok(count($p['blocked'])===2&&count($p['missing'])===4,'Estrutura parcial incompatível bloqueada');
try{prepare_integration_backup('../invalido',[]);throw new LogicException('Caminho inseguro aceito.');}catch(InvalidArgumentException){}
echo "OK: plano estrutural, cinco DDL permitidos, bloqueio de divergências e identificador de backup.\n";
