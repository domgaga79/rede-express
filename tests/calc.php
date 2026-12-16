<?php
require __DIR__.'/../private/bootstrap.php';
function check($a,$b){if($a!==$b)throw new Exception(var_export([$a,$b],true));}
$r=calc([['local'=>'Varanda','largura'=>'2,5','altura'=>'3','preco'=>'40'],['local'=>'Janela','largura'=>1.2,'altura'=>1.5,'preco'=>50]],5);check($r['area'],9.3);check($r['bruto'],390.0);check($r['total'],370.5);check(count(calc(array_fill(0,21,['local'=>'A','largura'=>1,'altura'=>1,'preco'=>45]),0)['items']),21);foreach([['local'=>'A','largura'=>-1,'altura'=>1,'preco'=>45],['local'=>'A','largura'=>0,'altura'=>1,'preco'=>45]] as $bad){try{calc([$bad],0);throw new Exception('Aceitou medida inválida');}catch(InvalidArgumentException){}}echo "OK: cálculo, desconto, 21 ambientes e validação de medidas.\n";
