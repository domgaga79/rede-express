<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/tenant-write-lock.php';
require __DIR__.'/../private/client-merge.php';
require __DIR__.'/../private/merge-pilot.php';
function http_check(bool $ok,string $label):void {
    if(!$ok)throw new RuntimeException($label);
    echo "OK: ".$label.PHP_EOL;
}
function http_req(CurlHandle $c,string $route,?array $post=null):array {
    curl_setopt($c,CURLOPT_URL,'https://rede.bacuridigital.com/index.php?'.$route);
    curl_setopt($c,CURLOPT_POST,$post!==null);
    if($post!==null)curl_setopt($c,CURLOPT_POSTFIELDS,http_build_query($post));
    else curl_setopt($c,CURLOPT_HTTPGET,true);
    $body=curl_exec($c);
    if($body===false)throw new RuntimeException('HTTP: '.curl_error($c));
    return [(int)curl_getinfo($c,CURLINFO_RESPONSE_CODE),$body];
}
function http_session():CurlHandle {
    $c=curl_init();
    curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>20,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
    return $c;
}
function http_csrf(string $body):string {
    if(!preg_match('/name="csrf" value="([a-f0-9]{64})"/',$body,$m))throw new RuntimeException('CSRF não encontrado.');
    return $m[1];
}
function http_login(string $email,string $pw):array {
    $c=http_session();[$status,$body]=http_req($c,'p=login');
    if($status!==200)throw new RuntimeException('Login indisponível.');
    [$status]=http_req($c,'p=login',['csrf'=>http_csrf($body),'email'=>$email,'senha'=>$pw]);
    if($status!==303)throw new RuntimeException('Autenticação temporária falhou.');
    [$status,$body]=http_req($c,'p=dashboard');
    if($status!==200)throw new RuntimeException('Dashboard indisponível.');
    return [$c,http_csrf($body)];
}
$db=null;$ids=[];$sessions=[];$failed=false;$d=null;$baseline=null;$auditMax=0;$auditCount=0;$canRecover=false;
try{
    if(!extension_loaded('curl'))throw new RuntimeException('Extensão PHP cURL necessária.');
    $db=central();$e=one($db,'SELECT * FROM empresas WHERE slug=?',['demo-segura']);
    if(!$e||$e['db_name']!=='bacuridi_rede_demo_b'||!merge_pilot($e))throw new RuntimeException('Demo não habilitada.');
    $d=tenant($e);
    if(!merge_ready($d))throw new RuntimeException('Auditoria não preparada.');
    $plan=merge_plan($d,36,37);
    foreach(['principal','secundario'] as $side)if($plan[$side]['nome']!=='CLIENTE TESTE UNIFICACAO RC51')throw new RuntimeException('Clientes fictícios esperados não encontrados.');
    $baseline=merge_fingerprint($plan);
    $before=rows($d,'SELECT * FROM orcamentos WHERE id IN (61,62) ORDER BY id');
    $items=rows($d,'SELECT * FROM orcamento_itens WHERE orcamento_id IN (61,62) ORDER BY id');
    $props=rows($d,'SELECT * FROM imoveis WHERE id IN (41,42) ORDER BY id');
    if(count($before)!==2||count($props)!==2||$plan['vinculos_principal']!==['imoveis'=>[41],'orcamentos'=>[61]]||$plan['vinculos_secundario']!==['imoveis'=>[42],'orcamentos'=>[62]])throw new RuntimeException('Vínculos fictícios não correspondem ao esperado.');
    $a=one($d,'SELECT COALESCE(MAX(id),0) AS maxid,COUNT(*) AS n FROM cliente_unificacoes');
    $auditMax=(int)$a['maxid'];$auditCount=(int)$a['n'];
    for($i=0;$i<2;$i++){
        $email='rc51-race-'.bin2hex(random_bytes(12)).'@example.test';$pw=bin2hex(random_bytes(24));
        q($db,'INSERT INTO usuarios(empresa_id,email,nome,senha,perfil) VALUES(?,?,?,?,?)',[$e['id'],$email,'Teste HTTP Concorrencia RC51',password_hash($pw,PASSWORD_DEFAULT),'gestor']);
        $ids[]=(int)$db->lastInsertId();
        [$c,$csrf]=http_login($email,$pw);$sessions[]=[$c,$csrf];
        [$status,$html]=http_req($c,'p=revisar-unificacao&a=36&b=37');
        http_check($status===200&&str_contains($html,'value="'.$baseline.'"'),'prévia idêntica em sessão independente '.($i+1));
    }
    $multi=curl_multi_init();$canRecover=true;
    try{
        foreach($sessions as [$c,$csrf]){
            curl_setopt_array($c,[CURLOPT_URL=>'https://rede.bacuridigital.com/index.php?p=revisar-unificacao&a=36&b=37',CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query(['csrf'=>$csrf,'action'=>'merge','principal'=>'36','secundario'=>'37','fingerprint'=>$baseline,'confirmacao'=>'CONFIRMO','campos'=>['endereco'=>'secundario']])]);
            if(curl_multi_add_handle($multi,$c)!==CURLM_OK)throw new RuntimeException('Falha ao preparar concorrência.');
        }
        do{
            $rc=curl_multi_exec($multi,$running);
            if($rc!==CURLM_OK)throw new RuntimeException('Falha cURL multi.');
            if($running&&curl_multi_select($multi,1)===-1)usleep(10000);
        }while($running);
        $success=0;$rejected=0;
        foreach($sessions as [$c,$csrf]){
            $status=(int)curl_getinfo($c,CURLINFO_RESPONSE_CODE);$html=curl_multi_getcontent($c);
            if(curl_errno($c)!==0)throw new RuntimeException('Erro de transporte HTTP.');
            if($status===303)$success++;
            elseif(in_array($status,[200,404],true)&&(str_contains($html,'Cliente inexistente.')||str_contains($html,'Outra alteração está em andamento.')||str_contains($html,'Dados mudaram')||str_contains($html,'Os dados mudaram'))) $rejected++;
        }
        http_check($success===1&&$rejected===1,'um POST aceito e outro rejeitado');
    }finally{foreach($sessions as [$c,$csrf])curl_multi_remove_handle($multi,$c);curl_multi_close($multi);}
    $new=rows($d,'SELECT * FROM cliente_unificacoes WHERE id>? ORDER BY id',[$auditMax]);
    http_check(count($new)===1&&$new[0]['revertido']===null&&(int)$new[0]['principal_id']===36&&(int)$new[0]['secundario_id']===37&&in_array($new[0]['operador'],array_map(fn($id)=>'gestor #'.$id,$ids),true),'somente uma auditoria ativa');
    $mid=(int)$new[0]['id'];
    http_check(merge_client($d,37)===null&&merge_client($d,36)['endereco']===$plan['secundario']['endereco']&&merge_links($d,36)===['imoveis'=>[41,42],'orcamentos'=>[61,62]],'cadastro e vínculos preservados');
    [$c,$csrf]=$sessions[0];[$status]=http_req($c,'p=historico-unificacoes',['csrf'=>$csrf,'action'=>'undo','merge_id'=>(string)$mid,'confirmacao'=>'CONFIRMO']);
    http_check($status===303,'reversão HTTP aceita');
    http_check(merge_fingerprint(merge_plan($d,36,37))===$baseline&&rows($d,'SELECT * FROM orcamentos WHERE id IN (61,62) ORDER BY id')===$before&&rows($d,'SELECT * FROM orcamento_itens WHERE orcamento_id IN (61,62) ORDER BY id')===$items&&rows($d,'SELECT * FROM imoveis WHERE id IN (41,42) ORDER BY id')===$props,'cadastros, imóveis, orçamentos e itens restaurados integralmente');
    http_check((int)one($d,'SELECT COUNT(*) AS n FROM cliente_unificacoes')['n']===$auditCount+1&&one($d,'SELECT revertido FROM cliente_unificacoes WHERE id=?',[$mid])['revertido']!==null,'auditoria única e revertida');
    $canRecover=false;
}catch(Throwable $ex){$failed=true;fwrite(STDERR,'FALHA: '.$ex->getMessage().PHP_EOL);}
finally{
    if($canRecover&&$d){
        try{
            $key=tenant_write_lock($d,5);
            try{
                foreach(rows($d,'SELECT id,operador FROM cliente_unificacoes WHERE id>? AND principal_id=36 AND secundario_id=37 AND revertido IS NULL',[$auditMax]) as $m){
                    if(in_array($m['operador'],array_map(fn($id)=>'gestor #'.$id,$ids),true)){merge_undo($d,(int)$m['id'],'limpeza teste HTTP');echo "Reversão de segurança executada.\n";}
                }
            }finally{tenant_write_unlock($d,$key);}
        }catch(Throwable $ex){$failed=true;fwrite(STDERR,'ATENÇÃO: limpeza requer revisão manual no histórico da demo. '.$ex->getMessage().PHP_EOL);}
    }
    foreach($sessions as [$c,$csrf]){try{http_req($c,'p=logout',['csrf'=>$csrf]);}catch(Throwable){}curl_close($c);}
    if($db)foreach($ids as $id){try{q($db,'DELETE FROM usuarios WHERE id=? AND nome=?',[$id,'Teste HTTP Concorrencia RC51']);}catch(Throwable $ex){$failed=true;fwrite(STDERR,'Falha na limpeza de usuário temporário #'.$id.PHP_EOL);}}
}
if($failed)exit(1);
echo "OK: concorrência entre dois POSTs HTTP e reversão integral.\n";
