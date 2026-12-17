<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/tenant-write-lock.php';
require __DIR__.'/../private/schedule-pilot.php';
require __DIR__.'/../private/warranty-pilot.php';
require __DIR__.'/../private/consumption-pilot.php';
require __DIR__.'/../private/receivable-pilot.php';
require __DIR__.'/../private/service-cost-report.php';
require __DIR__.'/../private/service-flow.php';
require __DIR__.'/../private/release-audit.php';
function fi_ok(bool $v,string $msg):void{if(!$v)throw new RuntimeException($msg);}
function fi_deny(callable $f):void{try{$f();throw new LogicException('Operação inválida aceita.');}catch(InvalidArgumentException){}}
try{
    $name=$argv[1]??'';
    if(count($argv)!==3||!preg_match('/^[A-Za-z0-9_]+_rede_releasetest$/D',$name)||$name===config()['database']||one(central(),'SELECT id FROM empresas WHERE db_name=?',[$name]))throw new RuntimeException('Use banco descartável não cadastrado, terminado em _rede_releasetest.');
    $user=$argv[2]??'';fwrite(STDERR,'Senha do banco de teste: ');
    $tty=function_exists('stream_isatty')&&stream_isatty(STDIN);if($tty)system('stty -echo');
    try{$pass=rtrim((string)fgets(STDIN),"\r\n");}finally{if($tty)system('stty echo');fwrite(STDERR,PHP_EOL);}
    $d=connect($name,$user,$pass);if(rows($d,'SHOW TABLES'))throw new RuntimeException('Banco de teste deve estar vazio.');
    schema($d,'tenant');
    fi_ok(release_audit_load($d,$name,date('Y-m-d'))['summary']===null,'Estrutura parcial não bloqueada.');
    schema($d,'consumption-schema');schema($d,'receivable-schema');schema($d,'warranty-schema');
    $today=date('Y-m-d');$valid=(new DateTimeImmutable($today))->modify('+365 days')->format('Y-m-d');
    q($d,"INSERT INTO configuracoes(id,nome) VALUES(1,'Empresa fictícia')");
    q($d,"INSERT INTO clientes(id,nome) VALUES(1,'Cliente fictício')");
    q($d,"INSERT INTO equipes(id,nome) VALUES(1,'Equipe fictícia')");
    q($d,"INSERT INTO materiais(id,nome,unidade,custo) VALUES(1,'Rede fictícia','m²',5.50)");
    q($d,"INSERT INTO estoque_movimentacoes(material_id,tipo,quantidade,data,obs) VALUES(1,'Entrada',10,?,'')",[$today]);
    $qid=save_quote($d,['cliente_id'=>1,'titulo'=>'Fluxo fictício','desconto'=>10,'parcelas'=>3,'status'=>'Aprovado'],[['local'=>'Janela','largura'=>2,'altura'=>3,'preco'=>50]]);
    $quote=fn()=>schedule_quote($d,$qid);$report=fn()=>flow_load($d,$quote(),$today);
    $key=tenant_write_lock($d);
    try{
        fi_ok(!$report()['estados']['integrado']&&$report()['estados']['ativas']===0,'Fluxo inicial incorreto.');
        $iid=schedule_apply($d,$qid,99,['confirmacao'=>'1','fingerprint'=>schedule_fingerprint($quote()),'equipe'=>'1','data'=>$today,'horario'=>'09:00','observacoes'=>''],$today);
        fi_ok($report()['estados']['ativas']===1&&$report()['estados']['concluidas']===0&&!$report()['estados']['integrado'],'Agenda incorreta.');
        $bid=receivable_apply($d,$qid,99,['confirmacao'=>'1','fingerprint'=>schedule_fingerprint($quote()),'modalidade'=>'cartao','vencimento'=>$today],$today);
        fi_ok($report()['estados']['recebiveis']==='Recebíveis integrados'&&$report()['custos']['margem']===null,'Recebíveis ou margem prematura.');
        q($d,"UPDATE instalacoes SET status='Em execução' WHERE id=?",[$iid]);
        consumption_apply($d,$iid,99,['confirmacao'=>'1','fingerprint'=>schedule_fingerprint(consumption_installation($d,$iid)),'quantidade'=>[1=>'2']],$today);
        fi_ok($report()['estados']['consumos']===1&&$report()['custos']['margem']===null,'Consumo ou margem prematura.');
        q($d,"UPDATE instalacoes SET status='Concluída' WHERE id=?",[$iid]);
        $r=$report();fi_ok($r['custos']['custo']===11.0&&$r['custos']['margem']===289.0&&!$r['estados']['integrado'],'Margem incorreta ou garantia presumida.');
        $gid=warranty_apply($d,$iid,99,['confirmacao'=>'1','fingerprint'=>warranty_fingerprint(warranty_installation($d,$iid),$valid),'validade'=>$valid],$today);
        $r=$report();fi_ok($r['estados']['integrado']&&$r['estados']['garantias']===1&&(int)$r['instalacoes'][0]['garantia_id']===$gid,'Fluxo não consolidado.');
        fi_ok((float)$r['financeiro']['recebido']===0.0&&(float)$r['financeiro']['a_receber']===300.0,'Integração não significa pagamento.');
        $fid=one($d,'SELECT financeiro_id FROM orcamento_recebivel_parcelas WHERE recebivel_id=? ORDER BY numero LIMIT 1',[$bid])['financeiro_id'];
        q($d,'UPDATE financeiro SET pago_em=? WHERE id=?',[$today,$fid]);
        $r=$report();fi_ok((float)$r['financeiro']['recebido']===100.0&&(float)$r['financeiro']['a_receber']===200.0&&$r['custos']['margem']===289.0,'Caixa e margem incorretos.');
        fi_ok((int)one($d,'SELECT COUNT(*) AS n FROM logs')['n']===4,'Auditorias incorretas.');
        $snapshot=function()use($d){$out=[];foreach(['configuracoes','clientes','imoveis','equipes','orcamentos','orcamento_itens','instalacoes','materiais','estoque_movimentacoes','instalacao_consumos','instalacao_consumo_itens','orcamento_recebiveis','orcamento_recebivel_parcelas','financeiro','garantias','instalacao_garantias','logs'] as $t)$out[$t]=rows($d,"SELECT * FROM $t ORDER BY id");return $out;};
        $before=$snapshot();$report();$report();fi_ok($snapshot()===$before,'Consulta alterou dados.');
        $a=release_audit_load($d,$name,$today);
        fi_ok($a['summary']['com_ocorrencias']===0&&!$d->inTransaction()&&$snapshot()===$before,'Falso positivo ou mutação na base íntegra.');
        try{release_audit_load($d,'banco_divergente',$today);throw new LogicException('Identidade incorreta aceita.');}catch(RuntimeException $ex){if($ex instanceof LogicException)throw $ex;}
        q($d,'UPDATE orcamentos SET total=total+1 WHERE id=?',[$qid]);
        q($d,'UPDATE financeiro SET valor=valor+1 WHERE id=?',[$fid]);
        q($d,"UPDATE estoque_movimentacoes SET quantidade=quantidade+1 WHERE instalacao_id=? AND tipo='Saída'",[$iid]);
        q($d,'UPDATE garantias SET validade=? WHERE id=?',[$today,$gid]);
        $future=(new DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');
        q($d,'UPDATE financeiro SET pago_em=? WHERE id=?',[$future,$fid]);
        $d->exec('SET FOREIGN_KEY_CHECKS=0');
        try{q($d,"INSERT INTO imoveis(cliente_id,nome) VALUES(99999,'Órfão fictício')");}
        finally{$d->exec('SET FOREIGN_KEY_CHECKS=1');}
        $before=$snapshot();$a=release_audit_load($d,$name,$today);$c=$a['checks'];
        foreach(['fk_imoveis_cliente_id','orcamento_calculo','recebiveis_parcela','consumo_vinculo','garantia_vinculo','financeiro_futuro'] as $key)
            fi_ok($c[$key]['n']===1,'Divergência não detectada: '.$key);
        fi_ok($a['summary']['integridade']===4&&$a['summary']['revisao']===2,'Contagens ou severidades incorretas.');
        fi_ok(release_audit_load($d,$name,$today)===$a&&!$d->inTransaction()&&$snapshot()===$before,'Auditoria não repetível ou mutação.');

    }finally{tenant_write_unlock($d,$key);}
    echo "OK: estrutura parcial bloqueada, base íntegra, divergências sintéticas, órfão, severidades, snapshot e leitura sem alterações.\n";
}catch(Throwable $e){fwrite(STDERR,"FALHA: ".$e->getMessage().PHP_EOL);exit(1);}
