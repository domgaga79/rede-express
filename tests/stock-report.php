<?php
declare(strict_types=1);
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/commercial.php';
require __DIR__.'/../private/stock-report.php';
function stock_check(bool $ok):void{if(!$ok)throw new RuntimeException('Falha na validação de estoque.');}
$p=stock_report_period([],'2026-12-17');
stock_check($p['sql']===' WHERE data<=?'&&$p['params']===['2026-12-17']);
$p=stock_report_period(['inicio'=>'2026-12-01','fim'=>'2026-12-31'],'2026-12-17');
stock_check($p['sql']===' WHERE data<=? AND data>=? AND data<=?'&&$p['params']===['2026-12-17','2026-12-01','2026-12-31']);
foreach([['inicio'=>'2026-02-30'],['inicio'=>'2026-12-31','fim'=>'2026-12-01'],['fim'=>['2026-12-01']]] as $g){
    $p=stock_report_period($g,'2026-12-17');stock_check($p['error']!==''&&$p['sql']===' WHERE 1=0');
}
try{stock_report_period([],'2026-02-30');throw new RuntimeException('Data inválida aceita.');}catch(InvalidArgumentException $e){}
stock_check(stock_report_status(-1,5)==='Negativo');
stock_check(stock_report_status(0,0)==='Zerado');
stock_check(stock_report_status(5,5)==='No mínimo ou abaixo');
stock_check(stock_report_status(6,5)==='Disponível');
stock_check(stock_report_status(0.001,0)==='Disponível');
$base=['movimentos'=>2,'futuros'=>0,'invalidos'=>0,'saidas'=>2];
$r=stock_report_metrics([
    $base+['saldo'=>-3,'minimo'=>5,'custo'=>4],
    $base+['saldo'=>0,'minimo'=>2,'custo'=>0],
    $base+['saldo'=>5,'minimo'=>5,'custo'=>10],
    array_replace($base,['saldo'=>10,'minimo'=>2,'custo'=>3,'futuros'=>1,'invalidos'=>2])
]);
stock_check($r['materiais']===4&&$r['reposicao']===3&&$r['negativos']===1&&$r['zerados']===1&&$r['minimo']===1&&$r['disponiveis']===1);
stock_check($r['valor']===80.0&&$r['consumo_estimado']===34.0&&$r['sem_custo']===1);
stock_check($r['movimentos']===8&&$r['futuros']===1&&$r['invalidos']===2);
$r=stock_report_metrics([]);stock_check($r['materiais']===0&&$r['valor']===0.0&&$r['reposicao']===0);
echo "OK: filtros de estoque, saldos, reposição, custo estimado e ausência de registros.\n";
