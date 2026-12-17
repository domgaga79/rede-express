<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/integration-control.php';
function release_ok(bool $v,string $msg):void{if(!$v)throw new RuntimeException($msg);}
function release_deny(callable $f):void{try{$f();throw new LogicException('Operação indevida aceita.');}catch(InvalidArgumentException){}}
try{
    $name=$argv[1]??'';
    if(count($argv)!==3||!preg_match('/^[A-Za-z0-9_]+_rede_releasetest$/D',$name)||$name===config()['database']||one(central(),'SELECT id FROM empresas WHERE db_name=?',[$name]))throw new RuntimeException('Use banco descartável não cadastrado, terminado em _rede_releasetest.');
    fwrite(STDERR,'Senha do banco de teste: ');
    $tty=function_exists('stream_isatty')&&stream_isatty(STDIN);if($tty)system('stty -echo');
    try{$pass=rtrim((string)fgets(STDIN),"\r\n");}finally{if($tty)system('stty echo');fwrite(STDERR,PHP_EOL);}
    $d=connect($name,$argv[2],$pass);if(rows($d,'SHOW FULL TABLES'))throw new RuntimeException('Banco de teste deve estar vazio.');
    schema($d,'central');schema($d,'integration-control-schema');
    q($d,"INSERT INTO empresas(id,slug,nome,db_name,db_user,db_secret) VALUES(1,'bacuri','Fictícia A','bacuridi_rede_demo_a','ficticio','ficticio'),(2,'demo-segura','Fictícia B','bacuridi_rede_demo_b','ficticio','ficticio'),(3,'redeecia','Fictícia C','bacuridi_rede_cliente01','ficticio','ficticio')");
    $a=one($d,'SELECT * FROM empresas WHERE id=1');$b=one($d,'SELECT * FROM empresas WHERE id=2');$c=one($d,'SELECT * FROM empresas WHERE id=3');
    $authorized=fn(array $e,int $uid,string $role='gestor')=>integration_authorized(integration_enrich($d,$e),['empresa_id'=>$uid,'perfil'=>$role]);
    release_ok(!$authorized($a,1)&&!$authorized($b,2)&&!$authorized($c,3),'Habilitação automática indevida.');
    release_deny(fn()=>integration_set($d,$c,true,true,'teste'));
    release_deny(fn()=>integration_set($d,$a,true,false,'teste'));
    release_ok(integration_set($d,$b,true,true,'teste'),'Demonstração não habilitada.');
    release_ok(integration_set($d,$a,true,true,'teste'),'Bacuri não habilitada.');
    release_ok($authorized($a,1)&&$authorized($b,2)&&!$authorized($c,3),'Liberação seletiva incorreta.');
    release_ok(!$authorized($a,2)&&!$authorized($b,1)&&!$authorized($a,1,'operador'),'Isolamento ou perfil inválido.');
    release_ok(!integration_set($d,$a,true,true,'teste'),'Repetição não idempotente.');
    release_ok(integration_set($d,$a,false,false,'teste')&&!$authorized($a,1)&&$authorized($b,2),'Desativação não isolada.');
    release_ok((int)one($d,'SELECT COUNT(*) AS n FROM empresa_integracoes_auditoria')['n']===3,'Auditoria incorreta.');
    release_ok(one($d,'SELECT * FROM empresa_integracoes WHERE empresa_id=3')===null,'Rede&Cia alterada.');
    q($d,'DROP TABLE empresa_integracoes_auditoria');
    try{integration_set($d,$a,true,true,'teste');throw new LogicException('Falha de auditoria aceita.');}catch(PDOException){}
    release_ok(!$authorized($a,1)&&$authorized($b,2),'Rollback não preservou estados.');
    echo "OK: Bacuri e demonstração independentes, Rede&Cia bloqueada, escopo, idempotência, auditoria e rollback.\n";
}catch(Throwable $ex){fwrite(STDERR,'FALHA: '.$ex->getMessage().PHP_EOL);exit(1);}
