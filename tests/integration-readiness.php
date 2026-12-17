<?php
declare(strict_types=1);
require __DIR__.'/../private/integration-readiness.php';
function rd_check(bool $ok,string $msg):void{if(!$ok)throw new LogicException($msg);}
foreach(['bacuri'=>'bacuridi_rede_demo_a','demo-segura'=>'bacuridi_rede_demo_b','redeecia'=>'bacuridi_rede_cliente01'] as $slug=>$name){
    $e=['id'=>1,'slug'=>$slug,'db_name'=>$name,'ativo'=>1];
    rd_check(readiness_identity($e),'Identidade conhecida');
    rd_check(!readiness_identity(array_replace($e,['db_name'=>'bacuridi_rede_core'])),'Banco central bloqueado');
    rd_check(integration_scope($e)===($slug==='demo-segura'),'Escopo inalterado');
}
rd_check(!readiness_identity(null)&&!readiness_identity(['id'=>1,'slug'=>'outro','db_name'=>'bacuridi_rede_demo_b']),'Identidade desconhecida');
$m=[];
foreach(readiness_spec() as $t=>$s){
    $fk=[];foreach($s['fk'] as $col=>$ref)$fk[$col]=[$ref];
    $m[$t]=['engine'=>'InnoDB','columns'=>$s['columns'],'primary'=>['id'],'unique'=>$s['unique'],'fk'=>$fk];
}
$r=readiness_assess($m);
rd_check($r['compatible']&&$r['summary']['base']===['ok'=>12,'total'=>12]&&$r['summary']['integration']===['ok'=>5,'total'=>5],'Estrutura completa');
$r=readiness_assess([]);
rd_check(!$r['compatible']&&$r['summary']['base']['ok']===0&&$r['summary']['integration']['ok']===0,'Estrutura ausente');
unset($m['instalacao_garantias'],$m['orcamento_recebiveis']['unique'],$m['instalacao_consumo_itens']['fk']);
$m['clientes']['engine']='MyISAM';$m['financeiro']['columns']=['id'];$m['garantias']['primary']=[];
$r=readiness_assess($m);
rd_check(!$r['compatible']&&$r['summary']['base']['ok']===9&&$r['summary']['integration']['ok']===2,'Pendências detectadas');
echo "OK: identidade, isolamento do piloto, tabelas, colunas, engine, chaves e vínculos.\n";
