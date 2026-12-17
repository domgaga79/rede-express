<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/tenant-write-lock.php';
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/schedule-pilot.php';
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
function sh_counts(PDO $d):array{
    $out=[];foreach(['financeiro','estoque_movimentacoes','garantias'] as $t)$out[$t]=(int)one($d,"SELECT COUNT(*) AS n FROM $t")['n'];return $out;
}
$db=null;$d=null;$ids=[];$sessions=[];$failed=false;$cid=0;$tid=0;$qid=0;$uid=0;
$token='RC71-HTTP-'.bin2hex(random_bytes(8));
try{
    if(!extension_loaded('curl'))throw new RuntimeException('Extensão cURL necessária.');
    $db=central();$demo=one($db,'SELECT * FROM empresas WHERE slug=?',['demo-segura']);$other=one($db,'SELECT * FROM empresas WHERE slug=?',['bacuri']);
    if(!$demo||$demo['db_name']!=='bacuridi_rede_demo_b'||!$demo['ativo']||!$other||$other['db_name']!=='bacuridi_rede_demo_a'||!$other['ativo'])throw new RuntimeException('Ambientes de teste não correspondem à configuração esperada.');
    $d=tenant($demo);$key=tenant_write_lock($d);
    try{
        q($d,'INSERT INTO clientes(nome) VALUES(?)',[$token]);$cid=(int)$d->lastInsertId();
        q($d,'INSERT INTO equipes(nome) VALUES(?)',[$token]);$tid=(int)$d->lastInsertId();
        $qid=save_quote($d,['cliente_id'=>$cid,'titulo'=>$token,'status'=>'Aprovado','desconto'=>0,'parcelas'=>1],[['local'=>'Janela fictícia','largura'=>2,'altura'=>3,'preco'=>50]]);
        $before=schedule_quote($d,$qid);$items=rows($d,'SELECT * FROM orcamento_itens WHERE orcamento_id=? ORDER BY id',[$qid]);$counts=sh_counts($d);
    }finally{tenant_write_unlock($d,$key);}
    $route='p=agendar-instalacao&id='.$qid;
    $anon=sh_session();$sessions[]=[$anon,null];
    [$s]=sh_req($anon,$route);sh_check($s===303,'rota anônima bloqueada');
    $acc=[];
    foreach(['gestor'=>[$demo,'gestor'],'operador'=>[$demo,'operador'],'outro'=>[$other,'gestor']] as $name=>[$e,$role]){
        $email='rc71-http-'.bin2hex(random_bytes(12)).'@example.test';$pw=bin2hex(random_bytes(24));
        q($db,'INSERT INTO usuarios(empresa_id,email,nome,senha,perfil) VALUES(?,?,?,?,?)',[$e['id'],$email,$token,password_hash($pw,PASSWORD_DEFAULT),$role]);
        $id=(int)$db->lastInsertId();$ids[]=[$id,$email];if($name==='gestor')$uid=$id;
        $c=sh_session();$sessions[]=[$c,null];$last=count($sessions)-1;$csrf=sh_login($c,$email,$pw);$sessions[$last][1]=$csrf;$acc[$name]=[$c,$csrf];
    }
    [$g,$gc]=$acc['gestor'];[$op,$oc]=$acc['operador'];[$ot,$tc]=$acc['outro'];
    [$s]=sh_req($op,$route);sh_check($s===404,'operador bloqueado');
    [$s]=sh_req($ot,$route.'&empresa_id='.(int)$demo['id']);sh_check($s===404,'gestor de outra empresa bloqueado');
    [$s,$body]=sh_req($g,'p=proposta&id='.$qid);sh_check($s===200&&str_contains($body,'Agendar instalação'),'ação disponível na proposta aprovada');
    [$s,$body]=sh_req($g,$route);
    sh_check($s===200&&preg_match('/name="fingerprint" value="([a-f0-9]{64})"/',$body,$m)===1,'prévia de agendamento disponível');
    $p=['csrf'=>$gc,'equipe'=>(string)$tid,'data'=>(new DateTimeImmutable('tomorrow'))->format('Y-m-d'),'horario'=>'09:00','observacoes'=>$token,'fingerprint'=>$m[1],'confirmacao'=>'1'];
    [$s]=sh_req($op,$route,array_replace($p,['csrf'=>$oc]));sh_check($s===404,'POST de operador bloqueado');
    [$s]=sh_req($ot,$route,array_replace($p,['csrf'=>$tc]));sh_check($s===404,'POST de outra empresa bloqueado');
    [$s]=sh_req($g,$route,array_replace($p,['csrf'=>'invalido']));sh_check($s===403,'POST sem CSRF bloqueado');
    [$s,$body]=sh_req($g,$route,array_replace($p,['confirmacao'=>'']));sh_check($s===200&&str_contains($body,'Confirme o agendamento.')&&!schedule_state($d,$qid),'POST sem confirmação rejeitado');
    [$s,$body]=sh_req($g,$route,array_replace($p,['fingerprint'=>str_repeat('0',64)]));sh_check($s===200&&str_contains($body,'O orçamento foi alterado.')&&!schedule_state($d,$qid),'prévia inválida rejeitada');
    [$s,$body,$redirect]=sh_req($g,$route,$p);
    $created=schedule_state($d,$qid);$iid=(int)($created[0]['id']??0);
    sh_check($s===303&&count($created)===1&&$created[0]['status']==='Agendada'&&str_contains($redirect,'p=instalacoes&id='.$iid),'agendamento HTTP criado e redirecionado');
    [$s,$body]=sh_req($g,$route,$p);
    sh_check($s===200&&str_contains($body,'Já existe instalação não cancelada')&&count(schedule_state($d,$qid))===1,'repetição do POST bloqueada');
    $log='Agendou instalação #'.$iid.' do orçamento #'.$qid.' (fluxo RC7)';
    sh_check((int)one($d,'SELECT COUNT(*) AS n FROM logs WHERE usuario_id=? AND acao=?',[$uid,$log])['n']===1,'auditoria única');
    sh_check(schedule_quote($d,$qid)===$before&&rows($d,'SELECT * FROM orcamento_itens WHERE orcamento_id=? ORDER BY id',[$qid])===$items&&sh_counts($d)===$counts,'orçamento e módulos financeiros, estoque e garantias preservados');
}catch(Throwable $e){$failed=true;fwrite(STDERR,'FALHA: '.$e->getMessage().PHP_EOL);}
finally{
    foreach($sessions as [$c,$csrf]){if($csrf!==null){try{sh_req($c,'p=logout',['csrf'=>$csrf]);}catch(Throwable){}}curl_close($c);}
    if($d&&($cid||$tid||$qid)){
        try{
            $key=tenant_write_lock($d);
            try{
                $d->beginTransaction();
                if($qid){
                    $q=one($d,'SELECT titulo,cliente_id FROM orcamentos WHERE id=?',[$qid]);
                    if(!$q||$q['titulo']!==$token||(int)$q['cliente_id']!==$cid)throw new RuntimeException('Orçamento de teste alterado.');
                    foreach(rows($d,'SELECT * FROM instalacoes WHERE orcamento_id=?',[$qid]) as $v){
                        if((int)$v['equipe_id']!==$tid||$v['observacoes']!==$token||$v['status']!=='Agendada')throw new RuntimeException('Instalação de teste alterada.');
                        $log='Agendou instalação #'.$v['id'].' do orçamento #'.$qid.' (fluxo RC7)';
                        q($d,'DELETE FROM logs WHERE usuario_id=? AND acao=?',[$uid,$log]);
                        q($d,'DELETE FROM instalacoes WHERE id=? AND orcamento_id=?',[$v['id'],$qid]);
                    }
                    q($d,'DELETE FROM orcamento_itens WHERE orcamento_id=?',[$qid]);
                    q($d,'DELETE FROM orcamentos WHERE id=? AND titulo=?',[$qid,$token]);
                }
                if($tid&&q($d,'DELETE FROM equipes WHERE id=? AND nome=?',[$tid,$token])->rowCount()!==1)throw new RuntimeException('Equipe de teste alterada.');
                if($cid&&q($d,'DELETE FROM clientes WHERE id=? AND nome=?',[$cid,$token])->rowCount()!==1)throw new RuntimeException('Cliente de teste alterado.');
                $d->commit();echo "OK: registros fictícios e auditoria do teste removidos.\n";
            }catch(Throwable $e){if($d->inTransaction())$d->rollBack();throw $e;}finally{tenant_write_unlock($d,$key);}
        }catch(Throwable $e){$failed=true;fwrite(STDERR,'Limpeza demonstrativa não concluída: '.$token.'; verificar IDs '.$cid.'/'.$tid.'/'.$qid.PHP_EOL);}
    }
    if($db)foreach($ids as [$id,$email]){try{if(q($db,'DELETE FROM usuarios WHERE id=? AND email=? AND nome=?',[$id,$email,$token])->rowCount()!==1)throw new RuntimeException('Conta alterada.');}catch(Throwable){$failed=true;fwrite(STDERR,'Verificar usuário temporário #'.$id.PHP_EOL);}}
}
if($failed)exit(1);
echo "OK: homologação HTTP RC7.1 concluída; usuários temporários removidos.\n";
