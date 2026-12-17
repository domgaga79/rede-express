<?php
declare(strict_types=1);
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/commercial.php';
require __DIR__.'/../private/financial-report.php';
function fin_check(bool $ok):void{if(!$ok)throw new RuntimeException('Falha na validação financeira.');}
$p=commercial_period(['inicio'=>'2026-12-01','fim'=>'2026-12-31']);
fin_check(financial_range($p,'pago_em')===[' AND pago_em>=? AND pago_em<=?',['2026-12-01','2026-12-31']]);
fin_check(financial_range($p,'vencimento')===[' AND vencimento>=? AND vencimento<=?',['2026-12-01','2026-12-31']]);
fin_check(financial_range(commercial_period([]),'vencimento')===['',[]]);
fin_check(financial_range(commercial_period(['inicio'=>'2026-02-30']),'pago_em')===[' AND 1=0',[]]);
fin_check(financial_horizons('2026-12-17')===['2026-12-24','2027-01-01','2027-01-16']);
try{financial_range($p,'invalida');throw new RuntimeException('Coluna indevida aceita.');}catch(InvalidArgumentException){}
echo "OK: filtros financeiros, datas de referência e horizontes de vencimento.\n";
