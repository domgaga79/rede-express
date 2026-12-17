<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/tenant-write-lock.php';
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/schedule-pilot.php';
require __DIR__.'/../private/consumption-pilot.php';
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
$db=null;$d=null;$ids=[];$sessions=[];$failed=false;$cid=0;$tid=0;$qid=0;$iid=0;$uid=0;$materials=[];$incoming=[];
$token='RC72-HTTP-'.bin2hex(random_bytes(8));
try{
    if(!extension_loaded('curl'))throw new RuntimeException('Extensão cURL necessária.');
    $db=central();$demo=one($db,'SELECT * FROM empresas WHERE slug=?',['demo-segura']);$other=one($db,'SELECT * FROM empresas WHERE slug=?',['bacuri']);
    if(!consumption_company($demo)||!$demo['ativo']||!$other||$other['db_name']!=='bacuridi_rede_demo_a'||!$other['ativo'])throw new RuntimeException('Ambientes de teste não correspondem à configuração esperada.');
    $d=tenant($demo);$key=tenant_write_lock($d);$today=date('Y-m-d');
    try{
        q($d,'INSERT INTO clientes(nome) VALUES(?)',[$token]);$cid=(int)$d->lastInsertId();
        q($d,'INSERT INTO equipes(nome) VALUES(?)',[$token]);$tid=(int)$d->lastInsertId();
        $qid=save_quote($d,['cliente_id'=>$cid,'titulo'=>$token,'status'=>'Aprovado','desconto'=>0,'parcelas'=>1],[['local'=>'Janela fictícia','largura'=>2,'altura'=>3,'preco'=>50]]);
        q($d,"INSERT INTO instalacoes(orcamento_id,equipe_id,data,horario,status,observacoes) VALUES(?,?,?,'09:00','Concluída',?)",[$qid,$tid,$today,$token]);$iid=(int)$d->lastInsertId();
        foreach([['m²','5.50','10'],['un','0.00','4']] as $n=>[$unit,$cost,$amount]){
            $name=$token.'-'.($n+1);q($d,'INSERT INTO materiais(nome,unidade,custo) VALUES(?,?,?)',[$name,$unit,$cost]);$mid=(int)$d->lastInsertId();$materials[$mid]=$name;
            q($d,"INSERT INTO estoque_movimentacoes(material_id,tipo,quantidade,data,obs) VALUES(?,'Entrada',?,?,?)",[$mid,$amount,$today,$token]);$incoming[$mid]=(int)$d->lastInsertId();
        }
        $before=consumption_installation($d,$iid);$quote=schedule_quote($d,$qid);
        $items=rows($d,'SELECT * FROM orcamento_itens WHERE orcamento_id=? ORDER BY id',[$qid]);
    }finally{tenant_write_unlock($d,$key);}
    [$m1,$m2]=array_keys($materials);
    $route='p=consumo-instalacao&id='.$iid;
    $anon=sh_session();$sessions[]=[$anon,null];
    [$s]=sh_req($anon,$route);sh_check($s===303,'rota anônima bloqueada');
    $acc=[];
    foreach(['gestor'=>[$demo,'gestor'],'operador'=>[$demo,'operador'],'outro'=>[$other,'gestor']] as $name=>[$e,$role]){
        $email='rc72-http-'.bin2hex(random_bytes(12)).'@example.test';$pw=bin2hex(random_bytes(24));
        q($db,'INSERT INTO usuarios(empresa_id,email,nome,senha,perfil) VALUES(?,?,?,?,?)',[$e['id'],$email,$token,password_hash($pw,PASSWORD_DEFAULT),$role]);
        $id=(int)$db->lastInsertId();$ids[]=[$id,$email];if($name==='gestor')$uid=$id;
        $c=sh_session();$sessions[]=[$c,null];$last=count($sessions)-1;$csrf=sh_login($c,$email,$pw);$sessions[$last][1]=$csrf;$acc[$name]=[$c,$csrf];
    }
    [$g,$gc]=$acc['gestor'];[$op,$oc]=$acc['operador'];[$ot,$tc]=$acc['outro'];
    [$s]=sh_req($op,$route);sh_check($s===404,'operador bloqueado');
    [$s]=sh_req($ot,$route.'&empresa_id='.(int)$demo['id']);sh_check($s===404,'gestor de outra empresa bloqueado');
    [$s,$body]=sh_req($g,'p=instalacoes&id='.$iid);sh_check($s===200&&str_contains($body,'Consumo de materiais'),'ação disponível na agenda');
    [$s,$body]=sh_req($g,$route);
    sh_check($s===200&&preg_match('/name="fingerprint" value="([a-f0-9]{64})"/',$body,$m)===1,'prévia de consumo disponível');
    $p=['csrf'=>$gc,'quantidade'=>[$m1=>'2.125',$m2=>'2'],'fingerprint'=>$m[1],'confirmacao'=>'1'];
    [$s]=sh_req($op,$route,array_replace($p,['csrf'=>$oc]));sh_check($s===404,'POST de operador bloqueado');
    [$s]=sh_req($ot,$route,array_replace($p,['csrf'=>$tc]));sh_check($s===404,'POST de outra empresa bloqueado');
    [$s]=sh_req($g,$route,array_replace($p,['csrf'=>'invalido']));sh_check($s===403,'POST sem CSRF bloqueado');
    [$s,$body]=sh_req($g,$route,array_replace($p,['confirmacao'=>'']));sh_check($s===200&&str_contains($body,'Confirme o consumo informado.')&&!consumption_has_movements($d,$iid),'POST sem confirmação rejeitado');
    [$s,$body]=sh_req($g,$route,array_replace($p,['quantidade'=>[$m1=>'2',$m2=>'5']]));
    sh_check($s===200&&str_contains($body,'Saldo insuficiente')&&!consumption_has_movements($d,$iid)&&!consumption_existing($d,$iid),'saldo insuficiente bloqueia o lote inteiro');
    [$s,$body,$redirect]=sh_req($g,$route,$p);
    $batch=consumption_existing($d,$iid);$bid=(int)($batch['id']??0);
    $lines=$batch?rows($d,'SELECT * FROM instalacao_consumo_itens WHERE consumo_id=? ORDER BY material_id',[$bid]):[];
    sh_check($s===303&&count($lines)===2&&str_contains($redirect,'p=consumo-instalacao&id='.$iid),'baixa HTTP criada e redirecionada');
    sh_check($lines[0]['quantidade']==='2.125'&&$lines[1]['quantidade']==='2.000'&&$lines[0]['custo_unitario']==='5.50'&&$lines[1]['custo_unitario']===null,'quantidades e custo do momento registrados');
    [$s,$body]=sh_req($g,$route,$p);
    sh_check($s===200&&str_contains($body,'Já existem movimentações')&&count(rows($d,'SELECT id FROM estoque_movimentacoes WHERE instalacao_id=?',[$iid]))===2,'repetição do POST bloqueada');
    $manual=['csrf'=>$oc,'material_id'=>(string)$m1,'instalacao_id'=>(string)$iid,'tipo'=>'Saída','quantidade'=>'1','data'=>$today,'obs'=>$token];
    [$s,$body]=sh_req($op,'p=estoque',$manual);sh_check($s===200&&str_contains($body,'Instalação já possui consumo integrado.'),'baixa manual adicional bloqueada');
    $manual['instalacao_id']='';
    [$s,$body]=sh_req($op,'p=estoque&id='.(int)$lines[0]['movimento_id'],$manual);sh_check($s===200&&str_contains($body,'não pode ser editada manualmente.'),'edição manual de movimento integrado bloqueada');
    foreach([$m1=>'7.875',$m2=>'2.000'] as $mid=>$expected){
        $r=one($d,"SELECT SUM(CASE WHEN tipo='Entrada' THEN quantidade ELSE -quantidade END) AS saldo FROM estoque_movimentacoes WHERE material_id=?",[$mid]);sh_check($r['saldo']===$expected,'saldo do material de teste preservado');
    }
    sh_check((int)one($d,'SELECT COUNT(*) AS n FROM logs WHERE usuario_id=? AND acao=?',[$uid,'Registrou consumo #'.$bid.' da instalação #'.$iid.' (RC7.2)'])['n']===1,'auditoria única');
    sh_check(consumption_installation($d,$iid)===$before&&schedule_quote($d,$qid)===$quote&&rows($d,'SELECT * FROM orcamento_itens WHERE orcamento_id=? ORDER BY id',[$qid])===$items&&!one($d,'SELECT id FROM financeiro WHERE orcamento_id=?',[$qid])&&!one($d,'SELECT id FROM garantias WHERE instalacao_id=?',[$iid]),'orçamento, instalação, financeiro e garantias preservados');
}catch(Throwable $e){$failed=true;fwrite(STDERR,'FALHA: '.$e->getMessage().PHP_EOL);}
finally{
    foreach($sessions as [$c,$csrf]){if($csrf!==null){try{sh_req($c,'p=logout',['csrf'=>$csrf]);}catch(Throwable){}}curl_close($c);}
    if($d&&($cid||$tid||$qid||$iid||$materials)){
        try{
            $key=tenant_write_lock($d);
            try{
                $d->beginTransaction();
                if($iid){
                    $inst=one($d,'SELECT * FROM instalacoes WHERE id=?',[$iid]);
                    if(!$inst||$inst['observacoes']!==$token||(int)$inst['orcamento_id']!==$qid||(int)$inst['equipe_id']!==$tid)throw new RuntimeException('Instalação fictícia alterada.');
                    $batch=consumption_existing($d,$iid);
                    if($batch){
                        $bid=(int)$batch['id'];
                        if((int)$batch['usuario_id']!==$uid)throw new RuntimeException('Lote alterado.');
                        $lines=rows($d,'SELECT * FROM instalacao_consumo_itens WHERE consumo_id=?',[$bid]);
                        foreach($lines as $v){
                            $mid=(int)$v['material_id'];$move=one($d,'SELECT * FROM estoque_movimentacoes WHERE id=?',[$v['movimento_id']]);
                            if(!isset($materials[$mid])||!$move||(int)$move['material_id']!==$mid||(int)$move['instalacao_id']!==$iid||$move['tipo']!=='Saída'||$move['obs']!=='Consumo integrado #'.$bid)throw new RuntimeException('Movimentação alterada.');
                        }
                        q($d,'DELETE FROM instalacao_consumo_itens WHERE consumo_id=?',[$bid]);
                        q($d,'DELETE FROM instalacao_consumos WHERE id=? AND instalacao_id=?',[$bid,$iid]);
                        foreach($lines as $v)q($d,'DELETE FROM estoque_movimentacoes WHERE id=? AND instalacao_id=?',[$v['movimento_id'],$iid]);
                        q($d,'DELETE FROM logs WHERE usuario_id=? AND acao=?',[$uid,'Registrou consumo #'.$bid.' da instalação #'.$iid.' (RC7.2)']);
                    }
                    if(consumption_has_movements($d,$iid))throw new RuntimeException('Movimentação inesperada vinculada à instalação.');
                    q($d,'DELETE FROM instalacoes WHERE id=? AND observacoes=?',[$iid,$token]);
                }
                foreach($materials as $mid=>$name){
                    if(isset($incoming[$mid])&&q($d,'DELETE FROM estoque_movimentacoes WHERE id=? AND material_id=? AND obs=?',[$incoming[$mid],$mid,$token])->rowCount()!==1)throw new RuntimeException('Entrada fictícia alterada.');
                    if(q($d,'DELETE FROM materiais WHERE id=? AND nome=?',[$mid,$name])->rowCount()!==1)throw new RuntimeException('Material fictício alterado.');
                }
                if($qid){q($d,'DELETE FROM orcamento_itens WHERE orcamento_id=?',[$qid]);if(q($d,'DELETE FROM orcamentos WHERE id=? AND titulo=? AND cliente_id=?',[$qid,$token,$cid])->rowCount()!==1)throw new RuntimeException('Orçamento fictício alterado.');}
                if($tid&&q($d,'DELETE FROM equipes WHERE id=? AND nome=?',[$tid,$token])->rowCount()!==1)throw new RuntimeException('Equipe fictícia alterada.');
                if($cid&&q($d,'DELETE FROM clientes WHERE id=? AND nome=?',[$cid,$token])->rowCount()!==1)throw new RuntimeException('Cliente fictício alterado.');
                $d->commit();echo "OK: registros fictícios e auditoria do teste removidos.\n";
            }catch(Throwable $e){if($d->inTransaction())$d->rollBack();throw $e;}finally{tenant_write_unlock($d,$key);}
        }catch(Throwable $e){$failed=true;fwrite(STDERR,'Limpeza demonstrativa não concluída: '.$token.'; verificar instalação #'.$iid.PHP_EOL);}
    }
    if($db)foreach($ids as [$id,$email]){try{if(q($db,'DELETE FROM usuarios WHERE id=? AND email=? AND nome=?',[$id,$email,$token])->rowCount()!==1)throw new RuntimeException('Conta alterada.');}catch(Throwable){$failed=true;fwrite(STDERR,'Verificar usuário temporário #'.$id.PHP_EOL);}}
}
if($failed)exit(1);
echo "OK: homologação HTTP RC7.2 concluída; usuários temporários removidos.\n";
