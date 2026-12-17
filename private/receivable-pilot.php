<?php
declare(strict_types=1);

function receivable_cents(mixed $value):int{
    if(!is_string($value)&&!is_int($value))throw new InvalidArgumentException('Valor monetário inválido.');
    $s=(string)$value;
    if(!preg_match('/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,2})?$/D',$s))throw new InvalidArgumentException('Valor monetário inválido.');
    $p=explode('.',$s,2);
    return (int)$p[0]*100+(int)str_pad($p[1]??'',2,'0');
}
function receivable_decimal(int $cents):string{return intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);}
function receivable_eligible(array $quote):bool{return in_array($quote['status']??null,['Aprovado','Concluído'],true);}
function receivable_plan(array $quote,mixed $mode,mixed $first,string $today):array{
    if(!receivable_eligible($quote))throw new InvalidArgumentException('Somente orçamento aprovado ou concluído.');
    if($today===''||list_date($today)!==$today)throw new InvalidArgumentException('Data de referência inválida.');
    $date=list_date($first);
    if($date===''||$date<$today)throw new InvalidArgumentException('Informe o primeiro vencimento a partir de hoje.');
    if(!is_string($mode)||!in_array($mode,['vista','cartao'],true))throw new InvalidArgumentException('Modalidade inválida.');
    $n=$mode==='vista'?1:(int)$quote['parcelas'];
    if($n<1||$n>24)throw new InvalidArgumentException('Parcelamento inválido no orçamento.');
    $total=receivable_cents($mode==='vista'?$quote['total']:$quote['bruto']);
    if($total<$n)throw new InvalidArgumentException('Valor insuficiente para gerar parcelas positivas.');
    $base=intdiv($total,$n);$rest=$total%$n;
    if($base+($rest?1:0)>100000000)throw new InvalidArgumentException('Parcela superior ao limite financeiro cadastrado.');
    $start=new DateTimeImmutable(substr($date,0,7).'-01');$day=(int)substr($date,8,2);$rows=[];
    for($i=0;$i<$n;$i++){
        $month=$start->modify('+'.$i.' months');
        if((int)$month->format('Y')>9999)throw new InvalidArgumentException('Vencimento fora do intervalo permitido.');
        $due=$month->setDate((int)$month->format('Y'),(int)$month->format('m'),min($day,(int)$month->format('t')))->format('Y-m-d');
        $rows[]=['numero'=>$i+1,'valor'=>receivable_decimal($base+($i<$rest?1:0)),'vencimento'=>$due];
    }
    return ['modalidade'=>$mode,'total'=>receivable_decimal($total),'parcelas'=>$n,'primeiro'=>$date,'itens'=>$rows];
}
function receivable_existing(PDO $d,int $id):?array{return one($d,'SELECT * FROM orcamento_recebiveis WHERE orcamento_id=?',[$id]);}
function receivable_has_manual(PDO $d,int $id):bool{return one($d,"SELECT id FROM financeiro WHERE orcamento_id=? AND tipo='Receita' LIMIT 1",[$id])!==null;}
function receivable_guard_manual(PDO $d,int $id,array $data,string $today):void{
    if($id&&one($d,'SELECT id FROM orcamento_recebivel_parcelas WHERE financeiro_id=?',[$id])){
        $r=one($d,'SELECT * FROM financeiro WHERE id=?',[$id]);
        if(!$r||(string)$r['orcamento_id']!==(string)$data['orcamento_id']||$r['descricao']!==$data['descricao']||$r['tipo']!==$data['tipo']|| (float)$r['valor']!==(float)$data['valor']||$r['vencimento']!==$data['vencimento'])throw new InvalidArgumentException('Recebível integrado: somente a data de pagamento pode ser alterada.');
        if($data['pago_em']!==null&&$data['pago_em']>$today)throw new InvalidArgumentException('Pagamento efetivo não pode ter data futura.');
        return;
    }
    if($data['tipo']==='Receita'&&$data['orcamento_id']!==null&&$data['orcamento_id']!==''&&receivable_existing($d,schedule_id($data['orcamento_id'])))throw new InvalidArgumentException('Orçamento já possui recebíveis integrados.');
}
// Chamador mantém a trava cooperativa de escrita da empresa.
function receivable_apply(PDO $d,int $id,int $uid,array $g,string $today):int{
    if($uid<1||($g['confirmacao']??null)!=='1')throw new InvalidArgumentException('Confirme a geração das contas a receber.');
    $fp=$g['fingerprint']??'';
    if(!is_string($fp)||!preg_match('/^[a-f0-9]{64}$/D',$fp))throw new InvalidArgumentException('Prévia inválida.');
    $d->beginTransaction();
    try{
        $q=schedule_quote($d,$id,true);
        if(!$q||!receivable_eligible($q))throw new InvalidArgumentException('Somente orçamento aprovado ou concluído.');
        if(!hash_equals(schedule_fingerprint($q),$fp))throw new InvalidArgumentException('O orçamento foi alterado. Atualize a prévia.');
        if(receivable_existing($d,$id)||receivable_has_manual($d,$id))throw new InvalidArgumentException('Já existem recebíveis ou receitas manuais vinculadas a este orçamento.');
        $p=receivable_plan($q,$g['modalidade']??null,$g['vencimento']??null,$today);
        q($d,'INSERT INTO orcamento_recebiveis(orcamento_id,usuario_id,modalidade,total,parcelas,primeiro_vencimento) VALUES(?,?,?,?,?,?)',[$id,$uid,$p['modalidade'],$p['total'],$p['parcelas'],$p['primeiro']]);$new=(int)$d->lastInsertId();
        foreach($p['itens'] as $v){
            $desc='Orçamento #'.$id.' · Parcela '.$v['numero'].'/'.$p['parcelas'].' (RC7.3)';
            q($d,"INSERT INTO financeiro(orcamento_id,descricao,tipo,valor,vencimento,pago_em) VALUES(?,?,'Receita',?,?,NULL)",[$id,$desc,$v['valor'],$v['vencimento']]);$fid=(int)$d->lastInsertId();
            q($d,'INSERT INTO orcamento_recebivel_parcelas(recebivel_id,financeiro_id,numero,valor,vencimento) VALUES(?,?,?,?,?)',[$new,$fid,$v['numero'],$v['valor'],$v['vencimento']]);
        }
        audit($d,$uid,'Gerou recebíveis #'.$new.' do orçamento #'.$id.' (RC7.3)');
        $d->commit();return $new;
    }catch(Throwable $e){if($d->inTransaction())$d->rollBack();throw $e;}
}
function receivable_page(PDO $d,int $id,array $g):void{
    $q=schedule_quote($d,$id);$today=date('Y-m-d');
    if(!$q){http_response_code(404);notice('Orçamento inexistente.',true);return;}
    echo '<div class="panel"><h2>Orçamento #'.$id.' · '.h($q['titulo']).'</h2><p>Cliente: '.h($q['cliente']).' · '.h($q['status']).'</p><p>À vista: '.money($q['total']).' · Cartão sem desconto: '.money($q['bruto']).' em '.(int)$q['parcelas'].' parcela(s)</p><div class="actions"><a href="?p=orcamento&id='.$id.'">Voltar ao orçamento</a><a href="?p=financeiro">Abrir financeiro</a></div></div>';
    $batch=receivable_existing($d,$id);
    if($batch){
        echo '<div class="panel"><h2>Contas a receber registradas #'.(int)$batch['id'].'</h2><p>Total: '.money($batch['total']).' · '.h($batch['modalidade']==='vista'?'À vista':'Cartão sem desconto').'</p><div class="table"><table><tr><th>Parcela</th><th>Vencimento</th><th>Valor</th><th>Pagamento</th></tr>';
        foreach(rows($d,'SELECT p.*,f.pago_em FROM orcamento_recebivel_parcelas p JOIN financeiro f ON f.id=p.financeiro_id WHERE p.recebivel_id=? ORDER BY p.numero',[$batch['id']]) as $v)echo '<tr><td><a href="?p=financeiro&id='.(int)$v['financeiro_id'].'">'.(int)$v['numero'].'</a></td><td>'.h(date('d/m/Y',strtotime($v['vencimento']))).'</td><td>'.money($v['valor']).'</td><td>'.h($v['pago_em']?date('d/m/Y',strtotime($v['pago_em'])):'Pendente').'</td></tr>';
        echo '</table></div><p class="muted">A confirmação do pagamento continua manual no Financeiro. Correção de valores e cancelamento do lote não estão disponíveis neste piloto.</p></div>';return;
    }
    if(!receivable_eligible($q)){notice('Somente orçamento aprovado ou concluído.',true);return;}
    if(receivable_has_manual($d,$id)){notice('Já existem receitas lançadas para este orçamento. Revise-as no financeiro; a geração está bloqueada.',true);return;}
    $mode=$g['modalidade']??'vista';$date=$g['vencimento']??$today;
    echo '<div class="panel"><h2>Condição de pagamento</h2><form method="get" class="list-controls"><input type="hidden" name="p" value="gerar-recebiveis"><input type="hidden" name="id" value="'.$id.'"><label>Modalidade<select name="modalidade"><option value="vista"'.($mode==='vista'?' selected':'').'>À vista (valor líquido)</option><option value="cartao"'.($mode==='cartao'?' selected':'').'>Cartão (valor bruto e parcelas do orçamento)</option></select></label><label>Primeiro vencimento<input type="date" name="vencimento" min="'.h($today).'" value="'.h(is_string($date)?$date:'').'" required></label><div class="actions"><button>Atualizar prévia</button></div></form></div>';
    try{$p=receivable_plan($q,$mode,$date,$today);}catch(InvalidArgumentException $e){notice($e->getMessage(),true);return;}
    echo '<div class="panel"><h2>Prévia das contas a receber · '.money($p['total']).'</h2><div class="table"><table><tr><th>Parcela</th><th>Vencimento</th><th>Valor</th></tr>';
    foreach($p['itens'] as $v)echo '<tr><td>'.$v['numero'].'</td><td>'.h(date('d/m/Y',strtotime($v['vencimento']))).'</td><td>'.money($v['valor']).'</td></tr>';
    echo '</table></div><form method="post" action="?p=gerar-recebiveis&amp;id='.$id.'&amp;modalidade='.h($p['modalidade']).'&amp;vencimento='.h($p['primeiro']).'">'.csrf().'<input type="hidden" name="fingerprint" value="'.h(schedule_fingerprint($q)).'"><input type="hidden" name="modalidade" value="'.h($p['modalidade']).'"><input type="hidden" name="vencimento" value="'.h($p['primeiro']).'"><p class="muted">Vencimentos mensais, ajustados ao último dia quando necessário. O lote cria receitas pendentes, sem cobrança externa, taxas do cartão ou baixa de pagamento.</p><label><input type="checkbox" name="confirmacao" value="1" required style="width:auto"> Confirmo os valores e vencimentos da prévia.</label><div class="actions"><button>Gerar contas a receber</button><a class="btn secondary" href="?p=orcamento&id='.$id.'">Cancelar</a></div></form></div>';
}
