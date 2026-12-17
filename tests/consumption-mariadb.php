<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/tenant-write-lock.php';
require __DIR__.'/../private/schedule-pilot.php';
require __DIR__.'/../private/consumption-pilot.php';
function ci_ok(bool $v,string $msg):void{if(!$v)throw new RuntimeException($msg);}
function ci_deny(callable $f):void{try{$f();throw new LogicException('Operação inválida aceita.');}catch(InvalidArgumentException){}}
try{
    $name=$argv[1]??'';
    if(!preg_match('/^[A-Za-z0-9_]+_rede_consumetest$/D',$name)||$name===config()['database']||one(central(),'SELECT id FROM empresas WHERE db_name=?',[$name]))throw new RuntimeException('Use banco descartável não cadastrado, terminado em _rede_consumetest.');
    $user=$argv[2]??'';fwrite(STDERR,'Senha do banco de teste: ');
    $tty=function_exists('stream_isatty')&&stream_isatty(STDIN);if($tty)system('stty -echo');
    try{$pass=rtrim((string)fgets(STDIN),"\r\n");}finally{if($tty)system('stty echo');fwrite(STDERR,PHP_EOL);}
    $d=connect($name,$user,$pass);if(rows($d,'SHOW TABLES'))throw new RuntimeException('Banco de teste deve estar vazio.');
    schema($d,'tenant');schema($d,'consumption-schema');
    $today=date('Y-m-d');$future=(new DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');
    q($d,"INSERT INTO clientes(id,nome) VALUES(1,'Cliente fictício')");
    q($d,"INSERT INTO equipes(id,nome) VALUES(1,'Equipe fictícia')");
    save_quote($d,['cliente_id'=>1,'titulo'=>'Teste consumo','desconto'=>0,'parcelas'=>1,'status'=>'Aprovado'],[['local'=>'Janela','largura'=>2,'altura'=>3,'preco'=>50]]);
    foreach(['Concluída','Em execução','Agendada','Concluída'] as $s)q($d,"INSERT INTO instalacoes(orcamento_id,equipe_id,data,horario,status,observacoes) VALUES(1,1,?,'09:00',?,'')",[$today,$s]);
    q($d,"INSERT INTO materiais(id,nome,unidade,custo) VALUES(1,'Rede','m²',5.50),(2,'Gancho','un',0),(3,'Corda','m',4)");
    q($d,"INSERT INTO estoque_movimentacoes(material_id,tipo,quantidade,data,obs) VALUES(1,'Entrada',10,?,''),(2,'Entrada',4,?,''),(3,'Entrada',100,?,'')",[$today,$today,$future]);
    q($d,"INSERT INTO estoque_movimentacoes(material_id,instalacao_id,tipo,quantidade,data,obs) VALUES(1,4,'Saída',1,?,'Manual')",[$today]);
    $quote=rows($d,'SELECT * FROM orcamentos');$installation=rows($d,'SELECT * FROM instalacoes');$baseline=(int)one($d,'SELECT COUNT(*) AS n FROM estoque_movimentacoes')['n'];
    $payload=fn(int $id,array $items)=>['confirmacao'=>'1','fingerprint'=>schedule_fingerprint(consumption_installation($d,$id)),'quantidade'=>$items];
    $key=tenant_write_lock($d);
    try{
        ci_deny(fn()=>consumption_apply($d,3,99,$payload(3,[1=>'1']),$today));
        ci_deny(fn()=>consumption_apply($d,4,99,$payload(4,[1=>'1']),$today));
        ci_deny(fn()=>consumption_apply($d,1,99,$payload(1,[1=>'1',2=>'5']),$today));
        ci_deny(fn()=>consumption_apply($d,1,99,$payload(1,[3=>'1']),$today));
        ci_deny(fn()=>consumption_apply($d,1,99,array_replace($payload(1,[1=>'1']),['fingerprint'=>str_repeat('0',64)]),$today));
        ci_ok((int)one($d,'SELECT COUNT(*) AS n FROM estoque_movimentacoes')['n']===$baseline,'Baixa parcial indevida.');
        $batch=consumption_apply($d,1,99,$payload(1,[1=>'2.125',2=>'4']),$today);
        $items=rows($d,'SELECT * FROM instalacao_consumo_itens WHERE consumo_id=? ORDER BY material_id',[$batch]);
        ci_ok(count($items)===2&&$items[0]['quantidade']==='2.125'&&$items[1]['quantidade']==='4.000','Quantidade incorreta.');
        ci_ok($items[0]['custo_unitario']==='5.50'&&$items[1]['custo_unitario']===null,'Custo registrado incorreto.');
        ci_ok((int)one($d,'SELECT COUNT(*) AS n FROM estoque_movimentacoes')['n']===$baseline+2,'Número de movimentos incorreto.');
        ci_deny(fn()=>consumption_apply($d,1,99,$payload(1,[1=>'1']),$today));
        ci_deny(fn()=>consumption_guard_manual($d,(int)$items[0]['movimento_id'],''));
        ci_deny(fn()=>consumption_guard_manual($d,0,'1'));
        q($d,'UPDATE materiais SET custo=99 WHERE id=1');
        ci_ok(one($d,'SELECT custo_unitario FROM instalacao_consumo_itens WHERE id=?',[$items[0]['id']])['custo_unitario']==='5.50','Custo histórico alterado.');
        ci_ok((int)one($d,'SELECT COUNT(*) AS n FROM logs')['n']===1,'Auditoria incorreta.');
        q($d,'DROP TABLE logs');
        try{consumption_apply($d,2,99,$payload(2,[1=>'1']),$today);throw new LogicException('Falha de auditoria aceita.');}catch(PDOException){}
        ci_ok(!consumption_existing($d,2)&&!consumption_has_movements($d,2),'Rollback não preservou saldo.');
        ci_ok(rows($d,'SELECT * FROM orcamentos')===$quote&&rows($d,'SELECT * FROM instalacoes')===$installation,'Orçamento ou instalação alterados.');
        foreach(['financeiro','garantias'] as $t)ci_ok((int)one($d,"SELECT COUNT(*) AS n FROM $t")['n']===0,'Efeito colateral.');
    }finally{tenant_write_unlock($d,$key);}
    echo "OK: saldo, baixa em lote, duplicidade, custo histórico, bloqueio manual, rollback e preservação dos módulos.\n";
}catch(Throwable $e){fwrite(STDERR,"FALHA: ".$e->getMessage().PHP_EOL);exit(1);}
