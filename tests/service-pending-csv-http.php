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
    $headers=[];curl_setopt($c,CURLOPT_HEADERFUNCTION,static function($ch,string $line)use(&$headers):int{if(str_contains($line,':')){[$k,$v]=explode(':',$line,2);$headers[strtolower(trim($k))]=trim($v);}return strlen($line);});
    $body=curl_exec($c);if($body===false)throw new RuntimeException('Falha HTTP.');
    return [(int)curl_getinfo($c,CURLINFO_RESPONSE_CODE),$body,(string)curl_getinfo($c,CURLINFO_REDIRECT_URL),$headers];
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
require __DIR__.'/../private/management-report.php';
require __DIR__.'/../private/service-pending.php';
require_once __DIR__.'/../private/service-pending-export.php';
function pe_expected_csv(PDO $d,array $g,string $today):string{
    $query=pending_csv_source($g,$today);$stream=fopen('php://temp','w+b');
    try{pending_csv_write($stream,q($d,$query['sql'],$query['params']),$today);rewind($stream);return stream_get_contents($stream);}
    finally{fclose($stream);}
}
function pe_snapshot(PDO $d):array{
    $out=[];foreach(readiness_spec() as $table=>$spec){
        $ctx=hash_init('sha256');
        foreach(q($d,'SELECT * FROM '.$table.' ORDER BY id') as $r)hash_update($ctx,json_encode($r,JSON_THROW_ON_ERROR)."\n");
        $out[$table]=hash_final($ctx);
    }return $out;
}
$db=null;$ids=[];$sessions=[];$failed=false;$token='RC94-HTTP-'.bin2hex(random_bytes(8));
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
        $email='rc94-http-'.bin2hex(random_bytes(12)).'@example.test';$pw=bin2hex(random_bytes(24));
        q($db,'INSERT INTO usuarios(empresa_id,email,nome,senha,perfil) VALUES(?,?,?,?,?)',[$eid,$email,$token,password_hash($pw,PASSWORD_DEFAULT),$role]);
        $ids[]=[(int)$db->lastInsertId(),$email];
        $c=ia_session();$sessions[]=[$c,null];$n=count($sessions)-1;$csrf=ia_login($c,$email,$pw);$sessions[$n][1]=$csrf;$acc[$name]=[$c,$csrf];
    }
    $route='p=pendencias-servico-csv';$page='p=pendencias-servico';$today=date('Y-m-d');
    $anon=ia_session();$sessions[]=[$anon,null];[$s,$body,,$h]=ia_req($anon,$route);ia_check($s===303&&!isset($h['content-disposition']),'download anônimo bloqueado');
    foreach(['super','operador','rede'] as $name){
        [$c,$csrf]=$acc[$name];[$s,$body,,$h]=ia_req($c,$route);
        ia_check($s===404&&!isset($h['content-disposition']),'download bloqueado para '.$name);
        [$s,$body,,$h]=ia_req($c,$route,['csrf'=>$csrf]);
        ia_check($s===404&&!isset($h['content-disposition']),'POST bloqueado para '.$name);
    }
    foreach([['gestor',$d,true],['bacuri',$bd,$bacuriState]] as [$name,$tenantDb,$enabled]){
        [$c,$csrf]=$acc[$name];
        [$s,$body,,$h]=ia_req($c,$route);
        if(!$enabled){ia_check($s===404&&!isset($h['content-disposition']),'exportação desativada: '.$name);continue;}
        $expected=pe_expected_csv($tenantDb,[],$today);
        ia_check($s===200&&$body===$expected&&str_starts_with($body,"\xEF\xBB\xBF"),'CSV completo confere com banco: '.$name);
        ia_check(str_contains(strtolower($h['content-type']??''),'text/csv')&&str_contains($h['content-disposition']??'','rede-express-pendencias-'.$today.'.csv')&&str_contains(strtolower($h['cache-control']??''),'no-store'),'download CSV, UTF-8 e cache protegido: '.$name);
        [$s,$body]=ia_req($c,$route.'&pg=999');ia_check($s===200&&$body===$expected,'página não limita a exportação: '.$name);
        [$s,$body]=ia_req($c,$route.'&empresa_id='.(int)($name==='gestor'?$bacuri['id']:$demo['id']));ia_check($s===200&&$body===$expected,'empresa externa ignorada: '.$name);
        $g=['q'=>'','tipo'=>'agenda_faltante'];$suffix=http_build_query($g);
        [$s,$body]=ia_req($c,$page.'&'.$suffix);
        ia_check($s===200&&str_contains($body,'href="'.list_url(['p'=>'pendencias-servico-csv']+$g).'"')&&str_contains($body,'Exportar resultados (CSV)'),'botão preserva filtros: '.$name);
        [$s,$body]=ia_req($c,$route.'&'.$suffix);
        ia_check($s===200&&$body===pe_expected_csv($tenantDb,$g,$today),'categoria filtrada corretamente: '.$name);
        $g=['q'=>$token,'tipo'=>'agenda_faltante'];
        [$s,$body]=ia_req($c,$route.'&'.http_build_query($g));
        ia_check($s===200&&$body===pe_expected_csv($tenantDb,$g,$today)&&substr_count($body,"\n")===1,'busca sem resultados exporta só cabeçalho: '.$name);
        [$s,$body,,$h]=ia_req($c,$route.'&tipo=invalida');ia_check($s===400&&!isset($h['content-disposition']),'categoria inválida bloqueada: '.$name);
        [$s]=ia_req($c,$route,['csrf'=>'invalido']);ia_check($s===403,'CSRF inválido bloqueado: '.$name);
        [$s]=ia_req($c,$route,['csrf'=>$csrf]);ia_check($s===405,'POST autenticado bloqueado: '.$name);
    }
    ia_check(rows($db,'SELECT * FROM empresa_integracoes ORDER BY empresa_id')===$states&&rows($db,'SELECT * FROM empresa_integracoes_auditoria ORDER BY id')===$audit,'controle e auditoria administrativa inalterados');
    ia_check(pe_snapshot($d)===$before&&pe_snapshot($bd)===$beforeB,'todos os registros operacionais das duas empresas preservados');
}catch(Throwable $ex){$failed=true;fwrite(STDERR,'FALHA: '.$ex->getMessage().PHP_EOL);}
finally{
    foreach($sessions as [$c,$csrf]){if($csrf!==null){try{ia_req($c,'p=logout',['csrf'=>$csrf]);}catch(Throwable){}}curl_close($c);}
    if($db)foreach($ids as [$id,$email]){try{if(q($db,'DELETE FROM usuarios WHERE id=? AND email=? AND nome=?',[$id,$email,$token])->rowCount()!==1)throw new RuntimeException('Conta alterada.');}catch(Throwable){$failed=true;fwrite(STDERR,'Verificar usuário temporário #'.$id.PHP_EOL);}}
}
if($failed)exit(1);
echo "OK: homologação HTTP RC9.4 concluída; usuários temporários removidos, integrações e registros preservados.\n";
