<?php
declare(strict_types=1);

// Margem parcial após materiais; despesas financeiras ficam separadas para
// não somar novamente compras já representadas pelo consumo do estoque.
function service_cost_metrics(array $quote,?array $batch,array $installations,string $today):array{
    $reference=(float)($batch['total']??$quote['total']);
    $known=0.0;$active=0;$missing=0;$pending=0;$manual=0;$unknown=0;$mismatch=0;
    foreach($installations as $i){
        $known+=(float)$i['custo'];
        $manual+=(int)$i['manuais'];$unknown+=(int)$i['sem_custo'];$mismatch+=(int)$i['divergencias'];
        if($i['status']!=='Cancelada'){
            $active++;
            if(!$i['consumo_id']||(int)$i['itens']===0)$missing++;
            if($i['status']!=='Concluída'||$i['data']>$today)$pending++;
        }elseif($i['consumo_id']&&(int)$i['itens']===0)$missing++;
    }
    $known=round($known,2);
    $complete=$active>0&&$missing===0&&$pending===0&&$manual===0&&$unknown===0&&$mismatch===0;
    $margin=$complete&&receivable_eligible($quote)&&$reference>0?round($reference-$known,2):null;
    return ['referencia'=>$reference,'origem'=>$batch?'Recebíveis registrados':'Valor líquido orçado','custo'=>$known,'instalacoes_ativas'=>$active,'sem_consumo'=>$missing,'pendentes'=>$pending,'manuais'=>$manual,'sem_custo'=>$unknown,'divergencias'=>$mismatch,'completo'=>$complete,'margem'=>$margin,'margem_pct'=>$margin===null?null:100*$margin/$reference,'referencia_alterada'=>$batch!==null&&(float)$batch['total']!==(float)($batch['modalidade']==='vista'?$quote['total']:$quote['bruto'])];
}
function service_cost_load(PDO $d,array $quote,string $today):array{
    $id=(int)$quote['id'];
    $batch=receivable_existing($d,$id);
    $installations=rows($d,"SELECT i.id,i.data,i.status,e.nome AS equipe,b.id AS consumo_id,
        (SELECT COUNT(*) FROM instalacao_consumo_itens p WHERE p.consumo_id=b.id) AS itens,
        (SELECT COUNT(*) FROM instalacao_consumo_itens p WHERE p.consumo_id=b.id AND (p.custo_unitario IS NULL OR p.custo_unitario<=0)) AS sem_custo,
        (SELECT COALESCE(ROUND(SUM(CASE WHEN p.custo_unitario>0 THEN p.quantidade*p.custo_unitario ELSE 0 END),2),0) FROM instalacao_consumo_itens p WHERE p.consumo_id=b.id) AS custo,
        (SELECT COUNT(*) FROM instalacao_consumo_itens p JOIN estoque_movimentacoes m ON m.id=p.movimento_id WHERE p.consumo_id=b.id AND (m.instalacao_id IS NULL OR m.instalacao_id<>i.id OR m.material_id<>p.material_id OR m.tipo<>'Saída' OR m.quantidade<>p.quantidade OR m.data>?)) AS divergencias,
        (SELECT COUNT(*) FROM estoque_movimentacoes m LEFT JOIN instalacao_consumo_itens p ON p.movimento_id=m.id WHERE m.instalacao_id=i.id AND p.id IS NULL) AS manuais
        FROM instalacoes i JOIN equipes e ON e.id=i.equipe_id LEFT JOIN instalacao_consumos b ON b.instalacao_id=i.id WHERE i.orcamento_id=? ORDER BY i.data,i.id",[$today,$id]);
    $fin=one($d,"SELECT COALESCE(SUM(CASE WHEN tipo='Receita' AND pago_em IS NOT NULL AND pago_em<=? THEN valor ELSE 0 END),0) AS recebido,COALESCE(SUM(CASE WHEN tipo='Receita' AND pago_em IS NULL THEN valor ELSE 0 END),0) AS a_receber,COALESCE(SUM(CASE WHEN tipo='Despesa' THEN valor ELSE 0 END),0) AS despesas,COALESCE(SUM(CASE WHEN tipo='Despesa' AND pago_em IS NOT NULL AND pago_em<=? THEN valor ELSE 0 END),0) AS despesas_pagas,COALESCE(SUM(CASE WHEN pago_em>? THEN 1 ELSE 0 END),0) AS pagamentos_futuros FROM financeiro WHERE orcamento_id=?",[$today,$today,$today,$id]);
    return ['metricas'=>service_cost_metrics($quote,$batch,$installations,$today),'instalacoes'=>$installations,'financeiro'=>$fin];
}
function service_cost_state(array $m):string{
    if(!$m['instalacoes_ativas'])return 'Sem instalação ativa';
    if($m['divergencias']||$m['manuais'])return 'Revisar movimentações';
    if($m['sem_custo'])return 'Custo não informado';
    if($m['sem_consumo'])return 'Consumo não registrado';
    if($m['pendentes'])return 'Instalação não concluída';
    if($m['margem']===null)return 'Referência comercial não elegível';
    return 'Materiais registrados';
}
function service_cost_percent(?float $n):string{return $n===null?'N/D':number_format($n,2,',','.').'%';}
function service_cost_page(PDO $d,int $id,array $g):void{
    $today=date('Y-m-d');
    if($id){
        $q=schedule_quote($d,$id);
        if(!$q){http_response_code(404);notice('Orçamento inexistente.',true);return;}
        $r=service_cost_load($d,$q,$today);$m=$r['metricas'];$f=$r['financeiro'];
        echo '<div class="panel"><h2>Orçamento #'.$id.' · '.h($q['titulo']).'</h2><p>Cliente: '.h($q['cliente']).' · '.h($q['status']).'</p><div class="actions"><a href="?p=custos-servico">Todos os serviços</a><a href="?p=orcamento&amp;id='.$id.'">Abrir orçamento</a><a href="?p=gerar-recebiveis&amp;id='.$id.'">Contas a receber</a></div></div>';
        echo '<div class="grid report-metrics">';
        metric('Referência comercial',money($m['referencia']),$m['origem']);
        metric('Custo dos materiais conhecido',money($m['custo']),'Ao custo histórico registrado; arredondado por instalação');
        metric('Margem após materiais',$m['margem']===null?'N/D':money($m['margem']),service_cost_state($m));
        metric('Margem após materiais (%)',service_cost_percent($m['margem_pct']),'Não é lucro líquido');
        metric('Receitas recebidas',money($f['recebido']),'Pagamentos até hoje');
        metric('Receitas pendentes',money($f['a_receber']));
        metric('Despesas vinculadas',money($f['despesas']),'Exibidas separadamente; podem incluir materiais');
        metric('Despesas pagas',money($f['despesas_pagas']));
        echo '</div>';
        if($m['referencia_alterada'])notice('O valor do orçamento atual difere do lote de recebíveis. O relatório usa o valor registrado no lote.',true);
        if((int)$f['pagamentos_futuros'])notice('Existem pagamentos com data futura, excluídos dos valores recebidos e pagos.',true);
        echo '<div class="panel"><h2>Custos por instalação</h2><p class="muted">Inclui consumo registrado mesmo em instalação cancelada. Custos sem informação ou movimentações manuais não são estimados com o preço atual. Margem N/D quando faltam registros, há divergências ou o serviço ainda não está concluído.</p><div class="table"><table><tr><th>Instalação</th><th>Equipe</th><th>Situação</th><th>Itens com consumo</th><th>Sem custo</th><th>Mov. manuais / divergências</th><th>Custo conhecido</th></tr>';
        foreach($r['instalacoes'] as $i)echo '<tr><td><a href="?p=consumo-instalacao&amp;id='.(int)$i['id'].'">#'.(int)$i['id'].' · '.h(date('d/m/Y',strtotime($i['data']))).'</a></td><td>'.h($i['equipe']).'</td><td>'.h($i['status']).'</td><td>'.(int)$i['itens'].'</td><td>'.(int)$i['sem_custo'].'</td><td>'.(int)$i['manuais'].' / '.(int)$i['divergencias'].'</td><td>'.money($i['custo']).'</td></tr>';
        echo '</table></div>';if(!$r['instalacoes'])echo '<p>Nenhuma instalação vinculada.</p>';echo '<p class="muted">A margem após materiais usa o valor comercial menos o custo histórico dos materiais, sem mão de obra, frete, tributos, taxas ou despesas gerais. Não representa resultado contábil ou saldo de caixa.</p></div>';return;
    }
    $p=commercial_period($g);
    echo '<div class="panel"><h2>Custos por serviço</h2><form method="get" class="list-controls"><input type="hidden" name="p" value="custos-servico"><label>De<input type="date" name="inicio" value="'.h($p['inicio']).'"></label><label>Até<input type="date" name="fim" value="'.h($p['fim']).'"></label><div class="actions"><button>Filtrar</button><a class="btn secondary" href="?p=custos-servico">Limpar</a></div></form><p class="muted">Data de criação dos orçamentos, com custos registrados e pagamentos realizados até hoje. A margem é parcial, após materiais, e não representa lucro.</p></div>';
    if($p['error']!==''){notice($p['error'],true);return;}
    $where=$p['sql'];$args=$p['params'];
    $total=(int)one($d,'SELECT COUNT(*) AS n FROM orcamentos'.$where,$args)['n'];
    $paging=list_paging($total,$g['page']??1,25);
    $rs=rows($d,'SELECT id,titulo,status,total,bruto FROM orcamentos'.$where.' ORDER BY criado DESC,id DESC LIMIT '.$paging['size'].' OFFSET '.$paging['offset'],$args);
    echo '<div class="panel"><div class="table"><table><tr><th>Orçamento</th><th>Situação</th><th>Referência comercial</th><th>Custo conhecido</th><th>Margem após materiais</th><th>Qualidade dos dados</th></tr>';
    foreach($rs as $q){
        $m=service_cost_load($d,$q,$today)['metricas'];
        echo '<tr><td><a href="?p=custos-servico&amp;id='.(int)$q['id'].'">#'.(int)$q['id'].' · '.h($q['titulo']).'</a></td><td>'.h($q['status']).'</td><td>'.money($m['referencia']).'<br><small>'.h($m['origem']).'</small></td><td>'.money($m['custo']).'</td><td>'.($m['margem']===null?'N/D':money($m['margem'])).'</td><td>'.h(service_cost_state($m)).'</td></tr>';
    }
    echo '</table></div>';if(!$rs)echo '<p>Nenhum orçamento no período.</p>';
    echo '<div class="list-pagination"><small>Página '.$paging['page'].' de '.$paging['pages'].' · '.$total.' orçamentos</small><div class="actions">';
    foreach(['Anterior'=>-1,'Próxima'=>1] as $label=>$step){$page=$paging['page']+$step;if($page>=1&&$page<=$paging['pages'])echo '<a class="btn secondary" href="?'.h(http_build_query(['p'=>'custos-servico','inicio'=>$p['inicio'],'fim'=>$p['fim'],'page'=>$page])).'">'.$label.'</a>';}
    echo '</div></div></div>';
}
