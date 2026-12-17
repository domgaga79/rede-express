<?php
declare(strict_types=1);
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/commercial.php';
require __DIR__.'/../private/operational-report.php';
function op_check(bool $ok):void{if(!$ok)throw new RuntimeException('Falha na validação operacional.');}
$p=operational_period([]);
op_check($p['sql']===''&&$p['params']===[]&&$p['equipe']===0);
$p=operational_period(['inicio'=>'2026-12-01','fim'=>'2026-12-31','equipe'=>'3']);
op_check($p['sql']===' WHERE i.data>=? AND i.data<=? AND i.equipe_id=?');
op_check($p['params']===['2026-12-01','2026-12-31',3]);
foreach([['inicio'=>'2026-02-30'],['inicio'=>'2026-12-31','fim'=>'2026-12-01'],['equipe'=>'1 OR 1=1'],['equipe'=>['1']],['equipe'=>'2147483648'],['equipe'=>'0']] as $g){
    $p=operational_period($g);op_check($p['error']!==''&&$p['sql']===' WHERE 1=0');
}
op_check(operational_dates('2026-12-29')===['2026-12-29','2027-01-05']);
try{operational_dates('2026-02-30');throw new RuntimeException('Data inválida aceita.');}catch(InvalidArgumentException $e){}
op_check(operational_metrics(['n'=>10,'canceladas'=>2,'outras'=>1,'concluidas'=>4])['conclusao']===400/7);
op_check(operational_metrics(['n'=>0,'canceladas'=>0,'outras'=>0,'concluidas'=>0])['conclusao']===null);
op_check(operational_metrics(['n'=>2,'canceladas'=>2,'outras'=>0,'concluidas'=>0])['conclusao']===null);
op_check(operational_percent(null)==='N/D');
echo "OK: filtros operacionais, equipes, horizontes, taxa de conclusão e ausência de registros.\n";
