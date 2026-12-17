<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/integration-readiness.php';
try{
    if(count($argv)>2)throw new InvalidArgumentException('Uso: php cli/integration-readiness.php [SLUG]');
    $db=central();
    $companies=isset($argv[1])?rows($db,'SELECT * FROM empresas WHERE slug=?',[$argv[1]]):rows($db,'SELECT * FROM empresas ORDER BY id');
    if(!$companies)throw new InvalidArgumentException('Empresa inexistente.');
    $failed=false;
    foreach($companies as $e){
        echo PHP_EOL.'=== '.$e['slug'].' ==='.PHP_EOL;
        echo 'Escopo: '.(integration_scope($e)?'PILOTO':'BLOQUEADO').PHP_EOL;
        if(!readiness_identity($e)){echo "Diagnóstico não autorizado para esta identidade.\n";$failed=true;continue;}
        try{$r=readiness_load($db,$e);}catch(Throwable $ex){echo "Diagnóstico indisponível.\n";$failed=true;continue;}
        foreach($r['summary'] as $g=>$s)echo $g.': '.$s['ok'].'/'.$s['total'].PHP_EOL;
        foreach($r['items'] as $item)if(!$item['ok'])echo $item['table'].': '.implode('; ',$item['issues']).PHP_EOL;
        echo ($r['compatible']?'Estrutura básica compatível':'Estrutura com pendências').PHP_EOL;
    }
    echo "\nSomente metadados; não habilita integrações nem certifica dados operacionais.\n";
    exit($failed?1:0);
}catch(Throwable $ex){fwrite(STDERR,"Diagnóstico indisponível ou argumentos inválidos.\n");exit(1);}
