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
require __DIR__.'/../private/service-pending.php';
function pe_snapshot(PDO $d):array{
    $out=[];foreach(readiness_spec() as $table=>$spec){
        $ctx=hash_init('sha256');
        foreach(q($d,'SELECT * FROM '.$table.' ORDER BY id') as $r)hash_update($ctx,json_encode($r,JSON_THROW_ON_ERROR)."\n");
        $out[$table]=hash_final($ctx);
    }return $out;
}
$db=null;$ids=[];$sessions=[];$failed=false;$token='RC91-HTTP-'.bin2hex(random_bytes(8));
try{
    if(!extension_loaded('curl'))throw new RuntimeException('Extensão cURL necessária.');
    $db=central();$demo=one($db,'SELECT * FROM empresas WHERE slug=?',['demo-segura']);$bacuri=one($db,'SELECT * FROM empresas WHERE slug=?',['bacuri']);$rede=one($db,'SELECT * FROM empresas WHERE slug=?',['redeecia']);
    if(!integration_scope($demo)||!$demo['ativo']||!integration_scope($bacuri)||!$bacuri['ativo']||!$rede||$rede['db_name']!=='bacuridi_rede_cliente01'||empty($rede['ativo'])||integration_scope($rede))throw new RuntimeException('Identidade de empresa divergente.');
    $demoState=integration_policy($demo,integration_control_state($db,$demo));
    $bacuriState=integration_policy($bacuri,integration_control_state($db,$bacuri));
    if(!$demoState)throw new RuntimeException('A demonstração deve estar habilitada.');
    $d=tenant($demo);$bd=tenant($bacuri);$before=pe_snapshot($d);$beforeB=pe_snapshot($bd);
    $states=rows($db,'SELECT * FROM empresa_integracoes ORDER BY empresa_id');
    $audit=rows($db,'SELECT * FROM empresa_integracoes_auditoria ORDER BY id');
    $acc=[];
    foreach(['super'=>[null,'super'],'gestor'=>[$demo['id'],'gestor'],'operador'=>[$demo['id'],'operador'],'bacuri'=>[$bacuri['id'],'gestor'],'rede'=>[$rede['id'],'gestor']] as $name=>[$eid,$role]){
        $email='rc91-http-'.bin2hex(random_bytes(12)).'@example.test';$pw=bin2hex(random_bytes(24));
        q($db,'INSERT INTO usuarios(empresa_id,email,nome,senha,perfil) VALUES(?,?,?,?,?)',[$eid,$email,$token,password_hash($pw,PASSWORD_DEFAULT),$role]);
        $ids[]=[(int)$db->lastInsertId(),$email];
        $c=ia_session();$sessions[]=[$c,null];$n=count($sessions)-1;$csrf=ia_login($c,$email,$pw);$sessions[$n][1]=$csrf;$acc[$name]=[$c,$csrf];
    }
    [$admin,$ac]=$acc['super'];[$g,$gc]=$acc['gestor'];[$op,$oc]=$acc['operador'];[$bg,$bc]=$acc['bacuri'];[$rg,$rc]=$acc['rede'];$route='p=pendencias-servico';
    $anon=ia_session();$sessions[]=[$anon,null];[$s]=ia_req($anon,$route);ia_check($s===303,'rota anônima bloqueada');
    foreach([[$admin,$ac],[$op,$oc],[$rg,$rc]] as [$c,$csrf]){
        [$s]=ia_req($c,$route);ia_check($s===404,'perfil não autorizado bloqueado');
        [$s,$body]=ia_req($c,'p=dashboard');ia_check($s===200&&!str_contains($body,'href="?p=pendencias-servico"'),'menu oculto');
        [$s]=ia_req($c,$route,['csrf'=>$csrf]);ia_check($s===404,'POST de perfil não autorizado bloqueado');
    }
    [$s,$body]=ia_req($g,$route);ia_check($s===200&&str_contains($body,'Pendências operacionais')&&str_contains($body,'Ocorrências por categoria')&&str_contains($body,'href="?p=pendencias-servico"'),'gestor acessa painel e menu');
    $normal=$body;
    [$s,$body]=ia_req($g,$route.'&empresa_id='.(int)$bacuri['id']);ia_check($s===200&&preg_match('~<table>.*?</table>~s',$normal,$a)===1&&preg_match('~<table>.*?</table>~s',$body,$b)===1&&$a[0]===$b[0],'identificador externo de empresa ignorado');
    $expected=pending_load($d,[],date('Y-m-d'));
    foreach($expected['rows'] as $r)ia_check(str_contains($normal,'?p=fluxo-servico&amp;id='.(int)$r['id'].'">#'.(int)$r['id'].' · '.h($r['titulo'])),'serviço da demonstração presente: #'.(int)$r['id']);
    [$s,$body]=ia_req($g,$route.'&tipo=agenda_atrasada');ia_check($s===200&&str_contains($body,'value="agenda_atrasada" selected'),'filtro por categoria disponível');
    [$s,$body]=ia_req($g,$route.'&tipo=invalida');ia_check($s===200&&str_contains($body,'Categoria de pendência inválida.'),'categoria inválida rejeitada');
    [$s,$body]=ia_req($g,$route.'&q='.rawurlencode($token));ia_check($s===200&&str_contains($body,'Nenhuma pendência encontrada'),'busca sem resultados');
    [$s]=ia_req($g,$route,['csrf'=>'invalido']);ia_check($s===403,'CSRF inválido bloqueado');
    [$s]=ia_req($g,$route,['csrf'=>$gc]);ia_check($s===405,'POST autenticado bloqueado: somente leitura');
    [$s,$body]=ia_req($bg,$route);
    ia_check($bacuriState?($s===200&&str_contains($body,'Pendências operacionais')):($s===404),'Bacuri respeita estado administrativo atual');
    if($bacuriState){
        $r=pending_load($bd,[],date('Y-m-d'));
        foreach($r['rows'] as $i)ia_check(str_contains($body,'?p=fluxo-servico&amp;id='.(int)$i['id'].'">#'.(int)$i['id'].' · '.h($i['titulo'])),'serviço da Bacuri presente: #'.(int)$i['id']);
        [$s]=ia_req($bg,$route,['csrf'=>$bc]);ia_check($s===405,'Bacuri também somente leitura');
    }
    ia_check(rows($db,'SELECT * FROM empresa_integracoes ORDER BY empresa_id')===$states&&rows($db,'SELECT * FROM empresa_integracoes_auditoria ORDER BY id')===$audit,'controle e auditoria administrativa inalterados');
    ia_check(pe_snapshot($d)===$before&&pe_snapshot($bd)===$beforeB,'todos os registros operacionais das duas empresas preservados');
}catch(Throwable $ex){$failed=true;fwrite(STDERR,'FALHA: '.$ex->getMessage().PHP_EOL);}
finally{
    foreach($sessions as [$c,$csrf]){if($csrf!==null){try{ia_req($c,'p=logout',['csrf'=>$csrf]);}catch(Throwable){}}curl_close($c);}
    if($db)foreach($ids as [$id,$email]){try{if(q($db,'DELETE FROM usuarios WHERE id=? AND email=? AND nome=?',[$id,$email,$token])->rowCount()!==1)throw new RuntimeException('Conta alterada.');}catch(Throwable){$failed=true;fwrite(STDERR,'Verificar usuário temporário #'.$id.PHP_EOL);}}
}
if($failed)exit(1);
echo "OK: homologação HTTP RC9.1 concluída; usuários temporários removidos, integrações e registros preservados.\n";
