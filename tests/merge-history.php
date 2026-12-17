<?php
declare(strict_types=1);
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/merge-review.php';
require __DIR__.'/../private/merge-pilot.php';
$f=merge_history_filters(['status'=>'revertida','cliente'=>'37','inicio'=>'2026-12-17','fim'=>'2026-12-18']);
if($f['params']!==[37,37,'2026-12-17 00:00:00','2026-12-18 23:59:59']||!str_contains($f['sql'],'revertido IS NOT NULL'))throw new RuntimeException('Filtro inválido.');
$f=merge_history_filters(['status'=>'1=1','cliente'=>'1 OR 1=1','inicio'=>'2026-02-30','fim'=>[]]);
if($f['sql']!==''||$f['params']!==[])throw new RuntimeException('Entrada inválida aceita.');
if(merge_date_br('2026-12-17 08:51:09')!=='17/12/2026 08:51:09')throw new RuntimeException('Data inválida.');
echo "OK: filtros de auditoria e data brasileira.\n";
