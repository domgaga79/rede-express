<?php
declare(strict_types=1);

function stock_report_period(array $g,string $today):array {
    if($today===''||list_date($today)!==$today)throw new InvalidArgumentException('Data de referência inválida.');
    $p=commercial_period($g);
    $p['referencia']=$today;
    $w=['data<=?'];$a=[$today];
    if($p['error']!==''){$p['sql']=' WHERE 1=0';$p['params']=[];return $p;}
    if($p['inicio']!==''){$w[]='data>=?';$a[]=$p['inicio'];}
    if($p['fim']!==''){$w[]='data<=?';$a[]=$p['fim'];}
    $p['sql']=' WHERE '.implode(' AND ',$w);$p['params']=$a;
    return $p;
}
function stock_report_status(float $balance,float $minimum):string {
    if($balance<0)return 'Negativo';
    if($balance===0.0)return 'Zerado';
    if($minimum>0&&$balance<=$minimum)return 'No mínimo ou abaixo';
    return 'Disponível';
}
function stock_report_metrics(array $materials):array {
    $r=['materiais'=>count($materials),'negativos'=>0,'zerados'=>0,'minimo'=>0,'disponiveis'=>0,'reposicao'=>0,'valor'=>0.0,'sem_custo'=>0,'movimentos'=>0,'consumo_estimado'=>0.0,'futuros'=>0,'invalidos'=>0,'minimo_invalido'=>0];
    foreach($materials as $m){
        $balance=(float)$m['saldo'];$minimum=(float)$m['minimo'];$cost=(float)$m['custo'];
        $status=stock_report_status($balance,$minimum);
        $key=match($status){'Negativo'=>'negativos','Zerado'=>'zerados','No mínimo ou abaixo'=>'minimo',default=>'disponiveis'};
        $r[$key]++;
        if($key!=='disponiveis')$r['reposicao']++;
        if($minimum<0)$r['minimo_invalido']++;
        if($cost<=0){$r['sem_custo']++;}else{
            $r['valor']+=max(0,$balance)*$cost;
            $r['consumo_estimado']+=(float)$m['saidas']*$cost;
        }
        $r['movimentos']+=(int)$m['movimentos'];
        $r['futuros']+=(int)$m['futuros'];
        $r['invalidos']+=(int)$m['invalidos'];
    }
    return $r;
}
function stock_report_load(PDO $d,array $p):array {
    if($p['error']!=='')throw new InvalidArgumentException($p['error']);
    $valid="tipo IN ('Entrada','Saída') AND quantidade>0";
    $today=$p['referencia'];
    $balance="SELECT material_id,SUM(CASE WHEN data<=? AND $valid THEN CASE WHEN tipo='Entrada' THEN quantidade ELSE -quantidade END ELSE 0 END) AS saldo,SUM(CASE WHEN data>? THEN 1 ELSE 0 END) AS futuros,SUM(CASE WHEN data<=? AND NOT ($valid) THEN 1 ELSE 0 END) AS invalidos FROM estoque_movimentacoes GROUP BY material_id";
    $period="SELECT material_id,SUM(CASE WHEN tipo='Entrada' AND quantidade>0 THEN quantidade ELSE 0 END) AS entradas,SUM(CASE WHEN tipo='Saída' AND quantidade>0 THEN quantidade ELSE 0 END) AS saidas,SUM(CASE WHEN tipo='Saída' AND quantidade>0 AND instalacao_id IS NOT NULL THEN quantidade ELSE 0 END) AS saidas_instalacoes,SUM(CASE WHEN $valid THEN 1 ELSE 0 END) AS movimentos FROM estoque_movimentacoes".$p['sql']." GROUP BY material_id";
    $materials=rows($d,"SELECT m.id,m.nome,m.unidade,m.minimo,m.custo,COALESCE(b.saldo,0) AS saldo,COALESCE(b.futuros,0) AS futuros,COALESCE(b.invalidos,0) AS invalidos,COALESCE(v.entradas,0) AS entradas,COALESCE(v.saidas,0) AS saidas,COALESCE(v.saidas_instalacoes,0) AS saidas_instalacoes,COALESCE(v.movimentos,0) AS movimentos FROM materiais m LEFT JOIN ($balance) b ON b.material_id=m.id LEFT JOIN ($period) v ON v.material_id=m.id ORDER BY m.nome,m.id",[$today,$today,$today,...$p['params']]);
    $alerts=array_values(array_filter($materials,fn($m)=>stock_report_status((float)$m['saldo'],(float)$m['minimo'])!=='Disponível'));
    $rank=['Negativo'=>0,'Zerado'=>1,'No mínimo ou abaixo'=>2];
    usort($alerts,fn($a,$b)=>($rank[stock_report_status((float)$a['saldo'],(float)$a['minimo'])]<=>$rank[stock_report_status((float)$b['saldo'],(float)$b['minimo'])])?:strcmp($a['nome'],$b['nome'])?:((int)$a['id']<=>(int)$b['id']));
    return ['totais'=>stock_report_metrics($materials),'materiais'=>$materials,'alertas'=>$alerts];
}
function stock_report_quantity(mixed $n):string {
    return number_format((float)$n,3,',','.');
}
function stock_report_page(PDO $d,array $g):void {
    $p=stock_report_period($g,date('Y-m-d'));
    echo '<div class="panel"><h2>Movimentações no período</h2><form method="get" class="list-controls"><input type="hidden" name="p" value="relatorios-estoque"><label>De<input type="date" name="inicio" value="'.h($p['inicio']).'"></label><label>Até<input type="date" name="fim" value="'.h($p['fim']).'"></label><div class="actions"><button>Filtrar</button><a class="btn secondary" href="?p=relatorios-estoque">Limpar</a></div></form><p class="muted">Saldo atual calculado por todas as movimentações válidas até '.h(date('d/m/Y')).'. O filtro altera apenas entradas, saídas e consumo do período.</p><div class="actions"><a href="?p=estoque">Abrir movimentações</a><a href="?p=materiais">Gerenciar materiais</a></div></div>';
    if($p['error']!==''){notice($p['error'],true);return;}
    $f=stock_report_load($d,$p);$r=$f['totais'];
    echo '<div class="grid report-metrics">';
    metric('Materiais cadastrados',(string)$r['materiais']);
    metric('Atenção à reposição',(string)$r['reposicao'],'Zerados, negativos ou no mínimo');
    metric('Estoque zerado',(string)$r['zerados']);
    metric('Saldo negativo',(string)$r['negativos']);
    metric('No mínimo ou abaixo',(string)$r['minimo'],'Somente saldo positivo');
    metric('Valor estimado em estoque',money($r['valor']),'Saldo positivo × custo cadastrado');
    metric('Movimentações no período',(string)$r['movimentos']);
    metric('Custo estimado das saídas',money($r['consumo_estimado']),'Custo unitário atual');
    echo '</div>';
    if($r['futuros'])notice($r['futuros'].' movimentação(ões) futura(s), excluída(s) dos indicadores. Revise as datas.',true);
    if($r['invalidos'])notice($r['invalidos'].' movimentação(ões) com tipo ou quantidade inválida, excluída(s) dos cálculos. Revise os registros.',true);
    if($r['sem_custo'])notice($r['sem_custo'].' material(is) sem custo positivo cadastrado. A estimativa financeira é parcial.',true);
    if($r['minimo_invalido'])notice($r['minimo_invalido'].' material(is) com mínimo negativo cadastrado. Revise os parâmetros.',true);
    echo '<div class="panel"><h2>Alertas de reposição</h2><div class="table"><table><tr><th>Material</th><th>Unidade</th><th>Saldo atual</th><th>Mínimo</th><th>Falta até o mínimo</th><th>Situação</th></tr>';
    foreach($f['alertas'] as $m)echo '<tr><td><a href="?p=materiais&id='.(int)$m['id'].'">'.h($m['nome']).'</a></td><td>'.h($m['unidade']).'</td><td>'.stock_report_quantity($m['saldo']).'</td><td>'.stock_report_quantity($m['minimo']).'</td><td>'.stock_report_quantity(max(0,max(0,(float)$m['minimo'])-(float)$m['saldo'])).'</td><td>'.h(stock_report_status((float)$m['saldo'],(float)$m['minimo'])).'</td></tr>';
    echo '</table></div>';if(!$f['alertas'])echo '<p>Nenhum alerta de reposição.</p>';echo '</div>';
    echo '<div class="panel"><h2>Saldo e consumo por material</h2><p class="muted">Quantidades na unidade cadastrada. Não são somadas unidades diferentes. Saídas vinculadas a instalações são parte das saídas totais, não representam necessariamente consumo efetivo.</p><div class="table"><table><tr><th>Material</th><th>Unidade</th><th>Saldo atual</th><th>Entradas</th><th>Saídas</th><th>Saídas p/ instalações</th><th>Custo unitário atual</th><th>Valor estimado do saldo</th></tr>';
    foreach($f['materiais'] as $m){
        $cost=(float)$m['custo'];
        echo '<tr><td><a href="?p=materiais&id='.(int)$m['id'].'">'.h($m['nome']).'</a></td><td>'.h($m['unidade']).'</td><td>'.stock_report_quantity($m['saldo']).'</td><td>'.stock_report_quantity($m['entradas']).'</td><td>'.stock_report_quantity($m['saidas']).'</td><td>'.stock_report_quantity($m['saidas_instalacoes']).'</td><td>'.($cost>0?money($cost):'N/D').'</td><td>'.($cost>0&&(float)$m['saldo']>=0?money((float)$m['saldo']*$cost):'N/D').'</td></tr>';
    }
    echo '</table></div>';if(!$f['materiais'])echo '<p>Nenhum material cadastrado.</p>';echo '<p class="muted">Estimativas ao custo atual cadastrado, sem custo histórico de aquisição; não são avaliação contábil do estoque.</p></div>';
}
