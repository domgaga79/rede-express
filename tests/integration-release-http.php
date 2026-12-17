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

require __DIR__.'/../private/integration-readiness.php';
$db=null;$d=null;$ids=[];$sessions=[];$failed=false;$restore=false;$actor='';$token='RC85-HTTP-'.bin2hex(random_bytes(8));
function release_snapshot(PDO $d):array{
    $out=[];foreach(readiness_spec() as $table=>$spec){
        $ctx=hash_init('sha256');
        foreach(q($d,'SELECT * FROM '.$table.' ORDER BY id') as $r)hash_update($ctx,json_encode($r,JSON_THROW_ON_ERROR)."\n");
        $out[$table]=hash_final($ctx);
    }return $out;
}
try{
    if(!extension_loaded('curl'))throw new RuntimeException('Extensão cURL necessária.');
    $db=central();$bacuri=one($db,'SELECT * FROM empresas WHERE slug=?',['bacuri']);$demo=one($db,'SELECT * FROM empresas WHERE slug=?',['demo-segura']);$rede=one($db,'SELECT * FROM empresas WHERE slug=?',['redeecia']);
    if(!integration_scope($bacuri)||$bacuri['slug']!=='bacuri'||!$bacuri['ativo']||!integration_scope($demo)||!$demo['ativo']||!$rede||$rede['db_name']!=='bacuridi_rede_cliente01'||integration_scope($rede))throw new RuntimeException('Identidades divergentes.');
    $d=tenant($bacuri);
    if(!integration_ready($d,$bacuri)||integration_policy($bacuri,integration_control_state($db,$bacuri))||!integration_policy($demo,integration_control_state($db,$demo)))throw new RuntimeException('Bacuri deve estar preparada e desabilitada; demonstração habilitada.');
    $before=release_snapshot($d);
    $other=fn()=>rows($db,'SELECT * FROM empresa_integracoes WHERE empresa_id IN (?,?) ORDER BY empresa_id',[$demo['id'],$rede['id']]);
    $beforeOther=$other();
    $acc=[];
    foreach(['super'=>[null,'super'],'gestor'=>[$bacuri['id'],'gestor'],'operador'=>[$bacuri['id'],'operador'],'demo'=>[$demo['id'],'gestor']] as $name=>[$eid,$role]){
        $email='rc85-http-'.bin2hex(random_bytes(12)).'@example.test';$pw=bin2hex(random_bytes(24));
        q($db,'INSERT INTO usuarios(empresa_id,email,nome,senha,perfil) VALUES(?,?,?,?,?)',[$eid,$email,$token,password_hash($pw,PASSWORD_DEFAULT),$role]);
        $id=(int)$db->lastInsertId();$ids[]=[$id,$email];if($name==='super'){$actor='WEB super #'.$id;$superPass=$pw;}
        $c=ia_session();$sessions[]=[$c,null];$n=count($sessions)-1;$csrf=ia_login($c,$email,$pw);$sessions[$n][1]=$csrf;$acc[$name]=[$c,$csrf];
    }
    [$admin,$ac]=$acc['super'];[$g,$gc]=$acc['gestor'];[$op,$oc]=$acc['operador'];[$demoSession,$dc]=$acc['demo'];
    $route='p=integracoes-admin&id='.(int)$bacuri['id'];
    $events=fn()=>(int)one($db,'SELECT COUNT(*) AS n FROM empresa_integracoes_auditoria WHERE operador=?',[$actor])['n'];
    [$s]=ia_req($g,'p=fluxo-servico');ia_check($s===404,'Bacuri bloqueada por padrão');
    [$s]=ia_req($demoSession,'p=fluxo-servico');ia_check($s===200,'demonstração habilitada independentemente');
    [$s]=ia_req($g,$route);ia_check($s===404,'gestor sem acesso administrativo');
    [$s,$body]=ia_req($admin,$route);ia_check($s===200&&str_contains($body,'Habilitar integrações'),'habilitação explícita disponível');
    $p=['csrf'=>$ac,'acao'=>'enable','estado_anterior'=>'0','confirmacao'=>'bacuri','senha_atual'=>$superPass];
    [$s]=ia_req($admin,$route,array_replace($p,['csrf'=>'invalido']));ia_check($s===403,'CSRF inválido bloqueado');
    [$s,$body]=ia_req($admin,$route,array_replace($p,['confirmacao'=>'demo-segura']));ia_check($s===200&&str_contains($body,'Digite o identificador da empresa para confirmar.'),'confirmação cruzada bloqueada');
    [$s,$body]=ia_req($admin,$route,array_replace($p,['senha_atual'=>'incorreta']));ia_check($s===200&&str_contains($body,'Senha administrativa inválida.'),'senha incorreta bloqueada');
    [$s,$body]=ia_req($admin,'p=integracoes-admin&id='.(int)$rede['id'],array_replace($p,['confirmacao'=>'redeecia']));
    ia_check(in_array($s,[200,404],true)&&str_contains($body,'Empresa fora do escopo de liberação controlada.')&&$events()===0&&$other()===$beforeOther,'Rede&Cia permanece fora do escopo');
    $restore=true;[$s]=ia_req($admin,$route,$p);
    ia_check($s===303&&integration_policy($bacuri,integration_control_state($db,$bacuri))&&$events()===1,'Bacuri habilitada e auditada');
    foreach(['fluxo-servico','custos-servico'] as $page){
        [$s]=ia_req($g,'p='.$page);ia_check($s===200,'gestor acessa '.$page.' na mesma sessão');
        [$s]=ia_req($op,'p='.$page);ia_check($s===404,'operador bloqueado em '.$page);
        [$s]=ia_req($g,'p='.$page,['csrf'=>$gc]);ia_check(in_array($s,[400,403,405],true),'POST de relatório bloqueado');
    }
    [$s]=ia_req($demoSession,'p=fluxo-servico');ia_check($s===200,'demonstração continua habilitada');
    [$s,$body]=ia_req($admin,$route,$p);ia_check($s===200&&str_contains($body,'Estado alterado por outro operador.')&&$events()===1,'prévia anterior rejeitada');
    [$s]=ia_req($admin,$route,array_replace($p,['acao'=>'disable','estado_anterior'=>'1']));
    if(!integration_policy($bacuri,integration_control_state($db,$bacuri)))$restore=false;
    ia_check($s===303&&!$restore&&$events()===2,'Bacuri desabilitada e auditada');
    [$s]=ia_req($g,'p=fluxo-servico');ia_check($s===404,'gestor bloqueado novamente sem novo login');
    [$s]=ia_req($demoSession,'p=fluxo-servico');ia_check($s===200,'demonstração preservada');
    ia_check($other()===$beforeOther,'estados das demais empresas preservados');
    ia_check(release_snapshot($d)===$before,'todos os registros operacionais da Bacuri preservados');
}catch(Throwable $ex){$failed=true;fwrite(STDERR,'FALHA: '.$ex->getMessage().PHP_EOL);}
finally{
    if($restore&&$d&&$db){
        try{$key=tenant_write_lock($d);try{
            if(integration_policy($bacuri,integration_control_state($db,$bacuri))){
                $last=one($db,'SELECT operador,nova FROM empresa_integracoes_auditoria WHERE empresa_id=? ORDER BY id DESC LIMIT 1',[$bacuri['id']]);
                if(!$last||$last['operador']!==$actor||(int)$last['nova']!==1)throw new RuntimeException('Estado alterado externamente.');
                integration_set($db,$bacuri,false,false,$token.' restauro');echo "OK: Bacuri desabilitada após falha.\n";
            }
        }finally{tenant_write_unlock($d,$key);}}catch(Throwable $ex){$failed=true;fwrite(STDERR,'Verifique o estado da Bacuri: '.$ex->getMessage().PHP_EOL);}
    }
    foreach($sessions as [$c,$csrf]){if($csrf!==null){try{ia_req($c,'p=logout',['csrf'=>$csrf]);}catch(Throwable){}}curl_close($c);}
    if($db)foreach($ids as [$id,$email]){try{if(q($db,'DELETE FROM usuarios WHERE id=? AND email=? AND nome=?',[$id,$email,$token])->rowCount()!==1)throw new RuntimeException('Conta alterada.');}catch(Throwable){$failed=true;fwrite(STDERR,'Verificar usuário temporário #'.$id.PHP_EOL);}}
}
if($failed)exit(1);
echo "OK: homologação HTTP RC8.5 concluída; Bacuri desabilitada, contas temporárias removidas, auditoria mantida.\n";
