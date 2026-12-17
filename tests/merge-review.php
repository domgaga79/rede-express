<?php
declare(strict_types=1);
require __DIR__.'/../private/merge-review.php';
foreach(['1'=>1,'123'=>123,'2147483647'=>2147483647,'2147483648'=>0,'0'=>0,'-1'=>0,'1.5'=>0,'01'=>0,'1 OR 1=1'=>0] as $input=>$expected){
    if(merge_review_id((string)$input)!==$expected)throw new LogicException('Validação de identificador falhou.');
}
foreach([null,[],1,true] as $input)if(merge_review_id($input)!==0)throw new LogicException('Tipo inválido aceito.');
echo "OK: identificadores da revisão de unificação.\n";
