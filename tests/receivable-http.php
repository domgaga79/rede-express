<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/tenant-write-lock.php';
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/schedule-pilot.php';
require __DIR__.'/../private/receivable-pilot.php';
function sh_check(bool $ok,string $label):void{
    if(!$ok)throw new RuntimeException($label);
    echo 'OK: '.$label.PHP_EOL;
}
function sh_session():CurlHandle{
    $c=curl_init();curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>25,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);return $c;
}
function sh_req(CurlHandle $c,string $route,?array $post=null):array{
    curl_setopt($c,CURLOPT_URL,'https://rede.bacuridigital.com/index.php?'.$route);
    if($post!==null){curl_setopt($c,CURLOPT_POST,true);curl_setopt($c,CURLOPT_POSTFIELDS,http_build_query($post));}else curl_setopt($c,CURLOPT_HTTPGET,true);
    $body=curl_exec($c);if($body===false)throw new RuntimeException('Falha HTTP.');
    return [(int)curl_getinfo($c,CURLINFO_RESPONSE_CODE),$body,(string)curl_getinfo($c,CURLINFO_REDIRECT_URL)];
}
function sh_csrf(string $body):string{
    if(!preg_match('/name="csrf" value="([a-f0-9]{64})"/',$body,$m))throw new RuntimeException('CSRF ausente.');
    return $m[1];
}
function sh_login(CurlHandle $c,string $email,string $pw):string{
    [$status,$body]=sh_req($c,'p=login');if($status!==200)throw new RuntimeException('Login indisponível.');
    [$status]=sh_req($c,'p=login',['csrf'=>sh_csrf($body),'email'=>$email,'senha'=>$pw]);if($status!==303)throw new RuntimeException('Login temporário falhou.');
    [$status,$body]=sh_req($c,'p=dashboard');if($status!==200)throw new RuntimeException('Dashboard indisponível.');
    return sh_csrf($body);
}
$db=null;$d=null;$ids=[];$sessions=[];$failed=false;$cid=0;$qid=0;$uid=0;$opid=0;
$token='RC73-HTTP-'.bin2hex(random_bytes(8));
try{
    if(!extension_loaded('curl'))throw new RuntimeException('Extensão cURL necessária.');
    $db=central();$demo=one($db,'SELECT * FROM empresas WHERE slug=?',['demo-segura']);$other=one($db,'SELECT * FROM empresas WHERE slug=?',['bacuri']);
    if(!$demo||$demo['db_name']!=='bacuridi_rede_demo_b'||!$demo['ativo']||!$other||$other['db_name']!=='bacuridi_rede_demo_a'||!$other['ativo'])throw new RuntimeException('Ambientes de teste não correspondem à configuração esperada.');
    $d=tenant($demo);$key=tenant_write_lock($d);$today=date('Y-m-d');$future=(new DateTimeImmutable('tomorrow'))->format('Y-m-d');
    try{
        q($d,'INSERT INTO clientes(nome) VALUES(?)',[$token]);$cid=(int)$d->lastInsertId();
        $qid=save_quote($d,['cliente_id'=>$cid,'titulo'=>$token,'status'=>'Aprovado','desconto'=>10,'parcelas'=>3],[['local'=>'Janela fictícia','largura'=>1,'altura'=>1,'preco'=>100.01]]);
        $quote=schedule_quote($d,$qid);$items=rows($d,'SELECT * FROM orcamento_itens WHERE orcamento_id=? ORDER BY id',[$qid]);
    }finally{tenant_write_unlock($d,$key);}
    $route='p=gerar-recebiveis&id='.$qid.'&modalidade=cartao&vencimento='.$today;
    $anon=sh_session();$sessions[]=[$anon,null];
    [$s]=sh_req($anon,$route);sh_check($s===303,'rota anônima bloqueada');
    $acc=[];
    foreach(['gestor'=>[$demo,'gestor'],'operador'=>[$demo,'operador'],'outro'=>[$other,'gestor']] as $name=>[$e,$role]){
        $email='rc73-http-'.bin2hex(random_bytes(12)).'@example.test';$pw=bin2hex(random_bytes(24));
        q($db,'INSERT INTO usuarios(empresa_id,email,nome,senha,perfil) VALUES(?,?,?,?,?)',[$e['id'],$email,$token,password_hash($pw,PASSWORD_DEFAULT),$role]);
        $id=(int)$db->lastInsertId();$ids[]=[$id,$email];if($name==='gestor')$uid=$id;if($name==='operador')$opid=$id;
        $c=sh_session();$sessions[]=[$c,null];$last=count($sessions)-1;$csrf=sh_login($c,$email,$pw);$sessions[$last][1]=$csrf;$acc[$name]=[$c,$csrf];
    }
    [$g,$gc]=$acc['gestor'];[$op,$oc]=$acc['operador'];[$ot,$tc]=$acc['outro'];
    [$s]=sh_req($op,$route);sh_check($s===404,'operador bloqueado na geração');
    [$s]=sh_req($ot,$route.'&empresa_id='.(int)$demo['id']);sh_check($s===404,'gestor de outra empresa bloqueado');
    [$s,$body]=sh_req($g,'p=proposta&id='.$qid);sh_check($s===200&&str_contains($body,'Gerar contas a receber'),'ação disponível na proposta');
    [$s,$body]=sh_req($g,$route);
    sh_check($s===200&&preg_match('/name="fingerprint" value="([a-f0-9]{64})"/',$body,$m)===1&&str_contains($body,'R$ 33,34')&&str_contains($body,'R$ 33,33'),'prévia com centavos exatos disponível');
    $p=['csrf'=>$gc,'modalidade'=>'cartao','vencimento'=>$today,'fingerprint'=>$m[1],'confirmacao'=>'1'];
    [$s]=sh_req($op,$route,array_replace($p,['csrf'=>$oc]));sh_check($s===404,'POST de operador bloqueado');
    [$s]=sh_req($ot,$route,array_replace($p,['csrf'=>$tc]));sh_check($s===404,'POST de outra empresa bloqueado');
    [$s]=sh_req($g,$route,array_replace($p,['csrf'=>'invalido']));sh_check($s===403,'POST sem CSRF bloqueado');
    [$s,$body]=sh_req($g,$route,array_replace($p,['confirmacao'=>'']));sh_check($s===200&&str_contains($body,'Confirme a geração das contas a receber.')&&!receivable_has_manual($d,$qid),'POST sem confirmação rejeitado');
    [$s,$body]=sh_req($g,$route,array_replace($p,['vencimento'=>'2026-02-30']));sh_check($s===200&&str_contains($body,'Informe o primeiro vencimento')&&!receivable_has_manual($d,$qid),'vencimento inválido rejeitado');
    [$s,$body,$redirect]=sh_req($g,$route,$p);
    $batch=receivable_existing($d,$qid);$bid=(int)($batch['id']??0);
    $lines=$batch?rows($d,'SELECT p.*,f.pago_em,f.tipo,f.descricao FROM orcamento_recebivel_parcelas p JOIN financeiro f ON f.id=p.financeiro_id WHERE p.recebivel_id=? ORDER BY p.numero',[$bid]):[];
    sh_check($s===303&&count($lines)===3&&str_contains($redirect,'p=gerar-recebiveis&id='.$qid),'recebíveis HTTP criados e redirecionados');
    sh_check(array_column($lines,'valor')===['33.34','33.34','33.33']&&array_column($lines,'pago_em')===[null,null,null]&&array_column($lines,'tipo')===['Receita','Receita','Receita'],'parcelas exatas e todas pendentes');
    [$s,$body]=sh_req($g,$route,$p);
    sh_check($s===200&&str_contains($body,'Já existem recebíveis')&&count(rows($d,'SELECT id FROM financeiro WHERE orcamento_id=?',[$qid]))===3,'repetição do POST bloqueada');
    $fid=(int)$lines[0]['financeiro_id'];
    $manual=['csrf'=>$oc,'orcamento_id'=>(string)$qid,'descricao'=>$lines[0]['descricao'],'tipo'=>'Receita','valor'=>$lines[0]['valor'],'vencimento'=>$lines[0]['vencimento'],'pago_em'=>''];
    [$s,$body]=sh_req($op,'p=financeiro',$manual);sh_check($s===200&&str_contains($body,'Orçamento já possui recebíveis integrados.'),'receita manual adicional bloqueada');
    [$s,$body]=sh_req($op,'p=financeiro&id='.$fid,array_replace($manual,['valor'=>'1']));sh_check($s===200&&str_contains($body,'somente a data de pagamento pode ser alterada.'),'alteração do valor integrada bloqueada');
    [$s,$body]=sh_req($op,'p=financeiro&id='.$fid,array_replace($manual,['pago_em'=>$future]));sh_check($s===200&&str_contains($body,'Pagamento efetivo não pode ter data futura.'),'pagamento futuro bloqueado');
    [$s]=sh_req($op,'p=financeiro&id='.$fid,array_replace($manual,['pago_em'=>$today]));
    $paid=one($d,'SELECT valor,pago_em FROM financeiro WHERE id=?',[$fid]);
    sh_check($s===303&&$paid['valor']==='33.34'&&$paid['pago_em']===$today,'pagamento manual registrado sem alterar valor');
    sh_check((int)one($d,'SELECT COUNT(*) AS n FROM financeiro WHERE orcamento_id=? AND pago_em IS NULL',[$qid])['n']===2,'demais parcelas continuam pendentes');
    sh_check((int)one($d,'SELECT COUNT(*) AS n FROM logs WHERE usuario_id=? AND acao=?',[$uid,'Gerou recebíveis #'.$bid.' do orçamento #'.$qid.' (RC7.3)'])['n']===1,'auditoria única da geração');
    sh_check(schedule_quote($d,$qid)===$quote&&rows($d,'SELECT * FROM orcamento_itens WHERE orcamento_id=? ORDER BY id',[$qid])===$items&&!one($d,'SELECT id FROM instalacoes WHERE orcamento_id=?',[$qid]),'orçamento preservado e nenhuma instalação gerada');
}catch(Throwable $e){$failed=true;fwrite(STDERR,'FALHA: '.$e->getMessage().PHP_EOL);}
finally{
    foreach($sessions as [$c,$csrf]){if($csrf!==null){try{sh_req($c,'p=logout',['csrf'=>$csrf]);}catch(Throwable){}}curl_close($c);}
    if($d&&($cid||$qid)){
        try{
            $key=tenant_write_lock($d);
            try{
                $d->beginTransaction();
                if($qid){
                    $q=one($d,'SELECT titulo,cliente_id FROM orcamentos WHERE id=?',[$qid]);
                    if(!$q||$q['titulo']!==$token||(int)$q['cliente_id']!==$cid)throw new RuntimeException('Orçamento fictício alterado.');
                    $batch=receivable_existing($d,$qid);
                    if($batch){
                        $bid=(int)$batch['id'];if((int)$batch['usuario_id']!==$uid)throw new RuntimeException('Lote alterado.');
                        $lines=rows($d,'SELECT * FROM orcamento_recebivel_parcelas WHERE recebivel_id=?',[$bid]);
                        foreach($lines as $v){
                            $f=one($d,'SELECT * FROM financeiro WHERE id=?',[$v['financeiro_id']]);
                            if(!$f||(int)$f['orcamento_id']!==$qid||$f['tipo']!=='Receita'||$f['valor']!==$v['valor']||$f['vencimento']!==$v['vencimento']||$f['descricao']!=='Orçamento #'.$qid.' · Parcela '.$v['numero'].'/'.$batch['parcelas'].' (RC7.3)')throw new RuntimeException('Recebível alterado.');
                        }
                        q($d,'DELETE FROM orcamento_recebivel_parcelas WHERE recebivel_id=?',[$bid]);
                        q($d,'DELETE FROM orcamento_recebiveis WHERE id=? AND orcamento_id=?',[$bid,$qid]);
                        foreach($lines as $v)q($d,'DELETE FROM financeiro WHERE id=? AND orcamento_id=?',[$v['financeiro_id'],$qid]);
                        q($d,'DELETE FROM logs WHERE usuario_id=? AND acao=?',[$uid,'Gerou recebíveis #'.$bid.' do orçamento #'.$qid.' (RC7.3)']);
                    }
                    if(one($d,'SELECT id FROM financeiro WHERE orcamento_id=?',[$qid]))throw new RuntimeException('Lançamento inesperado vinculado ao orçamento.');
                    if($opid>0)q($d,'DELETE FROM logs WHERE usuario_id=? AND acao=?',[$opid,'Salvou financeiro']);
                    q($d,'DELETE FROM orcamento_itens WHERE orcamento_id=?',[$qid]);
                    if(q($d,'DELETE FROM orcamentos WHERE id=? AND titulo=? AND cliente_id=?',[$qid,$token,$cid])->rowCount()!==1)throw new RuntimeException('Orçamento fictício alterado.');
                }
                if($cid&&q($d,'DELETE FROM clientes WHERE id=? AND nome=?',[$cid,$token])->rowCount()!==1)throw new RuntimeException('Cliente fictício alterado.');
                $d->commit();echo "OK: registros fictícios e auditoria do teste removidos.\n";
            }catch(Throwable $e){if($d->inTransaction())$d->rollBack();throw $e;}finally{tenant_write_unlock($d,$key);}
        }catch(Throwable $e){$failed=true;fwrite(STDERR,'Limpeza demonstrativa não concluída: '.$token.'; verificar orçamento #'.$qid.PHP_EOL);}
    }
    if($db)foreach($ids as [$id,$email]){try{if(q($db,'DELETE FROM usuarios WHERE id=? AND email=? AND nome=?',[$id,$email,$token])->rowCount()!==1)throw new RuntimeException('Conta alterada.');}catch(Throwable){$failed=true;fwrite(STDERR,'Verificar usuário temporário #'.$id.PHP_EOL);}}
}
if($failed)exit(1);
echo "OK: homologação HTTP RC7.3 concluída; usuários temporários removidos.\n";
