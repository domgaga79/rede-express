<?php
declare(strict_types=1);

// Indicadores de cobertura por orçamento; não são certificação de fluxo integrado.
function tracking_source(array $g,string $today):array{
    $period=commercial_period($g);
    if($period['error']!=='')throw new InvalidArgumentException($period['error']);
    if($today===''||list_date($today)!==$today)throw new InvalidArgumentException('Data de referência inválida.');
    $where=$period['sql']===''?" WHERE status IN ('Aprovado','Concluído')":$period['sql']." AND status IN ('Aprovado','Concluído')";
    $sql=<<<'SQL'
SELECT COUNT(*) AS total,
 COALESCE(SUM(CASE WHEN a.ativas>0 THEN 1 ELSE 0 END),0) AS agenda,
 COALESCE(SUM(CASE WHEN a.ativas>0 AND a.concluidas=a.ativas THEN 1 ELSE 0 END),0) AS concluidas,
 COALESCE(SUM(CASE WHEN a.ativas>0 AND a.consumos=a.ativas THEN 1 ELSE 0 END),0) AS consumo,
 COALESCE(SUM(CASE WHEN EXISTS (SELECT 1 FROM orcamento_recebiveis r WHERE r.orcamento_id=o.id) THEN 1 ELSE 0 END),0) AS recebiveis,
 COALESCE(SUM(CASE WHEN a.ativas>0 AND a.garantias=a.ativas THEN 1 ELSE 0 END),0) AS garantias
FROM (SELECT id FROM orcamentos%s) o
LEFT JOIN (
 SELECT i.orcamento_id,COUNT(*) AS ativas,
 SUM(CASE WHEN i.status='Concluída' AND i.data<=? THEN 1 ELSE 0 END) AS concluidas,
 SUM(CASE WHEN b.id IS NOT NULL
  AND EXISTS (SELECT 1 FROM instalacao_consumo_itens x WHERE x.consumo_id=b.id)
  AND NOT EXISTS (SELECT 1 FROM estoque_movimentacoes m LEFT JOIN instalacao_consumo_itens x ON x.movimento_id=m.id WHERE m.instalacao_id=i.id AND x.id IS NULL)
  AND NOT EXISTS (SELECT 1 FROM instalacao_consumo_itens x LEFT JOIN estoque_movimentacoes m ON m.id=x.movimento_id WHERE x.consumo_id=b.id AND (x.custo_unitario IS NULL OR x.custo_unitario<=0 OR m.id IS NULL OR m.instalacao_id IS NULL OR m.instalacao_id<>i.id OR m.material_id<>x.material_id OR m.tipo<>'Saída' OR m.quantidade<>x.quantidade OR m.data>?))
  THEN 1 ELSE 0 END) AS consumos,
 SUM(CASE WHEN EXISTS (SELECT 1 FROM instalacao_garantias w JOIN garantias g ON g.id=w.garantia_id AND g.instalacao_id=i.id WHERE w.instalacao_id=i.id)
  AND NOT EXISTS (SELECT 1 FROM garantias g LEFT JOIN instalacao_garantias w ON w.garantia_id=g.id AND w.instalacao_id=i.id WHERE g.instalacao_id=i.id AND w.id IS NULL)
  THEN 1 ELSE 0 END) AS garantias
 FROM instalacoes i LEFT JOIN instalacao_consumos b ON b.instalacao_id=i.id
 WHERE i.status<>'Cancelada' GROUP BY i.orcamento_id
) a ON a.orcamento_id=o.id
SQL;
    return ['sql'=>sprintf($sql,$where),'params'=>array_merge($period['params'],[$today,$today])];
}
function tracking_metrics(array $r):array{
    $total=(int)($r['total']??0);$out=['total'=>$total,'etapas'=>[]];
    foreach(['agenda'=>'Com instalação ativa','concluidas'=>'Instalações concluídas','consumo'=>'Consumo validado','recebiveis'=>'Recebíveis integrados','garantias'=>'Garantias integradas'] as $k=>$label){
        $n=(int)($r[$k]??0);
        $out['etapas'][$k]=['label'=>$label,'n'=>$n,'pct'=>$total>0?100.0*$n/$total:null];
    }
    return $out;
}
function tracking_load(PDO $d,array $g,string $today):array{
    $s=tracking_source($g,$today);
    return tracking_metrics(one($d,$s['sql'],$s['params']));
}
function tracking_html(array $r):string{
    $n=$r['total'];
    $html='<section class="panel" id="service-tracking"><div class="actions" style="justify-content:space-between;margin-bottom:12px"><h2 style="margin:0">Acompanhamento dos serviços</h2><a href="?p=pendencias-servico">Central de pendências</a></div>';
    $html.='<p class="muted" style="margin:0 0 12px">Base: <strong data-tracking-total="'.$n.'">'.$n.'</strong> orçamento(s) aprovado(s) ou concluído(s) no período. Situação atual; instalações canceladas não entram nas etapas.</p>';
    if(!$n)return $html.'<p class="muted" style="margin:0">Nenhum serviço elegível no período.</p></section>';
    $html.='<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));gap:12px">';
    foreach($r['etapas'] as $k=>$e){
        $pct=number_format($e['pct'],1,',','.');
        $html.='<div style="min-width:0;padding:12px;border:1px solid var(--line);border-radius:8px"><small>'.h($e['label']).'</small><div class="metric" data-tracking="'.h($k).'" style="white-space:nowrap;letter-spacing:0">'.$e['n'].' / '.$n.'</div><div class="bar" aria-hidden="true"><span style="width:'.number_format($e['pct'],4,'.','').'%"></span></div><small>'.$pct.'%</small></div>';
    }
    return $html.'</div><p class="muted" style="margin-bottom:0">Cada etapa usa a mesma base. Conclusão, consumo e garantia exigem todas as instalações ativas do serviço. Recebíveis não significam pagamento; garantias emitidas não significam validade atual. Indicadores independentes, não uma certificação de integração ou margem.</p></section>';
}
function tracking_panel(PDO $d,array $g,string $today):void{
    try{echo tracking_html(tracking_load($d,$g,$today));}
    catch(PDOException $ex){error_log('Rede Express: indicadores de serviço indisponíveis.');echo '<section class="panel" id="service-tracking"><h2>Acompanhamento dos serviços</h2><p class="muted">Não foi possível consultar os indicadores agora.</p></section>';}
}
