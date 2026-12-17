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
    $r=one($d,"SELECT COUNT(*) AS n,COUNT(DISTINCT cliente_id) AS clientes,COALESCE(SUM(CASE WHEN legado_id IS NOT NULL AND status='Rascunho' THEN 1 ELSE 0 END),0) AS historicos,COALESCE(SUM(area),0) AS area,COALESCE(SUM(bruto),0) AS bruto,COALESCE(SUM(total),0) AS liquido,COALESCE(SUM(CASE WHEN status IN ('Aprovado','Concluído') THEN 1 ELSE 0 END),0) AS aprovados,COALESCE(SUM(CASE WHEN status IN ('Aprovado','Concluído') THEN total ELSE 0 END),0) AS valor_aprovado FROM orcamentos".$sql,$args);
    $months=rows($d,"SELECT DATE_FORMAT(criado,'%Y-%m') AS mes,COUNT(*) AS n,SUM(total) AS total,SUM(CASE WHEN status IN ('Aprovado','Concluído') THEN total ELSE 0 END) AS aprovado FROM orcamentos".$sql." GROUP BY mes ORDER BY mes DESC LIMIT 24",$args);
    return ['totais'=>$r,'metricas'=>commercial_metrics($r),'meses'=>array_reverse($months)];
}
function commercial_page(PDO $d,array $g):void {
    $p=commercial_period($g);
    echo '<div class="panel"><h2>Período de criação dos orçamentos</h2><form method="get" class="list-controls"><input type="hidden" name="p" value="relatorios-comerciais"><label>De<input type="date" name="inicio" value="'.h($p['inicio']).'"></label><label>Até<input type="date" name="fim" value="'.h($p['fim']).'"></label><div class="actions"><button>Filtrar</button><a class="btn secondary" href="?p=relatorios-comerciais">Limpar</a></div></form><p class="muted">Sem datas: todo o histórico. Situações atuais dos orçamentos; não representa faturamento recebido.</p></div>';
    if($p['error']!==''){notice($p['error'],true);return;}
    $data=commercial_load($d,$p);$r=$data['totais'];$m=$data['metricas'];
    echo '<div class="grid report-metrics">';
    metric('Volume líquido orçado',money($r['liquido']));metric('Orçamentos',(string)$r['n']);metric('Ticket médio orçado',money($m['ticket']));metric('Clientes com orçamento',(string)$r['clientes']);metric('Área total',number_format((float)$r['area'],3,',','.').' m²');metric('Área média',number_format($m['area_media'],2,',','.').' m²');metric('Valor bruto',money($r['bruto']));metric('Descontos orçados',money($m['desconto']),number_format($m['desconto_pct'],2,',','.').'% ponderado');metric('Valor aprovado ou concluído',money($r['valor_aprovado']));$eligible=(int)$r['n']-(int)$r['historicos'];metric('Proporção aprovada ou concluída',$eligible?number_format(100*(int)$r['aprovados']/$eligible,2,',','.').'%':'N/D',(string)$r['aprovados'].' de '.$eligible.' não históricos sem revisão');metric('Rascunhos históricos',(string)$r['historicos'],'Situação comercial não confirmada');echo '</div>';
    echo '<div class="panel"><h2>Evolução mensal</h2><p class="muted">Até 24 meses com registros, dentro do período selecionado. Valores aprovados pela situação atual, agrupados pela criação.</p>';
    $max=0.0;foreach($data['meses'] as $v)$max=max($max,(float)$v['total'],(float)$v['aprovado']);
    if(!$data['meses'])echo '<p>Nenhum orçamento no período.</p>';
    foreach($data['meses'] as $v){
        $label=substr($v['mes'],5,2).'/'.substr($v['mes'],0,4);
        echo '<div class="funnel-row"><div class="funnel-label"><b>'.h($label).'</b><small>'.(int)$v['n'].' orçamento(s) · '.money($v['total']).'</small></div><div class="bar"><span style="width:'.($max>0?max(0,min(100,100*(float)$v['total']/$max)):0).'%"></span></div><small>Aprovado/concluído: '.money($v['aprovado']).'</small></div>';
    }echo '</div>';
    commercial_sales_page($d,$p,$r);
}

function commercial_previous(array $p):?array {
    if(!$p['inicio']||!$p['fim']||$p['error'])return null;
    $a=new DateTimeImmutable($p['inicio']);$b=new DateTimeImmutable($p['fim']);
    $days=(int)$a->diff($b)->days+1;
    $end=$a->modify('-1 day');$start=$a->modify('-'.$days.' days');
    if((int)$start->format('Y')<1000)return null;
    return commercial_period(['inicio'=>$start->format('Y-m-d'),'fim'=>$end->format('Y-m-d')]);
}
function commercial_sales(PDO $d,array $p):array {
    $where=$p['sql'];$args=$p['params'];
    $filter=$where?' AND '.str_replace('criado','o.criado',substr($where,7)):'';
    $status=rows($d,"SELECT CASE WHEN legado_id IS NOT NULL AND status='Rascunho' THEN 'Histórico sem revisão' ELSE status END AS situacao,COUNT(*) AS n,SUM(total) AS total FROM orcamentos".$where." GROUP BY situacao ORDER BY n DESC,situacao",$args);
    $clients=rows($d,"SELECT c.id,c.nome,COUNT(*) AS n,SUM(o.total) AS total FROM orcamentos o JOIN clientes c ON c.id=o.cliente_id WHERE 1=1".$filter." GROUP BY c.id,c.nome ORDER BY total DESC,c.id LIMIT 10",$args);
    $services=rows($d,"SELECT TRIM(i.local) AS ambiente,COUNT(*) AS n,SUM(i.area) AS area,SUM(i.total) AS bruto FROM orcamento_itens i JOIN orcamentos o ON o.id=i.orcamento_id WHERE 1=1".$filter." GROUP BY TRIM(i.local) ORDER BY bruto DESC,ambiente LIMIT 10",$args);
    $opportunities=rows($d,"SELECT o.id,o.titulo,c.nome AS cliente,o.status,o.total FROM orcamentos o JOIN clientes c ON c.id=o.cliente_id WHERE o.status IN ('Enviado','Negociação')".$filter." ORDER BY o.total DESC,o.id LIMIT 10",$args);
    return compact('status','clients','services','opportunities');
}
function commercial_sales_page(PDO $d,array $p,array $r):void {
    $s=commercial_sales($d,$p);$prev=commercial_previous($p);
    echo '<div class="panel"><h2>Comparação com período anterior</h2>';
    if(!$prev)echo '<p class="muted">Selecione as duas datas para comparar com o intervalo imediatamente anterior de mesma duração.</p>';
    else{
        $old=commercial_load($d,$prev)['totais'];
        echo '<p>'.h($prev['inicio']).' a '.h($prev['fim']).'</p><div class="grid">';
        foreach(['n'=>'Orçamentos','liquido'=>'Volume líquido orçado'] as $k=>$label){
            $v=(float)$r[$k];$o=(float)$old[$k];$format=fn($x)=>$k==='n'?(string)(int)$x:money($x);
            metric($label,$format($v),'Anterior: '.$format($o).' · '.($o>0?number_format(100*($v-$o)/$o,2,',','.').'%':'Variação N/D'));
        }echo '</div>';
    }echo '</div><div class="panel"><h2>Funil por situação atual</h2><p class="muted">Rascunhos importados sem revisão são exibidos separadamente. Não é uma taxa histórica de vendas.</p>';
    foreach($s['status'] as $v)echo '<div class="funnel-row"><div class="funnel-label"><b>'.h($v['situacao']).'</b><small>'.(int)$v['n'].' · '.money($v['total']).'</small></div><div class="bar"><span style="width:'.((int)$r['n']?100*(int)$v['n']/(int)$r['n']:0).'%"></span></div></div>';
    if(!$s['status'])echo '<p>Nenhum orçamento.</p>';
    echo '</div><div class="grid"><div class="panel"><h2>Top 10 clientes</h2><p class="muted">Por valor líquido orçado, não receita.</p><div class="table"><table><tr><th>Cliente</th><th>Qtd.</th><th>Valor</th></tr>';
    foreach($s['clients'] as $v)echo '<tr><td><a href="?p=cliente-historico&id='.(int)$v['id'].'">'.h($v['nome']).'</a></td><td>'.(int)$v['n'].'</td><td>'.money($v['total']).'</td></tr>';
    echo '</table></div>';if(!$s['clients'])echo '<p>Sem registros.</p>';
    echo '</div><div class="panel"><h2>Top 10 ambientes</h2><p class="muted">Por valor bruto dos itens, antes dos descontos.</p><div class="table"><table><tr><th>Ambiente</th><th>Itens</th><th>Área m²</th><th>Bruto</th></tr>';
    foreach($s['services'] as $v)echo '<tr><td>'.h($v['ambiente']).'</td><td>'.(int)$v['n'].'</td><td>'.number_format((float)$v['area'],3,',','.').'</td><td>'.money($v['bruto']).'</td></tr>';
    echo '</table></div>';if(!$s['services'])echo '<p>Sem registros.</p>';
    echo '</div></div><div class="panel"><h2>Top 10 oportunidades abertas</h2><p class="muted">Enviados ou em negociação, por valor orçado.</p><div class="table"><table><tr><th>Orçamento</th><th>Cliente</th><th>Situação</th><th>Valor</th></tr>';
    foreach($s['opportunities'] as $v)echo '<tr><td><a href="?p=orcamento&id='.(int)$v['id'].'">'.h($v['titulo']).'</a></td><td>'.h($v['cliente']).'</td><td>'.h($v['status']).'</td><td>'.money($v['total']).'</td></tr>';
    echo '</table></div>';if(!$s['opportunities'])echo '<p>Nenhuma oportunidade aberta no período.</p>';echo '</div>';
}
