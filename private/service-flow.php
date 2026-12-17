<?php
declare(strict_types=1);
require_once __DIR__.'/service-tracking.php';

// Etapas independentes: não presume pagamento, execução ou garantia.
function flow_states(array $quote,array $installations,?array $batch,bool $manualReceipts,array $metrics,string $today):array{
    $active=0;$done=0;$consumed=0;$manualStock=0;$issued=0;$manualWarranty=0;$expired=0;$cancelled=0;
    foreach($installations as $i){
        if($i['status']==='Cancelada'){$cancelled++;continue;}
        $active++;
        if($i['status']==='Concluída'&&$i['data']<=$today)$done++;
        if($i['consumo_id']&&(int)$i['itens']>0&&!(int)$i['divergencias']&&!(int)$i['manuais'])$consumed++;
        if((int)$i['manuais']||(int)$i['divergencias'])$manualStock++;
        if($i['garantia_integrada'])$issued++;
        if((int)$i['garantias']>($i['garantia_integrada']?1:0))$manualWarranty++;
        if($i['garantia_integrada']&&$i['validade']<$today)$expired++;
    }
    $commercial=receivable_eligible($quote);
    $complete=$commercial&&$active>0&&$done===$active&&$consumed===$active&&$batch!==null&&$issued===$active&&$manualWarranty===0&&$metrics['margem']!==null&&!$metrics['referencia_alterada'];
    return ['ativas'=>$active,'concluidas'=>$done,'canceladas'=>$cancelled,'consumos'=>$consumed,'manuais_estoque'=>$manualStock,'garantias'=>$issued,'manuais_garantia'=>$manualWarranty,'vencidas'=>$expired,
        'agenda'=>$active?($done===$active?'Instalações concluídas':($done.' de '.$active.' concluídas')):($cancelled?'Somente canceladas':'Sem instalação'),
        'consumo'=>$manualStock?'Revisar movimentações':($active&&$consumed===$active?'Consumo registrado':($active?$consumed.' de '.$active.' registradas':'Sem instalação ativa')),
        'recebiveis'=>$batch?'Recebíveis integrados':($manualReceipts?'Receitas manuais':'Sem recebíveis'),
        'custos'=>$metrics['margem']===null?'N/D':($metrics['referencia_alterada']?'Revisar valor comercial':'Margem após materiais disponível'),
        'posvenda'=>$manualWarranty?'Garantias manuais / revisar':($active&&$issued===$active?'Garantias integradas':($active?$issued.' de '.$active.' integradas':'Sem instalação ativa')),
        'integrado'=>$complete];
}
function flow_load(PDO $d,array $quote,string $today):array{
    $id=(int)$quote['id'];$cost=service_cost_load($d,$quote,$today);$batch=receivable_existing($d,$id);
    $installations=$cost['instalacoes'];
    foreach($installations as &$i){
        $w=warranty_existing($d,(int)$i['id']);
        $i['garantia_integrada']=$w!==null;$i['validade']=$w['validade']??null;$i['status_garantia']=$w['status']??null;
        $i['garantias']=(int)one($d,'SELECT COUNT(*) AS n FROM garantias WHERE instalacao_id=?',[$i['id']])['n'];
        $i['garantia_id']=$w['garantia_id']??null;
    }unset($i);
    return ['estados'=>flow_states($quote,$installations,$batch,$batch===null&&receivable_has_manual($d,$id),$cost['metricas'],$today),'instalacoes'=>$installations,'custos'=>$cost['metricas'],'financeiro'=>$cost['financeiro'],'recebiveis'=>$batch];
}
function flow_page(PDO $d,int $id,array $g):void{
    $today=date('Y-m-d');
    if($id){
        $q=schedule_quote($d,$id);
        if(!$q){http_response_code(404);notice('Orçamento inexistente.',true);return;}
        $r=flow_load($d,$q,$today);$s=$r['estados'];$m=$r['custos'];$f=$r['financeiro'];
        echo '<div class="panel"><h2>Serviço · orçamento #'.$id.' · '.h($q['titulo']).'</h2><p>Cliente: '.h($q['cliente']).' · '.h($q['status']).'</p><div class="actions"><a href="?p=fluxo-servico">Todos os serviços</a><a href="?p=orcamento&amp;id='.$id.'">Abrir orçamento</a><a href="?p=proposta&amp;id='.$id.'">Proposta</a></div><p><b>'.($s['integrado']?'Integrações registradas':'Fluxo com etapas pendentes ou para revisão').'</b></p><p class="muted">Etapas independentes, sem execução automática. Integrações registradas não significam pagamento integral ou garantia ainda vigente.</p></div>';
        echo '<div class="grid report-metrics">';
        metric('Referência comercial',money($m['referencia']),$m['origem']);
        metric('Recebido',money($f['recebido']),'Pagamentos até hoje');
        metric('A receber',money($f['a_receber']),'Lançamentos pendentes');
        metric('Custo histórico conhecido',money($m['custo']),'Materiais');
        metric('Margem após materiais',$m['margem']===null?'N/D':money($m['margem']),'Não é lucro líquido');
        metric('Garantias integradas',(string)$s['garantias'],$s['vencidas'].' com validade ultrapassada');
        echo '</div>';
        echo '<div class="panel"><h2>Etapas do serviço</h2><div class="table"><table><tr><th>Etapa</th><th>Situação</th><th>Ação</th></tr>';
        echo '<tr><td>Orçamento</td><td>'.h($q['status']).'</td><td><a href="?p=orcamento&amp;id='.$id.'">Consultar</a></td></tr>';
        echo '<tr><td>Agenda</td><td>'.h($s['agenda']).'</td><td>'.($q['status']==='Aprovado'&&!$s['ativas']?'<a href="?p=agendar-instalacao&amp;id='.$id.'">Agendar</a>':'<a href="?p=instalacoes">Agenda</a>').'</td></tr>';
        echo '<tr><td>Consumo</td><td>'.h($s['consumo']).'</td><td>Por instalação, abaixo</td></tr>';
        echo '<tr><td>Contas a receber</td><td>'.h($s['recebiveis']).'</td><td>'.($r['recebiveis']||receivable_eligible($q)?'<a href="?p=gerar-recebiveis&amp;id='.$id.'">Consultar / gerar</a>':'<a href="?p=financeiro">Financeiro</a>').'</td></tr>';
        echo '<tr><td>Custos</td><td>'.h($s['custos']).'</td><td><a href="?p=custos-servico&amp;id='.$id.'">Abrir relatório</a></td></tr>';
        echo '<tr><td>Garantias</td><td>'.h($s['posvenda']).'</td><td>Por instalação, abaixo</td></tr></table></div></div>';
        echo '<div class="panel"><h2>Instalações e pós-venda</h2><div class="table"><table><tr><th>Instalação</th><th>Equipe</th><th>Situação</th><th>Consumo</th><th>Garantia</th></tr>';
        foreach($r['instalacoes'] as $i){
            $iid=(int)$i['id'];$cons=$i['manuais']||$i['divergencias']?'Revisar':($i['consumo_id']?(int)$i['itens'].' item(ns)':'Sem registro');
            $w=$i['garantia_integrada']?'#'.(int)$i['garantia_id'].' · '.$i['status_garantia'].' · '.date('d/m/Y',strtotime($i['validade'])).($i['validade']<$today?' (validade ultrapassada)':''):($i['garantias']?'Manual':'Sem garantia');
            echo '<tr><td><a href="?p=instalacoes&amp;id='.$iid.'">#'.$iid.' · '.h(date('d/m/Y',strtotime($i['data']))).'</a></td><td>'.h($i['equipe']).'</td><td>'.h($i['status']).'</td><td><a href="?p=consumo-instalacao&amp;id='.$iid.'">'.h($cons).'</a></td><td>'.($i['garantia_integrada']||warranty_eligible($i,$today)?'<a href="?p=emitir-garantia&amp;id='.$iid.'">'.h($w).'</a>':h($w)).'</td></tr>';
        }
        echo '</table></div>';if(!$r['instalacoes'])echo '<p>Nenhuma instalação vinculada.</p>';echo '</div>';return;
    }
    $p=commercial_period($g);
    echo '<div class="panel"><h2>Fluxo por serviço</h2><form method="get" class="list-controls"><input type="hidden" name="p" value="fluxo-servico"><label>De<input type="date" name="inicio" value="'.h($p['inicio']).'"></label><label>Até<input type="date" name="fim" value="'.h($p['fim']).'"></label><div class="actions"><button>Filtrar</button><a class="btn secondary" href="?p=fluxo-servico">Limpar</a></div></form><p class="muted">Período de criação do orçamento. Situações atuais, sem alterar os registros.</p></div>';
    if($p['error']!==''){notice($p['error'],true);return;}
    tracking_panel($d,$g,$today);
    $where=$p['sql'];$args=$p['params'];$total=(int)one($d,'SELECT COUNT(*) AS n FROM orcamentos'.$where,$args)['n'];
    $paging=list_paging($total,$g['page']??1,25);
    $rs=rows($d,'SELECT id,titulo,status,total,bruto FROM orcamentos'.$where.' ORDER BY criado DESC,id DESC LIMIT '.$paging['size'].' OFFSET '.$paging['offset'],$args);
    echo '<div class="panel"><div class="table service-flow-table"><table><tr><th>Serviço</th><th>Orçamento</th><th>Agenda</th><th>Consumo</th><th>Recebíveis</th><th>Custos</th><th>Garantias</th></tr>';
    foreach($rs as $q){
        $s=flow_load($d,$q,$today)['estados'];
        echo '<tr><td><a href="?p=fluxo-servico&amp;id='.(int)$q['id'].'">#'.(int)$q['id'].' · '.h($q['titulo']).'</a></td><td>'.h($q['status']).'</td><td>'.h($s['agenda']).'</td><td>'.h($s['consumo']).'</td><td>'.h($s['recebiveis']).'</td><td>'.h($s['custos']).'</td><td>'.h($s['posvenda']).'</td></tr>';
    }
    echo '</table></div>';if(!$rs)echo '<p>Nenhum orçamento no período.</p>';
    echo '<div class="list-pagination"><small>Página '.$paging['page'].' de '.$paging['pages'].' · '.$total.' orçamentos</small><div class="actions">';
    foreach(['Anterior'=>-1,'Próxima'=>1] as $label=>$step){$page=$paging['page']+$step;if($page>=1&&$page<=$paging['pages'])echo '<a class="btn secondary" href="?'.h(http_build_query(['p'=>'fluxo-servico','inicio'=>$p['inicio'],'fim'=>$p['fim'],'page'=>$page])).'">'.$label.'</a>';}
    echo '</div></div></div>';
}
