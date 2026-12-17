<?php
declare(strict_types=1);
require __DIR__.'/../private/auth-security.php';

function check_auth(bool $ok,string $label):void {
    if (!$ok) throw new LogicException($label);
}
$now=200000;
check_auth(!auth_expired([], $now),'Sessão anônima');
check_auth(auth_expired(['uid'=>1],$now),'Sessão antiga deve autenticar novamente');
check_auth(!auth_expired(['uid'=>1,'auth_started'=>$now-100,'auth_seen'=>$now-20],$now),'Sessão ativa');
check_auth(auth_expired(['uid'=>1,'auth_started'=>$now-1800,'auth_seen'=>$now-1800],$now),'Limite de inatividade');
check_auth(auth_expired(['uid'=>1,'auth_started'=>$now-43200,'auth_seen'=>$now-1],$now),'Limite absoluto');
check_auth(auth_expired(['uid'=>1,'auth_started'=>$now,'auth_seen'=>$now+1],$now),'Timestamp futuro');
check_auth(auth_rate_state(['janela'=>$now-899,'quantidade'=>8],$now)['quantidade']===8,'Janela ativa');
check_auth(auth_rate_state(['janela'=>$now-900,'quantidade'=>8],$now)['quantidade']===0,'Expiração da janela');
$a=auth_rate_keys('192.0.2.1','a@example.invalid');
$b=auth_rate_keys('192.0.2.1','b@example.invalid');
check_auth(count($a)===2 && array_intersect_key($a,$b)===[hash('sha256','ip:192.0.2.1')=>40],'Limite IP compartilhado');
check_auth(count(array_intersect_key($a,auth_rate_keys('192.0.2.2','a@example.invalid')))===0,'IPs distintos');
echo "OK: expiração de sessão e regras de limitação de login.\n";
