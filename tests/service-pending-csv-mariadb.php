<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/service-pending.php';
require_once __DIR__.'/../private/service-pending-export.php';
require __DIR__.'/../private/management-report.php';
function pe_ok(bool $v,string $m):void{if(!$v)throw new RuntimeException($m);}
try{
    $name=$argv[1]??'';
    if(count($argv)!==3||!preg_match('/^[A-Za-z0-9_]+_rede_pendingcsvtest$/D',$name)||$name===config()['database']||one(central(),'SELECT id FROM empresas WHERE db_name=?',[$name]))throw new RuntimeException('Use banco descartável não cadastrado, terminado em _rede_pendingcsvtest.');
    fwrite(STDERR,'Senha do banco de teste: ');
    $tty=function_exists('stream_isatty')&&stream_isatty(STDIN);if($tty)system('stty -echo');
    try{$pass=rtrim((string)fgets(STDIN),"\r\n");}finally{if($tty)system('stty echo');fwrite(STDERR,PHP_EOL);}
    $d=connect($name,$argv[2],$pass);if(rows($d,'SHOW FULL TABLES'))throw new RuntimeException('Banco descartável deve estar vazio.');
    schema($d,'tenant');schema($d,'consumption-schema');schema($d,'receivable-schema');schema($d,'warranty-schema');
    $today='2026-12-17';$past='2026-12-16';$future='2026-12-18';
    q($d,"INSERT INTO clientes(id,nome) VALUES(1,'Cliente fictício')");
    q($d,"INSERT INTO equipes(id,nome) VALUES(1,'Equipe fictícia')");
    q($d,"INSERT INTO materiais(id,nome,unidade,custo) VALUES(1,'Rede','m²',5)");
    foreach([1=>'Aprovado',2=>'Aprovado',3=>'Concluído',4=>'Rascunho',5=>'Aprovado',6=>'Aprovado'] as $id=>$status)
        save_quote($d,['cliente_id'=>1,'titulo'=>'Serviço '.$id.($id===1?' 100%':''),'desconto'=>0,'parcelas'=>1,'status'=>$status], [['local'=>'Janela','largura'=>2,'altura'=>3,'preco'=>50]]);
    foreach([[2,$past,'Agendada'],[3,$past,'Concluída'],[4,$past,'Agendada'],[5,$future,'Agendada'],[6,$past,'Cancelada']] as [$qid,$date,$status])
        q($d,"INSERT INTO instalacoes(orcamento_id,equipe_id,data,horario,status,observacoes) VALUES(?,1,?,'09:00',?,'')",[$qid,$date,$status]);
    q($d,"INSERT INTO financeiro(orcamento_id,descricao,tipo,valor,vencimento,pago_em) VALUES(2,'manual','Receita',300,?,NULL),(2,'paga','Receita',10,?,?),(4,'rascunho','Receita',10,?,NULL)",[$past,$past,$today,$past]);
    $r=pending_load($d,[],$today);$s=$r['summary'];
    pe_ok($s['agenda_atrasada']===1&&$s['agenda_faltante']===2&&$s['receita_vencida']===1&&$s['receita_manual']===1&&$s['consumo_faltante']===1&&$s['garantia_faltante']===1&&$s['receita_faltante']===4,'Categorias iniciais incorretas');
    pe_ok($s['estoque_revisar']===0&&$s['garantia_manual']===0,'Revisão prematura');
    pe_ok(count(pending_load($d,['tipo'=>'agenda_faltante'],$today)['rows'])===2,'Filtro de categoria');
    pe_ok(count(pending_load($d,['q'=>'100%'],$today)['rows'])===2,'Pesquisa literal');
    $iid=(int)one($d,'SELECT id FROM instalacoes WHERE orcamento_id=3')['id'];
    q($d,"INSERT INTO estoque_movimentacoes(material_id,instalacao_id,tipo,quantidade,data,obs) VALUES(1,?,'Saída',1,?,'Manual')",[$iid,$past]);
    q($d,"INSERT INTO garantias(instalacao_id,validade,status,obs) VALUES(?,'2027-12-17','Ativa','Manual')",[$iid]);
    $s=pending_load($d,[],$today)['summary'];
    pe_ok($s['estoque_revisar']===1&&$s['garantia_manual']===1&&$s['consumo_faltante']===0&&$s['garantia_faltante']===0,'Registros manuais não devem sugerir emissão duplicada');
    $snap=function()use($d){$out=[];foreach(['clientes','orcamentos','orcamento_itens','instalacoes','estoque_movimentacoes','financeiro','garantias','instalacao_consumos','instalacao_consumo_itens','orcamento_recebiveis','orcamento_recebivel_parcelas','instalacao_garantias','logs'] as $t)$out[$t]=rows($d,'SELECT * FROM '.$t.' ORDER BY id');return $out;};
    for($x=1;$x<=30;$x++)save_quote($d,['cliente_id'=>1,'titulo'=>'=Exportar 100% '.$x,'desconto'=>0,'parcelas'=>1,'status'=>'Aprovado'],[['local'=>'Janela','largura'=>2,'altura'=>3,'preco'=>50]]);
    q($d,"UPDATE clientes SET nome='@Cliente fictício' WHERE id=1");
    $csv=function(array $g)use($d,$today){
        $s=pending_csv_source($g,$today);$f=fopen('php://temp','w+b');pending_csv_write($f,q($d,$s['sql'],$s['params']),$today);rewind($f);
        pe_ok(fread($f,3)==="\xEF\xBB\xBF",'BOM ausente');$head=fgetcsv($f,0,';','"','');pe_ok(count($head)===8,'Cabeçalho');
        $out=[];while(($row=fgetcsv($f,0,';','"',''))!==false)$out[]=$row;fclose($f);return $out;
    };
    $before=$snap();
    $all=$csv([]);$expected=pending_load($d,[],$today);
    pe_ok(count($all)===array_sum($expected['summary'])&&count($all)>25,'Exportação não contém todas as ocorrências');
    $subset=$csv(['q'=>'Exportar 100%','tipo'=>'agenda_faltante','pg'=>999]);
    pe_ok(count($subset)===30&&$subset===$csv(['q'=>'Exportar 100%','tipo'=>'agenda_faltante','pg'=>1]),'Filtro ou paginação incorreta');
    $last=PHP_INT_MAX;
    foreach($subset as $row){
        pe_ok((int)$row[0]<$last&&str_starts_with($row[1],"'=Exportar 100%")&&$row[2]==="'@Cliente fictício"&&$row[4]==='Sem instalação ativa','Ordenação, fórmula ou categoria incorreta');$last=(int)$row[0];
    }
    pe_ok($csv(['q'=>'inexistente-rc94'])===[],'CSV vazio');
    pe_ok($snap()===$before,'Exportação alterou registros');
    echo "OK: filtros, exportação completa, paginação ignorada, ordem, fórmulas, CSV vazio e preservação integral.\n";
}catch(Throwable $ex){fwrite(STDERR,'FALHA: '.$ex->getMessage().PHP_EOL);exit(1);}
