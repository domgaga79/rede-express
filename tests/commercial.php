<?php
declare(strict_types=1);
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/commercial.php';
function check_commercial(bool $ok):void{if(!$ok)throw new RuntimeException('Falha na validação comercial.');}
$p=commercial_period(['inicio'=>'2026-01-01','fim'=>'2026-12-31']);
check_commercial($p['params']===['2026-01-01 00:00:00','2026-12-31 23:59:59']);
check_commercial(commercial_period([])['sql']==='');
check_commercial(commercial_period(['inicio'=>'2026-02-30'])['error']!=='');
check_commercial(commercial_period(['inicio'=>['x']])['error']!=='');
check_commercial(commercial_period(['inicio'=>'2026-12-01','fim'=>'2026-01-01'])['error']!=='');
$m=commercial_metrics(['n'=>2,'area'=>12,'bruto'=>1000,'liquido'=>900,'aprovados'=>1]);
check_commercial($m['ticket']==450.0&&$m['area_media']==6.0&&$m['desconto']===100.0&&$m['desconto_pct']==10.0&&$m['aprovacao']==50.0);
$m=commercial_metrics(['n'=>0,'area'=>0,'bruto'=>0,'liquido'=>0,'aprovados'=>0]);
foreach($m as $v)check_commercial($v===0.0);
echo "OK: períodos, datas inválidas, métricas comerciais e ausência de registros.\n";

$p=commercial_period(['inicio'=>'2026-03-01','fim'=>'2026-03-31']);
$prev=commercial_previous($p);
check_commercial($prev['inicio']==='2026-01-29'&&$prev['fim']==='2026-02-28');
check_commercial(commercial_previous(commercial_period([]))===null);
check_commercial(commercial_previous(commercial_period(['inicio'=>'2026-03-01','fim'=>'2026-03-01']))['inicio']==='2026-02-28');
echo "OK: comparação de intervalos equivalentes.\n";
