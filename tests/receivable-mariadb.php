<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/tenant-write-lock.php';
require __DIR__.'/../private/schedule-pilot.php';
require __DIR__.'/../private/receivable-pilot.php';
function ri_ok(bool $v,string $msg):void{if(!$v)throw new RuntimeException($msg);}
function ri_deny(callable $f):void{try{$f();throw new LogicException('Operação inválida aceita.');}catch(InvalidArgumentException){}}
try{
    $name=$argv[1]??'';
    if(!preg_match('/^[A-Za-z0-9_]+_rede_receivetest$/D',$name)||$name===config()['database']||one(central(),'SELECT id FROM empresas WHERE db_name=?',[$name]))throw new RuntimeException('Use banco descartável não cadastrado, terminado em _rede_receivetest.');
    $user=$argv[2]??'';fwrite(STDERR,'Senha do banco de teste: ');
    $tty=function_exists('stream_isatty')&&stream_isatty(STDIN);if($tty)system('stty -echo');
    try{$pass=rtrim((string)fgets(STDIN),"\r\n");}finally{if($tty)system('stty echo');fwrite(STDERR,PHP_EOL);}
    $d=connect($name,$user,$pass);if(rows($d,'SHOW TABLES'))throw new RuntimeException('Banco de teste deve estar vazio.');
    schema($d,'tenant');schema($d,'receivable-schema');
    $today=date('Y-m-d');$future=(new DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');
    q($d,"INSERT INTO clientes(id,nome) VALUES(1,'Cliente fictício')");
    foreach(['Aprovado','Concluído','Rascunho','Aprovado','Aprovado'] as $n=>$status)save_quote($d,['cliente_id'=>1,'titulo'=>'Teste '.($n+1),'desconto'=>10,'parcelas'=>3,'status'=>$status],[['local'=>'Janela','largura'=>1,'altura'=>1,'preco'=>100.01]]);
    q($d,"INSERT INTO financeiro(orcamento_id,descricao,tipo,valor,vencimento) VALUES(4,'Manual','Receita',10,?),(2,'Custo','Despesa',10,?)",[$today,$today]);
    $before=rows($d,'SELECT * FROM orcamentos ORDER BY id');$items=rows($d,'SELECT * FROM orcamento_itens ORDER BY id');
    $payload=fn(int $id,string $mode)=>['confirmacao'=>'1','fingerprint'=>schedule_fingerprint(schedule_quote($d,$id)),'modalidade'=>$mode,'vencimento'=>$future];
    $key=tenant_write_lock($d);
    try{
        ri_deny(fn()=>receivable_apply($d,3,99,$payload(3,'vista'),$today));
        ri_deny(fn()=>receivable_apply($d,4,99,$payload(4,'vista'),$today));
        ri_deny(fn()=>receivable_apply($d,1,99,array_replace($payload(1,'cartao'),['fingerprint'=>str_repeat('0',64)]),$today));
        $batch=receivable_apply($d,1,99,$payload(1,'cartao'),$today);
        $lines=rows($d,'SELECT p.*,f.pago_em,f.tipo FROM orcamento_recebivel_parcelas p JOIN financeiro f ON f.id=p.financeiro_id WHERE p.recebivel_id=? ORDER BY p.numero',[$batch]);
        ri_ok(array_column($lines,'valor')===['33.34','33.34','33.33'],'Distribuição incorreta.');
        foreach($lines as $line)ri_ok($line['pago_em']===null&&$line['tipo']==='Receita','Receita não nasce pendente.');
        ri_deny(fn()=>receivable_apply($d,1,99,$payload(1,'vista'),$today));
        $fid=(int)$lines[0]['financeiro_id'];$f=one($d,'SELECT * FROM financeiro WHERE id=?',[$fid]);
        ri_deny(fn()=>receivable_guard_manual($d,$fid,array_replace($f,['valor'=>1]),$today));
        ri_deny(fn()=>receivable_guard_manual($d,$fid,array_replace($f,['pago_em'=>$future]),$today));
        ri_deny(fn()=>receivable_guard_manual($d,0,['tipo'=>'Receita','orcamento_id'=>'1'],$today));
        receivable_guard_manual($d,0,['tipo'=>'Despesa','orcamento_id'=>'1'],$today);
        receivable_guard_manual($d,$fid,array_replace($f,['pago_em'=>$today]),$today);
        q($d,'UPDATE financeiro SET pago_em=? WHERE id=?',[$today,$fid]);
        $second=receivable_apply($d,2,99,$payload(2,'vista'),$today);
        ri_ok(one($d,'SELECT total FROM orcamento_recebiveis WHERE id=?',[$second])['total']==='90.01','Desconto à vista incorreto.');
        ri_ok((int)one($d,'SELECT COUNT(*) AS n FROM logs')['n']===2,'Auditoria incorreta.');
        $baseline=(int)one($d,'SELECT COUNT(*) AS n FROM financeiro')['n'];q($d,'DROP TABLE logs');
        try{receivable_apply($d,5,99,$payload(5,'cartao'),$today);throw new LogicException('Falha de auditoria aceita.');}catch(PDOException){}
        ri_ok(!receivable_existing($d,5)&&!receivable_has_manual($d,5)&&(int)one($d,'SELECT COUNT(*) AS n FROM financeiro')['n']===$baseline,'Rollback incompleto.');
        ri_ok(rows($d,'SELECT * FROM orcamentos ORDER BY id')===$before&&rows($d,'SELECT * FROM orcamento_itens ORDER BY id')===$items,'Orçamento alterado.');
        foreach(['instalacoes','estoque_movimentacoes','garantias'] as $t)ri_ok((int)one($d,"SELECT COUNT(*) AS n FROM $t")['n']===0,'Efeito colateral.');
    }finally{tenant_write_unlock($d,$key);}
    echo "OK: centavos, parcelamento, pendências, duplicidade, pagamento manual, auditoria, rollback e preservação dos módulos.\n";
}catch(Throwable $e){fwrite(STDERR,"FALHA: ".$e->getMessage().PHP_EOL);exit(1);}
