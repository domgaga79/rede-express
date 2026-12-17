<?php
declare(strict_types=1);

function operational_period(array $g):array {
    $p=commercial_period($g);
    $raw=$g['equipe']??'';
    $team=0;
    if($raw!==''){
        if(!is_string($raw)||!preg_match('/^[1-9][0-9]{0,9}$/D',$raw)||(float)$raw>2147483647){
            $p['error']='Equipe inválida.';
        }else $team=(int)$raw;
    }
    $p['equipe']=$team;
    $w=[];$a=[];
    if($p['error']!==''){$p['sql']=' WHERE 1=0';$p['params']=[];return $p;}
    if($p['inicio']!==''){$w[]='i.data>=?';$a[]=$p['inicio'];}
    if($p['fim']!==''){$w[]='i.data<=?';$a[]=$p['fim'];}
    if($team){$w[]='i.equipe_id=?';$a[]=$team;}
    $p['sql']=$w?' WHERE '.implode(' AND ',$w):'';
    $p['params']=$a;
    return $p;
}
function operational_dates(string $today):array {
    if($today===''||list_date($today)!==$today)throw new InvalidArgumentException('Data de referência inválida.');
    return [$today,(new DateTimeImmutable($today))->modify('+7 days')->format('Y-m-d')];
}
function operational_metrics(array $r):array {
    $n=(int)$r['n'];
    $valid=$n-(int)$r['canceladas']-(int)$r['outras'];
    return ['conclusao'=>$valid>0?100*(int)$r['concluidas']/$valid:null];
}
function operational_load(PDO $d,array $p,string $today):array {
    [$ref,$until]=operational_dates($today);
    $sql=$p['sql'];$a=$p['params'];
    $active="i.status IN ('Agendada','Em execução')";
    $counts="COUNT(*) AS n,COALESCE(SUM(i.status='Agendada'),0) AS agendadas,COALESCE(SUM(i.status='Em execução'),0) AS execucao,COALESCE(SUM(i.status='Concluída'),0) AS concluidas,COALESCE(SUM(i.status='Cancelada'),0) AS canceladas,COALESCE(SUM(i.status NOT IN ('Agendada','Em execução','Concluída','Cancelada')),0) AS outras,COALESCE(SUM($active AND i.data<?),0) AS atrasadas,COALESCE(SUM($active AND i.data>=? AND i.data<=?),0) AS proximas";
    $args=[$ref,$ref,$until,...$a];
    $r=one($d,"SELECT $counts,COUNT(DISTINCT i.equipe_id) AS equipes FROM instalacoes i".$sql,$args);
    $teams=rows($d,"SELECT e.id,e.nome,$counts FROM instalacoes i JOIN equipes e ON e.id=i.equipe_id".$sql." GROUP BY e.id,e.nome ORDER BY concluidas DESC,n DESC,e.id",$args);
    $months=rows($d,"SELECT DATE_FORMAT(i.data,'%Y-%m') AS mes,COUNT(*) AS n,SUM(i.status='Concluída') AS concluidas,SUM(i.status='Cancelada') AS canceladas FROM instalacoes i".$sql." GROUP BY mes ORDER BY mes DESC LIMIT 24",$a);
    $base="SELECT i.id,i.data,i.horario,i.status,e.nome AS equipe,o.titulo,c.nome AS cliente FROM instalacoes i JOIN equipes e ON e.id=i.equipe_id JOIN orcamentos o ON o.id=i.orcamento_id JOIN clientes c ON c.id=o.cliente_id";
    $where=$sql?$sql.' AND ':' WHERE ';
    $overdue=rows($d,$base.$where.$active." AND i.data<? ORDER BY i.data,i.horario,i.id LIMIT 20",[...$a,$ref]);
    $upcoming=rows($d,$base.$where.$active." AND i.data>=? AND i.data<=? ORDER BY i.data,i.horario,i.id LIMIT 20",[...$a,$ref,$until]);
    return ['totais'=>$r,'metricas'=>operational_metrics($r),'equipes'=>$teams,'meses'=>array_reverse($months),'atrasadas'=>$overdue,'proximas'=>$upcoming];
}
function operational_percent(?float $value):string {
    return $value===null?'N/D':number_format($value,1,',','.').'%';
}
function operational_page(PDO $d,array $g):void {
    $p=operational_period($g);$today=date('Y-m-d');
    $teams=rows($d,'SELECT id,nome FROM equipes ORDER BY nome,id');
    if($p['equipe']&&!in_array($p['equipe'],array_map('intval',array_column($teams,'id')),true))$p['error']='Equipe não encontrada.';
    echo '<div class="panel"><h2>Período operacional</h2><form method="get" class="list-controls"><input type="hidden" name="p" value="relatorios-operacionais"><label>De<input type="date" name="inicio" value="'.h($p['inicio']).'"></label><label>Até<input type="date" name="fim" value="'.h($p['fim']).'"></label><label>Equipe<select name="equipe"><option value="">Todas</option>';
    foreach($teams as $e)echo '<option value="'.(int)$e['id'].'"'.($p['equipe']===(int)$e['id']?' selected':'').'>'.h($e['nome']).'</option>';
    echo '</select></label><div class="actions"><button>Filtrar</button><a class="btn secondary" href="?p=relatorios-operacionais">Limpar</a></div></form><p class="muted">Data agendada e situação atual. Sem datas: todos os registros. Referência: '.h(date('d/m/Y')).'.</p><a href="?p=instalacoes">Abrir agenda</a></div>';
    if($p['error']!==''){notice($p['error'],true);return;}
    $f=operational_load($d,$p,$today);$r=$f['totais'];
    echo '<div class="grid report-metrics">';
    metric('Instalações registradas',(string)$r['n']);
    metric('Concluídas',(string)$r['concluidas']);
    metric('Agendadas',(string)$r['agendadas']);
    metric('Em execução',(string)$r['execucao']);
    metric('Pendentes em atraso',(string)$r['atrasadas'],'Data agendada anterior a hoje');
    metric('Até 7 dias',(string)$r['proximas'],'Pendentes de hoje até D+7');
    metric('Canceladas',(string)$r['canceladas']);
    metric('Taxa de conclusão',operational_percent($f['metricas']['conclusao']),'Exclui canceladas e situações desconhecidas');
    metric('Equipes com registros',(string)$r['equipes']);
    echo '</div>';
    if((int)$r['outras'])notice($r['outras'].' instalação(ões) com situação não reconhecida. Revise os registros.',true);
    echo '<div class="panel"><h2>Desempenho por equipe</h2><div class="table"><table><tr><th>Equipe</th><th>Total</th><th>Concluídas</th><th>Agendadas</th><th>Em execução</th><th>Atrasadas</th><th>Canceladas</th><th>Conclusão</th></tr>';
    foreach($f['equipes'] as $e)echo '<tr><td>'.h($e['nome']).'</td><td>'.(int)$e['n'].'</td><td>'.(int)$e['concluidas'].'</td><td>'.(int)$e['agendadas'].'</td><td>'.(int)$e['execucao'].'</td><td>'.(int)$e['atrasadas'].'</td><td>'.(int)$e['canceladas'].'</td><td>'.operational_percent(operational_metrics($e)['conclusao']).'</td></tr>';
    echo '</table></div>';if(!$f['equipes'])echo '<p>Nenhuma instalação no período.</p>';echo '<p class="muted">Indicadores por situação atual; não medem duração da instalação nem cumprimento do prazo de conclusão.</p></div>';
    echo '<div class="panel"><h2>Evolução mensal das instalações</h2><p class="muted">Até 24 meses com registros, pela data agendada.</p>';
    $max=0;foreach($f['meses'] as $v)$max=max($max,(int)$v['n']);
    foreach($f['meses'] as $v){
        echo '<div class="funnel-row"><b>'.h(substr($v['mes'],5,2).'/'.substr($v['mes'],0,4)).'</b>';
        foreach(['n'=>'Registradas','concluidas'=>'Concluídas'] as $k=>$label)echo '<div class="funnel-label"><small>'.$label.'</small><small>'.(int)$v[$k].'</small></div><div class="bar"><span style="width:'.($max?100*(int)$v[$k]/$max:0).'%"></span></div>';
        echo '<small>Canceladas: '.(int)$v['canceladas'].'</small></div>';
    }
    if(!$f['meses'])echo '<p>Sem registros.</p>';echo '</div>';
    foreach(['atrasadas'=>'Pendências em atraso','proximas'=>'Próximas instalações (até 7 dias)'] as $key=>$label){
        echo '<div class="panel"><h2>'.$label.'</h2><p class="muted">Até 20 registros pela data agendada.</p><div class="table"><table><tr><th>Instalação</th><th>Cliente</th><th>Equipe</th><th>Data / horário</th><th>Situação</th></tr>';
        foreach($f[$key] as $v)echo '<tr><td><a href="?p=instalacoes&id='.(int)$v['id'].'">'.h($v['titulo']).'</a></td><td>'.h($v['cliente']).'</td><td>'.h($v['equipe']).'</td><td>'.h(date('d/m/Y',strtotime($v['data'])).' · '.substr($v['horario'],0,5)).'</td><td>'.h($v['status']).'</td></tr>';
        echo '</table></div>';if(!$f[$key])echo '<p>Sem registros.</p>';echo '</div>';
    }
}
