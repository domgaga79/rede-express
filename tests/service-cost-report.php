<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/receivable-pilot.php';
require __DIR__.'/../private/service-cost-report.php';
function sc_ok(bool $v,string $msg):void{if(!$v)throw new RuntimeException($msg);}
try{
    $today='2026-12-17';
    $q=['status'=>'Concluído','total'=>'270.00','bruto'=>'300.00'];
    $b=['total'=>'300.00','modalidade'=>'cartao'];
    $i=['status'=>'Concluída','data'=>$today,'consumo_id'=>1,'itens'=>2,'custo'=>'100.25','manuais'=>0,'sem_custo'=>0,'divergencias'=>0];
    $m=service_cost_metrics($q,$b,[$i],$today);
    sc_ok($m['margem']===199.75&&$m['custo']===100.25&&$m['referencia']===300.0&&!$m['referencia_alterada'],'Margem registrada incorreta.');
    $m=service_cost_metrics($q,null,[$i],$today);
    sc_ok($m['margem']===169.75&&$m['referencia']===270.0,'Referência à vista incorreta.');
    $m=service_cost_metrics($q,$b,[$i,array_replace($i,['status'=>'Cancelada','custo'=>10])],$today);
    sc_ok($m['margem']===189.75,'Consumo em instalação cancelada omitido.');
    foreach([['status'=>'Agendada'],['data'=>'2026-12-18'],['consumo_id'=>null],['itens'=>0],['manuais'=>1],['sem_custo'=>1],['divergencias'=>1],['status'=>'Cancelada']] as $change)
        sc_ok(service_cost_metrics($q,$b,[array_replace($i,$change)],$today)['margem']===null,'Dados incompletos tratados como margem.');
    sc_ok(service_cost_metrics($q,$b,[],$today)['margem']===null,'Margem sem instalação.');
    sc_ok(service_cost_metrics(array_replace($q,['status'=>'Rascunho']),$b,[$i],$today)['margem']===null,'Margem de rascunho.');
    sc_ok(service_cost_metrics(array_replace($q,['bruto'=>500]),$b,[$i],$today)['referencia_alterada'],'Alteração da referência não detectada.');
    sc_ok(service_cost_metrics($q,$b,[array_replace($i,['custo'=>310])],$today)['margem']===-10.0,'Margem negativa omitida.');
    echo "OK: custos históricos, referência comercial, margem parcial, N/D e instalações canceladas.\n";
}catch(Throwable $e){fwrite(STDERR,"FALHA: ".$e->getMessage().PHP_EOL);exit(1);}
