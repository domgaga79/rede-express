<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
foreach(['listings','commercial','financial-report','operational-report','stock-report','management-report','integration-control','service-pending','service-tracking','release-performance'] as $file)
    require_once __DIR__.'/../private/'.$file.'.php';
if($argc!==1){fwrite(STDERR,"Uso: php cli/release-performance.php\n");exit(2);}
$count=0;$review=0;$errors=0;$today=date('Y-m-d');
$map=['bacuri'=>'bacuridi_rede_demo_a','demo-segura'=>'bacuridi_rede_demo_b','redeecia'=>'bacuridi_rede_cliente01'];
echo "BASELINE DE DESEMPENHO — SOMENTE LEITURA — $today\n";
echo "3 amostras sequenciais por operação; revisão: mediana >= 500 ms ou máximo >= 1000 ms.\n";
try{
    $central=central();
    foreach($map as $slug=>$name){
        echo "\n=== $slug ===\n";
        $e=one($central,'SELECT * FROM empresas WHERE slug=?',[$slug]);
        if(!$e||$e['db_name']!==$name)throw new RuntimeException('Identidade divergente.');
        $e=integration_enrich($central,$e);$enabled=$e['integracoes_enabled']===true;
        $d=tenant($e);
        $d->exec('SET SESSION max_statement_time=3');
        $d->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
        try{
            echo "Integrações: ".($enabled?'habilitadas':'bloqueadas — consultas integradas omitidas')."\n";
            foreach(performance_catalog($d,$today,$enabled) as $label=>$job){
                $count++;
                try{
                    $s=performance_measure($job);if($s['review'])$review++;
                    printf("%s: %s | 1a %.2f ms | mediana %.2f ms | max %.2f ms\n",$s['review']?'REVISAR':'OK',$label,$s['first'],$s['median'],$s['max']);
                }catch(Throwable $ex){$errors++;echo "FALHA: $label — consulta interrompida ou resultado instável\n";}
            }
            $s=list_spec('orcamentos',[]);
            $plans=['Orçamentos'=>['sql'=>'SELECT '.$s['select'].' FROM '.$s['from'].$s['where'].' ORDER BY '.$s['order'].' LIMIT 25','params'=>$s['params']]];
            if($enabled){
                $s=pending_source($today,pending_filter([]));
                $plans['Pendências']=['sql'=>'SELECT tipo,COUNT(*) AS n FROM ('.$s['sql'].') pend GROUP BY tipo','params'=>$s['params']];
                $plans['Indicadores']=tracking_source([],$today);
            }
            foreach($plans as $label=>$spec){
                try{
                    $p=performance_plan($d,$spec);
                    printf("EXPLAIN %s: passos %d | ALL %d | temporárias %d | filesort %d | maior estimativa %d linhas\n",
                        $label,$p['steps'],$p['full'],$p['temp'],$p['sort'],$p['estimate']);
                }catch(Throwable $ex){$errors++;echo "FALHA: EXPLAIN $label\n";}
            }
        }finally{$d->exec('ROLLBACK');}
    }
}catch(Throwable $ex){$errors++;echo "FALHA: conexão, identidade ou ambiente SQL indisponível.\n";}
echo "\nOperações medidas: $count | Revisões: $review | Falhas: $errors\n";
echo "Tempos de funções PHP/SQL, sem rede HTTP, sem concorrência e sem dados pessoais exibidos. EXPLAIN é estimativa, não prova de lentidão. Nenhum DDL ou lançamento executado.\n";
exit($errors?1:($review?2:0));
