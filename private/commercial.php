<?php
declare(strict_types=1);
function commercial_period(array $g):array {
    $from=list_date($g['inicio']??null);$to=list_date($g['fim']??null);
    $error='';
    if((isset($g['inicio'])&&$g['inicio']!==''&&$from==='')||(isset($g['fim'])&&$g['fim']!==''&&$to===''))$error='Data inválida.';
    if($from&&$to&&$from>$to)$error='Data inicial posterior à final.';
    if($error!=='')return ['inicio'=>$from,'fim'=>$to,'error'=>$error,'sql'=>' WHERE 1=0','params'=>[]];
    $w=[];$p=[];
    if($from){$w[]='criado>=?';$p[]=$from.' 00:00:00';}
    if($to){$w[]='criado<=?';$p[]=$to.' 23:59:59';}
    return ['inicio'=>$from,'fim'=>$to,'error'=>'','sql'=>$w?' WHERE '.implode(' AND ',$w):'','params'=>$p];
}
function commercial_metrics(array $r):array {
    $n=(int)$r['n'];$gross=(float)$r['bruto'];$net=(float)$r['liquido'];
    return ['ticket'=>$n?$net/$n:0.0,'area_media'=>$n?(float)$r['area']/$n:0.0,'desconto'=>$gross-$net,'desconto_pct'=>$gross>0?100*($gross-$net)/$gross:0.0,'aprovacao'=>$n?100*(int)$r['aprovados']/$n:0.0];
}
function commercial_load(PDO $d,array $p):array {
    $sql=$p['sql'];$args=$p['params'];
    $r=one($d,"SELECT COUNT(*) AS n,COUNT(DISTINCT cliente_id) AS clientes,COALESCE(SUM(area),0) AS area,COALESCE(SUM(bruto),0) AS bruto,COALESCE(SUM(total),0) AS liquido,COALESCE(SUM(CASE WHEN status IN ('Aprovado','Concluído') THEN 1 ELSE 0 END),0) AS aprovados,COALESCE(SUM(CASE WHEN status IN ('Aprovado','Concluído') THEN total ELSE 0 END),0) AS valor_aprovado FROM orcamentos".$sql,$args);
    $months=rows($d,"SELECT DATE_FORMAT(criado,'%Y-%m') AS mes,COUNT(*) AS n,SUM(total) AS total,SUM(CASE WHEN status IN ('Aprovado','Concluído') THEN total ELSE 0 END) AS aprovado FROM orcamentos".$sql." GROUP BY mes ORDER BY mes DESC LIMIT 24",$args);
    return ['totais'=>$r,'metricas'=>commercial_metrics($r),'meses'=>array_reverse($months)];
}
function commercial_page(PDO $d,array $g):void {
    $p=commercial_period($g);
    echo '<div class="panel"><h2>Período de criação dos orçamentos</h2><form method="get" class="list-controls"><input type="hidden" name="p" value="relatorios-comerciais"><label>De<input type="date" name="inicio" value="'.h($p['inicio']).'"></label><label>Até<input type="date" name="fim" value="'.h($p['fim']).'"></label><div class="actions"><button>Filtrar</button><a class="btn secondary" href="?p=relatorios-comerciais">Limpar</a></div></form><p class="muted">Sem datas: todo o histórico. Situações atuais dos orçamentos; não representa faturamento recebido.</p></div>';
    if($p['error']!==''){notice($p['error'],true);return;}
    $data=commercial_load($d,$p);$r=$data['totais'];$m=$data['metricas'];
    echo '<div class="grid">';
    metric('Volume líquido orçado',money($r['liquido']));metric('Orçamentos',(string)$r['n']);metric('Ticket médio orçado',money($m['ticket']));metric('Clientes com orçamento',(string)$r['clientes']);metric('Área total',number_format((float)$r['area'],3,',','.').' m²');metric('Área média',number_format($m['area_media'],2,',','.').' m²');metric('Valor bruto',money($r['bruto']));metric('Descontos orçados',money($m['desconto']),number_format($m['desconto_pct'],2,',','.').'% ponderado');metric('Valor aprovado ou concluído',money($r['valor_aprovado']));metric('Proporção aprovada ou concluída',number_format($m['aprovacao'],2,',','.').'%',(string)$r['aprovados'].' de '.$r['n']);echo '</div>';
    echo '<div class="panel"><h2>Evolução mensal</h2><p class="muted">Até 24 meses com registros, dentro do período selecionado. Valores aprovados pela situação atual, agrupados pela criação.</p>';
    $max=0.0;foreach($data['meses'] as $v)$max=max($max,(float)$v['total'],(float)$v['aprovado']);
    if(!$data['meses'])echo '<p>Nenhum orçamento no período.</p>';
    foreach($data['meses'] as $v){
        $label=substr($v['mes'],5,2).'/'.substr($v['mes'],0,4);
        echo '<div class="funnel-row"><div class="funnel-label"><b>'.h($label).'</b><small>'.(int)$v['n'].' orçamento(s) · '.money($v['total']).'</small></div><div class="bar"><span style="width:'.($max>0?max(0,min(100,100*(float)$v['total']/$max)):0).'%"></span></div><small>Aprovado/concluído: '.money($v['aprovado']).'</small></div>';
    }echo '</div>';
}
