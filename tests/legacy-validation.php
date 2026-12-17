<?php
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/legacy-validation.php';

function expectRejected(array $c, float $value, float $area): void {
    try {
        legacy_validate($c, $value, $area);
    } catch (RuntimeException $e) {
        return;
    }
    throw new LogicException('Registro inválido aceito');
}
if (legacy_price(0, 45) !== 45.0 || legacy_price(60, 45) !== 60.0) {
    throw new LogicException('Preço geral ou individual incorreto');
}
$c = calc([['local'=>'Ambiente fictício','largura'=>2,'altura'=>3,'preco'=>legacy_price(0,50)]],10);
legacy_validate($c, 300, 6);
legacy_validate($c, 270, 6);
expectRejected($c, 999, 6);
expectRejected($c, 300, 60000);
expectRejected(['bruto'=>0,'total'=>0,'area'=>6],300,6);
expectRejected(['bruto'=>1000000000,'total'=>900000000,'area'=>6],300,6);
expectRejected($c,-1,6);
echo "OK: fallback de preço, descontos e bloqueio de divergências.\n";
