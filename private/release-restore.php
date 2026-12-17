<?php
declare(strict_types=1);

const RESTORE_SOURCE = 'bacuridi_rede_demo_b';
const RESTORE_TARGET = 'bacuridi_rede_restoretest';
const RESTORE_USER = 'bacuridi_rede_restoretest';
const RESTORE_DATABASES = ['bacuridi_rede_core','bacuridi_rede_demo_a','bacuridi_rede_demo_b','bacuridi_rede_cliente01'];

function restore_id(string $id):bool {
    return preg_match('/^rede-\d{8}-\d{6}-[a-f0-9]{6}$/D',$id)===1;
}
function restore_hash(string $hash):bool {
    return preg_match('/^[a-f0-9]{64}$/D',$hash)===1;
}
function restore_manifest(array $m):array {
    $dbs=$m['databases']??null;
    if(!is_array($dbs)||!is_string($m['config_sha256']??null)||!restore_hash($m['config_sha256']))
        throw new RuntimeException('Manifesto inválido.');
    $names=array_keys($dbs);sort($names);$expected=RESTORE_DATABASES;sort($expected);
    if($names!==$expected)throw new RuntimeException('Bancos do manifesto divergentes.');
    foreach($dbs as $hash)if(!is_string($hash)||!restore_hash($hash))
        throw new RuntimeException('Hash inválido.');
    return $dbs;
}
function restore_private(string $path,bool $directory=false):void {
    clearstatcache(true,$path);
    $mode=@fileperms($path);
    if(is_link($path)||!($directory?is_dir($path):is_file($path))||$mode===false||($mode&0077)!==0)
        throw new RuntimeException('Arquivo ou diretório de backup ausente/inseguro.');
}
function restore_run(array $cmd):void {
    $p=proc_open($cmd,[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes);
    if(!is_resource($p)||proc_close($p)!==0)throw new RuntimeException('Verificação do gzip falhou.');
}
function restore_verify(string $dir):array {
    restore_private($dir,true);
    restore_private($dir.'/manifest.json');
    $m=json_decode(file_get_contents($dir.'/manifest.json'),true,512,JSON_THROW_ON_ERROR);
    if(!is_array($m))throw new RuntimeException('Manifesto inválido.');
    $dbs=restore_manifest($m);
    restore_private($dir.'/config.php');
    if(!hash_equals($m['config_sha256'],hash_file('sha256',$dir.'/config.php')))
        throw new RuntimeException('Hash da configuração divergente.');
    echo "OK: configuração privada e hash\n";
    foreach($dbs as $name=>$hash){
        $file=$dir.'/'.$name.'.sql.gz';restore_private($file);
        if(!hash_equals($hash,hash_file('sha256',$file)))throw new RuntimeException('Hash do dump divergente: '.$name);
        restore_run(['gzip','-t','--',$file]);
        echo "OK: $name — SHA-256 e gzip\n";
    }
    return $m;
}
function restore_grants(array $grants):bool {
    $db=false;
    foreach($grants as $grant){
        if(!is_string($grant)||stripos($grant,'WITH GRANT OPTION')!==false||
            stripos($grant,'WITH ADMIN OPTION')!==false) return false;
        if(preg_match('/^GRANT USAGE ON \*\.\* TO /i',$grant))continue;
        if(!preg_match('/^GRANT ALL PRIVILEGES ON `([A-Za-z0-9_\\\\]+)`\.\* TO /i',$grant,$m)
            ||str_replace('\\_','_',$m[1])!==RESTORE_TARGET)return false;
        $db=true;
    }
    return $db;
}
function restore_option(string $v):string {
    return '"'.strtr($v,["\\"=>"\\\\",'"'=>'\\"',"\n"=>"\\n","\r"=>"\\r","\t"=>"\\t"]).'"';
}
function restore_import(string $path,array $config,string $password,string $root):void {
    $tmp=tempnam($root,'.restore-');
    if($tmp===false)throw new RuntimeException('Arquivo temporário indisponível.');
    $p=null;$gz=null;$pipes=[];
    try{
        if(!chmod($tmp,0600)||file_put_contents($tmp,"[client]\nuser=".restore_option(RESTORE_USER).
            "\npassword=".restore_option($password)."\nhost=".restore_option((string)$config['host']).
            "\nport=".(int)$config['port']."\n")===false)throw new RuntimeException('Credenciais temporárias indisponíveis.');
        $gz=gzopen($path,'rb');
        if(!$gz)throw new RuntimeException('Dump ilegível.');
        $p=proc_open(['mariadb','--defaults-file='.$tmp,'--binary-mode','--local-infile=0','--skip-reconnect','--',RESTORE_TARGET],
            [0=>['pipe','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes);
        if(!is_resource($p))throw new RuntimeException('Cliente MariaDB indisponível.');
        while(!gzeof($gz)){
            $chunk=gzread($gz,65536);
            if($chunk===false)throw new RuntimeException('Erro na leitura do dump.');
            for($off=0,$len=strlen($chunk);$off<$len;){
                $n=@fwrite($pipes[0],substr($chunk,$off));
                if(!$n)throw new RuntimeException('Importação interrompida.');
                $off+=$n;
            }
        }
        fclose($pipes[0]);$pipes=[];
        $code=proc_close($p);$p=null;
        if($code!==0)throw new RuntimeException('Importação MariaDB falhou.');
    }finally{
        foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);
        if(is_resource($p)){proc_terminate($p);proc_close($p);}
        if(is_resource($gz))gzclose($gz);
        unlink($tmp);
    }
}
function restore_ident(string $s):string {
    if(!preg_match('/^[A-Za-z0-9_]+$/D',$s))throw new RuntimeException('Identificador inválido.');
    return '`'.$s.'`';
}
function restore_snapshot(PDO $d):array {
    $out=[];
    $d->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
    try{
        $tables=$d->query("SELECT TABLE_NAME,TABLE_TYPE,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_ASSOC);
        foreach($tables as $table){
            if($table['TABLE_TYPE']!=='BASE TABLE'||$table['ENGINE']!=='InnoDB')throw new RuntimeException('Estrutura fora do escopo de snapshot.');
            $name=$table['TABLE_NAME'];$id=restore_ident($name);
            $definition=$d->query("SHOW CREATE TABLE $id")->fetch(PDO::FETCH_NUM);
            $keys=$d->prepare("SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX");
            $keys->execute([$name]);$pk=$keys->fetchAll(PDO::FETCH_COLUMN);
            if(!$pk)throw new RuntimeException('Tabela sem chave primária.');
            $order=implode(',',array_map('restore_ident',$pk));
            $s=$d->query("SELECT * FROM $id ORDER BY $order");
            $ctx=hash_init('sha256');$count=0;
            while(($row=$s->fetch(PDO::FETCH_NUM))!==false){hash_update($ctx,serialize($row));$count++;}
            $out[$name]=['n'=>$count,'data'=>hash_final($ctx),'schema'=>hash('sha256',$definition[1])];
        }
        $d->exec('COMMIT');return $out;
    }catch(Throwable $e){$d->exec('ROLLBACK');throw $e;}
}
