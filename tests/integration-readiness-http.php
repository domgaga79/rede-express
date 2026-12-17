<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/tenant-write-lock.php';
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/integration-control.php';
function ia_check(bool $ok,string $label):void{
    if(!$ok)throw new RuntimeException($label);
    echo 'OK: '.$label.PHP_EOL;
}
function ia_session():CurlHandle{
    $c=curl_init();curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>25,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);return $c;
}
function ia_req(CurlHandle $c,string $route,?array $post=null):array{
    curl_setopt($c,CURLOPT_URL,'https://rede.bacuridigital.com/index.php?'.$route);
    if($post!==null){curl_setopt($c,CURLOPT_POST,true);curl_setopt($c,CURLOPT_POSTFIELDS,http_build_query($post));}else curl_setopt($c,CURLOPT_HTTPGET,true);
    $body=curl_exec($c);if($body===false)throw new RuntimeException('Falha HTTP.');
    return [(int)curl_getinfo($c,CURLINFO_RESPONSE_CODE),$body,(string)curl_getinfo($c,CURLINFO_REDIRECT_URL)];
}
function ia_csrf(string $body):string{
    if(!preg_match('/name="csrf" value="([a-f0-9]{64})"/',$body,$m))throw new RuntimeException('CSRF ausente.');
    return $m[1];
}
function ia_login(CurlHandle $c,string $email,string $pw):string{
    [$status,$body]=ia_req($c,'p=login');if($status!==200)throw new RuntimeException('Login indisponível.');
    [$status]=ia_req($c,'p=login',['csrf'=>ia_csrf($body),'email'=>$email,'senha'=>$pw]);if($status!==303)throw new RuntimeException('Login temporário falhou.');
    [$status,$body]=ia_req($c,'p=dashboard');if($status!==200)throw new RuntimeException('Dashboard indisponível.');
    return ia_csrf($body);
}

$db=null;$ids=[];$sessions=[];$failed=false;$token='RC83-HTTP-'.bin2hex(random_bytes(8));
try{
    if(!extension_loaded('curl'))throw new RuntimeException('Extensão cURL necessária.');
    $db=central();$demo=one($db,'SELECT * FROM empresas WHERE slug=?',['demo-segura']);
    if(!integration_scope($demo)||!$demo['ativo'])throw new RuntimeException('Identidade da demonstração divergente.');
    $before=rows($db,'SELECT * FROM empresa_integracoes ORDER BY empresa_id');
    $audit=rows($db,'SELECT * FROM empresa_integracoes_auditoria ORDER BY id');
    $acc=[];
    foreach(['super'=>[null,'super'],'gestor'=>[$demo['id'],'gestor'],'operador'=>[$demo['id'],'operador']] as $name=>[$eid,$role]){
        $email='rc83-http-'.bin2hex(random_bytes(12)).'@example.test';$pw=bin2hex(random_bytes(24));
        q($db,'INSERT INTO usuarios(empresa_id,email,nome,senha,perfil) VALUES(?,?,?,?,?)',[$eid,$email,$token,password_hash($pw,PASSWORD_DEFAULT),$role]);
        $ids[]=[(int)$db->lastInsertId(),$email];
        $c=ia_session();$sessions[]=[$c,null];$n=count($sessions)-1;$csrf=ia_login($c,$email,$pw);$sessions[$n][1]=$csrf;$acc[$name]=[$c,$csrf];
    }
    [$admin,$ac]=$acc['super'];$route='p=diagnostico-integracoes';
    $anon=ia_session();$sessions[]=[$anon,null];[$s]=ia_req($anon,$route);ia_check($s===303,'rota anônima bloqueada');
    foreach(['gestor','operador'] as $name){
        [$c,$csrf]=$acc[$name];[$s]=ia_req($c,$route.'&id='.(int)$demo['id']);ia_check($s===404,'diagnóstico bloqueado para '.$name);
        [$s]=ia_req($c,$route,['csrf'=>$csrf]);ia_check($s===404,'POST bloqueado para '.$name);
    }
    [$s,$body]=ia_req($admin,$route);ia_check($s===200&&str_contains($body,'Diagnóstico de prontidão')&&str_contains($body,'Verificar estrutura'),'painel administrativo disponível');
    [$s,$body]=ia_req($admin,$route.'&id='.(int)$demo['id']);
    ia_check($s===200&&str_contains($body,'Verificações estruturais')&&str_contains($body,'instalacao_consumos')&&(str_contains($body,'Estrutura básica compatível')||str_contains($body,'Estrutura com pendências')),'diagnóstico da demonstração');
    foreach(['bacuri'=>'bacuridi_rede_demo_a','redeecia'=>'bacuridi_rede_cliente01'] as $slug=>$name){
        $e=one($db,'SELECT * FROM empresas WHERE slug=?',[$slug]);
        if(!$e||$e['db_name']!==$name)throw new RuntimeException('Identidade de empresa divergente.');
        [$s,$body]=ia_req($admin,$route.'&id='.(int)$e['id']);
        ia_check($s===200&&str_contains($body,'Verificações estruturais')&&str_contains($body,'Integrações continuam bloqueadas.'),'diagnóstico de metadados de '.$slug);
    }
    [$s]=ia_req($admin,$route.'&id=abc');ia_check($s===400,'identificador inválido bloqueado');
    [$s]=ia_req($admin,$route,['csrf'=>'invalido']);ia_check($s===403,'POST sem CSRF bloqueado');
    [$s]=ia_req($admin,$route.'&id='.(int)$demo['id'],['csrf'=>$ac,'acao'=>'enable']);ia_check($s===405,'POST autenticado bloqueado: somente leitura');
    ia_check(rows($db,'SELECT * FROM empresa_integracoes ORDER BY empresa_id')===$before&&rows($db,'SELECT * FROM empresa_integracoes_auditoria ORDER BY id')===$audit,'controle e auditoria administrativa inalterados');
}catch(Throwable $ex){$failed=true;fwrite(STDERR,'FALHA: '.$ex->getMessage().PHP_EOL);}
finally{
    foreach($sessions as [$c,$csrf]){if($csrf!==null){try{ia_req($c,'p=logout',['csrf'=>$csrf]);}catch(Throwable){}}curl_close($c);}
    if($db)foreach($ids as [$id,$email]){try{if(q($db,'DELETE FROM usuarios WHERE id=? AND email=? AND nome=?',[$id,$email,$token])->rowCount()!==1)throw new RuntimeException('Conta alterada.');}catch(Throwable){$failed=true;fwrite(STDERR,'Verificar usuário temporário #'.$id.PHP_EOL);}}
}
if($failed)exit(1);
echo "OK: homologação HTTP RC8.3 concluída; usuários temporários removidos.\n";
