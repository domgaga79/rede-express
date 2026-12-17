<?php
declare(strict_types=1);
require __DIR__.'/../private/receivable-pilot.php';
require __DIR__.'/../private/service-flow.php';
function fl_ok(bool $v):void{if(!$v)throw new RuntimeException('Falha na consolidação do fluxo.');}
$q=['status'=>'Aprovado'];$m=['margem'=>289.0,'referencia_alterada'=>false];$today='2026-12-17';
$i=['status'=>'Concluída','data'=>$today,'consumo_id'=>1,'itens'=>1,'manuais'=>0,'divergencias'=>0,'garantia_integrada'=>true,'garantias'=>1,'validade'=>'2027-12-17'];
$b=['id'=>1];$s=flow_states($q,[$i],$b,false,$m,$today);fl_ok($s['integrado']&&$s['concluidas']===1&&$s['garantias']===1);
fl_ok(!flow_states($q,[],$b,false,$m,$today)['integrado']);
fl_ok(!flow_states($q,[$i],null,true,$m,$today)['integrado']);
fl_ok(flow_states($q,[$i],null,true,$m,$today)['recebiveis']==='Receitas manuais');
foreach([['status'=>'Agendada'],['data'=>'2026-12-18'],['consumo_id'=>null],['manuais'=>1],['divergencias'=>1],['itens'=>0],['garantia_integrada'=>false],['garantias'=>2],['status'=>'Cancelada']] as $change)
    fl_ok(!flow_states($q,[array_replace($i,$change)],$b,false,$m,$today)['integrado']);
fl_ok(!flow_states($q,[$i],$b,false,array_replace($m,['margem'=>null]),$today)['integrado']);
fl_ok(!flow_states($q,[$i],$b,false,array_replace($m,['referencia_alterada'=>true]),$today)['integrado']);
fl_ok(!flow_states(['status'=>'Rascunho'],[$i],$b,false,$m,$today)['integrado']);
$s=flow_states($q,[$i,array_replace($i,['status'=>'Cancelada'])],$b,false,$m,$today);fl_ok($s['integrado']&&$s['canceladas']===1);
$s=flow_states($q,[array_replace($i,['validade'=>'2026-12-16'])],$b,false,$m,$today);fl_ok($s['integrado']&&$s['vencidas']===1);
echo "OK: etapas independentes, dados manuais, pendências, cancelamentos, validade e consolidação do fluxo.\n";
