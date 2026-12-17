<?php
declare(strict_types=1);
// Execute only in a maintenance window, with all other writers stopped.
function merge_schema(PDO $d):void {
    $d->exec("CREATE TABLE IF NOT EXISTS cliente_unificacoes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        principal_id INT NOT NULL,
        secundario_id INT NOT NULL,
        snapshot LONGTEXT NOT NULL,
        operador VARCHAR(150) NOT NULL,
        criado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        revertido DATETIME NULL,
        reversor VARCHAR(150) NULL,
        INDEX (principal_id), INDEX (secundario_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function merge_ids(array $rows):array {return array_map(fn($r)=>(int)$r['id'],$rows);}
function merge_client(PDO $d,int $id,bool $lock=false):?array {
    return one($d,'SELECT id,nome,telefone,email,endereco FROM clientes WHERE id=?'.($lock?' FOR UPDATE':''),[$id]);
}
function merge_links(PDO $d,int $id,bool $lock=false):array {
    $suffix=$lock?' FOR UPDATE':'';
    return [
        'imoveis'=>merge_ids(rows($d,'SELECT id FROM imoveis WHERE cliente_id=? ORDER BY id'.$suffix,[$id])),
        'orcamentos'=>merge_ids(rows($d,'SELECT id FROM orcamentos WHERE cliente_id=? ORDER BY id'.$suffix,[$id]))
    ];
}
function merge_plan(PDO $d,int $a,int $b,bool $lock=false):array {
    if($a<=0||$b<=0||$a===$b)throw new InvalidArgumentException('Informe dois clientes diferentes.');
    if($lock){
        foreach([min($a,$b),max($a,$b)] as $id)if(!merge_client($d,$id,true))throw new InvalidArgumentException('Cliente inexistente.');
    }
    $primary=merge_client($d,$a);$secondary=merge_client($d,$b);
    if(!$primary||!$secondary)throw new InvalidArgumentException('Cliente inexistente.');
    if(one($d,'SELECT id FROM cliente_unificacoes WHERE revertido IS NULL AND (principal_id IN (?,?) OR secundario_id IN (?,?)) LIMIT 1',[$a,$b,$a,$b]))throw new InvalidArgumentException('Há unificação ativa envolvendo um dos clientes; reverta antes de continuar.');
    $primaryLinks=merge_links($d,$a,$lock);$secondaryLinks=merge_links($d,$b,$lock);
    // Reject pre-existing cross-owner quote/property links.
    if(one($d,'SELECT o.id FROM orcamentos o JOIN imoveis i ON i.id=o.imovel_id WHERE (o.cliente_id IN (?,?) OR i.cliente_id IN (?,?)) AND o.cliente_id<>i.cliente_id LIMIT 1',[$a,$b,$a,$b]))throw new InvalidArgumentException('Há vínculo inconsistente entre imóvel e orçamento.');
    return ['principal'=>$primary,'secundario'=>$secondary,'vinculos_principal'=>$primaryLinks,'vinculos_secundario'=>$secondaryLinks];
}
function merge_fingerprint(array $plan):string {return hash('sha256',json_encode($plan,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));}
function merge_fields(array $plan,array $choices):array {
    $out=$plan['principal'];
    foreach($choices as $field=>$source){
        if(!in_array($field,['nome','telefone','email','endereco'],true)||!in_array($source,['principal','secundario'],true))throw new InvalidArgumentException('Escolha cadastral inválida.');
        $out[$field]=$plan[$source][$field];
    }
    if(trim((string)$out['nome'])==='')throw new InvalidArgumentException('Nome obrigatório.');
    return $out;
}
function merge_apply(PDO $d,int $a,int $b,string $actor,?string $expected=null,array $choices=[]):int {
    $d->beginTransaction();
    try{
        $s=merge_plan($d,$a,$b,true);
        if($expected!==null&&!hash_equals(merge_fingerprint($s),$expected))throw new InvalidArgumentException('Os dados mudaram. Revise novamente.');
        $s['resultado']=merge_fields($s,$choices);
        $s['escolhas']=$choices;
        q($d,'INSERT INTO cliente_unificacoes(principal_id,secundario_id,snapshot,operador) VALUES(?,?,?,?)',[$a,$b,json_encode($s,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$actor]);
        $id=(int)$d->lastInsertId();
        foreach(['imoveis','orcamentos'] as $table){
            $n=q($d,"UPDATE $table SET cliente_id=? WHERE cliente_id=?",[$a,$b])->rowCount();
            if($n!==count($s['vinculos_secundario'][$table]))throw new RuntimeException('Quantidade de vínculos mudou.');
        }
        $v=$s['resultado'];
        q($d,'UPDATE clientes SET nome=?,telefone=?,email=?,endereco=? WHERE id=?',[$v['nome'],$v['telefone'],$v['email'],$v['endereco'],$a]);
        if(q($d,'DELETE FROM clientes WHERE id=?',[$b])->rowCount()!==1)throw new RuntimeException('Cadastro secundário não arquivado.');
        $d->commit();return $id;
    }catch(Throwable $e){if($d->inTransaction())$d->rollBack();throw $e;}
}
function merge_undo(PDO $d,int $id,string $actor):void {
    $d->beginTransaction();
    try{
        $m=one($d,'SELECT * FROM cliente_unificacoes WHERE id=? FOR UPDATE',[$id]);
        if(!$m||$m['revertido']!==null)throw new InvalidArgumentException('Unificação ativa inexistente.');
        $s=json_decode($m['snapshot'],true,512,JSON_THROW_ON_ERROR);
        $a=(int)$m['principal_id'];$b=(int)$m['secundario_id'];
        $primary=merge_client($d,$a,true);
        if(!$primary||$primary!==($s['resultado']??$s['principal'])||merge_client($d,$b,true))throw new InvalidArgumentException('Cadastro principal alterado ou ID secundário ocupado; reversão bloqueada.');
        $current=merge_links($d,$a,true);
        foreach(['imoveis','orcamentos'] as $table){
            $expected=array_merge($s['vinculos_principal'][$table],$s['vinculos_secundario'][$table]);sort($expected,SORT_NUMERIC);
            if($current[$table]!==$expected)throw new InvalidArgumentException('Vínculos alterados após unificação; reversão bloqueada.');
        }
        // Quotes must still reference properties belonging to their original customer.
        $moved=array_fill_keys($s['vinculos_secundario']['imoveis'],true);
        $movedQuotes=array_fill_keys($s['vinculos_secundario']['orcamentos'],true);
        foreach(rows($d,'SELECT id,imovel_id FROM orcamentos WHERE cliente_id=? FOR UPDATE',[$a]) as $r){
            if($r['imovel_id']!==null && isset($moved[(int)$r['imovel_id']])!==isset($movedQuotes[(int)$r['id']]))throw new InvalidArgumentException('Vínculo imóvel/orçamento mudou; reversão bloqueada.');
        }
        $v=$s['principal'];
        q($d,'UPDATE clientes SET nome=?,telefone=?,email=?,endereco=? WHERE id=?',[$v['nome'],$v['telefone'],$v['email'],$v['endereco'],$a]);
        $c=$s['secundario'];
        q($d,'INSERT INTO clientes(id,nome,telefone,email,endereco) VALUES(?,?,?,?,?)',[$b,$c['nome'],$c['telefone'],$c['email'],$c['endereco']]);
        foreach(['imoveis','orcamentos'] as $table)foreach($s['vinculos_secundario'][$table] as $link){
            if(q($d,"UPDATE $table SET cliente_id=? WHERE id=? AND cliente_id=?",[$b,$link,$a])->rowCount()!==1)throw new RuntimeException('Vínculo alterado.');
        }
        q($d,'UPDATE cliente_unificacoes SET revertido=NOW(),reversor=? WHERE id=?',[$actor,$id]);
        $d->commit();
    }catch(Throwable $e){if($d->inTransaction())$d->rollBack();throw $e;}
}
