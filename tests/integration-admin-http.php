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

$db=null;$d=null;$ids=[];$sessions=[];$failed=false;$restore=false;$actor='';$token='RC82-HTTP-'.bin2hex(random_bytes(8));
try{
    if(!extension_loaded('curl'))throw new RuntimeException('Extensão cURL necessária.');
    $db=central();$demo=one($db,'SELECT * FROM empresas WHERE slug=?',['demo-segura']);$other=one($db,'SELECT * FROM empresas WHERE slug=?',['bacuri']);
    if(!integration_scope($demo)||!$demo['ativo']||!$other||$other['db_name']!=='bacuridi_rede_demo_a'||!$other['ativo'])throw new RuntimeException('Ambientes de teste não correspondem à configuração esperada.');
    $d=tenant($demo);
    if(!integration_policy($demo,integration_control_state($db,$demo))||integration_missing($d))throw new RuntimeException('Demonstração deve estar habilitada e preparada.');
    $acc=[];
    foreach(['super'=>[null,'super'],'gestor'=>[$demo['id'],'gestor'],'operador'=>[$demo['id'],'operador'],'outro'=>[$other['id'],'gestor']] as $name=>[$eid,$role]){
        $email='rc82-http-'.bin2hex(random_bytes(12)).'@example.test';$pw=bin2hex(random_bytes(24));
        q($db,'INSERT INTO usuarios(empresa_id,email,nome,senha,perfil) VALUES(?,?,?,?,?)',[$eid,$email,$token,password_hash($pw,PASSWORD_DEFAULT),$role]);
        $id=(int)$db->lastInsertId();$ids[]=[$id,$email];if($name==='super'){$actor='WEB super #'.$id;$superPass=$pw;}
        $c=ia_session();$sessions[]=[$c,null];$last=count($sessions)-1;$csrf=ia_login($c,$email,$pw);$sessions[$last][1]=$csrf;$acc[$name]=[$c,$csrf];
    }
    [$admin,$ac]=$acc['super'];[$g,$gc]=$acc['gestor'];[$op,$oc]=$acc['operador'];[$ot,$tc]=$acc['outro'];
    $route='p=integracoes-admin&id='.(int)$demo['id'];
    $blocked=one($db,'SELECT * FROM empresas WHERE slug=?',['redeecia']);if(!$blocked||$blocked['db_name']!=='bacuridi_rede_cliente01')throw new RuntimeException('Identidade Rede&Cia divergente.');
    $beforeBlocked=one($db,'SELECT * FROM empresa_integracoes WHERE empresa_id=?',[$blocked['id']]);
    $beforeOther=one($db,'SELECT * FROM empresa_integracoes WHERE empresa_id=?',[$other['id']]);
    $events=fn()=>(int)one($db,'SELECT COUNT(*) AS n FROM empresa_integracoes_auditoria WHERE operador=?',[$actor])['n'];
    $anon=ia_session();$sessions[]=[$anon,null];[$s]=ia_req($anon,$route);ia_check($s===303,'rota anônima bloqueada');
    foreach([[$g,$gc],[$op,$oc],[$ot,$tc]] as [$c,$csrf]){
        [$s]=ia_req($c,$route);ia_check($s===404,'rota administrativa restrita ao superadministrador');
        [$s]=ia_req($c,$route,['csrf'=>$csrf,'acao'=>'disable']);ia_check($s===404,'POST de empresa bloqueado');
    }
    [$s,$body]=ia_req($admin,'p=integracoes-admin');
    ia_check($s===200&&str_contains($body,'Integrações por empresa')&&str_contains($body,'Histórico administrativo')&&str_contains($body,'Fora do piloto'),'painel e histórico disponíveis');
    [$s,$body]=ia_req($admin,$route);
    ia_check($s===200&&str_contains($body,'Desabilitar integrações')&&str_contains($body,'name="senha_atual"')&&str_contains($body,'name="estado_anterior" value="1"'),'confirmação explícita disponível');
    $p=['csrf'=>$ac,'acao'=>'disable','estado_anterior'=>'1','confirmacao'=>'demo-segura','senha_atual'=>$superPass];
    [$s]=ia_req($admin,$route,array_replace($p,['csrf'=>'invalido']));ia_check($s===403,'POST sem CSRF bloqueado');
    [$s,$body]=ia_req($admin,$route,array_replace($p,['confirmacao'=>'bacuri']));ia_check($s===200&&str_contains($body,'Digite o identificador da empresa para confirmar.'),'confirmação incorreta rejeitada');
    [$s,$body]=ia_req($admin,$route,array_replace($p,['senha_atual'=>'errada']));ia_check($s===200&&str_contains($body,'Senha administrativa inválida.'),'senha incorreta rejeitada');
    [$s,$body]=ia_req($admin,'p=integracoes-admin&id='.(int)$blocked['id'],array_replace($p,['confirmacao'=>'redeecia']));
    ia_check(in_array($s,[200,404],true)&&str_contains($body,'Empresa fora do escopo de liberação controlada.')&&one($db,'SELECT * FROM empresa_integracoes WHERE empresa_id=?',[$blocked['id']])===$beforeBlocked,'alteração de outra empresa bloqueada');
    ia_check($events()===0&&integration_policy($demo,integration_control_state($db,$demo)),'tentativas inválidas não alteraram estado nem auditoria');
    $restore=true;[$s]=ia_req($admin,$route,$p);$restore=!integration_policy($demo,integration_control_state($db,$demo));
    ia_check($s===303&&$restore&&$events()===1,'desativação pela interface auditada');
    [$s]=ia_req($g,'p=fluxo-servico');ia_check($s===404,'gestor bloqueado na mesma sessão');
    [$s,$body]=ia_req($admin,$route,$p);ia_check($s===200&&str_contains($body,'Estado alterado por outro operador.')&&$events()===1,'prévia desatualizada rejeitada');
    [$s,$body]=ia_req($admin,$route);ia_check($s===200&&str_contains($body,'Habilitar integrações')&&str_contains($body,'name="estado_anterior" value="0"'),'estado atualizado no painel');
    [$s]=ia_req($admin,$route,array_replace($p,['acao'=>'enable','estado_anterior'=>'0']));
    if(integration_policy($demo,integration_control_state($db,$demo)))$restore=false;
    ia_check($s===303&&!$restore&&$events()===2,'reativação pela interface auditada');
    [$s,$body]=ia_req($g,'p=fluxo-servico');ia_check($s===200&&str_contains($body,'Fluxo por serviço'),'gestor reativado na mesma sessão');
    [$s]=ia_req($ot,'p=fluxo-servico');ia_check($s===404,'outra empresa permanece bloqueada');
    [$s,$body]=ia_req($admin,'p=integracoes-admin');ia_check($s===200&&str_contains($body,$actor),'histórico identifica administrador');
    ia_check(one($db,'SELECT * FROM empresa_integracoes WHERE empresa_id=?',[$other['id']])===$beforeOther,'estado de outra empresa preservado');
}catch(Throwable $ex){$failed=true;fwrite(STDERR,'FALHA: '.$ex->getMessage().PHP_EOL);}
finally{
    if($restore&&$d&&$db){
        try{$key=tenant_write_lock($d);try{
            if(!integration_policy($demo,integration_control_state($db,$demo))){
            $last=one($db,'SELECT operador,nova FROM empresa_integracoes_auditoria WHERE empresa_id=? ORDER BY id DESC LIMIT 1',[$demo['id']]);
            if(!$last||$last['operador']!==$actor||(int)$last['nova']!==0)throw new RuntimeException('Estado alterado externamente.');
            integration_set($db,$demo,true,!integration_missing($d),$token.' restauro');
            echo "OK: piloto restaurado após falha.\n";
            }
        }finally{tenant_write_unlock($d,$key);}}catch(Throwable $ex){$failed=true;fwrite(STDERR,'Verificar estado do piloto: '.$ex->getMessage().PHP_EOL);}
    }
    foreach($sessions as [$c,$csrf]){if($csrf!==null){try{ia_req($c,'p=logout',['csrf'=>$csrf]);}catch(Throwable){}}curl_close($c);}
    if($db)foreach($ids as [$id,$email]){try{if(q($db,'DELETE FROM usuarios WHERE id=? AND email=? AND nome=?',[$id,$email,$token])->rowCount()!==1)throw new RuntimeException('Conta alterada.');}catch(Throwable){$failed=true;fwrite(STDERR,'Verificar usuário temporário #'.$id.PHP_EOL);}}
}
if($failed)exit(1);
echo "OK: homologação HTTP RC8.2 concluída; usuários temporários removidos e auditoria administrativa preservada.\n";
