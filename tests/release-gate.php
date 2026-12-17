<?php
declare(strict_types=1);
require_once __DIR__.'/../private/release-audit.php';
require_once __DIR__.'/../private/integration-control.php';
require_once __DIR__.'/../private/merge-pilot.php';
require_once __DIR__.'/../private/release-gate.php';
function check(bool $ok,string $label):void{if(!$ok){fwrite(STDERR,"FALHA: $label\n");exit(1);}}
$r=['structure'=>['compatible'=>true],'summary'=>['checks'=>42,'integridade'=>0,'revisao'=>0],'checks'=>[]];
check(release_gate_audit('bacuri',$r)&&release_gate_audit('demo-segura',$r),'bases limpas');
check(!release_gate_audit('redeecia',$r)&&!release_gate_audit('outra',$r),'baseline fechado');
$r['summary']['revisao']=92;$r['checks']=['orcamento_calculo'=>['n'=>11],'item_calculo'=>['n'=>81]];
check(release_gate_audit('redeecia',$r),'revisão histórica');
check(!release_gate_audit('bacuri',$r),'outra empresa');
$r['checks']['item_calculo']['n']=82;check(!release_gate_audit('redeecia',$r),'divergência nova');
$r['checks']['item_calculo']['n']=81;$r['summary']['integridade']=1;
check(!release_gate_audit('redeecia',$r),'integridade bloqueada');
echo "OK: baseline fechado, status esperado e rejeição de novas ocorrências.\n";
