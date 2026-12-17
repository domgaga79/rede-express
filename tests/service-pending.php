<?php
declare(strict_types=1);
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/service-pending.php';
function pe_check(bool $v,string $m):void{if(!$v)throw new LogicException($m);}
$f=pending_filter(['tipo'=>'agenda_atrasada','q'=>'  cliente%  ']);
pe_check($f===['tipo'=>'agenda_atrasada','q'=>'cliente%'],'Filtros incorretos');
$s=pending_source('2026-12-17',$f);
pe_check(count(pending_categories())===9&&count($s['params'])===8&&substr_count($s['sql'],'?')===8&&$s['params'][5]==='%cliente!%%','Categorias ou parâmetros incorretos');
pe_check(!str_contains($s['sql'],'cliente%')&&str_contains($s['sql'],"o.status IN ('Aprovado','Concluído')"),'Pesquisa literal ou escopo comercial incorreto');
foreach(['desconhecido',[],null] as $v){
    if($v===null)continue;
    try{pending_filter(['tipo'=>$v]);throw new LogicException('Categoria inválida aceita');}catch(InvalidArgumentException){}
}
try{pending_source('2026-02-30',$f);throw new LogicException('Data inválida aceita');}catch(InvalidArgumentException){}
echo "OK: nove categorias, busca literal, parâmetros, escopo comercial e data.\n";
