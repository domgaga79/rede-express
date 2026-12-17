<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/tenant-write-lock.php';
require __DIR__.'/../private/schedule-pilot.php';
require __DIR__.'/../private/consumption-pilot.php';
require __DIR__.'/../private/receivable-pilot.php';
require __DIR__.'/../private/service-cost-report.php';
function sc_db(bool $v,string $msg):void{if(!$v)throw new RuntimeException($msg);}
try{
    $name=$argv[1]??'';
    if(!preg_match('/^[A-Za-z0-9_]+_rede_costtest$/D',$name)||$name===config()['database']||one(central(),'SELECT id FROM empresas WHERE db_name=?',[$name]))throw new RuntimeException('Use banco descartável não cadastrado, terminado em _rede_costtest.');
    $user=$argv[2]??'';fwrite(STDERR,'Senha do banco de teste: ');
    $tty=function_exists('stream_isatty')&&stream_isatty(STDIN);if($tty)system('stty -echo');
    try{$pass=rtrim((string)fgets(STDIN),"\r\n");}finally{if($tty)system('stty echo');fwrite(STDERR,PHP_EOL);}
    $d=connect($name,$user,$pass);if(rows($d,'SHOW TABLES'))throw new RuntimeException('Banco de teste deve estar vazio.');
    schema($d,'tenant');schema($d,'consumption-schema');schema($d,'receivable-schema');
    $today=date('Y-m-d');
    q($d,"INSERT INTO clientes(id,nome) VALUES(1,'Cliente fictício')");
    q($d,"INSERT INTO equipes(id,nome) VALUES(1,'Equipe fictícia')");
    foreach([1,2,3] as $id){
        save_quote($d,['cliente_id'=>1,'titulo'=>'Teste custo '.$id,'desconto'=>10,'parcelas'=>3,'status'=>'Aprovado'],[['local'=>'Janela','largura'=>2,'altura'=>3,'preco'=>50]]);
        q($d,"INSERT INTO instalacoes(orcamento_id,equipe_id,data,horario,status,observacoes) VALUES(?,1,?,'09:00','Concluída','')",[$id,$today]);
    }
    q($d,"INSERT INTO materiais(id,nome,unidade,custo) VALUES(1,'Rede','m²',5.50),(2,'Gancho','un',0)");
    q($d,"INSERT INTO estoque_movimentacoes(material_id,tipo,quantidade,data,obs) VALUES(1,'Entrada',10,?,''),(2,'Entrada',4,?,'')",[$today,$today]);
    $payload=fn(int $id,array $items)=>['confirmacao'=>'1','fingerprint'=>schedule_fingerprint(consumption_installation($d,$id)),'quantidade'=>$items];
    $key=tenant_write_lock($d);
    try{
        consumption_apply($d,1,99,$payload(1,[1=>'2']),$today);
        consumption_apply($d,3,99,$payload(3,[2=>'1']),$today);
        q($d,"INSERT INTO estoque_movimentacoes(material_id,instalacao_id,tipo,quantidade,data,obs) VALUES(1,2,'Saída',1,?,'Manual')",[$today]);
        $batch=receivable_apply($d,1,99,['confirmacao'=>'1','fingerprint'=>schedule_fingerprint(schedule_quote($d,1)),'modalidade'=>'cartao','vencimento'=>$today],$today);
        $fid=one($d,'SELECT financeiro_id FROM orcamento_recebivel_parcelas WHERE recebivel_id=? ORDER BY numero LIMIT 1',[$batch])['financeiro_id'];
        q($d,'UPDATE financeiro SET pago_em=? WHERE id=?',[$today,$fid]);
        q($d,"INSERT INTO financeiro(orcamento_id,descricao,tipo,valor,vencimento,pago_em) VALUES(1,'Despesa fictícia','Despesa',40,?,?)",[$today,$today]);
        $snapshot=function()use($d){$out=[];foreach(['clientes','orcamentos','orcamento_itens','instalacoes','materiais','estoque_movimentacoes','instalacao_consumos','instalacao_consumo_itens','orcamento_recebiveis','orcamento_recebivel_parcelas','financeiro','garantias','logs'] as $t)$out[$t]=rows($d,"SELECT * FROM $t ORDER BY id");return $out;};
        $before=$snapshot();
        $r=service_cost_load($d,schedule_quote($d,1),$today);
        sc_db($r['metricas']['custo']===11.0&&$r['metricas']['margem']===289.0,'Custo ou margem incorretos.');
        sc_db((float)$r['financeiro']['recebido']===100.0&&(float)$r['financeiro']['a_receber']===200.0&&(float)$r['financeiro']['despesas']===40.0,'Valores financeiros incorretos.');
        $m=service_cost_load($d,schedule_quote($d,2),$today)['metricas'];
        sc_db($m['margem']===null&&$m['manuais']===1,'Movimentação manual não sinalizada.');
        $m=service_cost_load($d,schedule_quote($d,3),$today)['metricas'];
        sc_db($m['margem']===null&&$m['sem_custo']===1,'Custo ausente não sinalizado.');
        sc_db($snapshot()===$before,'O relatório alterou dados.');
        q($d,'UPDATE materiais SET custo=99 WHERE id=1');
        sc_db(service_cost_load($d,schedule_quote($d,1),$today)['metricas']['custo']===11.0,'Custo histórico alterado.');
    }finally{tenant_write_unlock($d,$key);}
    echo "OK: custo histórico, recebíveis, caixa separado, margem parcial, dados incompletos e relatório somente leitura.\n";
}catch(Throwable $e){fwrite(STDERR,"FALHA: ".$e->getMessage().PHP_EOL);exit(1);}
