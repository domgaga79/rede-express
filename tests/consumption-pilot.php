<?php
declare(strict_types=1);
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/schedule-pilot.php';
require __DIR__.'/../private/consumption-pilot.php';
function cons_check(bool $ok):void{if(!$ok)throw new RuntimeException('Falha na validação do consumo.');}
function cons_reject(callable $f):void{try{$f();throw new LogicException('Entrada inválida aceita.');}catch(InvalidArgumentException){}}
cons_check(consumption_company(['slug'=>'demo-segura','db_name'=>'bacuridi_rede_demo_b']));
cons_check(!consumption_company(['slug'=>'redeecia','db_name'=>'bacuridi_rede_cliente01']));
foreach(['0,001'=>'0.001','1.2'=>'1.200','1000000'=>'1000000.000'] as $in=>$expected)cons_check(consumption_quantity((string)$in)===$expected);
foreach(['0','0.000','-1','1e3','1.0001','1000000.001','01','1.000,00',[]] as $v)cons_reject(fn()=>consumption_quantity($v));
$g=['confirmacao'=>'1','fingerprint'=>str_repeat('a',64),'quantidade'=>[2=>'3.2',1=>'1',3=>'']];
cons_check(consumption_payload($g)['items']===[1=>'1.000',2=>'3.200']);
foreach([['confirmacao'=>''],['quantidade'=>[]],['quantidade'=>[1=>'0']],['quantidade'=>['x'=>'1']],['fingerprint'=>'x']] as $bad)cons_reject(fn()=>consumption_payload(array_replace($g,$bad)));
cons_check(consumption_eligible(['status'=>'Concluída','data'=>'2026-12-17'],'2026-12-17'));
cons_check(!consumption_eligible(['status'=>'Agendada','data'=>'2026-12-17'],'2026-12-17'));
cons_check(!consumption_eligible(['status'=>'Em execução','data'=>'2026-12-18'],'2026-12-17'));
echo "OK: piloto, quantidades decimais, seleção, confirmação e situação da instalação.\n";

cons_check(consumption_company(['slug'=>'bacuri','db_name'=>'bacuridi_rede_demo_a','integracoes_enabled'=>false]));
cons_check(!consumption_company(['slug'=>'bacuri','db_name'=>'bacuridi_rede_demo_b']));
echo "OK: proteção manual permanece ativa na Bacuri mesmo desabilitada.\n";
