<?php
declare(strict_types=1);
require __DIR__.'/../private/release-audit.php';
function ra_ok(bool $v,string $m):void{if(!$v)throw new RuntimeException($m);}
$r=release_audit_rules('2026-12-17');
$fk=0;foreach(readiness_spec() as $s)$fk+=count($s['fk']);
ra_ok(count($r)===$fk+23,'Catálogo incompleto.');
foreach($r as $key=>$v){
    ra_ok(preg_match('/^[a-z_]+$/D',$key)===1&&str_starts_with($v['sql'],'SELECT ')&&in_array($v['level'],['integridade','revisao'],true),'Regra inválida.');
    ra_ok(substr_count($v['sql'],'?')===count($v['params']),'Parâmetros divergentes.');
}
ra_ok($r['estoque_negativo']['params']===['2026-12-17'],'Data não parametrizada.');
foreach(['','2026-02-30','2026-1-01'] as $date){try{release_audit_rules($date);throw new LogicException('Data inválida aceita');}catch(InvalidArgumentException){}}
$s=release_audit_summary([['level'=>'integridade','n'=>2],['level'=>'revisao','n'=>3],['level'=>'revisao','n'=>0]]);
ra_ok($s===['checks'=>3,'com_ocorrencias'=>2,'integridade'=>2,'revisao'=>3],'Resumo divergente.');
ra_ok(release_audit_summary([])===['checks'=>0,'com_ocorrencias'=>0,'integridade'=>0,'revisao'=>0],'Resumo vazio.');
echo "OK: catálogo fechado, vínculos, parâmetros, datas, severidades e resumo de ocorrências.\n";
