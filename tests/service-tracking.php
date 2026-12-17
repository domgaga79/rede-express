<?php
declare(strict_types=1);
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/commercial.php';
require __DIR__.'/../private/service-tracking.php';
function h(mixed $x):string{return htmlspecialchars((string)$x,ENT_QUOTES,'UTF-8');}
function tr_ok(bool $v,string $m):void{if(!$v)throw new RuntimeException($m);}
$s=tracking_source(['inicio'=>'2026-12-01','fim'=>'2026-12-31'],'2026-12-17');
tr_ok($s['params']===['2026-12-01 00:00:00','2026-12-31 23:59:59','2026-12-17','2026-12-17']&&substr_count($s['sql'],'?')===4,'Parâmetros fora de ordem');
tr_ok(str_contains($s['sql'],"status IN ('Aprovado','Concluído')")&&str_contains($s['sql'],"i.status<>'Cancelada'"),'Escopo incorreto');
foreach([[['inicio'=>'2026-02-30'],'2026-12-17'],[['inicio'=>'2026-12-20','fim'=>'2026-12-18'],'2026-12-17'],[[],'2026-02-30']] as [$g,$today]){
    try{tracking_source($g,$today);throw new LogicException('Data inválida aceita');}catch(InvalidArgumentException){}
}
$r=tracking_metrics(['total'=>4,'agenda'=>3,'concluidas'=>2,'consumo'=>1,'recebiveis'=>2,'garantias'=>0]);
tr_ok($r['etapas']['agenda']['pct']===75.0&&$r['etapas']['consumo']['pct']===25.0&&$r['etapas']['garantias']['pct']===0.0,'Taxas erradas');
$html=tracking_html($r);
tr_ok(str_contains($html,'data-tracking-total="4"')&&str_contains($html,'data-tracking="agenda"')&&str_contains($html,'75,0%'),'Indicador ausente');
$empty=tracking_metrics([]);
tr_ok($empty['etapas']['agenda']['pct']===null&&str_contains(tracking_html($empty),'Nenhum serviço elegível')&&!str_contains(tracking_html($empty),'0,0%'),'Estado vazio deve ser N/D');
echo "OK: períodos, escopo, etapas independentes, denominador comum, percentuais e ausência de serviços.\n";
