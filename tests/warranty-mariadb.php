<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/tenant-write-lock.php';
require __DIR__.'/../private/schedule-pilot.php';
require __DIR__.'/../private/warranty-pilot.php';
function wi_ok(bool $v,string $msg):void{if(!$v)throw new RuntimeException($msg);}
function wi_deny(callable $f):void{try{$f();throw new LogicException('Operação inválida aceita.');}catch(InvalidArgumentException){}}
try{
    $name=$argv[1]??'';
    if(!preg_match('/^[A-Za-z0-9_]+_rede_warrantytest$/D',$name)||$name===config()['database']||one(central(),'SELECT id FROM empresas WHERE db_name=?',[$name]))throw new RuntimeException('Use banco descartável não cadastrado, terminado em _rede_warrantytest.');
    $user=$argv[2]??'';fwrite(STDERR,'Senha do banco de teste: ');
    $tty=function_exists('stream_isatty')&&stream_isatty(STDIN);if($tty)system('stty -echo');
    try{$pass=rtrim((string)fgets(STDIN),"\r\n");}finally{if($tty)system('stty echo');fwrite(STDERR,PHP_EOL);}
    $d=connect($name,$user,$pass);if(rows($d,'SHOW TABLES'))throw new RuntimeException('Banco de teste deve estar vazio.');
    schema($d,'tenant');schema($d,'warranty-schema');
    $today=date('Y-m-d');$future=(new DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');$valid=(new DateTimeImmutable($today))->modify('+365 days')->format('Y-m-d');
    q($d,"INSERT INTO clientes(id,nome) VALUES(1,'Cliente fictício')");
    q($d,"INSERT INTO equipes(id,nome) VALUES(1,'Equipe fictícia')");
    save_quote($d,['cliente_id'=>1,'titulo'=>'Teste garantia','desconto'=>10,'parcelas'=>3,'status'=>'Aprovado'],[['local'=>'Janela','largura'=>2,'altura'=>3,'preco'=>50]]);
    foreach([[$today,'Concluída'],[$today,'Agendada'],[$future,'Concluída'],[$today,'Concluída'],[$today,'Concluída']] as [$date,$status])q($d,"INSERT INTO instalacoes(orcamento_id,equipe_id,data,horario,status,observacoes) VALUES(1,1,?,'09:00',?,'')",[$date,$status]);
    q($d,"INSERT INTO garantias(instalacao_id,validade,status,obs) VALUES(4,?,'Ativa','Manual')",[$valid]);
    $baseline=[];foreach(['clientes','orcamentos','orcamento_itens','instalacoes','estoque_movimentacoes','financeiro'] as $t)$baseline[$t]=rows($d,"SELECT * FROM $t ORDER BY id");
    $payload=fn(int $id,string $v)=>['confirmacao'=>'1','fingerprint'=>warranty_fingerprint(warranty_installation($d,$id),$v),'validade'=>$v];
    $key=tenant_write_lock($d);
    try{
        wi_deny(fn()=>warranty_apply($d,2,99,$payload(2,$valid),$today));
        wi_deny(fn()=>warranty_apply($d,3,99,$payload(3,$valid),$today));
        wi_deny(fn()=>warranty_apply($d,4,99,$payload(4,$valid),$today));
        wi_deny(fn()=>warranty_apply($d,1,99,array_replace($payload(1,$valid),['confirmacao'=>'']),$today));
        wi_deny(fn()=>warranty_apply($d,1,99,array_replace($payload(1,$valid),['validade'=>$future]),$today));
        $gid=warranty_apply($d,1,99,$payload(1,$valid),$today);
        $w=warranty_existing($d,1);
        wi_ok((int)$w['garantia_id']===$gid&&(int)$w['usuario_id']===99&&$w['validade']===$valid&&$w['cliente_nome']==='Cliente fictício'&&$w['status']==='Ativa','Emissão incorreta.');
        wi_deny(fn()=>warranty_apply($d,1,99,$payload(1,$valid),$today));
        $g=one($d,'SELECT * FROM garantias WHERE id=?',[$gid]);
        wi_deny(fn()=>warranty_guard_manual($d,0,$g));
        wi_deny(fn()=>warranty_guard_manual($d,$gid,array_replace($g,['validade'=>$future])));
        wi_deny(fn()=>warranty_guard_manual($d,$gid,array_replace($g,['instalacao_id'=>2])));
        warranty_guard_manual($d,$gid,array_replace($g,['status'=>'Acionada']));
        q($d,"UPDATE garantias SET status='Acionada' WHERE id=?",[$gid]);
        wi_ok(warranty_existing($d,1)['status']==='Acionada','Pós-venda não preservado.');
        $i=one($d,'SELECT * FROM instalacoes WHERE id=1');
        wi_deny(fn()=>warranty_guard_installation($d,1,array_replace($i,['status'=>'Cancelada'])));
        wi_deny(fn()=>warranty_guard_installation($d,1,array_replace($i,['data'=>$future])));
        warranty_guard_installation($d,1,array_replace($i,['observacoes'=>'Atualização']));
        wi_ok((int)one($d,'SELECT COUNT(*) AS n FROM logs')['n']===1,'Auditoria incorreta.');
        q($d,'DROP TABLE logs');
        try{warranty_apply($d,5,99,$payload(5,$valid),$today);throw new LogicException('Falha de auditoria aceita.');}catch(PDOException){}
        wi_ok(!warranty_existing($d,5)&&!warranty_has_manual($d,5),'Rollback incompleto.');
        foreach($baseline as $t=>$before)wi_ok(rows($d,"SELECT * FROM $t ORDER BY id")===$before,'Efeito colateral em '.$t);
        wi_ok((int)one($d,'SELECT COUNT(*) AS n FROM garantias')['n']===2,'Duplicidade de garantias.');
    }finally{tenant_write_unlock($d,$key);}
    echo "OK: emissão, validade, duplicidade, pós-venda, bloqueios manuais, auditoria, rollback e preservação dos módulos.\n";
}catch(Throwable $e){fwrite(STDERR,"FALHA: ".$e->getMessage().PHP_EOL);exit(1);}
