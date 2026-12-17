<?php
declare(strict_types=1);
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/commercial.php';
require __DIR__.'/../private/management-report.php';
function mgr_check(bool $ok):void{if(!$ok)throw new RuntimeException('Falha na validação gerencial.');}
$c=['totais'=>['n'=>2,'clientes'=>2,'historicos'=>2,'area'=>6.5,'liquido'=>1234.56,'aprovados'=>0,'valor_aprovado'=>0],'metricas'=>['ticket'=>617.28]];
$f=['realizado'=>['receitas'=>100,'despesas'=>150],'saldo'=>-50,'pendentes'=>['Receita'=>['total'=>0,'vencido'=>0],'Despesa'=>['total'=>0,'vencido'=>0]],'pagamentos_futuros'=>1];
$o=['totais'=>['n'=>0,'concluidas'=>0,'agendadas'=>0,'execucao'=>0,'atrasadas'=>0,'proximas'=>0,'canceladas'=>0,'equipes'=>0,'outras'=>0],'metricas'=>['conclusao'=>null]];
$s=['totais'=>['materiais'=>0,'reposicao'=>0,'zerados'=>0,'negativos'=>0,'valor'=>0,'movimentos'=>0,'consumo_estimado'=>0,'sem_custo'=>0,'futuros'=>0,'invalidos'=>0]];
$r=management_report_rows($c,$f,$o,$s);
mgr_check(count($r)===4);
mgr_check($r['Comercial'][6][1]===null&&$r['Operacional'][7][1]===null);
mgr_check($r['Financeiro'][2][1]===-50.0);
$c['totais']['historicos']=1;$c['totais']['aprovados']=1;
mgr_check((float)management_report_rows($c,$f,$o,$s)['Comercial'][6][1]===100.0);
mgr_check(management_report_value(1234.56,'R$')==='R$ 1.234,56');
mgr_check(management_report_value(-50,'R$',true)==='-50,00');
mgr_check(management_report_value(null,'%')==='N/D');
mgr_check(management_report_value(6.5,'m²',true)==='6,500');
foreach(["=1+1"," +CMD","-TEST","@A","\tABC","\xEF\xBB\xBF=1","＝1"] as $v)mgr_check(management_report_csv_text($v)==="'".$v);
mgr_check(management_report_csv_text('Rede&Cia')==='Rede&Cia');
$p=commercial_period(['inicio'=>'2026-12-01','fim'=>'2026-12-17']);
$t=fopen('php://temp','w+');
management_report_csv($t,'=DEMO',$p,'2026-12-17',$r);
rewind($t);mgr_check(fread($t,3)==="\xEF\xBB\xBF");
$head=fgetcsv($t,0,';','"','');mgr_check(count($head)===9&&$head[0]==='Empresa');
$row=fgetcsv($t,0,';','"','');mgr_check($row[0]==="'=DEMO"&&$row[1]==='2026-12-01'&&$row[4]==='Comercial');
$n=1;while(($row=fgetcsv($t,0,';','"',''))!==false){mgr_check(count($row)===9);$n++;}
mgr_check($n===36);fclose($t);
echo "OK: consolidação gerencial, N/D, formatação, CSV UTF-8 e proteção contra fórmulas.\n";
