<?php
declare(strict_types=1);

function performance_stats(array $samples):array{
    if(count($samples)!==3)throw new InvalidArgumentException('Amostras inválidas.');
    foreach($samples as $n)if(!is_numeric($n)||!is_finite((float)$n)||(float)$n<0)
        throw new InvalidArgumentException('Tempo inválido.');
    $first=(float)$samples[0];sort($samples,SORT_NUMERIC);
    return ['first'=>$first,'median'=>(float)$samples[1],'max'=>(float)$samples[2],
        'review'=>(float)$samples[1]>=500||(float)$samples[2]>=1000];
}
function performance_measure(callable $run):array{
    $samples=[];$fingerprint=null;
    for($i=0;$i<3;$i++){
        $start=hrtime(true);$value=$run();$end=hrtime(true);
        $samples[]=($end-$start)/1e6;
        $hash=hash('sha256',serialize($value));unset($value);
        if($fingerprint!==null&&!hash_equals($fingerprint,$hash))
            throw new RuntimeException('Resultado instável entre amostras.');
        $fingerprint=$hash;
    }
    return performance_stats($samples);
}
function performance_catalog(PDO $d,string $today,bool $integrated):array{
    $period=commercial_period([]);
    $jobs=[
        'Orçamentos (25 por página)'=>fn()=>list_load($d,'orcamentos',['per'=>25]),
        'Clientes (25 por página)'=>fn()=>list_load($d,'clientes',['per'=>25]),
        'Imóveis (25 por página)'=>fn()=>list_load($d,'imoveis',['per'=>25]),
        'Comercial — totais e evolução'=>fn()=>commercial_load($d,$period),
        'Comercial — funil e rankings'=>fn()=>commercial_sales($d,$period),
        'Financeiro'=>fn()=>financial_load($d,$period,$today),
        'Operacional'=>fn()=>operational_load($d,operational_period([]),$today),
        'Estoque'=>fn()=>stock_report_load($d,stock_report_period([],$today)),
        'Central gerencial'=>fn()=>management_report_load($d,$period,$today)
    ];
    if($integrated){
        $jobs['Pendências por serviço']=fn()=>pending_load($d,[],$today);
        $jobs['Indicadores do fluxo']=fn()=>tracking_load($d,[],$today);
        $jobs['Alertas do dashboard']=fn()=>pending_summary($d,pending_source($today,pending_filter([])));
    }
    return $jobs;
}
function performance_plan(PDO $d,array $spec):array{
    $sql=$spec['sql'];$args=$spec['params'];
    if(!preg_match('/^\s*SELECT\b/i',$sql))throw new InvalidArgumentException('Somente SELECT.');
    $plan=rows($d,'EXPLAIN '.$sql,$args);
    $full=0;$temp=0;$sort=0;$estimate=0;
    foreach($plan as $r){
        if(strtoupper((string)($r['type']??''))==='ALL')$full++;
        $extra=(string)($r['Extra']??'');
        if(stripos($extra,'Using temporary')!==false)$temp++;
        if(stripos($extra,'Using filesort')!==false)$sort++;
        $estimate=max($estimate,(int)($r['rows']??0));
    }
    return ['steps'=>count($plan),'full'=>$full,'temp'=>$temp,'sort'=>$sort,'estimate'=>$estimate];
}
