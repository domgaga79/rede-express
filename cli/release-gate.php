<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require_once __DIR__.'/../private/bootstrap.php';
require_once __DIR__.'/../private/release-audit.php';
require_once __DIR__.'/../private/integration-control.php';
require_once __DIR__.'/../private/merge-pilot.php';
require_once __DIR__.'/../private/release-gate.php';
if($argc!==1){fwrite(STDERR,"Uso: php cli/release-gate.php\n");exit(2);}
$fails=0;
$check=static function(string $label,bool $ok)use(&$fails):void{
    echo ($ok?'OK: ':'REVISAR: ').$label.PHP_EOL;
    if(!$ok)$fails++;
};
try{
    $central=central();$expected=release_gate_expected();
    $companies=rows($central,'SELECT * FROM empresas ORDER BY slug');
    $slugs=array_column($companies,'slug');$names=array_keys($expected);sort($names);sort($slugs);
    $check('Catálogo exato das três empresas e central esperado',$slugs===$names&&config()['database']==='bacuridi_rede_core');
    if($fails)exit(1);
    foreach($companies as $e){
        $slug=$e['slug'];$spec=$expected[$slug];
        echo "\n=== $slug ===\n";
        $identity=$e['db_name']===$spec['db']&&!empty($e['ativo']);
        $check('Identidade e conta ativa',$identity);
        if(!$identity)continue;
        $d=tenant($e);
        $enriched=integration_enrich($central,$e);
        $check('Integrações no estado homologado',$enriched['integracoes_enabled']===$spec['integration']);
        $check('Tabela e estado de unificação homologados',merge_ready($d)&&merge_pilot($e)===$spec['merge']);
        $report=release_audit_load($d,$spec['db'],date('Y-m-d'));
        $check('42 regras, estrutura e ocorrências no baseline',release_gate_audit($slug,$report));
        if($slug==='redeecia'&&($report['structure']['compatible']??false)){
            $check('92 ocorrências históricas esperadas dentro dos limites verificados',release_gate_historical($d));
        }
    }
}catch(Throwable $e){$check('Diagnóstico interrompido; verificar ambiente',false);}
echo "\nPendências do gate: $fails\n";
echo "Gate somente leitura, sem autorizar novos fluxos. Não substitui homologação manual, carga ou auditoria independente.\n";
exit($fails?1:0);
