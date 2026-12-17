<?php
declare(strict_types=1);
require_once __DIR__.'/service-pending-export.php';

// Cada linha representa uma categoria de pendência de um orçamento, não um lançamento.
function pending_categories():array{
    return [
        'agenda_atrasada'=>['Instalação atrasada','Atenção'],
        'receita_vencida'=>['Recebimento vencido','Atenção'],
        'estoque_revisar'=>['Revisar estoque / custo','Revisão'],
        'receita_manual'=>['Revisar receitas manuais','Revisão'],
        'garantia_manual'=>['Revisar garantias manuais','Revisão'],
        'agenda_faltante'=>['Sem instalação ativa','Pendente'],
        'consumo_faltante'=>['Consumo não registrado','Pendente'],
        'receita_faltante'=>['Sem recebíveis','Pendente'],
        'garantia_faltante'=>['Garantia não emitida','Pendente']
    ];
}
function pending_filter(array $g):array{
    $kind=$g['tipo']??'';
    if(!is_string($kind)||($kind!==''&&!isset(pending_categories()[$kind])))throw new InvalidArgumentException('Categoria de pendência inválida.');
    return ['tipo'=>$kind,'q'=>list_text($g['q']??null)];
}
function pending_source(string $today,array $filter):array{
    if($today===''||list_date($today)!==$today)throw new InvalidArgumentException('Data de referência inválida.');
    $sql=<<<'SQL'
SELECT o.id,o.titulo,o.status,c.nome AS cliente,p.tipo,p.n,p.prioridade
FROM (
 SELECT i.orcamento_id,'agenda_atrasada' AS tipo,COUNT(*) AS n,1 AS prioridade
 FROM instalacoes i WHERE i.status NOT IN ('Cancelada','Concluída') AND i.data<? GROUP BY i.orcamento_id
 UNION ALL
 SELECT f.orcamento_id,'receita_vencida',COUNT(*),1 FROM financeiro f
 WHERE f.orcamento_id IS NOT NULL AND f.tipo='Receita' AND f.pago_em IS NULL AND f.vencimento<? GROUP BY f.orcamento_id
 UNION ALL
 SELECT i.orcamento_id,'estoque_revisar',COUNT(*),2 FROM instalacoes i
 LEFT JOIN instalacao_consumos b ON b.instalacao_id=i.id
 WHERE i.status<>'Cancelada' AND (
 EXISTS (SELECT 1 FROM estoque_movimentacoes m LEFT JOIN instalacao_consumo_itens x ON x.movimento_id=m.id WHERE m.instalacao_id=i.id AND x.id IS NULL)
 OR EXISTS (SELECT 1 FROM instalacao_consumo_itens x JOIN estoque_movimentacoes m ON m.id=x.movimento_id WHERE x.consumo_id=b.id AND (x.custo_unitario IS NULL OR x.custo_unitario<=0 OR m.instalacao_id IS NULL OR m.instalacao_id<>i.id OR m.material_id<>x.material_id OR m.tipo<>'Saída' OR m.quantidade<>x.quantidade OR m.data>?))
 OR (b.id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM instalacao_consumo_itens x WHERE x.consumo_id=b.id))
 ) GROUP BY i.orcamento_id
 UNION ALL
 SELECT o.id,'receita_manual',1,2 FROM orcamentos o
 WHERE NOT EXISTS (SELECT 1 FROM orcamento_recebiveis b WHERE b.orcamento_id=o.id)
 AND EXISTS (SELECT 1 FROM financeiro f WHERE f.orcamento_id=o.id AND f.tipo='Receita')
 UNION ALL
 SELECT i.orcamento_id,'garantia_manual',COUNT(*),2 FROM instalacoes i
 LEFT JOIN instalacao_garantias b ON b.instalacao_id=i.id
 WHERE i.status<>'Cancelada' AND EXISTS (SELECT 1 FROM garantias g WHERE g.instalacao_id=i.id AND (b.id IS NULL OR g.id<>b.garantia_id)) GROUP BY i.orcamento_id
 UNION ALL
 SELECT o.id,'agenda_faltante',1,3 FROM orcamentos o
 WHERE NOT EXISTS (SELECT 1 FROM instalacoes i WHERE i.orcamento_id=o.id AND i.status<>'Cancelada')
 UNION ALL
 SELECT i.orcamento_id,'consumo_faltante',COUNT(*),3 FROM instalacoes i
 WHERE i.status='Concluída' AND i.data<=?
 AND NOT EXISTS (SELECT 1 FROM instalacao_consumos b WHERE b.instalacao_id=i.id)
 AND NOT EXISTS (SELECT 1 FROM estoque_movimentacoes m WHERE m.instalacao_id=i.id)
 GROUP BY i.orcamento_id
 UNION ALL
 SELECT o.id,'receita_faltante',1,3 FROM orcamentos o
 WHERE NOT EXISTS (SELECT 1 FROM orcamento_recebiveis b WHERE b.orcamento_id=o.id)
 AND NOT EXISTS (SELECT 1 FROM financeiro f WHERE f.orcamento_id=o.id AND f.tipo='Receita')
 UNION ALL
 SELECT i.orcamento_id,'garantia_faltante',COUNT(*),3 FROM instalacoes i
 WHERE i.status='Concluída' AND i.data<=?
 AND NOT EXISTS (SELECT 1 FROM garantias g WHERE g.instalacao_id=i.id)
 AND NOT EXISTS (SELECT 1 FROM instalacao_garantias b WHERE b.instalacao_id=i.id)
 GROUP BY i.orcamento_id
) p JOIN orcamentos o ON o.id=p.orcamento_id JOIN clientes c ON c.id=o.cliente_id
WHERE o.status IN ('Aprovado','Concluído')
SQL;
    $params=array_fill(0,5,$today);
    if($filter['q']!==''){
        $sql.=" AND (o.titulo LIKE ? ESCAPE '!' OR c.nome LIKE ? ESCAPE '!' OR CAST(o.id AS CHAR) LIKE ? ESCAPE '!')";
        $params=array_merge($params,array_fill(0,3,list_like(ltrim($filter['q'],'#'))));
    }
    return ['sql'=>$sql,'params'=>$params];
}
// Reutilizado no painel e na central: uma única consulta agregada.
function pending_summary(PDO $d,array $s):array{
    $summary=array_fill_keys(array_keys(pending_categories()),0);
    foreach(rows($d,'SELECT tipo,COUNT(*) AS n FROM ('.$s['sql'].') pend GROUP BY tipo',$s['params']) as $r)
        $summary[$r['tipo']]=(int)$r['n'];
    return $summary;
}
function pending_load(PDO $d,array $g,string $today):array{
    $f=pending_filter($g);$s=pending_source($today,$f);
    $summary=pending_summary($d,$s);
    $total=$f['tipo']===''?array_sum($summary):$summary[$f['tipo']];
    $p=list_paging($total,$g['pg']??1,25);
    $query=pending_ordered_query($s,$f);
    $items=rows($d,$query['sql'].' LIMIT '.$p['size'].' OFFSET '.$p['offset'],$query['params']);
    return ['summary'=>$summary,'rows'=>$items,'paging'=>$p,'state'=>['p'=>'pendencias-servico','q'=>$f['q'],'tipo'=>$f['tipo']]];
}
function pending_page(PDO $d,array $g):void{
    try{$r=pending_load($d,$g,date('Y-m-d'));}catch(InvalidArgumentException $ex){notice($ex->getMessage(),true);return;}
    $f=$r['state'];$categories=pending_categories();$s=$r['summary'];
    echo '<div class="panel"><h2>Pendências operacionais</h2><p class="muted">Orçamentos aprovados ou concluídos. Cada categoria conta uma vez por orçamento; o número de registros envolvidos aparece na tabela. Não são gerados lançamentos automaticamente.</p><form method="get" class="list-controls"><input type="hidden" name="p" value="pendencias-servico"><label>Pesquisar<input type="search" name="q" maxlength="150" value="'.h($f['q']).'" placeholder="Orçamento ou cliente"></label><label>Categoria<select name="tipo"><option value="">Todas</option>';
    foreach($categories as $k=>$data)echo '<option value="'.h($k).'"'.($f['tipo']===$k?' selected':'').'>'.h($data[0]).'</option>';
    echo '</select></label><div class="actions"><button>Filtrar</button><a class="btn secondary" href="?p=pendencias-servico">Limpar</a></div></form><div class="actions"><a class="btn secondary" href="'.list_url(array_replace($f,['p'=>'pendencias-servico-csv'])).'">Exportar resultados (CSV)</a></div></div><div class="grid report-metrics">';
    metric('Pendências identificadas',(string)array_sum($s),'Categorias por orçamento');
    metric('Requerem atenção',(string)($s['agenda_atrasada']+$s['receita_vencida']),'Instalações e receitas em atraso');
    metric('Revisão de registros',(string)($s['estoque_revisar']+$s['receita_manual']+$s['garantia_manual']),'Movimentações e registros manuais');
    echo '</div><div class="panel"><h2>Ocorrências por categoria</h2><div class="actions">';
    foreach($categories as $k=>$data)echo '<a class="btn'.($f['tipo']===$k?'':' secondary').'" href="'.list_url(array_replace($f,['tipo'=>$k])).'">'.h($data[0]).' · '.$s[$k].'</a>';
    echo '</div></div><div class="panel"><div class="table"><table><thead><tr><th>Serviço</th><th>Cliente</th><th>Pendência</th><th>Registros</th><th>Ação</th></tr></thead><tbody>';
    foreach($r['rows'] as $i){$id=(int)$i['id'];$cat=$categories[$i['tipo']];$color=(int)$i['prioridade']===1?'4':((int)$i['prioridade']===2?'2':'1');
        echo '<tr><td><a href="?p=fluxo-servico&amp;id='.$id.'">#'.$id.' · '.h($i['titulo']).'</a><br><small>'.h($i['status']).'</small></td><td>'.h($i['cliente']).'</td><td>'.h($cat[0]).'<br><span class="tag status-'.$color.'">'.h($cat[1]).'</span></td><td>'.(int)$i['n'].'</td><td><a href="?p=fluxo-servico&amp;id='.$id.'">Ver serviço</a></td></tr>';
    }
    echo '</tbody></table></div>';if(!$r['rows'])echo '<p class="muted">Nenhuma pendência encontrada para os filtros selecionados.</p>';
    list_nav($r);echo '</div>';
}

function pending_dashboard_groups(array $summary):array{
    $groups=[
        'atencao'=>['Atrasos','4',['agenda_atrasada','receita_vencida']],
        'revisao'=>['Revisões','2',['estoque_revisar','receita_manual','garantia_manual']],
        'pendente'=>['Etapas pendentes','1',['agenda_faltante','consumo_faltante','receita_faltante','garantia_faltante']]
    ];
    $categories=pending_categories();$out=[];
    foreach($groups as $key=>[$label,$color,$types]){
        $items=[];$n=0;
        foreach($types as $type){
            $count=max(0,(int)($summary[$type]??0));$n+=$count;
            $items[$type]=['label'=>$categories[$type][0],'n'=>$count];
        }
        $out[$key]=['label'=>$label,'color'=>$color,'n'=>$n,'items'=>$items];
    }
    return $out;
}
function pending_dashboard_html(array $summary):string{
    $groups=pending_dashboard_groups($summary);$total=array_sum(array_column($groups,'n'));
    $html='<section class="panel" id="dashboard-alertas"><div class="actions" style="justify-content:space-between;margin-bottom:12px"><h2 style="margin:0">Alertas operacionais</h2><a class="btn secondary" href="?p=pendencias-servico">Ver todas as pendências</a></div>';
    if($total===0)return $html.'<p class="muted" style="margin:0">Nenhuma pendência identificada nos orçamentos aprovados ou concluídos.</p></section>';
    $html.='<p class="muted" style="margin:0 0 14px">Ocorrências por categoria de orçamento; um serviço pode ter mais de uma pendência.</p><div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,220px),1fr))">';
    foreach($groups as $key=>$group){
        $html.='<div style="border:1px solid var(--line);border-radius:9px;padding:14px;min-width:0"><div class="actions" style="justify-content:space-between"><h3 style="font-size:14px;margin:0">'.h($group['label']).'</h3><span class="tag status-'.$group['color'].'" data-alerta="'.h($key).'">'.$group['n'].'</span></div>';
        foreach($group['items'] as $type=>$item){
            $html.='<p style="margin:9px 0 0;font-size:13px"><a href="?p=pendencias-servico&amp;tipo='.h($type).'">'.h($item['label']).' <strong>'.$item['n'].'</strong></a></p>';
        }
        $html.='</div>';
    }
    return $html.'</div></section>';
}
function pending_dashboard(PDO $d):void{
    try{
        echo pending_dashboard_html(pending_summary($d,pending_source(date('Y-m-d'),pending_filter([]))));
    }catch(PDOException $ex){
        error_log('Rede Express: consulta de alertas operacionais indisponível.');
        echo '<section class="panel" id="dashboard-alertas"><h2>Alertas operacionais</h2><p class="muted">Não foi possível consultar as pendências agora. Tente novamente mais tarde.</p></section>';
    }
}
