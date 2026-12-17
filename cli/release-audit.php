<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/release-audit.php';
try{
    if(count($argv)>2)throw new InvalidArgumentException('Uso: php cli/release-audit.php [SLUG]');
    $db=central();$today=date('Y-m-d');
    $companies=isset($argv[1])?rows($db,'SELECT * FROM empresas WHERE slug=?',[$argv[1]]):rows($db,'SELECT * FROM empresas ORDER BY id');
    if(!$companies)throw new InvalidArgumentException('Empresa inexistente.');
    echo "AUDITORIA DE INTEGRIDADE - SOMENTE LEITURA - ".$today.PHP_EOL;
    $failed=false;
    foreach($companies as $e){
        echo PHP_EOL.'=== '.$e['slug'].' ==='.PHP_EOL;
        if(!readiness_identity($e)){echo "Identidade fora do escopo de diagnóstico.\n";$failed=true;continue;}
        try{$report=release_audit_load(tenant($e),$e['db_name'],$today);}
        catch(Throwable $ex){echo "Consulta indisponível; nenhum resultado certificado.\n";$failed=true;continue;}
        foreach($report['structure']['summary'] as $g=>$n)echo 'Estrutura '.$g.': '.$n['ok'].'/'.$n['total'].PHP_EOL;
        if($report['summary']===null){
            foreach($report['structure']['items'] as $item)if(!$item['ok'])echo $item['table'].': '.implode('; ',$item['issues']).PHP_EOL;
            echo "Auditoria de dados não executada: estrutura divergente.\n";$failed=true;continue;
        }
        $s=$report['summary'];
        echo 'Verificações executadas: '.$s['checks'].PHP_EOL;
        echo 'Verificações com ocorrências: '.$s['com_ocorrencias'].PHP_EOL;
        echo 'Ocorrências de integridade: '.$s['integridade'].PHP_EOL;
        echo 'Ocorrências para revisão: '.$s['revisao'].PHP_EOL;
        foreach($report['checks'] as $key=>$c)if($c['n']>0)echo strtoupper($c['level']).' | '.$key.' | '.$c['label'].': '.$c['n'].PHP_EOL;
        if(!$s['com_ocorrencias'])echo "Nenhuma ocorrência nos critérios verificados.\n";
    }
    echo "\nTotais são ocorrências por regra, não registros únicos. Nenhum dado ou permissão alterado; requer revisão humana.\n";
    exit($failed?2:0);
}catch(Throwable $ex){fwrite(STDERR,"Diagnóstico indisponível ou argumentos inválidos.\n");exit(1);}
