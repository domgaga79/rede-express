<?php
declare(strict_types=1);

// Piloto fechado: nenhum tenant real recebe a nova rota nesta etapa.
function schedule_pilot(?array $e,array $u):bool {
    return $e!==null&&($e['slug']??null)==='demo-segura'&&($e['db_name']??null)==='bacuridi_rede_demo_b'&&($u['perfil']??null)==='gestor'&&(int)($u['empresa_id']??0)>0&&(int)($u['empresa_id']??0)===(int)($e['id']??0);
}
function schedule_id(mixed $v):int {
    if(!is_int($v)&&!is_string($v))throw new InvalidArgumentException('Identificador inválido.');
    $s=(string)$v;
    if(!preg_match('/^[1-9][0-9]{0,9}$/D',$s)||(float)$s>2147483647)throw new InvalidArgumentException('Identificador inválido.');
    return (int)$s;
}
function schedule_payload(array $g,string $today):array {
    $date=list_date($g['data']??null);$time=$g['horario']??'';
    if($today===''||list_date($today)!==$today)throw new InvalidArgumentException('Data de referência inválida.');
    if($date===''||$date<$today)throw new InvalidArgumentException('Informe uma data a partir de hoje.');
    if(!is_string($time)||!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$time))throw new InvalidArgumentException('Horário inválido.');
    $obs=$g['observacoes']??'';
    if(!is_string($obs)||strlen($obs)>8000||mb_strlen($obs,'UTF-8')>2000)throw new InvalidArgumentException('Observações inválidas (até 2.000 caracteres).');
    if(($g['confirmacao']??null)!=='1')throw new InvalidArgumentException('Confirme o agendamento.');
    $fp=$g['fingerprint']??'';
    if(!is_string($fp)||!preg_match('/^[a-f0-9]{64}$/D',$fp))throw new InvalidArgumentException('Prévia inválida. Atualize a página.');
    return ['equipe'=>schedule_id($g['equipe']??null),'data'=>$date,'horario'=>$time.':00','observacoes'=>trim($obs),'fingerprint'=>$fp];
}
function schedule_quote(PDO $d,int $id,bool $lock=false):?array {
    return one($d,'SELECT o.*,c.nome AS cliente FROM orcamentos o JOIN clientes c ON c.id=o.cliente_id WHERE o.id=?'.($lock?' FOR UPDATE':''),[$id]);
}
function schedule_fingerprint(array $quote):string {
    ksort($quote);
    return hash('sha256',json_encode($quote,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
function schedule_state(PDO $d,int $id):array {
    return rows($d,'SELECT i.id,i.data,i.horario,i.status,e.nome AS equipe FROM instalacoes i JOIN equipes e ON e.id=i.equipe_id WHERE i.orcamento_id=? ORDER BY i.id DESC',[$id]);
}
function schedule_blocked(array $existing):bool {
    foreach($existing as $i)if($i['status']!=='Cancelada')return true;
    return false;
}
// O chamador deve manter a trava cooperativa de escrita da empresa.
function schedule_apply(PDO $d,int $id,int $uid,array $g,string $today):int {
    $p=schedule_payload($g,$today);
    if($uid<1)throw new InvalidArgumentException('Operador inválido.');
    $d->beginTransaction();
    try{
        $quote=schedule_quote($d,$id,true);
        if(!$quote||$quote['status']!=='Aprovado')throw new InvalidArgumentException('Somente orçamento aprovado pode ser agendado.');
        if(!hash_equals(schedule_fingerprint($quote),$p['fingerprint']))throw new InvalidArgumentException('O orçamento foi alterado. Atualize a prévia.');
        if(schedule_blocked(schedule_state($d,$id)))throw new InvalidArgumentException('Já existe instalação não cancelada para este orçamento. Consulte a agenda.');
        if(!one($d,'SELECT id FROM equipes WHERE id=? FOR UPDATE',[$p['equipe']]))throw new InvalidArgumentException('Equipe inválida.');
        if(one($d,"SELECT id FROM instalacoes WHERE equipe_id=? AND data=? AND horario=? AND status<>'Cancelada' FOR UPDATE",[$p['equipe'],$p['data'],$p['horario']]))throw new InvalidArgumentException('Equipe já possui instalação neste horário. Escolha outro horário.');
        q($d,"INSERT INTO instalacoes(orcamento_id,equipe_id,data,horario,status,observacoes) VALUES(?,?,?,?,'Agendada',?)",[$id,$p['equipe'],$p['data'],$p['horario'],$p['observacoes']]);
        $new=(int)$d->lastInsertId();
        audit($d,$uid,'Agendou instalação #'.$new.' do orçamento #'.$id.' (fluxo RC7)');
        $d->commit();
        return $new;
    }catch(Throwable $e){if($d->inTransaction())$d->rollBack();throw $e;}
}
function schedule_page(PDO $d,int $id):void {
    $quote=schedule_quote($d,$id);
    if(!$quote){http_response_code(404);notice('Orçamento inexistente.',true);return;}
    echo '<div class="panel"><h2>Orçamento #'.$id.' · '.h($quote['titulo']).'</h2><p>Cliente: '.h($quote['cliente']).' · Situação: '.h($quote['status']).'</p><p>Valor à vista: '.money($quote['total']).'</p><div class="actions"><a href="?p=orcamento&id='.$id.'">Voltar ao orçamento</a><a href="?p=instalacoes">Abrir agenda</a></div></div>';
    $existing=schedule_state($d,$id);
    if($existing){
        echo '<div class="panel"><h2>Instalações vinculadas</h2><div class="table"><table><tr><th>Instalação</th><th>Equipe</th><th>Data / horário</th><th>Situação</th></tr>';
        foreach($existing as $i) echo '<tr><td><a href="?p=instalacoes&id='.(int)$i['id'].'">#'.(int)$i['id'].'</a></td><td>'.h($i['equipe']).'</td><td>'.h(date('d/m/Y',strtotime($i['data'])).' · '.substr($i['horario'],0,5)).'</td><td>'.h($i['status']).'</td></tr>';
        echo '</table></div></div>';
    }
    if($quote['status']!=='Aprovado'){notice('Somente orçamento aprovado pode ser agendado.',true);return;}
    if(schedule_blocked($existing)){notice('Já existe instalação não cancelada. Consulte a agenda.');return;}
    $teams=rows($d,'SELECT id,nome FROM equipes ORDER BY nome,id');
    if(!$teams){notice('Cadastre uma equipe antes de agendar.',true);return;}
    echo '<div class="panel"><h2>Agendar instalação</h2><form method="post" action="?p=agendar-instalacao&id='.$id.'">'.csrf().'<input type="hidden" name="fingerprint" value="'.h(schedule_fingerprint($quote)).'"><div class="fields"><label>Equipe<select name="equipe" required><option value="">Selecione</option>';
    foreach($teams as $t)echo '<option value="'.(int)$t['id'].'">'.h($t['nome']).'</option>';
    echo '</select></label><label>Data<input type="date" name="data" min="'.h(date('Y-m-d')).'" required></label><label>Horário<input type="time" name="horario" required></label></div><label>Observações<textarea name="observacoes" maxlength="2000"></textarea></label><p class="muted">A confirmação cria somente uma instalação agendada. O sistema verifica coincidência de horário, não a duração do serviço. Não altera orçamento, estoque ou financeiro.</p><label><input type="checkbox" name="confirmacao" value="1" required style="width:auto"> Confirmo o agendamento desta instalação.</label><div class="actions"><button>Confirmar agendamento</button><a class="btn secondary" href="?p=orcamento&id='.$id.'">Cancelar</a></div></form></div>';
}
