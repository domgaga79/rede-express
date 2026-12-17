<?php
declare(strict_types=1);

function pending_ordered_query(array $s,array $f):array{
    $sql='SELECT * FROM ('.$s['sql'].') pend';$params=$s['params'];
    if($f['tipo']!==''){$sql.=' WHERE tipo=?';$params[]=$f['tipo'];}
    return ['sql'=>$sql.' ORDER BY prioridade,id DESC,tipo','params'=>$params];
}
function pending_csv_source(array $g,string $today):array{
    $f=pending_filter($g);
    return pending_ordered_query(pending_source($today,$f),$f);
}
function pending_csv_write($stream,iterable $items,string $today):void{
    if(fwrite($stream,"\xEF\xBB\xBF")!==3)throw new RuntimeException('Falha ao gravar CSV.');
    $head=['ID do orçamento','Serviço','Cliente','Situação','Pendência','Prioridade','Registros','Referência'];
    if(fputcsv($stream,$head,';','"','')===false)throw new RuntimeException('Falha ao gravar CSV.');
    $categories=pending_categories();
    foreach($items as $i){
        $cat=$categories[$i['tipo']];
        $row=[(int)$i['id'],management_report_csv_text((string)$i['titulo']),management_report_csv_text((string)$i['cliente']),management_report_csv_text((string)$i['status']),$cat[0],$cat[1],(int)$i['n'],$today];
        if(fputcsv($stream,$row,';','"','')===false)throw new RuntimeException('Falha ao gravar CSV.');
    }
}
function pending_export(PDO $d,array $g):never{
    $today=date('Y-m-d');
    try{$query=pending_csv_source($g,$today);}
    catch(InvalidArgumentException $ex){http_response_code(400);exit('Filtro de pendências inválido.');}
    $stream=null;
    try{
        $stream=fopen('php://temp/maxmemory:2097152','w+b');
        if($stream===false)throw new RuntimeException('Falha ao preparar CSV.');
        pending_csv_write($stream,q($d,$query['sql'],$query['params']),$today);
        if(!rewind($stream))throw new RuntimeException('Falha ao preparar CSV.');
    }catch(Throwable $ex){
        if(is_resource($stream))fclose($stream);
        error_log('Rede Express: exportação de pendências indisponível.');
        http_response_code(503);exit('Não foi possível exportar as pendências.');
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="rede-express-pendencias-'.$today.'.csv"');
    if($_SERVER['REQUEST_METHOD']!=='HEAD')fpassthru($stream);
    fclose($stream);exit;
}
