<?php
declare(strict_types=1);
require __DIR__.'/../private/release-performance.php';
function check(bool $ok,string $label):void{if(!$ok){fwrite(STDERR,"FALHA: $label\n");exit(1);}}
$s=performance_stats([40,20,30]);
check($s===['first'=>40.0,'median'=>30.0,'max'=>40.0,'review'=>false],'estatística e primeira amostra');
check(performance_stats([500,500,10])['review'],'mediana');
check(performance_stats([10,1000,20])['review'],'máximo');
foreach([[1,2],[-1,1,2],[NAN,1,2]] as $bad){
    try{performance_stats($bad);check(false,'amostra inválida');}catch(InvalidArgumentException $e){}
}
$n=0;$s=performance_measure(function()use(&$n){$n++;return ['n'=>1];});
check($n===3&&$s['median']>=0,'três execuções');
$n=0;try{performance_measure(function()use(&$n){return ++$n;});check(false,'resultado instável');}catch(RuntimeException $e){}
echo "OK: três amostras, primeira execução, mediana, máximo, limiares e estabilidade.\n";
