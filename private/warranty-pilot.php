<?php
declare(strict_types=1);

// Prazo informado pelo gestor; não presume início real ou duração contratual.
function warranty_eligible(array $i,string $today):bool{
    return list_date($today)===$today&&$today!==''&&($i['status']??null)==='Concluída'&&list_date($i['data']??null)!==''&&$i['data']<=$today;
}
function warranty_validity(mixed $v,string $today):string{
    $date=list_date($v);
    if($today===''||list_date($today)!==$today||$date===''||$date<$today)throw new InvalidArgumentException('Informe uma validade a partir de hoje.');
    return $date;
}
function warranty_installation(PDO $d,int $id,bool $lock=false):?array{
    return one($d,'SELECT i.*,o.titulo,o.cliente_id,c.nome AS cliente,e.nome AS equipe FROM instalacoes i JOIN orcamentos o ON o.id=i.orcamento_id JOIN clientes c ON c.id=o.cliente_id JOIN equipes e ON e.id=i.equipe_id WHERE i.id=?'.($lock?' FOR UPDATE':''),[$id]);
}
function warranty_existing(PDO $d,int $id):?array{
    return one($d,'SELECT w.*,g.status,g.obs FROM instalacao_garantias w JOIN garantias g ON g.id=w.garantia_id WHERE w.instalacao_id=?',[$id]);
}
function warranty_has_manual(PDO $d,int $id):bool{
    return one($d,'SELECT id FROM garantias WHERE instalacao_id=? LIMIT 1',[$id])!==null;
}
function warranty_fingerprint(array $i,string $validity):string{
    return schedule_fingerprint(['instalacao'=>schedule_fingerprint($i),'validade'=>$validity]);
}
// Chamador mantém a trava cooperativa de escrita da empresa.
function warranty_apply(PDO $d,int $id,int $uid,array $g,string $today):int{
    if($uid<1||($g['confirmacao']??null)!=='1')throw new InvalidArgumentException('Confirme a emissão da garantia.');
    $date=warranty_validity($g['validade']??null,$today);
    $fp=$g['fingerprint']??'';
    if(!is_string($fp)||!preg_match('/^[a-f0-9]{64}$/D',$fp))throw new InvalidArgumentException('Prévia inválida.');
    $d->beginTransaction();
    try{
        $i=warranty_installation($d,$id,true);
        if(!$i||!warranty_eligible($i,$today))throw new InvalidArgumentException('Somente instalações concluídas, sem data futura.');
        if(!hash_equals(warranty_fingerprint($i,$date),$fp))throw new InvalidArgumentException('A instalação ou a validade foi alterada. Atualize a prévia.');
        if(warranty_existing($d,$id)||warranty_has_manual($d,$id))throw new InvalidArgumentException('Já existe garantia vinculada a esta instalação.');
        q($d,"INSERT INTO garantias(instalacao_id,validade,status,obs) VALUES(?,?,'Ativa','Emitida pela integração RC7.5.')",[$id,$date]);
        $gid=(int)$d->lastInsertId();
        q($d,'INSERT INTO instalacao_garantias(instalacao_id,garantia_id,usuario_id,orcamento_id,cliente_id,cliente_nome,data_instalacao,validade) VALUES(?,?,?,?,?,?,?,?)',[$id,$gid,$uid,$i['orcamento_id'],$i['cliente_id'],$i['cliente'],$i['data'],$date]);
        audit($d,$uid,'Emitiu garantia #'.$gid.' da instalação #'.$id.' (RC7.5)');
        $d->commit();return $gid;
    }catch(Throwable $e){if($d->inTransaction())$d->rollBack();throw $e;}
}
function warranty_guard_manual(PDO $d,int $id,array $data):void{
    $target=schedule_id($data['instalacao_id']);
    if($id&&($w=one($d,'SELECT * FROM instalacao_garantias WHERE garantia_id=?',[$id]))){
        if((int)$w['instalacao_id']!==$target||$w['validade']!==$data['validade'])throw new InvalidArgumentException('Garantia integrada: instalação e validade não podem ser alteradas.');
        return;
    }
    if(warranty_existing($d,$target))throw new InvalidArgumentException('Instalação já possui garantia integrada.');
}
function warranty_guard_installation(PDO $d,int $id,array $data):void{
    if(!$id||!warranty_existing($d,$id))return;
    $i=one($d,'SELECT * FROM instalacoes WHERE id=?',[$id]);
    if(!$i||(int)$i['orcamento_id']!==(int)$data['orcamento_id']||$i['data']!==$data['data']||$i['status']!==$data['status'])throw new InvalidArgumentException('Instalação com garantia integrada: orçamento, data e situação não podem ser alterados.');
}
function warranty_page(PDO $d,int $id,array $g):void{
    $i=warranty_installation($d,$id);$today=date('Y-m-d');
    if(!$i){http_response_code(404);notice('Instalação inexistente.',true);return;}
    echo '<div class="panel"><h2>Garantia da instalação #'.$id.'</h2><p>Orçamento #'.(int)$i['orcamento_id'].' · '.h($i['titulo']).'</p><p>Cliente: '.h($i['cliente']).' · Equipe: '.h($i['equipe']).'</p><p>Data registrada na agenda: '.h(date('d/m/Y',strtotime($i['data']))).' · '.h($i['status']).'</p><div class="actions"><a href="?p=instalacoes&amp;id='.$id.'">Voltar à instalação</a><a href="?p=garantias">Abrir garantias</a></div></div>';
    if($w=warranty_existing($d,$id)){
        echo '<div class="panel"><h2>Garantia integrada #'.(int)$w['garantia_id'].'</h2><p>Cliente na emissão: '.h($w['cliente_nome']).' · Orçamento #'.(int)$w['orcamento_id'].'</p><p>Emitida em '.h(date('d/m/Y',strtotime($w['criado']))).' · Validade: '.h(date('d/m/Y',strtotime($w['validade']))).' · '.h($w['status']).'</p>';
        if($w['validade']<$today&&$w['status']!=='Encerrada')echo '<p class="muted">Data de validade ultrapassada. Revise o atendimento no pós-venda.</p>';
        echo '<p>Observações: '.h($w['obs']).'</p><a class="btn" href="?p=garantias&amp;id='.(int)$w['garantia_id'].'">Acompanhar garantia</a></div>';return;
    }
    if(warranty_has_manual($d,$id)){notice('Já existe garantia vinculada a esta instalação. Consulte Garantias.',true);return;}
    if(!warranty_eligible($i,$today)){notice('Somente instalações concluídas, sem data futura.',true);return;}
    $v=$g['validade']??'';
    echo '<div class="panel"><h2>Validade da garantia</h2><form method="get" class="list-controls"><input type="hidden" name="p" value="emitir-garantia"><input type="hidden" name="id" value="'.$id.'"><label>Validade acordada<input type="date" name="validade" min="'.h($today).'" value="'.h(is_string($v)?$v:'').'" required></label><div class="actions"><button>Atualizar prévia</button></div></form><p class="muted">Informe a data acordada. A data da agenda não comprova a conclusão efetiva. Nenhum prazo é definido automaticamente.</p></div>';
    if($v==='')return;
    try{$date=warranty_validity($v,$today);}catch(InvalidArgumentException $ex){notice($ex->getMessage(),true);return;}
    echo '<div class="panel"><h2>Confirmar emissão</h2><p>Validade: '.h(date('d/m/Y',strtotime($date))).' · Situação inicial: Ativa</p><form method="post">'.csrf().'<input type="hidden" name="validade" value="'.h($date).'"><input type="hidden" name="fingerprint" value="'.h(warranty_fingerprint($i,$date)).'"><label><input type="checkbox" name="confirmacao" value="1" required> Confirmo a emissão com a validade informada.</label><div class="actions"><button>Emitir garantia</button></div></form><p class="muted">A emissão não altera orçamento, estoque, instalação ou financeiro. O acompanhamento de situação e observações permanece no pós-venda.</p></div>';
}
