<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/tenant-write-lock.php';
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/schedule-pilot.php';
require __DIR__.'/../private/warranty-pilot.php';
function wh_check(bool $ok,string $label):void{
    if(!$ok)throw new RuntimeException($label);
    echo 'OK: '.$label.PHP_EOL;
}
function wh_session():CurlHandle{
    $c=curl_init();curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>25,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);return $c;
}
function wh_req(CurlHandle $c,string $route,?array $post=null):array{
    curl_setopt($c,CURLOPT_URL,'https://rede.bacuridigital.com/index.php?'.$route);
    if($post!==null){curl_setopt($c,CURLOPT_POST,true);curl_setopt($c,CURLOPT_POSTFIELDS,http_build_query($post));}else curl_setopt($c,CURLOPT_HTTPGET,true);
    $body=curl_exec($c);if($body===false)throw new RuntimeException('Falha HTTP.');
    return [(int)curl_getinfo($c,CURLINFO_RESPONSE_CODE),$body,(string)curl_getinfo($c,CURLINFO_REDIRECT_URL)];
}
function wh_csrf(string $body):string{
    if(!preg_match('/name="csrf" value="([a-f0-9]{64})"/',$body,$m))throw new RuntimeException('CSRF ausente.');
    return $m[1];
}
function wh_login(CurlHandle $c,string $email,string $pw):string{
    [$status,$body]=wh_req($c,'p=login');if($status!==200)throw new RuntimeException('Login indisponível.');
    [$status]=wh_req($c,'p=login',['csrf'=>wh_csrf($body),'email'=>$email,'senha'=>$pw]);if($status!==303)throw new RuntimeException('Login temporário falhou.');
    [$status,$body]=wh_req($c,'p=dashboard');if($status!==200)throw new RuntimeException('Dashboard indisponível.');
    return wh_csrf($body);
}

// Os dados são inteiramente fictícios, em uma única empresa demonstrativa.
// A criação e a remoção são transacionais, identificadas por IDs e token.
function wh_insert(PDO $d,array &$fixtures,string $table,array $data):int{
    $idCols=implode(',',array_keys($data));
    q($d,'INSERT INTO '.$table.'('.$idCols.') VALUES('.implode(',',array_fill(0,count($data),'?')).')',array_values($data));
    $id=(int)$d->lastInsertId();$fixtures[]=[$table,$id];return $id;
}
function wh_snapshot(PDO $d,array $fixtures):array{
    $out=[];foreach($fixtures as [$table,$id])$out[]=one($d,'SELECT * FROM '.$table.' WHERE id=?',[$id]);
    return $out;
}
$db=null;$d=null;$fixtures=[];$snapshot=[];$ids=[];$sessions=[];$failed=false;$seeded=false;
$token='RC75-HTTP-'.bin2hex(random_bytes(8));
try{
    if(!extension_loaded('curl'))throw new RuntimeException('Extensão cURL necessária.');
    $db=central();$demo=one($db,'SELECT * FROM empresas WHERE slug=?',['demo-segura']);$other=one($db,'SELECT * FROM empresas WHERE slug=?',['bacuri']);
    if(!$demo||$demo['db_name']!=='bacuridi_rede_demo_b'||!$demo['ativo']||!$other||$other['db_name']!=='bacuridi_rede_demo_a'||!$other['ativo'])throw new RuntimeException('Ambientes de teste não correspondem à configuração esperada.');
    $d=tenant($demo);$today=date('Y-m-d');$future=(new DateTimeImmutable('tomorrow'))->format('Y-m-d');
    $acc=[];$uid=0;$opid=0;
    foreach(['gestor'=>[$demo,'gestor'],'operador'=>[$demo,'operador'],'outro'=>[$other,'gestor']] as $name=>[$e,$role]){
        $email='rc75-http-'.bin2hex(random_bytes(12)).'@example.test';$pw=bin2hex(random_bytes(24));
        q($db,'INSERT INTO usuarios(empresa_id,email,nome,senha,perfil) VALUES(?,?,?,?,?)',[$e['id'],$email,$token,password_hash($pw,PASSWORD_DEFAULT),$role]);
        $id=(int)$db->lastInsertId();$ids[]=[$id,$email];if($name==='gestor')$uid=$id;if($name==='operador')$opid=$id;
        $c=wh_session();$sessions[]=[$c,null];$last=count($sessions)-1;$csrf=wh_login($c,$email,$pw);$sessions[$last][1]=$csrf;$acc[$name]=[$c,$csrf];
    }
    $valid=(new DateTimeImmutable($today))->modify('+365 days')->format('Y-m-d');
    $changed=(new DateTimeImmutable($valid))->modify('+1 day')->format('Y-m-d');
    $key=tenant_write_lock($d);
    try{
        $d->beginTransaction();
        $cid=wh_insert($d,$fixtures,'clientes',['nome'=>$token]);
        $eid=wh_insert($d,$fixtures,'equipes',['nome'=>$token]);
        $qid=wh_insert($d,$fixtures,'orcamentos',['cliente_id'=>$cid,'titulo'=>$token,'status'=>'Aprovado','desconto'=>10,'parcelas'=>3,'obs'=>'','area'=>6,'bruto'=>300,'total'=>270]);
        wh_insert($d,$fixtures,'orcamento_itens',['orcamento_id'=>$qid,'local'=>'Janela fictícia','largura'=>2,'altura'=>3,'preco'=>50,'area'=>6,'total'=>300]);
        $base=['orcamento_id'=>$qid,'equipe_id'=>$eid,'data'=>$today,'horario'=>'09:00','status'=>'Concluída','observacoes'=>$token];
        $iid=wh_insert($d,$fixtures,'instalacoes',$base);
        $pending=wh_insert($d,$fixtures,'instalacoes',array_replace($base,['status'=>'Agendada','horario'=>'10:00']));
        $manual=wh_insert($d,$fixtures,'instalacoes',array_replace($base,['horario'=>'11:00']));
        $later=wh_insert($d,$fixtures,'instalacoes',array_replace($base,['data'=>$future]));
        wh_insert($d,$fixtures,'garantias',['instalacao_id'=>$manual,'validade'=>$valid,'status'=>'Ativa','obs'=>$token]);
        $snapshot=wh_snapshot($d,$fixtures);
        $d->commit();$seeded=true;
    }catch(Throwable $e){if($d->inTransaction())$d->rollBack();throw $e;}finally{tenant_write_unlock($d,$key);}
    [$g,$gc]=$acc['gestor'];[$op,$oc]=$acc['operador'];[$ot,$tc]=$acc['outro'];
    $route='p=emitir-garantia&id='.$iid.'&validade='.$valid;
    $anon=wh_session();$sessions[]=[$anon,null];
    [$s]=wh_req($anon,$route);wh_check($s===303,'rota anônima bloqueada');
    [$s]=wh_req($op,$route);wh_check($s===404,'operador bloqueado na emissão');
    [$s]=wh_req($ot,$route.'&empresa_id='.(int)$demo['id']);wh_check($s===404,'gestor de outra empresa bloqueado');
    [$s,$body]=wh_req($g,'p=instalacoes&id='.$iid);wh_check($s===200&&str_contains($body,'p=emitir-garantia&amp;id='.$iid),'ação disponível na agenda');
    [$s,$body]=wh_req($op,'p=instalacoes&id='.$iid);wh_check($s===200&&!str_contains($body,'p=emitir-garantia'),'ação não exibida ao operador');
    foreach([$pending,$later] as $blocked){
        [$s,$body]=wh_req($g,'p=emitir-garantia&id='.$blocked.'&validade='.$valid);
        wh_check($s===200&&str_contains($body,'Somente instalações concluídas, sem data futura.')&&!str_contains($body,'name="fingerprint"'),'instalação não elegível bloqueada');
    }
    [$s,$body]=wh_req($g,'p=emitir-garantia&id='.$manual.'&validade='.$valid);
    wh_check($s===200&&str_contains($body,'Já existe garantia vinculada')&&!str_contains($body,'name="fingerprint"'),'garantia manual existente bloqueia emissão');
    [$s,$body]=wh_req($g,'p=emitir-garantia&id='.$iid.'&validade=2026-02-30');
    wh_check($s===200&&str_contains($body,'Informe uma validade a partir de hoje.')&&!str_contains($body,'name="fingerprint"'),'validade inválida rejeitada');
    [$s,$body]=wh_req($g,$route);
    wh_check($s===200&&preg_match('/name="fingerprint" value="([a-f0-9]{64})"/',$body,$m)===1&&str_contains($body,'Confirmar emissão'),'prévia de emissão disponível');
    $p=['csrf'=>$gc,'confirmacao'=>'1','fingerprint'=>$m[1],'validade'=>$valid];
    [$s]=wh_req($op,$route,array_replace($p,['csrf'=>$oc]));wh_check($s===404,'POST de operador bloqueado');
    [$s]=wh_req($ot,$route,array_replace($p,['csrf'=>$tc]));wh_check($s===404,'POST de outra empresa bloqueado');
    [$s]=wh_req($g,$route,array_replace($p,['csrf'=>'invalido']));wh_check($s===403,'POST sem CSRF bloqueado');
    [$s,$body]=wh_req($g,$route,array_replace($p,['confirmacao'=>'']));wh_check($s===200&&str_contains($body,'Confirme a emissão da garantia.')&&!warranty_has_manual($d,$iid),'POST sem confirmação bloqueado');
    [$s,$body]=wh_req($g,$route,array_replace($p,['validade'=>$changed]));wh_check($s===200&&str_contains($body,'A instalação ou a validade foi alterada.')&&!warranty_has_manual($d,$iid),'alteração da validade após prévia bloqueada');
    [$s,$body,$redirect]=wh_req($g,$route,$p);
    $w=warranty_existing($d,$iid);$gid=(int)($w['garantia_id']??0);
    wh_check($s===303&&$w&&(int)$w['usuario_id']===$uid&&(int)$w['orcamento_id']===$qid&&(int)$w['cliente_id']===$cid&&$w['cliente_nome']===$token&&$w['validade']===$valid&&$w['status']==='Ativa'&&str_contains($redirect,'p=emitir-garantia&id='.$iid),'garantia emitida com origem e validade');
    [$s,$body]=wh_req($g,$route);wh_check($s===200&&str_contains($body,'Garantia integrada #'.$gid)&&str_contains($body,'Acompanhar garantia'),'garantia disponível no pós-venda');
    [$s,$body]=wh_req($g,$route,$p);
    wh_check($s===200&&str_contains($body,'Já existe garantia vinculada')&&(int)one($d,'SELECT COUNT(*) AS n FROM garantias WHERE instalacao_id=?',[$iid])['n']===1,'repetição do POST bloqueada');
    $edit=['csrf'=>$oc,'instalacao_id'=>(string)$iid,'validade'=>$valid,'status'=>'Ativa','obs'=>'Emitida pela integração RC7.5.'];
    [$s,$body]=wh_req($op,'p=garantias',$edit);wh_check($s===200&&str_contains($body,'Instalação já possui garantia integrada.'),'duplicidade manual bloqueada');
    [$s,$body]=wh_req($op,'p=garantias&id='.$gid,array_replace($edit,['validade'=>$changed]));wh_check($s===200&&str_contains($body,'instalação e validade não podem ser alteradas.'),'alteração de validade bloqueada');
    [$s,$body]=wh_req($op,'p=garantias&id='.$gid,array_replace($edit,['instalacao_id'=>(string)$pending]));wh_check($s===200&&str_contains($body,'instalação e validade não podem ser alteradas.'),'mudança de vínculo bloqueada');
    [$s,$body]=wh_req($op,'p=instalacoes&id='.$iid,['csrf'=>$oc,'orcamento_id'=>(string)$qid,'equipe_id'=>(string)$eid,'status'=>'Cancelada','data'=>$today,'horario'=>'09:00','observacoes'=>$token]);
    wh_check($s===200&&str_contains($body,'orçamento, data e situação não podem ser alterados.'),'alteração de instalação emitida bloqueada');
    [$s]=wh_req($op,'p=garantias&id='.$gid,array_replace($edit,['status'=>'Acionada','obs'=>$token]));
    $w=warranty_existing($d,$iid);
    wh_check($s===303&&$w['status']==='Acionada'&&$w['obs']===$token&&$w['validade']===$valid,'situação e observações de pós-venda atualizadas');
    wh_check((int)one($d,'SELECT COUNT(*) AS n FROM logs WHERE usuario_id=? AND acao=?',[$uid,'Emitiu garantia #'.$gid.' da instalação #'.$iid.' (RC7.5)'])['n']===1,'auditoria de emissão única');
    wh_check(wh_snapshot($d,$fixtures)===$snapshot&&!one($d,'SELECT id FROM financeiro WHERE orcamento_id=?',[$qid])&&!one($d,'SELECT id FROM estoque_movimentacoes WHERE instalacao_id IN (?,?,?,?)',[$iid,$pending,$manual,$later]),'orçamento, instalação, estoque e financeiro preservados');
}catch(Throwable $e){$failed=true;fwrite(STDERR,'FALHA: '.$e->getMessage().PHP_EOL);}
finally{
    foreach($sessions as [$c,$csrf]){if($csrf!==null){try{wh_req($c,'p=logout',['csrf'=>$csrf]);}catch(Throwable){}}curl_close($c);}
    if($d&&$seeded){
        try{
            $key=tenant_write_lock($d);
            try{
                $d->beginTransaction();
                if(wh_snapshot($d,$fixtures)!==$snapshot)throw new RuntimeException('Dados fictícios alterados; limpeza interrompida.');
                $w=warranty_existing($d,$iid);
                if($w){
                    $gid=(int)$w['garantia_id'];
                    if((int)$w['usuario_id']!==$uid||(int)$w['orcamento_id']!==$qid||(int)$w['cliente_id']!==$cid||$w['cliente_nome']!==$token||$w['validade']!==$valid||!in_array($w['status'],['Ativa','Acionada'],true)||!in_array($w['obs'],['Emitida pela integração RC7.5.',$token],true))throw new RuntimeException('Emissão fictícia alterada.');
                    $gr=one($d,'SELECT * FROM garantias WHERE id=?',[$gid]);
                    if(!$gr||(int)$gr['instalacao_id']!==$iid||$gr['validade']!==$valid)throw new RuntimeException('Garantia alterada.');
                    q($d,'DELETE FROM instalacao_garantias WHERE id=? AND garantia_id=?',[$w['id'],$gid]);
                    q($d,'DELETE FROM garantias WHERE id=? AND instalacao_id=?',[$gid,$iid]);
                    q($d,'DELETE FROM logs WHERE usuario_id=? AND acao=?',[$uid,'Emitiu garantia #'.$gid.' da instalação #'.$iid.' (RC7.5)']);
                    q($d,'DELETE FROM logs WHERE usuario_id=? AND acao=?',[$opid,'Salvou garantias']);
                }
                if((int)one($d,'SELECT COUNT(*) AS n FROM orcamento_itens WHERE orcamento_id=?',[$qid])['n']!==1)throw new RuntimeException('Itens adicionais vinculados.');
                foreach(array_reverse($fixtures) as [$table,$id])if(q($d,'DELETE FROM '.$table.' WHERE id=?',[$id])->rowCount()!==1)throw new RuntimeException('Registro fictício alterado.');
                $d->commit();echo "OK: registros fictícios e auditoria do teste removidos.\n";
            }catch(Throwable $e){if($d->inTransaction())$d->rollBack();throw $e;}finally{tenant_write_unlock($d,$key);}
        }catch(Throwable $e){$failed=true;fwrite(STDERR,'Limpeza demonstrativa não concluída: '.$token.'; verificar orçamento #'.$qid.PHP_EOL);}
    }
    if($db)foreach($ids as [$id,$email]){try{if(q($db,'DELETE FROM usuarios WHERE id=? AND email=? AND nome=?',[$id,$email,$token])->rowCount()!==1)throw new RuntimeException('Conta alterada.');}catch(Throwable){$failed=true;fwrite(STDERR,'Verificar usuário temporário #'.$id.PHP_EOL);}}
}
if($failed)exit(1);
echo "OK: homologação HTTP RC7.5 concluída; usuários temporários removidos.\n";
