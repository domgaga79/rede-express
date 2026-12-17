<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../private/bootstrap.php';
umask(0077);
function backup_run(array $args, $stdout, string $label): void {
    $p = proc_open($args, [0=>['file','/dev/null','r'],1=>$stdout,2=>['file','/dev/null','a']], $pipes);
    if (!is_resource($p) || proc_close($p)!==0) throw new RuntimeException($label.' falhou');
}
function backup_option(string $v): string {
    return '"'.strtr($v, ["\\"=>"\\\\",'"'=>'\\"',"\n"=>"\\n","\r"=>"\\r","\t"=>"\\t"]).'"';
}
function backup_remove(string $path): void {
    if (!is_dir($path) || is_link($path)) return;
    foreach (new FilesystemIterator($path) as $f) {
        if ($f->isDir() && !$f->isLink()) backup_remove($f->getPathname());
        else unlink($f->getPathname());
    }
    rmdir($path);
}
$failed = false; $root = null; $stage = null; $credentials = null; $lock = null;
try {
    $home = realpath(getenv('HOME') ?: '');
    if (!$home || !is_dir($home)) throw new RuntimeException('HOME inválido');
    $base = $home.'/backups';
    if (!is_dir($base) && !mkdir($base,0700)) throw new RuntimeException('Diretório de backup indisponível');
    if (is_link($base) || !chmod($base,0700)) throw new RuntimeException('Diretório de backup inseguro');
    $root = $base.'/rede-express-auto';
    if (!is_dir($root) && !mkdir($root,0700)) throw new RuntimeException('Diretório de rotina indisponível');
    if (is_link($root) || !chmod($root,0700)) throw new RuntimeException('Diretório de rotina inseguro');
    $lock = fopen($root.'/.lock','c');
    if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) throw new RuntimeException('Outra rotina em andamento');
    $c = config();
    $dbs = [['name'=>$c['database'],'user'=>$c['user'],'password'=>$c['password']]];
    foreach (rows(central(),'SELECT db_name,db_user,db_secret FROM empresas ORDER BY id') as $e) {
        $dbs[]=['name'=>$e['db_name'],'user'=>$e['db_user'],'password'=>decrypt($e['db_secret'])];
    }
    $stage = $root.'/.stage-'.bin2hex(random_bytes(12));
    if (!mkdir($stage,0700)) throw new RuntimeException('Área temporária indisponível');
    $credentials = $stage.'/.mysql.cnf';
    $manifest = [];
    foreach ($dbs as $db) {
        $name=$db['name'];
        if (!preg_match('/^[A-Za-z0-9_]+$/D',$name) || isset($manifest[$name])) throw new RuntimeException('Banco inválido ou repetido');
        $options="[client]\nuser=".backup_option($db['user'])."\npassword=".backup_option($db['password'])."\nhost=".backup_option((string)$c['host'])."\nport=".(int)$c['port']."\n";
        if (file_put_contents($credentials,$options)===false || !chmod($credentials,0600)) throw new RuntimeException('Arquivo de credenciais indisponível');
        $sql=$stage.'/'.$name.'.sql';
        $out=fopen($sql,'xb');
        if (!$out) throw new RuntimeException('Arquivo SQL indisponível');
        try {
            backup_run(['mariadb-dump','--defaults-extra-file='.$credentials,'--single-transaction','--quick','--no-tablespaces','--',$name],$out,'Dump '.$name);
        } finally { fclose($out); unlink($credentials); }
        if (!filesize($sql)) throw new RuntimeException('Dump vazio');
        backup_run(['gzip','--',$sql],['file','/dev/null','a'],'Compactação');
        backup_run(['gzip','-t','--',$sql.'.gz'],['file','/dev/null','a'],'Integridade');
        $manifest[$name]=hash_file('sha256',$sql.'.gz');
        echo "OK: ".$name."\n";
    }
    if (!copy(__DIR__.'/../private/config.php',$stage.'/config.php') || !chmod($stage.'/config.php',0600)) throw new RuntimeException('Cópia da configuração falhou');
    $meta=['created'=>date(DATE_ATOM),'version'=>trim(file_get_contents(__DIR__.'/../VERSION')),'databases'=>$manifest,'config_sha256'=>hash_file('sha256',$stage.'/config.php')];
    if(file_put_contents($stage.'/manifest.json',json_encode($meta,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT))===false) throw new RuntimeException('Manifesto falhou');
    $final=$root.'/rede-'.date('Ymd-His').'-'.bin2hex(random_bytes(3));
    if(!rename($stage,$final)) throw new RuntimeException('Publicação do backup falhou');
    $stage=null;
    // Retain seven daily, four weekly and six monthly snapshots, using newest per bucket.
    $paths=glob($root.'/rede-*',GLOB_ONLYDIR) ?: [];
    rsort($paths,SORT_STRING);
    $days=[];$weeks=[];$months=[];
    foreach($paths as $path) {
        if(is_link($path) || !preg_match('/^rede-(\d{8})-(\d{6})-[a-f0-9]{6}$/D',basename($path),$m) || !is_file($path.'/manifest.json')) continue;
        $date=DateTimeImmutable::createFromFormat('!Ymd',$m[1]);
        if(!$date || $date->format('Ymd')!==$m[1]) continue;
        $keep=false;
        foreach([['Ymd',7,&$days],['o-W',4,&$weeks],['Ym',6,&$months]] as &$bucket) {
            $key=$date->format($bucket[0]);
            if(!isset($bucket[2][$key]) && count($bucket[2])<$bucket[1]) { $bucket[2][$key]=true; $keep=true; }
        }
        unset($bucket);
        if(!$keep && $path!==$final) backup_remove($path);
    }
    echo "BACKUP CONCLUIDO: ".basename($final)."\n";
} catch(Throwable $e) {
    // Never print exception details that may contain connection credentials.
    fwrite(STDERR,"Falha na rotina de backup; verifique permissões, espaço e acesso aos bancos.\n");
    $failed = true;
} finally {
    if ($stage!==null) backup_remove($stage);
    if (is_resource($lock)) fclose($lock);
}

if ($failed) exit(1);
