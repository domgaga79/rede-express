<?php
declare(strict_types=1);

require_once __DIR__.'/integration-control.php';
// Proteções manuais permanecem ativas inclusive quando a funcionalidade é desabilitada.
function consumption_company(?array $e):bool{return integration_identity($e);}
function consumption_quantity(mixed $v):string{
    if(!is_string($v)||!preg_match('/^(?:0|[1-9][0-9]{0,6})(?:[.,][0-9]{1,3})?$/D',$v))throw new InvalidArgumentException('Quantidade inválida: use até três casas decimais.');
    $p=explode('.',str_replace(',','.',$v),2);
    $whole=(int)$p[0];$fraction=str_pad($p[1]??'',3,'0');
    if(($whole===0&&(int)$fraction===0)||$whole>1000000||($whole===1000000&&(int)$fraction>0))throw new InvalidArgumentException('Quantidade fora do intervalo.');
    return $whole.'.'.$fraction;
}
function consumption_payload(array $g):array{
    if(($g['confirmacao']??null)!=='1')throw new InvalidArgumentException('Confirme o consumo informado.');
    $fp=$g['fingerprint']??'';
    if(!is_string($fp)||!preg_match('/^[a-f0-9]{64}$/D',$fp))throw new InvalidArgumentException('Prévia inválida.');
    $raw=$g['quantidade']??null;
    if(!is_array($raw)||count($raw)>200)throw new InvalidArgumentException('Seleção de materiais inválida.');
    $items=[];
    foreach($raw as $key=>$v){
        $material=schedule_id($key);
        if($v==='')continue;
        $items[$material]=consumption_quantity($v);
    }
    if(!$items||count($items)>30)throw new InvalidArgumentException('Informe de 1 a 30 materiais para a baixa.');
    ksort($items,SORT_NUMERIC);
    return ['fingerprint'=>$fp,'items'=>$items];
}
function consumption_installation(PDO $d,int $id,bool $lock=false):?array{
    return one($d,'SELECT i.*,o.titulo,e.nome AS equipe FROM instalacoes i JOIN orcamentos o ON o.id=i.orcamento_id JOIN equipes e ON e.id=i.equipe_id WHERE i.id=?'.($lock?' FOR UPDATE':''),[$id]);
}
function consumption_eligible(array $i,string $today):bool{
    return in_array($i['status'],['Em execução','Concluída'],true)&&$i['data']<=$today;
}
function consumption_existing(PDO $d,int $id):?array{
    return one($d,'SELECT * FROM instalacao_consumos WHERE instalacao_id=?',[$id]);
}
function consumption_has_movements(PDO $d,int $id):bool{
    return one($d,'SELECT id FROM estoque_movimentacoes WHERE instalacao_id=? LIMIT 1',[$id])!==null;
}
function consumption_guard_manual(PDO $d,int $id,mixed $installation):void{
    if($id&&one($d,'SELECT id FROM instalacao_consumo_itens WHERE movimento_id=?',[$id]))throw new InvalidArgumentException('Movimentação de consumo integrada não pode ser editada manualmente.');
    if($installation!==''&&$installation!==null&&consumption_existing($d,schedule_id($installation)))throw new InvalidArgumentException('Instalação já possui consumo integrado. Não adicione movimentações manuais.');
}
// Chamador mantém a trava cooperativa de escrita da empresa.
function consumption_apply(PDO $d,int $id,int $uid,array $g,string $today):int{
    if($uid<1||$today===''||list_date($today)!==$today)throw new InvalidArgumentException('Referência inválida.');
    $p=consumption_payload($g);
    $d->beginTransaction();
    try{
        $i=consumption_installation($d,$id,true);
        if(!$i||!consumption_eligible($i,$today))throw new InvalidArgumentException('Somente instalações em execução ou concluídas, sem data futura.');
        if(!hash_equals(schedule_fingerprint($i),$p['fingerprint']))throw new InvalidArgumentException('A instalação foi alterada. Atualize a prévia.');
        if(consumption_existing($d,$id)||consumption_has_movements($d,$id))throw new InvalidArgumentException('Já existem movimentações ou consumo vinculado a esta instalação.');
        $materials=[];
        foreach($p['items'] as $material=>$quantity){
            $m=one($d,'SELECT * FROM materiais WHERE id=? FOR UPDATE',[$material]);
            if(!$m)throw new InvalidArgumentException('Material não encontrado.');
            $r=one($d,"SELECT COALESCE(SUM(CASE WHEN tipo='Entrada' AND quantidade>0 THEN quantidade WHEN tipo='Saída' AND quantidade>0 THEN -quantidade ELSE 0 END),0)>=CAST(? AS DECIMAL(14,3)) AS suficiente,COALESCE(SUM(CASE WHEN tipo NOT IN ('Entrada','Saída') OR quantidade<=0 THEN 1 ELSE 0 END),0) AS invalidos FROM estoque_movimentacoes WHERE material_id=? AND data<=?",[$quantity,$material,$today]);
            if((int)$r['invalidos']!==0)throw new InvalidArgumentException('Revise as movimentações inválidas de '.$m['nome'].'.');
            if((int)$r['suficiente']!==1)throw new InvalidArgumentException('Saldo insuficiente para '.$m['nome'].'.');
            $materials[$material]=$m;
        }
        q($d,'INSERT INTO instalacao_consumos(instalacao_id,usuario_id) VALUES(?,?)',[$id,$uid]);$new=(int)$d->lastInsertId();
        foreach($p['items'] as $material=>$quantity){
            $m=$materials[$material];$cost=(float)$m['custo']>0?$m['custo']:null;
            q($d,"INSERT INTO estoque_movimentacoes(material_id,instalacao_id,tipo,quantidade,data,obs) VALUES(?,?,'Saída',?,?,?)",[$material,$id,$quantity,$today,'Consumo integrado #'.$new]);
            $movement=(int)$d->lastInsertId();
            q($d,'INSERT INTO instalacao_consumo_itens(consumo_id,movimento_id,material_id,nome,unidade,quantidade,custo_unitario) VALUES(?,?,?,?,?,?,?)',[$new,$movement,$material,$m['nome'],$m['unidade'],$quantity,$cost]);
        }
        audit($d,$uid,'Registrou consumo #'.$new.' da instalação #'.$id.' (RC7.2)');
        $d->commit();return $new;
    }catch(Throwable $e){if($d->inTransaction())$d->rollBack();throw $e;}
}
function consumption_page(PDO $d,int $id):void{
    $today=date('Y-m-d');$i=consumption_installation($d,$id);
    if(!$i){http_response_code(404);notice('Instalação inexistente.',true);return;}
    echo '<div class="panel"><h2>Instalação #'.$id.' · '.h($i['titulo']).'</h2><p>Equipe: '.h($i['equipe']).' · '.h($i['status']).'</p><a href="?p=instalacoes&amp;id='.$id.'">Voltar à instalação</a></div>';
    $batch=consumption_existing($d,$id);
    if($batch){
        echo '<div class="panel"><h2>Consumo registrado #'.(int)$batch['id'].'</h2><p>Registro: '.h($batch['criado']).'</p><div class="table"><table><tr><th>Material</th><th>Quantidade</th><th>Custo unitário registrado</th><th>Movimentação</th></tr>';
        foreach(rows($d,'SELECT * FROM instalacao_consumo_itens WHERE consumo_id=? ORDER BY id',[$batch['id']]) as $m)echo '<tr><td>'.h($m['nome']).'</td><td>'.h($m['quantidade'].' '.$m['unidade']).'</td><td>'.($m['custo_unitario']===null?'N/D':money($m['custo_unitario'])).'</td><td>#'.(int)$m['movimento_id'].'</td></tr>';
        echo '</table></div><p class="muted">Lote confirmado, sem nova baixa automática ou edição manual. Correção/reversão ainda não disponível neste piloto.</p></div>';return;
    }
    if(!consumption_eligible($i,$today)){notice('Somente instalações em execução ou concluídas, sem data futura.',true);return;}
    if(consumption_has_movements($d,$id)){notice('Já existem movimentações manuais vinculadas. Revise-as no estoque; a baixa integrada está bloqueada.',true);return;}
    $rs=rows($d,"SELECT m.id,m.nome,m.unidade,m.custo,COALESCE(b.saldo,0) AS saldo FROM materiais m LEFT JOIN (SELECT material_id,SUM(CASE WHEN tipo='Entrada' AND quantidade>0 THEN quantidade WHEN tipo='Saída' AND quantidade>0 THEN -quantidade ELSE 0 END) saldo FROM estoque_movimentacoes WHERE data<=? GROUP BY material_id) b ON b.material_id=m.id ORDER BY m.nome,m.id LIMIT 201",[$today]);
    if(!$rs||count($rs)>200){notice('Piloto exige de 1 a 200 materiais cadastrados.',true);return;}
    echo '<div class="panel"><h2>Materiais efetivamente utilizados</h2><p class="muted">Preencha apenas os materiais consumidos (até 30). Quantidades na unidade cadastrada. Saldo será revalidado no momento da confirmação.</p><form method="post" action="?p=consumo-instalacao&amp;id='.$id.'">'.csrf().'<input type="hidden" name="fingerprint" value="'.h(schedule_fingerprint($i)).'"><div class="table"><table><tr><th>Material</th><th>Saldo disponível hoje</th><th>Custo unitário atual</th><th>Quantidade consumida</th></tr>';
    foreach($rs as $m)echo '<tr><td>'.h($m['nome'].' · '.$m['unidade']).'</td><td>'.h($m['saldo']).'</td><td>'.((float)$m['custo']>0?money($m['custo']):'N/D').'</td><td><input type="number" name="quantidade['.(int)$m['id'].']" min="0.001" max="1000000" step="0.001" aria-label="'.h('Quantidade consumida de '.$m['nome']).'" placeholder="0,000"></td></tr>';
    echo '</table></div><p class="muted">Confirmação baixa o estoque em um único lote e registra o custo cadastrado neste momento. Não cria cobrança nem altera a instalação. Não há estorno automático neste piloto.</p><label><input type="checkbox" name="confirmacao" value="1" required style="width:auto"> Confirmo as quantidades efetivamente utilizadas.</label><div class="actions"><button>Registrar consumo</button><a class="btn secondary" href="?p=instalacoes&amp;id='.$id.'">Cancelar</a></div></form></div>';
}
