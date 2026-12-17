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
function sf_check(bool $ok,string $label):void{
    if(!$ok)throw new RuntimeException($label);
    echo 'OK: '.$label.PHP_EOL;
}
function sf_session():CurlHandle{
    $c=curl_init();curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>25,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);return $c;
}
function sf_req(CurlHandle $c,string $route,?array $post=null):array{
    curl_setopt($c,CURLOPT_URL,'https://rede.bacuridigital.com/index.php?'.$route);
    if($post!==null){curl_setopt($c,CURLOPT_POST,true);curl_setopt($c,CURLOPT_POSTFIELDS,http_build_query($post));}else curl_setopt($c,CURLOPT_HTTPGET,true);
    $body=curl_exec($c);if($body===false)throw new RuntimeException('Falha HTTP.');
    return [(int)curl_getinfo($c,CURLINFO_RESPONSE_CODE),$body,(string)curl_getinfo($c,CURLINFO_REDIRECT_URL)];
}
function sf_csrf(string $body):string{
    if(!preg_match('/name="csrf" value="([a-f0-9]{64})"/',$body,$m))throw new RuntimeException('CSRF ausente.');
    return $m[1];
}
function sf_login(CurlHandle $c,string $email,string $pw):string{
    [$status,$body]=sf_req($c,'p=login');if($status!==200)throw new RuntimeException('Login indisponível.');
    [$status]=sf_req($c,'p=login',['csrf'=>sf_csrf($body),'email'=>$email,'senha'=>$pw]);if($status!==303)throw new RuntimeException('Login temporário falhou.');
    [$status,$body]=sf_req($c,'p=dashboard');if($status!==200)throw new RuntimeException('Dashboard indisponível.');
    return sf_csrf($body);
}

// Os dados são inteiramente fictícios, em uma única empresa demonstrativa.
// A criação e a remoção são transacionais, identificadas por IDs e token.
function sf_insert(PDO $d,array &$fixtures,string $table,array $data):int{
    $idCols=implode(',',array_keys($data));
    q($d,'INSERT INTO '.$table.'('.$idCols.') VALUES('.implode(',',array_fill(0,count($data),'?')).')',array_values($data));
    $id=(int)$d->lastInsertId();$fixtures[]=[$table,$id];return $id;
}
function sf_snapshot(PDO $d,array $fixtures):array{
    $out=[];foreach($fixtures as [$table,$id])$out[]=one($d,'SELECT * FROM '.$table.' WHERE id=?',[$id]);
    return $out;
}
function sf_metric(string $body,string $label,string $value):bool{
    return str_contains($body,'<small>'.h($label).'</small><div class="metric">'.h($value).'</div>');
}
$db=null;$d=null;$fixtures=[];$snapshot=[];$ids=[];$sessions=[];$failed=false;$seeded=false;
$token='RC76-HTTP-'.bin2hex(random_bytes(8));
try{
    if(!extension_loaded('curl'))throw new RuntimeException('Extensão cURL necessária.');
    $db=central();$demo=one($db,'SELECT * FROM empresas WHERE slug=?',['demo-segura']);$other=one($db,'SELECT * FROM empresas WHERE slug=?',['bacuri']);
    if(!$demo||$demo['db_name']!=='bacuridi_rede_demo_b'||!$demo['ativo']||!$other||$other['db_name']!=='bacuridi_rede_demo_a'||!$other['ativo'])throw new RuntimeException('Ambientes de teste não correspondem à configuração esperada.');
    $d=tenant($demo);$today=date('Y-m-d');$future=(new DateTimeImmutable('tomorrow'))->format('Y-m-d');
    $acc=[];$uid=0;
    foreach(['gestor'=>[$demo,'gestor'],'operador'=>[$demo,'operador'],'outro'=>[$other,'gestor']] as $name=>[$e,$role]){
        $email='rc76-http-'.bin2hex(random_bytes(12)).'@example.test';$pw=bin2hex(random_bytes(24));
        q($db,'INSERT INTO usuarios(empresa_id,email,nome,senha,perfil) VALUES(?,?,?,?,?)',[$e['id'],$email,$token,password_hash($pw,PASSWORD_DEFAULT),$role]);
        $id=(int)$db->lastInsertId();$ids[]=[$id,$email];if($name==='gestor')$uid=$id;
        $c=sf_session();$sessions[]=[$c,null];$last=count($sessions)-1;$csrf=sf_login($c,$email,$pw);$sessions[$last][1]=$csrf;$acc[$name]=[$c,$csrf];
    }
    $key=tenant_write_lock($d);
    try{
        $d->beginTransaction();
        $cid=sf_insert($d,$fixtures,'clientes',['nome'=>$token]);
        $eid=sf_insert($d,$fixtures,'equipes',['nome'=>$token]);
        $mid=sf_insert($d,$fixtures,'materiais',['nome'=>$token,'unidade'=>'m²','custo'=>'99.00']);
        $base=['cliente_id'=>$cid,'titulo'=>$token,'status'=>'Aprovado','desconto'=>10,'parcelas'=>3,'obs'=>'','area'=>6,'bruto'=>300,'total'=>270];
        $qid=sf_insert($d,$fixtures,'orcamentos',$base);
        $qid2=sf_insert($d,$fixtures,'orcamentos',array_replace($base,['titulo'=>$token.' N/D']));
        foreach([$qid,$qid2] as $quoteId)sf_insert($d,$fixtures,'orcamento_itens',['orcamento_id'=>$quoteId,'local'=>'Janela fictícia','largura'=>2,'altura'=>3,'preco'=>50,'area'=>6,'total'=>300]);
        $iid=sf_insert($d,$fixtures,'instalacoes',['orcamento_id'=>$qid,'equipe_id'=>$eid,'data'=>$today,'horario'=>'09:00','status'=>'Concluída','observacoes'=>$token]);
        $entry=sf_insert($d,$fixtures,'estoque_movimentacoes',['material_id'=>$mid,'tipo'=>'Entrada','quantidade'=>10,'data'=>$today,'obs'=>$token]);
        $move=sf_insert($d,$fixtures,'estoque_movimentacoes',['material_id'=>$mid,'instalacao_id'=>$iid,'tipo'=>'Saída','quantidade'=>2,'data'=>$today,'obs'=>$token]);
        $con=sf_insert($d,$fixtures,'instalacao_consumos',['instalacao_id'=>$iid,'usuario_id'=>$uid]);
        sf_insert($d,$fixtures,'instalacao_consumo_itens',['consumo_id'=>$con,'movimento_id'=>$move,'material_id'=>$mid,'nome'=>$token,'unidade'=>'m²','quantidade'=>2,'custo_unitario'=>'5.50']);
        $bid=sf_insert($d,$fixtures,'orcamento_recebiveis',['orcamento_id'=>$qid,'usuario_id'=>$uid,'modalidade'=>'cartao','total'=>300,'parcelas'=>3,'primeiro_vencimento'=>$today]);
        for($n=1;$n<=3;$n++){
            $due=(new DateTimeImmutable($today))->modify('+'.($n-1).' months')->format('Y-m-d');
            $fid=sf_insert($d,$fixtures,'financeiro',['orcamento_id'=>$qid,'descricao'=>$token.' parcela '.$n,'tipo'=>'Receita','valor'=>100,'vencimento'=>$due,'pago_em'=>$n===1?$today:null]);
            sf_insert($d,$fixtures,'orcamento_recebivel_parcelas',['recebivel_id'=>$bid,'financeiro_id'=>$fid,'numero'=>$n,'valor'=>100,'vencimento'=>$due]);
        }
        sf_insert($d,$fixtures,'financeiro',['orcamento_id'=>$qid,'descricao'=>$token.' despesa','tipo'=>'Despesa','valor'=>40,'vencimento'=>$today,'pago_em'=>$today]);
        $valid=(new DateTimeImmutable($today))->modify('+365 days')->format('Y-m-d');
        $gid=sf_insert($d,$fixtures,'garantias',['instalacao_id'=>$iid,'validade'=>$valid,'status'=>'Ativa','obs'=>$token]);
        sf_insert($d,$fixtures,'instalacao_garantias',['instalacao_id'=>$iid,'garantia_id'=>$gid,'usuario_id'=>$uid,'orcamento_id'=>$qid,'cliente_id'=>$cid,'cliente_nome'=>$token,'data_instalacao'=>$today,'validade'=>$valid]);
        sf_insert($d,$fixtures,'financeiro',['orcamento_id'=>$qid2,'descricao'=>$token.' manual','tipo'=>'Receita','valor'=>30,'vencimento'=>$today,'pago_em'=>null]);
        $snapshot=sf_snapshot($d,$fixtures);
        $d->commit();$seeded=true;
    }catch(Throwable $e){if($d->inTransaction())$d->rollBack();throw $e;}finally{tenant_write_unlock($d,$key);}
    [$g,$gc]=$acc['gestor'];[$op,$oc]=$acc['operador'];[$ot,$tc]=$acc['outro'];
    $route='p=fluxo-servico&id='.$qid;
    $list='p=fluxo-servico&inicio='.$today.'&fim='.$today;
    $anon=sf_session();$sessions[]=[$anon,null];
    [$s]=sf_req($anon,$route);sf_check($s===303,'rota anônima bloqueada');
    [$s]=sf_req($op,$route);sf_check($s===404,'operador bloqueado no detalhe');
    [$s,$body]=sf_req($op,'p=dashboard');sf_check($s===200&&!str_contains($body,'p=fluxo-servico'),'menu não exibido ao operador');
    [$s]=sf_req($ot,$route.'&empresa_id='.(int)$demo['id']);sf_check($s===404,'gestor de outra empresa bloqueado');
    [$s,$body]=sf_req($ot,'p=dashboard');sf_check($s===200&&!str_contains($body,'p=fluxo-servico'),'menu oculto em outra empresa');
    [$s,$body]=sf_req($g,'p=dashboard');sf_check($s===200&&str_contains($body,'p=fluxo-servico'),'menu disponível ao gestor piloto');
    [$s,$body]=sf_req($g,'p=proposta&id='.$qid);sf_check($s===200&&str_contains($body,'p=fluxo-servico&amp;id='.$qid),'acesso disponível na proposta');
    [$s,$body]=sf_req($g,'p=orcamento&id='.$qid);sf_check($s===200&&str_contains($body,'p=fluxo-servico&amp;id='.$qid),'acesso disponível no orçamento');
    [$s,$body]=sf_req($g,$list);
    sf_check($s===200&&str_contains($body,'p=fluxo-servico&amp;id='.$qid.'"')&&str_contains($body,'p=fluxo-servico&amp;id='.$qid2.'"')&&str_contains($body,'Recebíveis integrados')&&str_contains($body,'Receitas manuais')&&str_contains($body,'Margem após materiais disponível')&&str_contains($body,'N/D'),'listagem distingue fluxo integrado e dados manuais');
    [$s,$body]=sf_req($g,$route);
    sf_check($s===200&&str_contains($body,'<b>Integrações registradas</b>')&&str_contains($body,'Instalações concluídas')&&str_contains($body,'Consumo registrado'),'etapas operacionais consolidadas');
    sf_check(sf_metric($body,'Referência comercial','R$ 300,00')&&sf_metric($body,'Custo histórico conhecido','R$ 11,00')&&sf_metric($body,'Margem após materiais','R$ 289,00'),'referência, custo histórico e margem corretos');
    sf_check(sf_metric($body,'Recebido','R$ 100,00')&&sf_metric($body,'A receber','R$ 200,00')&&str_contains($body,'não significam pagamento integral'),'caixa separado do estado de integração');
    sf_check(sf_metric($body,'Garantias integradas','1')&&str_contains($body,'p=emitir-garantia&amp;id='.$iid.'"')&&str_contains($body,'#'.$gid.' · Ativa'),'garantia consolidada e vinculada');
    sf_check(str_contains($body,'p=consumo-instalacao&amp;id='.$iid.'"')&&str_contains($body,'p=gerar-recebiveis&amp;id='.$qid.'"')&&str_contains($body,'p=custos-servico&amp;id='.$qid.'"'),'atalhos para módulos integrados disponíveis');
    [$s,$body]=sf_req($g,'p=fluxo-servico&id='.$qid2);
    sf_check($s===200&&str_contains($body,'<b>Fluxo com etapas pendentes ou para revisão</b>')&&str_contains($body,'Receitas manuais')&&sf_metric($body,'Margem após materiais','N/D')&&str_contains($body,'p=agendar-instalacao&amp;id='.$qid2.'"'),'serviço incompleto não apresentado como integrado');
    [$s,$body]=sf_req($g,'p=fluxo-servico&inicio=2026-02-30');sf_check($s===200&&str_contains($body,'Data inválida.'),'filtro inválido rejeitado');
    [$s,$body]=sf_req($g,'p=fluxo-servico&inicio='.$future.'&fim='.$future);sf_check($s===200&&!str_contains($body,'p=fluxo-servico&amp;id='.$qid.'"')&&!str_contains($body,'p=fluxo-servico&amp;id='.$qid2.'"'),'filtro futuro exclui orçamento atual');
    [$s]=sf_req($g,'p=fluxo-servico&id=0');sf_check($s===400,'identificador inválido bloqueado');
    [$s]=sf_req($op,$route,['csrf'=>$oc]);sf_check($s===404,'POST de operador bloqueado');
    [$s]=sf_req($ot,$route,['csrf'=>$tc]);sf_check($s===404,'POST de outra empresa bloqueado');
    [$s]=sf_req($g,$route,['csrf'=>'invalido']);sf_check($s===403,'POST sem CSRF bloqueado');
    [$s]=sf_req($g,$route,['csrf'=>$gc]);sf_check($s===405,'POST autenticado bloqueado: relatório somente leitura');
    sf_check(sf_snapshot($d,$fixtures)===$snapshot,'registros fictícios preservados integralmente');
    sf_check((int)one($d,'SELECT COUNT(*) AS n FROM financeiro WHERE orcamento_id=?',[$qid])['n']===4&&(int)one($d,'SELECT COUNT(*) AS n FROM instalacoes WHERE orcamento_id=?',[$qid])['n']===1&&(int)one($d,'SELECT COUNT(*) AS n FROM estoque_movimentacoes WHERE material_id=?',[$mid])['n']===2&&(int)one($d,'SELECT COUNT(*) AS n FROM garantias WHERE instalacao_id=?',[$iid])['n']===1&&(int)one($d,'SELECT COUNT(*) AS n FROM instalacao_garantias WHERE instalacao_id=?',[$iid])['n']===1&&(int)one($d,'SELECT COUNT(*) AS n FROM financeiro WHERE orcamento_id=?',[$qid2])['n']===1,'nenhuma receita, instalação, movimentação ou garantia adicional');
}catch(Throwable $e){$failed=true;fwrite(STDERR,'FALHA: '.$e->getMessage().PHP_EOL);}
finally{
    foreach($sessions as [$c,$csrf]){if($csrf!==null){try{sf_req($c,'p=logout',['csrf'=>$csrf]);}catch(Throwable){}}curl_close($c);}
    if($d&&$seeded){
        try{
            $key=tenant_write_lock($d);
            try{
                $d->beginTransaction();
                if(sf_snapshot($d,$fixtures)!==$snapshot)throw new RuntimeException('Dados fictícios alterados; limpeza automática interrompida.');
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
echo "OK: homologação HTTP RC7.6 concluída; usuários temporários removidos.\n";
