<?php
declare(strict_types=1);
// Pilot explicitly enabled by a private local marker; no real tenant is eligible.
function merge_pilot(array $e):bool {
    return ($e['slug']??'')==='demo-segura'&&is_file(__DIR__.'/merge-pilot.enabled');
}
function merge_ready(PDO $d):bool {
    return (bool)one($d,"SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='cliente_unificacoes'");
}
function merge_pilot_post(PDO $d,array $e,array $u):never {
    if(!merge_pilot($e)||!merge_ready($d)||$u['perfil']!=='gestor')throw new InvalidArgumentException('Operação não liberada.');
    if(post('confirmacao')!=='CONFIRMO')throw new InvalidArgumentException('Confirmação obrigatória.');
    $actor='gestor #'.(int)$u['id'];
    if(post('action')==='merge'){
        $a=merge_review_id(post('principal'));$b=merge_review_id(post('secundario'));
        $fingerprint=post('fingerprint');
        if(!preg_match('/^[a-f0-9]{64}$/D',$fingerprint))throw new InvalidArgumentException('Prévia inválida.');
        merge_apply($d,$a,$b,$actor,$fingerprint);
    }elseif(post('action')==='undo'){
        $id=merge_review_id(post('merge_id'));
        if(!$id)throw new InvalidArgumentException('Operação inválida.');
        merge_undo($d,$id,$actor);
    }else throw new InvalidArgumentException('Operação inválida.');
    redirect('historico-unificacoes&ok=1');
}
function merge_history_page(PDO $d,array $e,array $g):void {
    echo '<div class="panel"><h2>Histórico de unificações</h2><a href="?p=qualidade">Voltar à qualidade</a>';
    if(!merge_pilot($e)||!merge_ready($d)){echo '<p>Piloto não habilitado neste ambiente.</p></div>';return;}
    $total=(int)one($d,'SELECT COUNT(*) AS n FROM cliente_unificacoes')['n'];
    $pg=list_paging($total,$g['pg']??1,25);
    foreach(rows($d,'SELECT id,principal_id,secundario_id,operador,criado,revertido,reversor,snapshot FROM cliente_unificacoes ORDER BY id DESC LIMIT '.$pg['size'].' OFFSET '.$pg['offset']) as $r){
        $s=json_decode($r['snapshot'],true,512,JSON_THROW_ON_ERROR);
        echo '<section class="quality-pair"><h3>Operação #'.(int)$r['id'].'</h3><p>'.h($s['principal']['nome']).' (#'.(int)$r['principal_id'].') ← '.h($s['secundario']['nome']).' (#'.(int)$r['secundario_id'].')</p><p>'.h($r['criado']).' · '.h($r['operador']).' · '.($r['revertido']?'Revertida em '.h($r['revertido']).' por '.h($r['reversor']):'Ativa').'</p>';
        if(!$r['revertido'])echo '<form method="post" action="?p=historico-unificacoes">'.csrf().'<input type="hidden" name="action" value="undo"><input type="hidden" name="merge_id" value="'.(int)$r['id'].'"><label>Digite CONFIRMO para reverter<input name="confirmacao" required autocomplete="off"></label><button class="secondary">Reverter unificação</button></form>';
        echo '</section>';
    }
    if(!$total)echo '<p>Nenhuma unificação registrada.</p>';
    list_nav(['paging'=>$pg,'state'=>['p'=>'historico-unificacoes']]);echo '</div>';
}
