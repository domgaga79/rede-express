<?php
declare(strict_types=1);
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/schedule-pilot.php';
function sched_check(bool $v):void{if(!$v)throw new RuntimeException('Falha na validação de agendamento.');}
function sched_reject(callable $f):void{try{$f();throw new LogicException('Entrada inválida aceita.');}catch(InvalidArgumentException){}}
$e=['id'=>2,'slug'=>'demo-segura','db_name'=>'bacuridi_rede_demo_b','ativo'=>1,'integracoes_enabled'=>true];$u=['empresa_id'=>2,'perfil'=>'gestor'];
sched_check(schedule_pilot($e,$u));
sched_check(!schedule_pilot($e,array_replace($u,['perfil'=>'operador'])));
sched_check(!schedule_pilot($e,array_replace($u,['empresa_id'=>3])));
sched_check(!schedule_pilot(array_replace($e,['slug'=>'redeecia']),$u));
sched_check(!schedule_pilot(array_replace($e,['db_name'=>'bacuridi_rede_cliente01']),$u));
sched_check(schedule_id('42')===42);
foreach(['1abc','0','-1','2147483648',[],null] as $v)sched_reject(fn()=>schedule_id($v));
$g=['equipe'=>'4','data'=>'2026-12-18','horario'=>'09:30','confirmacao'=>'1','fingerprint'=>str_repeat('a',64)];
$p=schedule_payload($g,'2026-12-17');sched_check($p['equipe']===4&&$p['horario']==='09:30:00');
foreach([['data'=>'2026-12-16'],['data'=>'2026-02-30'],['horario'=>'24:00'],['horario'=>'09:60'],['confirmacao'=>''],['fingerprint'=>'bad'],['equipe'=>[]],['observacoes'=>str_repeat('x',2001)]] as $bad)sched_reject(fn()=>schedule_payload(array_replace($g,$bad),'2026-12-17'));
sched_check(!schedule_blocked([['status'=>'Cancelada']]));
sched_check(schedule_blocked([['status'=>'Cancelada'],['status'=>'Concluída']]));
sched_check(schedule_fingerprint(['id'=>1,'status'=>'Aprovado'])===schedule_fingerprint(['status'=>'Aprovado','id'=>1]));
sched_check(schedule_fingerprint(['id'=>1,'status'=>'Aprovado'])!==schedule_fingerprint(['id'=>1,'status'=>'Rascunho']));
echo "OK: restrição piloto, identificadores, data, horário, confirmação e duplicidade.\n";
