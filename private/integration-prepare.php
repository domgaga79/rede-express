<?php
declare(strict_types=1);
require_once __DIR__.'/integration-readiness.php';

function prepare_integration_plan(array $meta):array{
    $r=readiness_assess($meta);$missing=[];$blocked=[];
    foreach($r['items'] as $item){
        if($item['ok'])continue;
        if($item['group']==='integration'&&$item['issues']===['Tabela ausente'])$missing[]=$item['table'];
        else $blocked[]=$item['table'].': '.implode('; ',$item['issues']);
    }
    return ['missing'=>$missing,'blocked'=>$blocked];
}
function prepare_integration_sql():array{
    $all=[];
    $files=['consumption-schema','receivable-schema','warranty-schema'];
    foreach($files as $name){
        $raw=file_get_contents(__DIR__.'/'.$name.'.sql');
        if($raw===false)throw new RuntimeException('Definição de integração indisponível.');
        foreach(explode(';',$raw) as $part){
            $part=trim($part);if($part==='')continue;
            if(!preg_match('/^CREATE TABLE IF NOT EXISTS ([a-z_]+) \(/D',$part,$m)||isset($all[$m[1]])||preg_match('/\b(?:ALTER|DROP|TRUNCATE|INSERT|UPDATE|DELETE|REPLACE|RENAME)\b/i',$part))throw new RuntimeException('DDL fora da lista permitida.');
            $all[$m[1]]=$part;
        }
    }
    $expected=[];foreach(readiness_spec() as $table=>$s)if($s['group']==='integration')$expected[]=$table;
    if(array_keys($all)!==$expected)throw new RuntimeException('Lista de tabelas divergente.');
    return $all;
}
function prepare_integration_snapshot(PDO $d,string $expected):array{
    $meta=readiness_metadata($d,$expected);
    foreach(rows($d,'SELECT TABLE_NAME AS nome,TABLE_TYPE AS tipo FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()') as $r){
        if(isset(readiness_spec()[$r['nome']])&&$r['tipo']!=='BASE TABLE')throw new InvalidArgumentException('Objeto não é uma tabela base: '.$r['nome']);
    }
    return prepare_integration_plan($meta);
}
// O chamador mantém a trava cooperativa e verifica previamente a identidade do banco.
function prepare_integration_apply(PDO $d,string $expected):array{
    if((one($d,'SELECT DATABASE() AS nome')['nome']??null)!==$expected)throw new InvalidArgumentException('Banco divergente.');
    $lock='rede:'.substr(hash('sha256',$expected),0,48);
    $held=one($d,'SELECT IS_USED_LOCK(?) AS holder,CONNECTION_ID() AS conn',[$lock]);
    if($held['holder']===null||(string)$held['holder']!==(string)$held['conn'])throw new InvalidArgumentException('Trava de escrita obrigatória.');
    if($d->inTransaction())throw new InvalidArgumentException('DDL não pode ser executado dentro de uma transação.');
    if((int)one($d,'SELECT @@SESSION.foreign_key_checks AS enabled')['enabled']!==1)throw new InvalidArgumentException('Verificação de chaves estrangeiras deve estar ativa.');
    $sql=prepare_integration_sql();
    $p=prepare_integration_snapshot($d,$expected);
    if($p['blocked'])throw new InvalidArgumentException('Estrutura incompatível: '.implode('; ',$p['blocked']));
    $created=[];
    foreach($p['missing'] as $table){$d->exec($sql[$table]);$created[]=$table;}
    $after=readiness_assess(readiness_metadata($d,$expected));
    if(!$after['compatible'])throw new RuntimeException('Preparação incompleta; execute o diagnóstico. Não remova tabelas automaticamente.');
    return $created;
}
function prepare_integration_company(PDO $db,string $slug):array{
    $e=one($db,'SELECT * FROM empresas WHERE slug=?',[$slug]);
    if(!readiness_identity($e)||$e['slug']!==$slug||$e['db_name']===config()['database'])throw new InvalidArgumentException('Identidade da empresa não homologada.');
    if((int)one($db,'SELECT COUNT(*) AS n FROM empresas WHERE db_name=?',[$e['db_name']])['n']!==1)throw new InvalidArgumentException('Banco compartilhado ou divergente.');
    // A demonstração não precisa desta preparação e permanece fora do caminho de escrita RC8.4.
    if($e['slug']==='demo-segura')throw new InvalidArgumentException('Use o procedimento piloto já homologado para a demonstração.');
    $state=one($db,'SELECT * FROM empresa_integracoes WHERE empresa_id=?',[$e['id']]);
    if($state!==null&&((int)$state['habilitada']!==0||$state['slug']!==$e['slug']||$state['db_name']!==$e['db_name']))throw new InvalidArgumentException('Estado central divergente ou habilitado.');
    return $e;
}
function prepare_integration_backup(string $id,array $names):void{
    if(!preg_match('/^rede-\d{8}-\d{6}-[a-f0-9]{6}$/D',$id))throw new InvalidArgumentException('Identificador do backup inválido.');
    $home=realpath(getenv('HOME')?:'');
    if(!$home)throw new RuntimeException('HOME indisponível.');
    $root=$home.'/backups/rede-express-auto';
    $dir=$root.'/'.$id;
    if(is_link($root)||is_link($dir)||!is_dir($dir))throw new InvalidArgumentException('Backup não localizado.');
    $manifest=$dir.'/manifest.json';
    if(is_link($manifest)||!is_file($manifest))throw new InvalidArgumentException('Manifesto indisponível.');
    $r=json_decode((string)file_get_contents($manifest),true,512,JSON_THROW_ON_ERROR);
    $created=strtotime((string)($r['created']??''));
    if($created===false||$created>time()+60||time()-$created>3600)throw new InvalidArgumentException('Faça um backup novo antes da preparação (validade: 1 hora).');
    foreach($names as $name){
        if(!preg_match('/^[A-Za-z0-9_]+$/D',$name))throw new InvalidArgumentException('Banco inválido.');
        $hash=$r['databases'][$name]??null;$file=$dir.'/'.$name.'.sql.gz';
        if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)||is_link($file)||!is_file($file)||!hash_equals($hash,(string)hash_file('sha256',$file)))throw new InvalidArgumentException('Backup ausente ou divergente para o banco selecionado.');
    }
}
