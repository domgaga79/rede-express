<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/tenant-write-lock.php';
require __DIR__.'/../private/integration-prepare.php';
function ip_db_ok(bool $v,string $msg):void{if(!$v)throw new RuntimeException($msg);}
function ip_deny(callable $f):void{try{$f();throw new LogicException('Operação indevida aceita.');}catch(InvalidArgumentException){}}
try{
    $name=$argv[1]??'';
    if(count($argv)!==3||!preg_match('/^[A-Za-z0-9_]+_rede_preparetest$/D',$name)||$name===config()['database']||one(central(),'SELECT id FROM empresas WHERE db_name=?',[$name]))throw new RuntimeException('Use banco descartável não cadastrado, terminado em _rede_preparetest.');
    $user=$argv[2];fwrite(STDERR,'Senha do banco de teste: ');
    $tty=function_exists('stream_isatty')&&stream_isatty(STDIN);if($tty)system('stty -echo');
    try{$pass=rtrim((string)fgets(STDIN),"\r\n");}finally{if($tty)system('stty echo');fwrite(STDERR,PHP_EOL);}
    $d=connect($name,$user,$pass);if(rows($d,'SHOW FULL TABLES'))throw new RuntimeException('Banco de teste deve estar vazio.');
    schema($d,'tenant');
    q($d,"INSERT INTO clientes(id,nome) VALUES(1,'Cliente fictício')");
    q($d,"INSERT INTO imoveis(id,cliente_id,nome) VALUES(1,1,'Imóvel fictício')");
    q($d,"INSERT INTO equipes(id,nome) VALUES(1,'Equipe fictícia')");
    save_quote($d,['cliente_id'=>1,'imovel_id'=>1,'titulo'=>'Teste preparação','desconto'=>0,'parcelas'=>1,'status'=>'Aprovado'],[['local'=>'Janela','largura'=>2,'altura'=>3,'preco'=>50]]);
    q($d,"INSERT INTO instalacoes(id,orcamento_id,equipe_id,data,horario,status,observacoes) VALUES(1,1,1,'2026-12-17','09:00','Concluída','')");
    q($d,"INSERT INTO materiais(id,nome,unidade,custo) VALUES(1,'Rede','m²',5.50)");
    q($d,"INSERT INTO estoque_movimentacoes(material_id,instalacao_id,tipo,quantidade,data,obs) VALUES(1,1,'Saída',1,'2026-12-17','Manual')");
    q($d,"INSERT INTO financeiro(orcamento_id,descricao,tipo,valor,vencimento) VALUES(1,'Receita manual','Receita',300,'2026-12-17')");
    q($d,"INSERT INTO garantias(instalacao_id,validade,status,obs) VALUES(1,'2027-12-17','Ativa','')");
    q($d,"INSERT INTO logs(usuario_id,acao) VALUES(1,'Teste')");
    $snap=function()use($d):array{$out=[];foreach(readiness_spec() as $t=>$s)if($s['group']==='base')$out[$t]=rows($d,'SELECT * FROM '.$t.' ORDER BY id');return $out;};
    $before=$snap();
    ip_deny(fn()=>prepare_integration_apply($d,$name));
    $key=tenant_write_lock($d);
    try{
        $p=prepare_integration_snapshot($d,$name);ip_db_ok(count($p['missing'])===5&&!$p['blocked'],'Plano inicial inválido.');
        q($d,'CREATE TABLE instalacao_consumos(id INT PRIMARY KEY) ENGINE=InnoDB');
        ip_deny(fn()=>prepare_integration_apply($d,$name));
        ip_db_ok(count(prepare_integration_snapshot($d,$name)['missing'])===4,'Criação parcial indevida.');
        q($d,'DROP TABLE instalacao_consumos');
        $sql=prepare_integration_sql();$d->exec($sql['instalacao_consumos']);
        $created=prepare_integration_apply($d,$name);
        ip_db_ok(count($created)===4,'Retomada não criou as quatro tabelas faltantes.');
        ip_db_ok(readiness_assess(readiness_metadata($d,$name))['compatible'],'Estrutura final incompatível.');
        ip_db_ok(prepare_integration_apply($d,$name)===[],'Repetição não idempotente.');
        foreach(readiness_spec() as $t=>$s)if($s['group']==='integration')ip_db_ok((int)one($d,'SELECT COUNT(*) AS n FROM '.$t)['n']===0,'Integração preenchida indevidamente.');
        ip_db_ok($snap()===$before,'Dados operacionais alterados.');
    }finally{tenant_write_unlock($d,$key);}
    echo "OK: plano, divergência bloqueada, retomada parcial, idempotência, cinco tabelas vazias e preservação integral dos registros fictícios.\n";
}catch(Throwable $ex){fwrite(STDERR,'FALHA: '.$ex->getMessage().PHP_EOL);exit(1);}
