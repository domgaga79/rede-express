<?php
declare(strict_types=1);
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/schedule-pilot.php';
require __DIR__.'/../private/warranty-pilot.php';
function wt_ok(bool $v):void{if(!$v)throw new RuntimeException('Falha na validação de garantia.');}
function wt_deny(callable $f):void{try{$f();throw new LogicException('Entrada inválida aceita.');}catch(InvalidArgumentException){}}
$today='2026-12-17';$i=['id'=>1,'status'=>'Concluída','data'=>'2026-12-16'];
wt_ok(warranty_eligible($i,$today));
foreach(['Agendada','Em execução','Cancelada'] as $s)wt_ok(!warranty_eligible(array_replace($i,['status'=>$s]),$today));
wt_ok(!warranty_eligible(array_replace($i,['data'=>'2026-12-18']),$today));
wt_ok(!warranty_eligible(array_replace($i,['data'=>'2026-02-30']),$today));
foreach(['2026-12-16','2026-02-30',[],null] as $bad)wt_deny(fn()=>warranty_validity($bad,$today));
wt_ok(warranty_validity('2027-12-17',$today)==='2027-12-17');
wt_ok(warranty_validity($today,$today)===$today);
$fp=warranty_fingerprint($i,'2027-12-17');
wt_ok(strlen($fp)===64&&$fp===warranty_fingerprint($i,'2027-12-17')&&$fp!==warranty_fingerprint($i,'2027-12-18')&&$fp!==warranty_fingerprint(array_replace($i,['id'=>2]),'2027-12-17'));
echo "OK: instalação concluída, validade explícita, datas inválidas e integridade da prévia.\n";
