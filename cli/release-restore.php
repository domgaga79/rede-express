<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/release-restore.php';
umask(0077);
$lock=null;$started=false;
try{
    $mode=$argv[1]??'';$id=$argv[2]??'';
    if(!restore_id($id)||!in_array($mode,['verify','demo'],true)||
        ($mode==='verify'&&$argc!==3)||($mode==='demo'&&($argc!==4||$argv[3]!=='--confirm='.RESTORE_TARGET)))
        throw new RuntimeException('Uso: verify BACKUP ou demo BACKUP --confirm='.RESTORE_TARGET);
    $home=realpath(getenv('HOME')?:'');if(!$home)throw new RuntimeException('HOME inválido.');
    $base=$home.'/backups';$root=$base.'/rede-express-auto';
    restore_private($base,true);restore_private($root,true);
    restore_private($root.'/.lock');
    $lock=fopen($root.'/.lock','r');
    if(!$lock||!flock($lock,LOCK_SH|LOCK_NB))throw new RuntimeException('Rotina de backup ativa.');
    $dir=$root.'/'.$id;
    $m=restore_verify($dir);
    if($mode==='verify'){echo "OK: manifesto e quatro dumps verificados; nenhuma restauração executada.\n";exit(0);}
    $c=config();$central=central();
    if($c['database']!=='bacuridi_rede_core'||one($central,'SELECT id FROM empresas WHERE db_name=? OR db_user=?',[RESTORE_TARGET,RESTORE_USER]))
        throw new RuntimeException('Destino cadastrado ou instalação divergente.');
    $e=one($central,'SELECT * FROM empresas WHERE slug=?',['demo-segura']);
    if(!$e||$e['db_name']!==RESTORE_SOURCE||$e['db_user']===RESTORE_USER||$c['user']===RESTORE_USER)
        throw new RuntimeException('Origem ou identidade divergente.');
    $pass=rtrim((string)fgets(STDIN),"\r\n");if($pass==='')throw new RuntimeException('Senha do usuário descartável ausente na entrada padrão.');
    $dest=connect(RESTORE_TARGET,RESTORE_USER,$pass);
    $grants=$dest->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN);
    if(!restore_grants($grants))throw new RuntimeException('Usuário descartável não possui escopo exclusivamente autorizado.');
    if((string)$dest->query('SELECT DATABASE()')->fetchColumn()!==RESTORE_TARGET||
        count($dest->query('SHOW FULL TABLES')->fetchAll())!==0||
        (int)$dest->query('SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA=DATABASE()')->fetchColumn()!==0||
        (int)$dest->query('SELECT COUNT(*) FROM information_schema.EVENTS WHERE EVENT_SCHEMA=DATABASE()')->fetchColumn()!==0)
        throw new RuntimeException('Destino divergente ou não vazio.');
    $source=tenant($e);
    $before=restore_snapshot($source);
    if(!$before)throw new RuntimeException('Origem vazia.');
    $started=true;
    restore_import($dir.'/'.RESTORE_SOURCE.'.sql.gz',$c,$pass,$root);
    unset($pass);
    $after=restore_snapshot($dest);
    $current=restore_snapshot($source);
    if($before!==$current)throw new RuntimeException('Origem mudou durante o teste; repetir em janela ociosa.');
    if($before!==$after)throw new RuntimeException('Restauração difere da origem atual; verificar idade do backup e estrutura.');
    $total=0;
    foreach($after as $table=>$r){echo "OK: $table — ".$r['n']." registros, estrutura e conteúdo iguais\n";$total+=$r['n'];}
    echo "OK: ".count($after)." tabelas, $total registros; demonstração restaurada em banco exclusivo.\n";
    echo "Origem preservada; nenhum banco cadastrado foi restaurado. Remover banco e usuário descartáveis após validação.\n";
}catch(Throwable $e){
    // Only controlled messages are disclosed; never PDO/process exception details.
    fwrite(STDERR,"FALHA: ".($e instanceof RuntimeException&&get_class($e)===RuntimeException?$e->getMessage():'verifique configuração, permissões e conexão.')."\n");
    if($started)fwrite(STDERR,"Destino descartável pode estar parcialmente preenchido. Não repetir nele sem recriá-lo.\n");
    exit(1);
}finally{if(is_resource($lock))fclose($lock);}
