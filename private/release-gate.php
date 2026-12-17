<?php
declare(strict_types=1);

function release_gate_expected():array {
    return [
        'bacuri'=>['db'=>'bacuridi_rede_demo_a','integration'=>true,'merge'=>false],
        'demo-segura'=>['db'=>'bacuridi_rede_demo_b','integration'=>true,'merge'=>true],
        'redeecia'=>['db'=>'bacuridi_rede_cliente01','integration'=>false,'merge'=>false]
    ];
}
/** Fixed baseline of the reported installation; changes require a new review. */
function release_gate_audit(string $slug,array $report):bool {
    if(!isset(release_gate_expected()[$slug])||!($report['structure']['compatible']??false))return false;
    $s=$report['summary']??null;
    if(!is_array($s)||($s['checks']??null)!==42||($s['integridade']??null)!==0)return false;
    $actual=[];
    foreach($report['checks']??[] as $key=>$row)if(($row['n']??0)>0)$actual[$key]=$row['n'];
    ksort($actual);
    $expected=$slug==='redeecia'?['item_calculo'=>81,'orcamento_calculo'=>11]:[];
    return $actual===$expected&&($s['revisao']??null)===array_sum($expected);
}
function release_gate_historical(PDO $d):bool{
    // Do not ignore a new severe divergence simply because the total count is unchanged.
    $d->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
    try{
        $items=one($d,"SELECT COUNT(*) AS n,
            COALESCE(SUM(o.legado_id IS NULL OR i.largura<=0 OR i.altura<=0 OR i.preco<0
             OR ABS(i.area-ROUND(i.largura*i.altura,3))>0.001
             OR ABS(i.total-ROUND(i.area*i.preco,2))>0.01),0) AS fora
            FROM orcamento_itens i JOIN orcamentos o ON o.id=i.orcamento_id
            WHERE i.largura<=0 OR i.altura<=0 OR i.preco<0 OR i.area<>ROUND(i.largura*i.altura,3)
            OR i.total<>ROUND(i.area*i.preco,2)");
        $quotes=one($d,"SELECT COUNT(*) AS n,COALESCE(SUM(o.legado_id IS NULL OR o.area<>i.area
            OR o.bruto<>i.bruto OR ROUND(o.bruto*(100-o.desconto)/100,2)-o.total<>0.01),0) AS fora
            FROM orcamentos o JOIN (SELECT orcamento_id,SUM(area) AS area,SUM(total) AS bruto FROM orcamento_itens GROUP BY orcamento_id) i ON i.orcamento_id=o.id
            WHERE o.area<>i.area OR o.bruto<>i.bruto OR o.total<>ROUND(o.bruto*(100-o.desconto)/100,2)");
        return (int)$items['n']===81&&(int)$items['fora']===0&&(int)$quotes['n']===11&&(int)$quotes['fora']===0;
    }finally{$d->exec('ROLLBACK');}
}
