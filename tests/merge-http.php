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
$db=null;$ids=[];$sessions=[];$failed=false;
try{
    if(!extension_loaded('curl'))throw new RuntimeException('Extensão PHP cURL necessária.');
    $db=central();$e=one($db,'SELECT * FROM empresas WHERE slug=?',['demo-segura']);
    if(!$e||$e['db_name']!=='bacuridi_rede_demo_b'||!merge_pilot($e))throw new RuntimeException('Demo não habilitada.');
    $d=tenant($e);
    if(!merge_ready($d))throw new RuntimeException('Auditoria não preparada.');
    $a=merge_client($d,36);$b=merge_client($d,37);
    if(!$a||!$b||$a['nome']!=='CLIENTE TESTE UNIFICACAO RC51'||$b['nome']!==$a['nome'])throw new RuntimeException('Clientes fictícios esperados não encontrados.');
    $plan=merge_plan($d,36,37);
    $baseline=merge_fingerprint($plan);
    $audit=one($d,'SELECT COUNT(*) AS n FROM cliente_unificacoes')['n'];
    $anon=http_session();$sessions[]=[$anon,null];
    [$status]=http_req($anon,'p=revisar-unificacao&a=36&b=37');http_check($status===303,'rota anônima redirecionada');
    foreach(['gestor','operador'] as $role){
        $email='rc51-http-'.bin2hex(random_bytes(12)).'@example.test';$pw=bin2hex(random_bytes(24));
        q($db,'INSERT INTO usuarios(empresa_id,email,nome,senha,perfil) VALUES(?,?,?,?,?)',[$e['id'],$email,'Teste HTTP RC51',password_hash($pw,PASSWORD_DEFAULT),$role]);
        $ids[]=(int)$db->lastInsertId();
        [$c,$csrf]=http_login($email,$pw);$sessions[]=[$c,$csrf];$accounts[$role]=[$c,$csrf];
    }
    [$op,$oc]=$accounts['operador'];[$g,$gc]=$accounts['gestor'];
    [$status]=http_req($op,'p=revisar-unificacao&a=36&b=37');http_check($status===404,'operador bloqueado na revisão');
    [$status]=http_req($op,'p=historico-unificacoes');http_check($status===404,'operador bloqueado no histórico');
    $payload=['csrf'=>$oc,'action'=>'merge','principal'=>'36','secundario'=>'37','fingerprint'=>$baseline,'confirmacao'=>'CONFIRMO'];
    [$status]=http_req($op,'p=revisar-unificacao',$payload);http_check($status===404,'POST de operador bloqueado');
    [$status,$body]=http_req($g,'p=revisar-unificacao&a=36&b=37');http_check($status===200&&str_contains($body,'data-merge-submit'),'gestor autorizado e formulário disponível');
    $payload['csrf']='invalido';
    [$status]=http_req($g,'p=revisar-unificacao',$payload);http_check($status===403,'POST sem CSRF válido bloqueado');
    $payload['csrf']=$gc;$payload['confirmacao']='';
    [$status,$body]=http_req($g,'p=revisar-unificacao&a=36&b=37',$payload);http_check($status===200&&str_contains($body,'Confirmação obrigatória.'),'POST sem confirmação bloqueado');
    // Hold the same database lock in CLI while an authenticated HTTP request attempts to write.
    // The payload remains intentionally invalid even if the lock fails to protect it.
    $key=tenant_write_lock($d,0);
    try{
        [$status,$body]=http_req($g,'p=revisar-unificacao&a=36&b=37',$payload);
        http_check($status===200&&str_contains($body,'Outra alteração está em andamento.'),'HTTP respeita trava mantida por outra conexão');
    }finally{tenant_write_unlock($d,$key);}
    [$status,$body]=http_req($g,'p=revisar-unificacao&a=36&b=37',$payload);
    http_check($status===200&&str_contains($body,'Confirmação obrigatória.'),'HTTP volta a processar após liberação');
    http_check(merge_fingerprint(merge_plan($d,36,37))===$baseline&&one($d,'SELECT COUNT(*) AS n FROM cliente_unificacoes')['n']===$audit,'cadastros e auditoria demonstrativos inalterados');
}catch(Throwable $ex){$failed=true;fwrite(STDERR,'FALHA: '.$ex->getMessage().PHP_EOL);}
finally{
    foreach($sessions as [$c,$csrf]){if($csrf!==null){try{http_req($c,'p=logout',['csrf'=>$csrf]);}catch(Throwable){}}curl_close($c);}
    if($db)foreach($ids as $id){try{q($db,'DELETE FROM usuarios WHERE id=? AND nome=?',[$id,'Teste HTTP RC51']);}catch(Throwable $ex){$failed=true;fwrite(STDERR,'Falha na limpeza de usuário temporário #'.$id.PHP_EOL);}}
}
if($failed)exit(1);
echo "OK: homologação HTTP de permissões, CSRF e contenção CLI/HTTP concluída.\n";
