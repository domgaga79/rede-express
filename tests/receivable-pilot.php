<?php
declare(strict_types=1);
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/receivable-pilot.php';
function rv_ok(bool $v):void{if(!$v)throw new RuntimeException('Falha na validação de recebíveis.');}
function rv_deny(callable $f):void{try{$f();throw new LogicException('Entrada inválida aceita.');}catch(InvalidArgumentException){}}
$q=['status'=>'Aprovado','parcelas'=>3,'total'=>'90.01','bruto'=>'100.01'];
$p=receivable_plan($q,'cartao','2028-01-31','2028-01-01');
rv_ok($p['total']==='100.01'&&$p['parcelas']===3);
rv_ok(array_column($p['itens'],'valor')===['33.34','33.34','33.33']);
rv_ok(array_column($p['itens'],'vencimento')===['2028-01-31','2028-02-29','2028-03-31']);
rv_ok(array_sum(array_map('receivable_cents',array_column($p['itens'],'valor')))===10001);
$p=receivable_plan($q,'vista','2026-12-17','2026-12-17');rv_ok($p['total']==='90.01'&&$p['parcelas']===1);
rv_ok(receivable_plan(array_replace($q,['status'=>'Concluído']),'vista','2026-12-17','2026-12-17')['total']==='90.01');
foreach(['2026-02-30','2026-12-16',[],null] as $bad)rv_deny(fn()=>receivable_plan($q,'vista',$bad,'2026-12-17'));
rv_deny(fn()=>receivable_plan($q,'invalido','2026-12-17','2026-12-17'));
rv_deny(fn()=>receivable_plan(array_replace($q,['status'=>'Rascunho']),'vista','2026-12-17','2026-12-17'));
rv_deny(fn()=>receivable_plan(array_replace($q,['bruto'=>'0.01']),'cartao','2026-12-17','2026-12-17'));
rv_deny(fn()=>receivable_plan(array_replace($q,['total'=>'1000000.01']),'vista','2026-12-17','2026-12-17'));
rv_deny(fn()=>receivable_plan($q,'cartao','9999-12-31','2026-12-17'));
echo "OK: modalidades, centavos, vencimentos mensais, limites e situação do orçamento.\n";
