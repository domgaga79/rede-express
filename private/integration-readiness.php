<?php
declare(strict_types=1);
require_once __DIR__.'/integration-control.php';

// Apenas metadados dos bancos já identificados. Isto não amplia integration_scope().
function readiness_identity(?array $e):bool{
    $allowed=['bacuri'=>'bacuridi_rede_demo_a','demo-segura'=>'bacuridi_rede_demo_b','redeecia'=>'bacuridi_rede_cliente01'];
    return $e!==null&&(int)($e['id']??0)>0&&isset($allowed[$e['slug']??''])&&$allowed[$e['slug']]===($e['db_name']??null);
}
function readiness_spec():array{
    $base=[
        'configuracoes'=>'id nome documento telefone endereco preco garantia logo',
        'clientes'=>'id nome telefone email endereco',
        'imoveis'=>'id cliente_id nome endereco',
        'orcamentos'=>'id cliente_id imovel_id titulo malha cor gancho desconto parcelas status obs area bruto total criado legado_id',
        'orcamento_itens'=>'id orcamento_id local largura altura preco area total',
        'equipes'=>'id nome responsavel telefone',
        'instalacoes'=>'id orcamento_id equipe_id data horario status observacoes',
        'materiais'=>'id nome unidade minimo custo',
        'estoque_movimentacoes'=>'id material_id instalacao_id tipo quantidade data obs',
        'financeiro'=>'id orcamento_id descricao tipo valor vencimento pago_em',
        'garantias'=>'id instalacao_id validade status obs',
        'logs'=>'id usuario_id acao criado',
        'instalacao_consumos'=>'id instalacao_id usuario_id criado',
        'instalacao_consumo_itens'=>'id consumo_id movimento_id material_id nome unidade quantidade custo_unitario',
        'orcamento_recebiveis'=>'id orcamento_id usuario_id modalidade total parcelas primeiro_vencimento criado',
        'orcamento_recebivel_parcelas'=>'id recebivel_id financeiro_id numero valor vencimento',
        'instalacao_garantias'=>'id instalacao_id garantia_id usuario_id orcamento_id cliente_id cliente_nome data_instalacao validade criado',
    ];
    $extra=['instalacao_consumos'=>[['instalacao_id']], 'instalacao_consumo_itens'=>[['movimento_id'],['consumo_id','material_id']], 'orcamento_recebiveis'=>[['orcamento_id']], 'orcamento_recebivel_parcelas'=>[['financeiro_id'],['recebivel_id','numero']], 'instalacao_garantias'=>[['instalacao_id'],['garantia_id']]];
    $fks=[
        'imoveis'=>['cliente_id'=>'clientes.id'],
        'orcamentos'=>['cliente_id'=>'clientes.id','imovel_id'=>'imoveis.id'],
        'orcamento_itens'=>['orcamento_id'=>'orcamentos.id'],
        'instalacoes'=>['orcamento_id'=>'orcamentos.id','equipe_id'=>'equipes.id'],
        'estoque_movimentacoes'=>['material_id'=>'materiais.id','instalacao_id'=>'instalacoes.id'],
        'financeiro'=>['orcamento_id'=>'orcamentos.id'],
        'garantias'=>['instalacao_id'=>'instalacoes.id'],
        'instalacao_consumos'=>['instalacao_id'=>'instalacoes.id'],
        'instalacao_consumo_itens'=>['consumo_id'=>'instalacao_consumos.id','movimento_id'=>'estoque_movimentacoes.id','material_id'=>'materiais.id'],
        'orcamento_recebiveis'=>['orcamento_id'=>'orcamentos.id'],
        'orcamento_recebivel_parcelas'=>['recebivel_id'=>'orcamento_recebiveis.id','financeiro_id'=>'financeiro.id'],
        'instalacao_garantias'=>['instalacao_id'=>'instalacoes.id','garantia_id'=>'garantias.id']
    ];
    $out=[];
    foreach($base as $table=>$cols)$out[$table]=['group'=>isset($extra[$table])?'integration':'base','columns'=>explode(' ',$cols),'unique'=>$extra[$table]??[],'fk'=>$fks[$table]??[]];
    return $out;
}
function readiness_assess(array $meta):array{
    $items=[];$summary=['base'=>['ok'=>0,'total'=>0],'integration'=>['ok'=>0,'total'=>0]];
    foreach(readiness_spec() as $table=>$spec){
        $m=$meta[$table]??null;$issues=[];
        if($m===null)$issues[]='Tabela ausente';
        else{
            if(strtolower((string)($m['engine']??''))!=='innodb')$issues[]='Engine diferente de InnoDB';
            $missing=array_diff($spec['columns'],$m['columns']??[]);
            if($missing)$issues[]='Colunas ausentes: '.implode(', ',$missing);
            if(($m['primary']??[])!==['id'])$issues[]='Chave primária id ausente ou divergente';
            foreach($spec['unique'] as $key)if(!in_array($key,$m['unique']??[],true))$issues[]='Restrição única ausente: '.implode(', ',$key);
            foreach($spec['fk'] as $col=>$ref)if(!in_array($ref,$m['fk'][$col]??[],true))$issues[]='Vínculo ausente: '.$col.' → '.$ref;
        }
        $group=$spec['group'];++$summary[$group]['total'];if(!$issues)++$summary[$group]['ok'];
        $items[]=['table'=>$table,'group'=>$group,'ok'=>!$issues,'issues'=>$issues];
    }
    return ['items'=>$items,'summary'=>$summary,'compatible'=>$summary['base']['ok']===$summary['base']['total']&&$summary['integration']['ok']===$summary['integration']['total']];
}
function readiness_metadata(PDO $d,string $expected):array{
    if((one($d,'SELECT DATABASE() AS nome')['nome']??null)!==$expected)throw new RuntimeException('Banco divergente.');
    $meta=[];$spec=readiness_spec();
    foreach(rows($d,"SELECT TABLE_NAME AS nome,ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'") as $r){
        if(!isset($spec[$r['nome']]))continue;
        $meta[$r['nome']]=['engine'=>$r['engine'],'columns'=>[],'primary'=>[],'unique'=>[],'fk'=>[]];
    }
    foreach(rows($d,'SELECT TABLE_NAME AS tbl,COLUMN_NAME AS col FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()') as $r)
        if(isset($meta[$r['tbl']]))$meta[$r['tbl']]['columns'][]=$r['col'];
    $indexes=[];
    foreach(rows($d,'SELECT TABLE_NAME AS tbl,INDEX_NAME AS idx,COLUMN_NAME AS col,SUB_PART AS prefix_len FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND NON_UNIQUE=0 ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX') as $r)
        if(isset($meta[$r['tbl']]))$indexes[$r['tbl']][$r['idx']][]=$r['prefix_len']===null?$r['col']:null;
    foreach($indexes as $tbl=>$keys)foreach($keys as $name=>$cols){
        if($name==='PRIMARY')$meta[$tbl]['primary']=$cols;
        $meta[$tbl]['unique'][]=$cols;
    }
    foreach(rows($d,'SELECT TABLE_NAME AS tbl,COLUMN_NAME AS col,REFERENCED_TABLE_NAME AS ref_table,REFERENCED_COLUMN_NAME AS ref_col FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL') as $r)
        if(isset($meta[$r['tbl']]))$meta[$r['tbl']]['fk'][$r['col']][]=$r['ref_table'].'.'.$r['ref_col'];
    return $meta;
}
function readiness_load(PDO $db,array $e):array{
    if(!readiness_identity($e)||$e['db_name']===config()['database'])throw new InvalidArgumentException('Identidade da empresa não homologada para diagnóstico.');
    $n=one($db,'SELECT COUNT(*) AS n FROM empresas WHERE db_name=?',[$e['db_name']]);
    if((int)$n['n']!==1)throw new InvalidArgumentException('Banco compartilhado ou identidade divergente.');
    return readiness_assess(readiness_metadata(tenant($e),$e['db_name']));
}
function readiness_page(PDO $db,array $u,int $id):void{
    if(!integration_super($u)){http_response_code(404);return;}
    $companies=rows($db,'SELECT id,nome,slug,db_name,ativo FROM empresas ORDER BY nome,id');
    echo '<div class="panel"><h2>Diagnóstico de prontidão</h2><p class="muted">Somente leitura de metadados. Estrutura compatível não equivale a homologação nem habilita integrações.</p><div class="table"><table><tr><th>Empresa</th><th>Conta</th><th>Escopo de integração</th><th>Diagnóstico</th></tr>';
    foreach($companies as $e)echo '<tr><td>'.h($e['nome']).'</td><td>'.($e['ativo']?'Ativa':'Bloqueada').'</td><td>'.h(integration_scope_label($e)).'</td><td>'.(readiness_identity($e)?'<a href="?p=diagnostico-integracoes&amp;id='.(int)$e['id'].'">Verificar estrutura</a>':'Identidade não homologada').'</td></tr>';
    echo '</table></div><p><a href="?p=integracoes-admin">Voltar às integrações</a></p></div>';
    if(!$id)return;
    $e=one($db,'SELECT * FROM empresas WHERE id=?',[$id]);
    if(!readiness_identity($e)){http_response_code(404);notice('Empresa não homologada para diagnóstico.',true);return;}
    try{$r=readiness_load($db,$e);}catch(Throwable $ex){error_log('Diagnóstico estrutural indisponível.');notice('Não foi possível verificar a estrutura desta empresa.',true);return;}
    echo '<div class="panel"><h2>'.h($e['nome']).'</h2><p>'.($r['compatible']?'Estrutura básica compatível':'Estrutura com pendências').'. '.(integration_policy($e,integration_control_state($db,$e))?'Integrações habilitadas.':'Integrações continuam bloqueadas.').'</p><p class="muted">Não verifica tipos de todas as colunas, integridade dos dados, permissões de escrita ou funcionamento em produção.</p></div><div class="grid report-metrics">';
    metric('Tabelas básicas',$r['summary']['base']['ok'].' / '.$r['summary']['base']['total']);
    metric('Tabelas integradas',$r['summary']['integration']['ok'].' / '.$r['summary']['integration']['total']);
    echo '</div><div class="panel"><h2>Verificações estruturais</h2><div class="table"><table><tr><th>Tabela</th><th>Grupo</th><th>Situação</th><th>Pendências</th></tr>';
    foreach($r['items'] as $item)echo '<tr><td>'.h($item['table']).'</td><td>'.($item['group']==='base'?'Base':'Integração').'</td><td><span class="tag status-'.($item['ok']?'3':'2').'">'.($item['ok']?'Compatível':'Pendente').'</span></td><td>'.h(implode('; ',$item['issues'])?:'—').'</td></tr>';
    echo '</table></div></div>';
}
