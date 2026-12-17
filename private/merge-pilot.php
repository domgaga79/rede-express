<?php
declare(strict_types=1);
// Per-company opt-in. Production markers must be created by the administrator after homologation.
function merge_marker(array $e):?string {
    $id=(int)($e['id']??0);$slug=$e['slug']??'';$db=$e['db_name']??'';
    if($id<1||!is_string($slug)||!preg_match('/^[a-z0-9-]{2,80}$/D',$slug)||!is_string($db)||!preg_match('/^[A-Za-z0-9_]+$/D',$db))return null;
    return __DIR__.'/merge-enabled-'.$id.'-'.hash('sha256',$slug.':'.$db);
}
function merge_pilot(array $e):bool {
    $path=merge_marker($e);
    return $path!==null&&(is_file($path)||(($e['slug']??'')==='demo-segura'&&is_file(__DIR__.'/merge-pilot.enabled')));
}
function merge_authorized(array $e,array $u):bool {
    return ($u['perfil']??'')==='gestor'&&(int)($u['empresa_id']??0)>0&&(int)$u['empresa_id']===(int)($e['id']??0)&&merge_pilot($e);
}
function merge_ready(PDO $d):bool {
    return (bool)one($d,"SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='cliente_unificacoes'");
}
function merge_pilot_post(PDO $d,array $e,array $u):never {
    if(!merge_authorized($e,$u)||!merge_ready($d))throw new InvalidArgumentException('Operação não liberada.');
    if(post('confirmacao')!=='CONFIRMO')throw new InvalidArgumentException('Confirmação obrigatória.');
    $actor='gestor #'.(int)$u['id'];
    if(post('action')==='merge'){
        $a=merge_review_id(post('principal'));$b=merge_review_id(post('secundario'));
        $fingerprint=post('fingerprint');
        if(!preg_match('/^[a-f0-9]{64}$/D',$fingerprint))throw new InvalidArgumentException('Prévia inválida.');
        $choices=$_POST['campos']??[];
        if(!is_array($choices))throw new InvalidArgumentException('Escolhas inválidas.');
        merge_apply($d,$a,$b,$actor,$fingerprint,$choices);
    }elseif(post('action')==='undo'){
        $id=merge_review_id(post('merge_id'));
        if(!$id)throw new InvalidArgumentException('Operação inválida.');
        $existing=one($d,'SELECT revertido FROM cliente_unificacoes WHERE id=?',[$id]);
        if($existing&&$existing['revertido']!==null)redirect('historico-unificacoes&ja-revertida=1');
        merge_undo($d,$id,$actor);
    }else throw new InvalidArgumentException('Operação inválida.');
    redirect('historico-unificacoes&ok=1');
}
function merge_history_filters(array $g):array {
    $status=is_string($g['status']??null)?$g['status']:'';
    if(!in_array($status,['ativa','revertida'],true))$status='';
    $client=merge_review_id($g['cliente']??null);
    $from=list_date($g['inicio']??'');$to=list_date($g['fim']??'');
    $where=[];$params=[];
    if($status!=='')$where[]=$status==='ativa'?'revertido IS NULL':'revertido IS NOT NULL';
    if($client){$where[]='(principal_id=? OR secundario_id=?)';array_push($params,$client,$client);}
    if($from){$where[]='criado>=?';$params[]=$from.' 00:00:00';}
    if($to){$where[]='criado<=?';$params[]=$to.' 23:59:59';}
    return ['sql'=>$where?' WHERE '.implode(' AND ',$where):'','params'=>$params,'state'=>['p'=>'historico-unificacoes','status'=>$status,'cliente'=>$client?:'','inicio'=>$from??'','fim'=>$to??'']];
}
function merge_date_br(string $v):string {return (new DateTimeImmutable($v))->format('d/m/Y H:i:s');}
function merge_history_page(PDO $d,array $e,array $g):void {
    echo '<div class="panel"><h2>Histórico de unificações</h2><a href="?p=qualidade">Voltar à qualidade</a>';
    if(!merge_pilot($e)||!merge_ready($d)){echo '<p>Unificação não habilitada neste ambiente.</p></div>';return;}
    $f=merge_history_filters($g);$st=$f['state'];
    echo '<form method="get" class="merge-history-filters"><input type="hidden" name="p" value="historico-unificacoes"><label>Situação<select name="status">';
    foreach([''=>'Todas','ativa'=>'Ativa','revertida'=>'Revertida'] as $v=>$label)echo '<option value="'.$v.'"'.($st['status']===$v?' selected':'').'>'.$label.'</option>';
    echo '</select></label><label>ID do cliente<input name="cliente" inputmode="numeric" value="'.h($st['cliente']).'"></label><label>De<input type="date" name="inicio" value="'.h($st['inicio']).'"></label><label>Até<input type="date" name="fim" value="'.h($st['fim']).'"></label><div class="merge-filter-actions"><button type="submit">Filtrar</button><a class="btn secondary" href="?p=historico-unificacoes">Limpar</a></div></form>';
    $total=(int)one($d,'SELECT COUNT(*) AS n FROM cliente_unificacoes'.$f['sql'],$f['params'])['n'];
    $pg=list_paging($total,$g['pg']??1,25);
    foreach(rows($d,'SELECT * FROM cliente_unificacoes'.$f['sql'].' ORDER BY id DESC LIMIT '.$pg['size'].' OFFSET '.$pg['offset'],$f['params']) as $r){
        $s=json_decode($r['snapshot'],true,512,JSON_THROW_ON_ERROR);
        echo '<section class="quality-pair"><div class="actions"><h3>Operação #'.(int)$r['id'].'</h3><span class="tag">'.($r['revertido']?'Revertida':'Ativa').'</span></div><p>'.h($s['principal']['nome']).' (#'.(int)$r['principal_id'].') ← '.h($s['secundario']['nome']).' (#'.(int)$r['secundario_id'].')</p><p>'.h(merge_date_br($r['criado'])).' · '.h($r['operador']).($r['revertido']?' · Revertida em '.h(merge_date_br($r['revertido'])).' por '.h($r['reversor']):'').'</p><p>Vínculos transferidos: '.count($s['vinculos_secundario']['imoveis']).' imóvel(is) · '.count($s['vinculos_secundario']['orcamentos']).' orçamento(s)</p>';
        if(!$r['revertido'])echo '<form method="post" action="?p=historico-unificacoes" data-merge-submit>'.csrf().'<input type="hidden" name="action" value="undo"><input type="hidden" name="merge_id" value="'.(int)$r['id'].'"><label>Digite CONFIRMO para reverter<input name="confirmacao" required autocomplete="off"></label><button class="secondary">Reverter unificação</button></form>';
        echo '</section>';
    }
    if(!$total)echo '<p>Nenhuma unificação encontrada.</p>';
    list_nav(['paging'=>$pg,'state'=>$st]);echo '</div>';
}
