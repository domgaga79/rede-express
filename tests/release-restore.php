<?php
declare(strict_types=1);
require __DIR__.'/../private/release-restore.php';
function check(bool $ok,string $label):void{if(!$ok){fwrite(STDERR,"FALHA: $label\n");exit(1);}}
check(restore_id('rede-20261217-173115-b04a6d')&&!restore_id('../rede-20261217-173115-b04a6d'),'identificador');
$m=['config_sha256'=>str_repeat('a',64),'databases'=>array_fill_keys(RESTORE_DATABASES,str_repeat('b',64))];
check(count(restore_manifest($m))===4,'manifesto');
foreach([['config_sha256'=>'invalid'],['databases'=>[]],['databases'=>$m['databases']+['externo'=>str_repeat('c',64)]]] as $bad){
    try{restore_manifest(array_replace($m,$bad));check(false,'rejeição');}catch(RuntimeException $e){}
}
$ok=["GRANT USAGE ON *.* TO 'test'@'localhost'","GRANT ALL PRIVILEGES ON `bacuridi_rede_restoretest`.* TO 'test'@'localhost'"];
check(restore_grants($ok),'escopo exclusivo');
check(restore_grants([$ok[0],str_replace('_','\\_',$ok[1])]),'escopo escapado');
foreach([[$ok[0]],[$ok[1].' WITH GRANT OPTION'],[$ok[1],"GRANT SELECT ON `bacuridi_rede_demo_b`.* TO 'test'@'localhost'"],[$ok[1],"GRANT ALL PRIVILEGES ON *.* TO 'test'@'localhost'"]] as $bad)
    check(!restore_grants($bad),'bloqueio privilégios extras');
check(restore_ident('orcamentos')==='`orcamentos`','identificador SQL');
try{restore_ident('x.y');check(false,'identificador externo');}catch(RuntimeException $e){}
echo "OK: manifesto fechado, identificadores, hashes e usuário de restauração restrito.\n";
