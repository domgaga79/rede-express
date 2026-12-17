<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/tenant-write-lock.php';
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/schedule-pilot.php';
require __DIR__.'/../private/receivable-pilot.php';
require __DIR__.'/../private/service-cost-report.php';
require __DIR__.'/../private/warranty-pilot.php';
require __DIR__.'/../private/service-flow.php';
require_once __DIR__.'/../private/integration-control.php';
function ic_check(bool $ok,string $label):void{
    if(!$ok)throw new RuntimeException($label);
    echo 'OK: '.$label.PHP_EOL;
}
function ic_session():CurlHandle{
    $c=curl_init();curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>25,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);return $c;
}
function ic_req(CurlHandle $c,string $route,?array $post=null):array{
    curl_setopt($c,CURLOPT_URL,'https://rede.bacuridigital.com/index.php?'.$route);
    if($post!==null){curl_setopt($c,CURLOPT_POST,true);curl_setopt($c,CURLOPT_POSTFIELDS,http_build_query($post));}else curl_setopt($c,CURLOPT_HTTPGET,true);
    $body=curl_exec($c);if($body===false)throw new RuntimeException('Falha HTTP.');
    return [(int)curl_getinfo($c,CURLINFO_RESPONSE_CODE),$body,(string)curl_getinfo($c,CURLINFO_REDIRECT_URL)];
}
function ic_csrf(string $body):string{
    if(!preg_match('/name="csrf" value="([a-f0-9]{64})"/',$body,$m))throw new RuntimeException('CSRF ausente.');
    return $m[1];
}
function ic_login(CurlHandle $c,string $email,string $pw):string{
    [$status,$body]=ic_req($c,'p=login');if($status!==200)throw new RuntimeException('Login indisponível.');
    [$status]=ic_req($c,'p=login',['csrf'=>ic_csrf($body),'email'=>$email,'senha'=>$pw]);if($status!==303)throw new RuntimeException('Login temporário falhou.');
    [$status,$body]=ic_req($c,'p=dashboard');if($status!==200)throw new RuntimeException('Dashboard indisponível.');
    return ic_csrf($body);
}

// Os dados são inteiramente fictícios, em uma única empresa demonstrativa.
// A criação e a remoção são transacionais, identificadas por IDs e token.
function ic_insert(PDO $d,array &$fixtures,string $table,array $data):int{
    $idCols=implode(',',array_keys($data));
    q($d,'INSERT INTO '.$table.'('.$idCols.') VALUES('.implode(',',array_fill(0,count($data),'?')).')',array_values($data));
    $id=(int)$d->lastInsertId();$fixtures[]=[$table,$id];return $id;
}
function ic_snapshot(PDO $d,array $fixtures):array{
    $out=[];foreach($fixtures as [$table,$id])$out[]=one($d,'SELECT * FROM '.$table.' WHERE id=?',[$id]);
    return $out;
}
function ic_metric(string $body,string $label,string $value):bool{
    return str_contains($body,'<small>'.h($label).'</small><div class="metric">'.h($value).'</div>');
}
$db=null;$d=null;$fixtures=[];$snapshot=[];$ids=[];$sessions=[];$failed=false;$seeded=false;$restore=false;
$token='RC81-HTTP-'.bin2hex(random_bytes(8));
try{
    if(!extension_loaded('curl'))throw new RuntimeException('Extensão cURL necessária.');
    $db=central();$demo=one($db,'SELECT * FROM empresas WHERE slug=?',['demo-segura']);$other=one($db,'SELECT * FROM empresas WHERE slug=?',['bacuri']);
    if(!$demo||$demo['db_name']!=='bacuridi_rede_demo_b'||!$demo['ativo']||!$other||$other['db_name']!=='bacuridi_rede_demo_a'||!$other['ativo'])throw new RuntimeException('Ambientes de teste não correspondem à configuração esperada.');
    $d=tenant($demo);if(!integration_policy($demo,integration_control_state($db,$demo))||integration_missing($d))throw new RuntimeException('Habilite explicitamente a demonstração antes do teste.');$today=date('Y-m-d');$future=(new DateTimeImmutable('tomorrow'))->format('Y-m-d');
    $acc=[];$uid=0;
    foreach(['gestor'=>[$demo,'gestor'],'operador'=>[$demo,'operador'],'outro'=>[$other,'gestor']] as $name=>[$e,$role]){
        $email='rc81-http-'.bin2hex(random_bytes(12)).'@example.test';$pw=bin2hex(random_bytes(24));
        q($db,'INSERT INTO usuarios(empresa_id,email,nome,senha,perfil) VALUES(?,?,?,?,?)',[$e['id'],$email,$token,password_hash($pw,PASSWORD_DEFAULT),$role]);
        $id=(int)$db->lastInsertId();$ids[]=[$id,$email];if($name==='gestor')$uid=$id;
        $c=ic_session();$sessions[]=[$c,null];$last=count($sessions)-1;$csrf=ic_login($c,$email,$pw);$sessions[$last][1]=$csrf;$acc[$name]=[$c,$csrf];
    }
    $key=tenant_write_lock($d);
    try{
        $d->beginTransaction();
        $cid=ic_insert($d,$fixtures,'clientes',['nome'=>$token]);
        $eid=ic_insert($d,$fixtures,'equipes',['nome'=>$token]);
        $mid=ic_insert($d,$fixtures,'materiais',['nome'=>$token,'unidade'=>'m²','custo'=>'99.00']);
        $base=['cliente_id'=>$cid,'titulo'=>$token,'status'=>'Aprovado','desconto'=>10,'parcelas'=>3,'obs'=>'','area'=>6,'bruto'=>300,'total'=>270];
        $qid=ic_insert($d,$fixtures,'orcamentos',$base);
        $qid2=ic_insert($d,$fixtures,'orcamentos',array_replace($base,['titulo'=>$token.' N/D']));
        foreach([$qid,$qid2] as $quoteId)ic_insert($d,$fixtures,'orcamento_itens',['orcamento_id'=>$quoteId,'local'=>'Janela fictícia','largura'=>2,'altura'=>3,'preco'=>50,'area'=>6,'total'=>300]);
        $iid=ic_insert($d,$fixtures,'instalacoes',['orcamento_id'=>$qid,'equipe_id'=>$eid,'data'=>$today,'horario'=>'09:00','status'=>'Concluída','observacoes'=>$token]);
        $entry=ic_insert($d,$fixtures,'estoque_movimentacoes',['material_id'=>$mid,'tipo'=>'Entrada','quantidade'=>10,'data'=>$today,'obs'=>$token]);
        $move=ic_insert($d,$fixtures,'estoque_movimentacoes',['material_id'=>$mid,'instalacao_id'=>$iid,'tipo'=>'Saída','quantidade'=>2,'data'=>$today,'obs'=>$token]);
        $con=ic_insert($d,$fixtures,'instalacao_consumos',['instalacao_id'=>$iid,'usuario_id'=>$uid]);
        ic_insert($d,$fixtures,'instalacao_consumo_itens',['consumo_id'=>$con,'movimento_id'=>$move,'material_id'=>$mid,'nome'=>$token,'unidade'=>'m²','quantidade'=>2,'custo_unitario'=>'5.50']);
        $bid=ic_insert($d,$fixtures,'orcamento_recebiveis',['orcamento_id'=>$qid,'usuario_id'=>$uid,'modalidade'=>'cartao','total'=>300,'parcelas'=>3,'primeiro_vencimento'=>$today]);
        for($n=1;$n<=3;$n++){
            $due=(new DateTimeImmutable($today))->modify('+'.($n-1).' months')->format('Y-m-d');
            $fid=ic_insert($d,$fixtures,'financeiro',['orcamento_id'=>$qid,'descricao'=>$token.' parcela '.$n,'tipo'=>'Receita','valor'=>100,'vencimento'=>$due,'pago_em'=>$n===1?$today:null]);
            ic_insert($d,$fixtures,'orcamento_recebivel_parcelas',['recebivel_id'=>$bid,'financeiro_id'=>$fid,'numero'=>$n,'valor'=>100,'vencimento'=>$due]);
        }
        ic_insert($d,$fixtures,'financeiro',['orcamento_id'=>$qid,'descricao'=>$token.' despesa','tipo'=>'Despesa','valor'=>40,'vencimento'=>$today,'pago_em'=>$today]);
        $valid=(new DateTimeImmutable($today))->modify('+365 days')->format('Y-m-d');
        $gid=ic_insert($d,$fixtures,'garantias',['instalacao_id'=>$iid,'validade'=>$valid,'status'=>'Ativa','obs'=>$token]);
        ic_insert($d,$fixtures,'instalacao_garantias',['instalacao_id'=>$iid,'garantia_id'=>$gid,'usuario_id'=>$uid,'orcamento_id'=>$qid,'cliente_id'=>$cid,'cliente_nome'=>$token,'data_instalacao'=>$today,'validade'=>$valid]);
        ic_insert($d,$fixtures,'financeiro',['orcamento_id'=>$qid2,'descricao'=>$token.' manual','tipo'=>'Receita','valor'=>30,'vencimento'=>$today,'pago_em'=>null]);
        $snapshot=ic_snapshot($d,$fixtures);
        $d->commit();$seeded=true;
    }catch(Throwable $e){if($d->inTransaction())$d->rollBack();throw $e;}finally{tenant_write_unlock($d,$key);}
    [$g,$gc]=$acc['gestor'];[$op,$oc]=$acc['operador'];[$ot,$tc]=$acc['outro'];
    $route='p=fluxo-servico&id='.$qid;
    [$s,$body]=ic_req($g,$route);ic_check($s===200&&str_contains($body,'<b>Integrações registradas</b>'),'piloto habilitado na sessão do gestor');
    [$s]=ic_req($op,$route);ic_check($s===404,'operador bloqueado no piloto habilitado');
    [$s]=ic_req($ot,$route.'&empresa_id='.(int)$demo['id']);ic_check($s===404,'outra empresa bloqueada no piloto habilitado');
    $anon=ic_session();$sessions[]=[$anon,null];[$s]=ic_req($anon,$route);ic_check($s===303,'rota anônima bloqueada');
    $key=tenant_write_lock($d);
    try{
        $restore=integration_set($db,$demo,false,false,$token);
        ic_check($restore,'desativação auditada');
    }finally{tenant_write_unlock($d,$key);}
    [$s,$body]=ic_req($g,'p=dashboard');ic_check($s===200&&!str_contains($body,'p=fluxo-servico')&&!str_contains($body,'p=custos-servico'),'menus ocultos sem novo login');
    $routes=['agendar-instalacao'=>$qid,'consumo-instalacao'=>$iid,'gerar-recebiveis'=>$qid,'emitir-garantia'=>$iid,'custos-servico'=>$qid,'fluxo-servico'=>$qid];
    foreach($routes as $page=>$id){
        [$s]=ic_req($g,'p='.$page.'&id='.$id);
        ic_check($s===404,'rota '.$page.' desativada');
        [$s]=ic_req($g,'p='.$page.'&id='.$id,['csrf'=>$gc]);
        ic_check($s===404,'POST '.$page.' desativado');
    }
    [$s,$body]=ic_req($g,'p=proposta&id='.$qid);
    ic_check($s===200&&!str_contains($body,'p=gerar-recebiveis')&&!str_contains($body,'p=fluxo-servico'),'proposta manual acessível sem atalhos integrados');
    [$s,$body]=ic_req($op,'p=estoque&id='.$move,['csrf'=>$oc,'material_id'=>(string)$mid,'instalacao_id'=>(string)$iid,'tipo'=>'Saída','quantidade'=>'1','data'=>$today,'obs'=>$token]);
    ic_check($s===200&&str_contains($body,'Movimentação de consumo integrada não pode ser editada manualmente.'),'proteção do estoque mantida com piloto desativado');
    [$s,$body]=ic_req($op,'p=financeiro',['csrf'=>$oc,'orcamento_id'=>(string)$qid,'descricao'=>$token,'tipo'=>'Receita','valor'=>'1','vencimento'=>$today,'pago_em'=>'']);
    ic_check($s===200&&str_contains($body,'Orçamento já possui recebíveis integrados.'),'proteção financeira mantida com piloto desativado');
    [$s,$body]=ic_req($op,'p=garantias&id='.$gid,['csrf'=>$oc,'instalacao_id'=>(string)$iid,'validade'=>$today,'status'=>'Ativa','obs'=>$token]);
    ic_check($s===200&&str_contains($body,'instalação e validade não podem ser alteradas.'),'proteção de garantia mantida com piloto desativado');
    [$s,$body]=ic_req($op,'p=instalacoes&id='.$iid,['csrf'=>$oc,'orcamento_id'=>(string)$qid,'equipe_id'=>(string)$eid,'data'=>$today,'horario'=>'09:00','status'=>'Cancelada','observacoes'=>$token]);
    ic_check($s===200&&str_contains($body,'orçamento, data e situação não podem ser alterados.'),'proteção da instalação mantida com piloto desativado');
    $key=tenant_write_lock($d);
    try{ic_check(integration_set($db,$demo,true,!integration_missing($d),$token),'reativação auditada');$restore=false;}finally{tenant_write_unlock($d,$key);}
    [$s,$body]=ic_req($g,$route);ic_check($s===200&&str_contains($body,'<b>Integrações registradas</b>'),'piloto reativado na mesma sessão');
    [$s]=ic_req($ot,$route);ic_check($s===404,'outra empresa continua bloqueada');
    ic_check((int)one($db,'SELECT COUNT(*) AS n FROM empresa_integracoes_auditoria WHERE empresa_id=? AND operador=?',[$demo['id'],$token])['n']===2,'dois eventos administrativos preservados');
    ic_check(ic_snapshot($d,$fixtures)===$snapshot,'dados fictícios preservados integralmente');
    ic_check((int)one($d,'SELECT COUNT(*) AS n FROM financeiro WHERE orcamento_id=?',[$qid])['n']===4&&(int)one($d,'SELECT COUNT(*) AS n FROM estoque_movimentacoes WHERE material_id=?',[$mid])['n']===2&&(int)one($d,'SELECT COUNT(*) AS n FROM garantias WHERE instalacao_id=?',[$iid])['n']===1,'nenhum lançamento ou garantia adicional');
}catch(Throwable $e){$failed=true;fwrite(STDERR,'FALHA: '.$e->getMessage().PHP_EOL);}
finally{
    if($restore&&$d&&$db){
        try{
            $key=tenant_write_lock($d);
            try{
                $last=one($db,'SELECT operador,nova FROM empresa_integracoes_auditoria WHERE empresa_id=? ORDER BY id DESC LIMIT 1',[$demo['id']]);
                if(!$last||$last['operador']!==$token||(int)$last['nova']!==0)throw new RuntimeException('Controle alterado externamente; restauração automática interrompida.');
                integration_set($db,$demo,true,!integration_missing($d),$token);
                echo "OK: estado inicial restaurado após falha.\n";
            }finally{tenant_write_unlock($d,$key);}
        }catch(Throwable $ex){$failed=true;fwrite(STDERR,'Verificar estado do piloto: '.$ex->getMessage().PHP_EOL);}
    }
    foreach($sessions as [$c,$csrf]){if($csrf!==null){try{ic_req($c,'p=logout',['csrf'=>$csrf]);}catch(Throwable){}}curl_close($c);}
    if($d&&$seeded){
        try{
            $key=tenant_write_lock($d);
            try{
                $d->beginTransaction();
                if(ic_snapshot($d,$fixtures)!==$snapshot)throw new RuntimeException('Dados fictícios alterados; limpeza automática interrompida.');
                if((int)one($d,'SELECT COUNT(*) AS n FROM orcamento_itens WHERE orcamento_id IN (?,?)',[$qid,$qid2])['n']!==2)throw new RuntimeException('Itens adicionais vinculados; limpeza interrompida.');
                foreach(array_reverse($fixtures) as [$table,$id]){
                    if(q($d,'DELETE FROM '.$table.' WHERE id=?',[$id])->rowCount()!==1)throw new RuntimeException('Registro fictício alterado.');
                }
                $d->commit();echo "OK: registros fictícios removidos.\n";
            }catch(Throwable $e){if($d->inTransaction())$d->rollBack();throw $e;}finally{tenant_write_unlock($d,$key);}
        }catch(Throwable $e){$failed=true;fwrite(STDERR,'Limpeza demonstrativa não concluída: '.$token.'; verificar orçamento #'.$qid.PHP_EOL);}
    }
    if($db)foreach($ids as [$id,$email]){try{if(q($db,'DELETE FROM usuarios WHERE id=? AND email=? AND nome=?',[$id,$email,$token])->rowCount()!==1)throw new RuntimeException('Conta alterada.');}catch(Throwable){$failed=true;fwrite(STDERR,'Verificar usuário temporário #'.$id.PHP_EOL);}}
}
if($failed)exit(1);
echo "OK: homologação HTTP RC8.1 concluída; usuários temporários removidos.\n";
