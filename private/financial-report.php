<?php
declare(strict_types=1);
function financial_range(array $p,string $col):array {
    if(!in_array($col,['pago_em','vencimento'],true))throw new InvalidArgumentException('Coluna inválida.');
    $w=[];$a=[];
    if($p['error']!=='')return [' AND 1=0',[]];
    if($p['inicio']!==''){$w[]=$col.'>=?';$a[]=$p['inicio'];}
    if($p['fim']!==''){$w[]=$col.'<=?';$a[]=$p['fim'];}
    return [$w?' AND '.implode(' AND ',$w):'',$a];
}
function financial_horizons(string $today):array {
    if(list_date($today)!==$today||$today==='')throw new InvalidArgumentException('Data de referência inválida.');
    $d=new DateTimeImmutable($today);
    return array_map(fn($n)=>$d->modify('+'.$n.' days')->format('Y-m-d'),[7,15,30]);
}
function financial_load(PDO $d,array $p,string $today):array {
    $limits=financial_horizons($today);
    [$cash,$ca]=financial_range($p,'pago_em');
    [$due,$da]=financial_range($p,'vencimento');
    $real=one($d,"SELECT COALESCE(SUM(CASE WHEN tipo='Receita' THEN valor ELSE 0 END),0) AS receitas,COALESCE(SUM(CASE WHEN tipo='Despesa' THEN valor ELSE 0 END),0) AS despesas,COUNT(*) AS n FROM financeiro WHERE pago_em IS NOT NULL AND pago_em<=? AND tipo IN ('Receita','Despesa')".$cash,[$today,...$ca]);
    $pending=rows($d,"SELECT tipo,COUNT(*) AS n,SUM(valor) AS total,SUM(CASE WHEN vencimento<? THEN valor ELSE 0 END) AS vencido,SUM(CASE WHEN vencimento>=? AND vencimento<=? THEN valor ELSE 0 END) AS dias7,SUM(CASE WHEN vencimento>=? AND vencimento<=? THEN valor ELSE 0 END) AS dias15,SUM(CASE WHEN vencimento>=? AND vencimento<=? THEN valor ELSE 0 END) AS dias30 FROM financeiro WHERE pago_em IS NULL AND tipo IN ('Receita','Despesa')".$due." GROUP BY tipo",[$today,$today,$limits[0],$today,$limits[1],$today,$limits[2],...$da]);
    $months=rows($d,"SELECT DATE_FORMAT(pago_em,'%Y-%m') AS mes,SUM(CASE WHEN tipo='Receita' THEN valor ELSE 0 END) AS receitas,SUM(CASE WHEN tipo='Despesa' THEN valor ELSE 0 END) AS despesas FROM financeiro WHERE pago_em IS NOT NULL AND pago_em<=? AND tipo IN ('Receita','Despesa')".$cash." GROUP BY mes ORDER BY mes DESC LIMIT 24",[$today,...$ca]);
    $overdue=rows($d,"SELECT id,descricao,tipo,valor,vencimento FROM financeiro WHERE pago_em IS NULL AND vencimento<? AND tipo IN ('Receita','Despesa')".$due." ORDER BY vencimento,id LIMIT 20",[$today,...$da]);
    $upcoming=rows($d,"SELECT id,descricao,tipo,valor,vencimento FROM financeiro WHERE pago_em IS NULL AND vencimento>=? AND vencimento<=? AND tipo IN ('Receita','Despesa')".$due." ORDER BY vencimento,id LIMIT 20",[$today,$limits[2],...$da]);
    $future=one($d,"SELECT COUNT(*) AS n FROM financeiro WHERE pago_em>?",[$today]);
    $empty=['n'=>0,'total'=>0,'vencido'=>0,'dias7'=>0,'dias15'=>0,'dias30'=>0];
    $open=array_replace(['Receita'=>$empty,'Despesa'=>$empty],array_column($pending,null,'tipo'));
    return ['realizado'=>$real,'saldo'=>(float)$real['receitas']-(float)$real['despesas'],'pendentes'=>$open,'meses'=>array_reverse($months),'vencidos'=>$overdue,'proximos'=>$upcoming,'pagamentos_futuros'=>(int)$future['n']];
}
function financial_page(PDO $d,array $g):void {
    $p=commercial_period($g);$today=date('Y-m-d');
    echo '<div class="panel"><h2>Período financeiro</h2><form method="get" class="list-controls"><input type="hidden" name="p" value="relatorios-financeiros"><label>De<input type="date" name="inicio" value="'.h($p['inicio']).'"></label><label>Até<input type="date" name="fim" value="'.h($p['fim']).'"></label><div class="actions"><button>Filtrar</button><a class="btn secondary" href="?p=relatorios-financeiros">Limpar</a></div></form><p class="muted">Realizado por data de pagamento; pendências por vencimento e situação atual. Sem datas: todos os registros. Referência: '.h(date('d/m/Y')).'.</p><a href="?p=financeiro">Abrir lançamentos financeiros</a></div>';
    if($p['error']!==''){notice($p['error'],true);return;}
    $f=financial_load($d,$p,$today);$r=$f['realizado'];$a=$f['pendentes']['Receita'];$b=$f['pendentes']['Despesa'];
    echo '<div class="grid report-metrics">';
    metric('Receitas recebidas',money($r['receitas']));metric('Despesas pagas',money($r['despesas']));metric('Resultado de caixa no período',money($f['saldo']),'Não é saldo bancário nem lucro contábil');metric('Contas a receber',money($a['total']),$a['n'].' pendentes');metric('Contas a pagar',money($b['total']),$b['n'].' pendentes');metric('Recebíveis vencidos',money($a['vencido']));metric('Despesas vencidas',money($b['vencido']));echo '</div>';
    if($f['pagamentos_futuros'])notice($f['pagamentos_futuros'].' lançamento(s) com data de pagamento futura, excluídos do caixa realizado. Revise os lançamentos.',true);
    echo '<div class="panel"><h2>Vencimentos previstos</h2><p class="muted">Valores pendentes acumulados de hoje até cada horizonte, dentro do filtro. Não some as colunas.</p><div class="table"><table><tr><th>Horizonte</th><th>A receber</th><th>A pagar</th><th>Diferença prevista</th></tr>';
    foreach([7,15,30] as $n){$k='dias'.$n;echo '<tr><td>Até '.$n.' dias</td><td>'.money($a[$k]).'</td><td>'.money($b[$k]).'</td><td>'.money((float)$a[$k]-(float)$b[$k]).'</td></tr>';}echo '</table></div></div>';
    echo '<div class="panel"><h2>Fluxo de caixa mensal</h2><p class="muted">Até 24 meses com pagamentos registrados. Entradas e saídas efetivas até hoje.</p>';
    $max=0;foreach($f['meses'] as $v)$max=max($max,(float)$v['receitas'],(float)$v['despesas']);
    foreach($f['meses'] as $v){echo '<div class="funnel-row"><b>'.h(substr($v['mes'],5,2).'/'.substr($v['mes'],0,4)).'</b>';
        foreach(['receitas'=>'Recebido','despesas'=>'Pago'] as $k=>$label)echo '<div class="funnel-label"><small>'.$label.'</small><small>'.money($v[$k]).'</small></div><div class="bar"><span style="width:'.($max>0?max(0,min(100,100*(float)$v[$k]/$max)):0).'%"></span></div>';
        echo '<small>Resultado: '.money((float)$v['receitas']-(float)$v['despesas']).'</small></div>';
    }if(!$f['meses'])echo '<p>Nenhum pagamento registrado no período.</p>';echo '</div>';
    foreach(['vencidos'=>'Contas vencidas','proximos'=>'Próximos vencimentos (30 dias)'] as $k=>$label){
        echo '<div class="panel"><h2>'.$label.'</h2><p class="muted">Até 20 registros por ordem de vencimento.</p><div class="table"><table><tr><th>Descrição</th><th>Tipo</th><th>Vencimento</th><th>Valor</th></tr>';
        foreach($f[$k] as $v)echo '<tr><td><a href="?p=financeiro&id='.(int)$v['id'].'">'.h($v['descricao']).'</a></td><td>'.h($v['tipo']).'</td><td>'.h(date('d/m/Y',strtotime($v['vencimento']))).'</td><td>'.money($v['valor']).'</td></tr>';
        echo '</table></div>';if(!$f[$k])echo '<p>Sem registros.</p>';echo '</div>';
    }
}
