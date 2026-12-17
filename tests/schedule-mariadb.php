<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/tenant-write-lock.php';
require __DIR__.'/../private/schedule-pilot.php';
function sched_ok(bool $v,string $msg):void{if(!$v)throw new RuntimeException($msg);}
function sched_deny(callable $f):void{try{$f();throw new LogicException('Operação inválida aceita.');}catch(InvalidArgumentException){}}
try{
    $name=$argv[1]??'';
    if(!preg_match('/^[A-Za-z0-9_]+_rede_scheduletest$/D',$name)||$name===config()['database']||one(central(),'SELECT id FROM empresas WHERE db_name=?',[$name]))throw new RuntimeException('Use banco descartável não cadastrado, terminado em _rede_scheduletest.');
    $user=$argv[2]??'';fwrite(STDERR,'Senha do banco de teste: ');
    $tty=function_exists('stream_isatty')&&stream_isatty(STDIN);if($tty)system('stty -echo');
    try{$pass=rtrim((string)fgets(STDIN),"\r\n");}finally{if($tty)system('stty echo');fwrite(STDERR,PHP_EOL);}
    $d=connect($name,$user,$pass);
    if(rows($d,'SHOW TABLES'))throw new RuntimeException('Banco de teste deve estar vazio.');
    schema($d,'tenant');
    q($d,"INSERT INTO clientes(id,nome) VALUES(1,'Cliente fictício')");
    q($d,"INSERT INTO equipes(id,nome) VALUES(1,'Equipe fictícia')");
    foreach(['Aprovado','Aprovado','Rascunho','Aprovado'] as $i=>$status)save_quote($d,['cliente_id'=>1,'titulo'=>'Teste '.($i+1),'desconto'=>0,'parcelas'=>1,'status'=>$status],[['local'=>'Janela','largura'=>2,'altura'=>3,'preco'=>50]]);
    $before=rows($d,'SELECT * FROM orcamentos ORDER BY id');$items=rows($d,'SELECT * FROM orcamento_itens ORDER BY id');
    $today=date('Y-m-d');$tomorrow=(new DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');
    $payload=fn(int $id,string $time='09:00')=>['equipe'=>'1','data'=>$tomorrow,'horario'=>$time,'confirmacao'=>'1','fingerprint'=>schedule_fingerprint(schedule_quote($d,$id))];
    $key=tenant_write_lock($d);
    try{
        sched_deny(fn()=>schedule_apply($d,3,99,$payload(3),$today));
        sched_deny(fn()=>schedule_apply($d,1,99,array_replace($payload(1),['fingerprint'=>str_repeat('a',64)]),$today));
        $id=schedule_apply($d,1,99,$payload(1),$today);
        sched_ok(one($d,'SELECT status FROM instalacoes WHERE id=?',[$id])['status']==='Agendada','Situação incorreta.');
        sched_deny(fn()=>schedule_apply($d,1,99,$payload(1,'10:00'),$today));
        sched_deny(fn()=>schedule_apply($d,2,99,$payload(2),$today));
        sched_deny(fn()=>schedule_apply($d,2,99,array_replace($payload(2),['equipe'=>'999']),$today));
        q($d,"UPDATE instalacoes SET status='Cancelada' WHERE id=?",[$id]);
        $id2=schedule_apply($d,1,99,$payload(1),$today);
        sched_ok($id2!==$id,'Reagendamento inválido.');
        sched_ok((int)one($d,'SELECT COUNT(*) AS n FROM logs')['n']===2,'Auditoria incorreta.');
        sched_ok(rows($d,'SELECT * FROM orcamentos ORDER BY id')===$before&&rows($d,'SELECT * FROM orcamento_itens ORDER BY id')===$items,'Orçamento alterado.');
        foreach(['financeiro','estoque_movimentacoes','garantias'] as $table)sched_ok((int)one($d,"SELECT COUNT(*) AS n FROM $table")['n']===0,'Efeito colateral em '.$table);
        // Falha de auditoria deve reverter INSERT; apenas no banco descartável.
        q($d,'DROP TABLE logs');
        try{schedule_apply($d,4,99,$payload(4,'11:00'),$today);throw new LogicException('Falha de auditoria não bloqueou.');}catch(PDOException){}
        sched_ok(!one($d,'SELECT id FROM instalacoes WHERE orcamento_id=4'),'Rollback falhou.');
    }finally{tenant_write_unlock($d,$key);}
    echo "OK: agendamento, conflitos, prévia alterada, reagendamento, auditoria, rollback e preservação dos demais módulos.\n";
}catch(Throwable $e){fwrite(STDERR,'FALHA: '.$e->getMessage().PHP_EOL);exit(1);}
