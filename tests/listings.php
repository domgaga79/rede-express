<?php
declare(strict_types=1);
require __DIR__.'/../private/listings.php';
function listing_check(bool $ok,string $label):void{if(!$ok)throw new LogicException($label);}
listing_check(list_paging(786,1,25)===['page'=>1,'size'=>25,'pages'=>32,'offset'=>0,'total'=>786],'Paginação inicial');
listing_check(list_paging(786,9999,25)['offset']===775,'Limite superior');
listing_check(list_paging(0,-1,1000)['size']===25,'Limite de tamanho');
listing_check(list_paging(0,[],[])['page']===1,'Parâmetros malformados');
listing_check(list_like('a%_!')==='%a!%!_!!%','Escape LIKE');
listing_check(list_date('2024-02-29')==='2024-02-29'&&list_date('2025-02-29')==='','Data válida');
$s=list_spec('orcamentos',['q'=>'Exemplo','status'=>'Aprovado','inicio'=>'2026-01-01','fim'=>'2026-12-31','sort'=>'DROP TABLE clientes']);
listing_check($s['order']==='o.criado DESC,o.id DESC','Ordenação permitida');
listing_check(count($s['params'])===6&&$s['params'][3]==='Aprovado','Filtros parametrizados');
listing_check(list_spec('clientes',['q'=>[]])['where']==='','Pesquisa inválida');
listing_check(list_spec('imoveis',['q'=>'Exemplo'])['params']===['%Exemplo%','%Exemplo%','%Exemplo%'],'Pesquisa imóveis');
echo "OK: paginação, pesquisa literal, datas e ordenação segura.\n";
