<?php
declare(strict_types=1);
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/management-report.php';
require __DIR__.'/../private/service-pending.php';
require_once __DIR__.'/../private/service-pending-export.php';
function pc_ok(bool $v,string $m):void{if(!$v)throw new RuntimeException($m);}
$today='2026-12-17';
$q=pending_csv_source(['q'=>'100%','tipo'=>'agenda_atrasada','pg'=>'99'],$today);
pc_ok(count($q['params'])===9&&$q['params'][5]==='%100!%%'&&$q['params'][8]==='agenda_atrasada','Parâmetros ou pesquisa literal');
pc_ok(str_ends_with($q['sql'],'ORDER BY prioridade,id DESC,tipo')&&!str_contains($q['sql'],' LIMIT '),'Exportação paginada ou ordem incorreta');
try{pending_csv_source(['tipo'=>['invalido']],$today);throw new LogicException('Filtro inválido aceito');}catch(InvalidArgumentException){}
$items=[];
foreach(['=1+1',' +CMD','-TEST','@A',"\tABC","\xEF\xBB\xBF=1",'＝1',"Rede; \"Proteção\"\nLinha"] as $idx=>$title)
    $items[]=['id'=>$idx+1,'titulo'=>$title,'cliente'=>'@Cliente','status'=>'Aprovado','tipo'=>'agenda_atrasada','n'=>2];
$f=fopen('php://temp','w+b');pending_csv_write($f,$items,$today);rewind($f);
pc_ok(fread($f,3)==="\xEF\xBB\xBF",'BOM ausente');
$head=fgetcsv($f,0,';','"','');pc_ok(count($head)===8&&$head[0]==='ID do orçamento'&&$head[7]==='Referência','Cabeçalho incorreto');
foreach($items as $idx=>$item){
    $row=fgetcsv($f,0,';','"','');
    pc_ok($row===[(string)$item['id'],($idx===7?'':"'").$item['titulo'],"'@Cliente",'Aprovado','Instalação atrasada','Atenção','2',$today],'CSV, caracteres especiais ou fórmula incorreta');
}
pc_ok(fgetcsv($f,0,';','"','')===false,'Linhas extras');fclose($f);
$f=fopen('php://temp','w+b');pending_csv_write($f,[],$today);rewind($f);fread($f,3);
pc_ok(fgetcsv($f,0,';','"','')===$head&&fgetcsv($f,0,';','"','')===false,'CSV vazio deve conter apenas cabeçalho');fclose($f);
echo "OK: filtros, ordenação, todas as páginas, UTF-8, caracteres especiais, proteção contra fórmulas e CSV vazio.\n";
