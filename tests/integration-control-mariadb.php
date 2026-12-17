<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/tenant-write-lock.php';
require __DIR__.'/../private/integration-control.php';
function ic_db_ok(bool $v,string $msg):void{if(!$v)throw new RuntimeException($msg);}
function ic_deny(callable $f):void{try{$f();throw new LogicException('Operação inválida aceita.');}catch(InvalidArgumentException){}}
try{
    $name=$argv[1]??'';
    if(!preg_match('/^[A-Za-z0-9_]+_rede_integrationtest$/D',$name)||$name===config()['database']||one(central(),'SELECT id FROM empresas WHERE db_name=?',[$name]))throw new RuntimeException('Use banco descartável não cadastrado, terminado em _rede_integrationtest.');
    $user=$argv[2]??'';fwrite(STDERR,'Senha do banco de teste: ');
    $tty=function_exists('stream_isatty')&&stream_isatty(STDIN);if($tty)system('stty -echo');
    try{$pass=rtrim((string)fgets(STDIN),"\r\n");}finally{if($tty)system('stty echo');fwrite(STDERR,PHP_EOL);}
    $d=connect($name,$user,$pass);if(rows($d,'SHOW TABLES'))throw new RuntimeException('Banco de teste deve estar vazio.');
    schema($d,'central');schema($d,'integration-control-schema');
    q($d,"INSERT INTO empresas(id,slug,nome,db_name,db_user,db_secret) VALUES(2,'demo-segura','Fictícia','bacuridi_rede_demo_b','ficticio','ficticio'),(3,'redeecia','Fictícia real','bacuridi_rede_cliente01','ficticio','ficticio')");
    $e=one($d,'SELECT * FROM empresas WHERE id=2');$other=one($d,'SELECT * FROM empresas WHERE id=3');$u=['empresa_id'=>2,'perfil'=>'gestor'];
    ic_db_ok(!integration_authorized(integration_enrich($d,$e),$u),'Habilitação automática indevida.');
    ic_deny(fn()=>integration_set($d,$other,true,true,'teste'));
    ic_deny(fn()=>integration_set($d,$e,true,false,'teste'));
    ic_db_ok(integration_set($d,$e,true,true,'teste'),'Ativação falhou.');
    ic_db_ok(integration_authorized(integration_enrich($d,$e),$u),'Gestor não autorizado.');
    ic_db_ok(!integration_set($d,$e,true,true,'teste'),'Repetição não idempotente.');
    ic_db_ok(integration_set($d,$e,false,false,'teste'),'Desativação falhou.');
    ic_db_ok(!integration_authorized(integration_enrich($d,$e),$u),'Desativação não aplicada.');
    ic_db_ok((int)one($d,'SELECT COUNT(*) AS n FROM empresa_integracoes_auditoria')['n']===2,'Auditoria incorreta.');
    q($d,'DROP TABLE empresa_integracoes_auditoria');
    try{integration_set($d,$e,true,true,'teste');throw new LogicException('Falha de auditoria aceita.');}catch(PDOException){}
    ic_db_ok(!integration_authorized(integration_enrich($d,$e),$u),'Rollback não preservou desativação.');
    ic_db_ok(one($d,'SELECT * FROM empresas WHERE id=3')===$other,'Empresa fora do piloto alterada.');
    echo "OK: controle central, bloqueio padrão, ativação explícita, desativação, auditoria, rollback e isolamento.\n";
}catch(Throwable $e){fwrite(STDERR,"FALHA: ".$e->getMessage().PHP_EOL);exit(1);}
