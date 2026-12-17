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
$db=null;$ids=[];$sessions=[];$failed=false;$token='RC92-HTTP-'.bin2hex(random_bytes(8));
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
        $email='rc92-http-'.bin2hex(random_bytes(12)).'@example.test';$pw=bin2hex(random_bytes(24));
        q($db,'INSERT INTO usuarios(empresa_id,email,nome,senha,perfil) VALUES(?,?,?,?,?)',[$eid,$email,$token,password_hash($pw,PASSWORD_DEFAULT),$role]);
        $ids[]=[(int)$db->lastInsertId(),$email];
        $c=ia_session();$sessions[]=[$c,null];$n=count($sessions)-1;$csrf=ia_login($c,$email,$pw);$sessions[$n][1]=$csrf;$acc[$name]=[$c,$csrf];
    }
    $route='p=dashboard';
    $anon=ia_session();$sessions[]=[$anon,null];[$s]=ia_req($anon,$route);ia_check($s===303,'dashboard anônimo bloqueado');
    foreach(['super','operador','rede'] as $name){
        [$c]=$acc[$name];[$s,$body]=ia_req($c,$route);
        ia_check($s===200&&!str_contains($body,'id="dashboard-alertas"'),'alertas ocultos para '.$name);
    }
    foreach([['gestor',$d,true],['bacuri',$bd,$bacuriState]] as [$name,$tenantDb,$enabled]){
        [$c]=$acc[$name];
        [$s,$body]=ia_req($c,$route);ia_check($s===200,'dashboard disponível: '.$name);
        if(!$enabled){ia_check(!str_contains($body,'id="dashboard-alertas"'),'alertas desativados: '.$name);continue;}
        $r=pending_load($tenantDb,[],date('Y-m-d'));$groups=pending_dashboard_groups($r['summary']);
        ia_check(str_contains($body,'id="dashboard-alertas"')&&str_contains($body,'Ver todas as pendências'),'painel e atalho disponíveis: '.$name);
        if(array_sum($r['summary'])===0)ia_check(str_contains($body,'Nenhuma pendência identificada'),'estado vazio correto: '.$name);
        else{
            foreach($groups as $key=>$group){
                ia_check(str_contains($body,'data-alerta="'.$key.'">'.$group['n'].'</span>'),'total por prioridade: '.$name.' / '.$key);
                foreach($group['items'] as $type=>$item)ia_check(str_contains($body,'href="?p=pendencias-servico&amp;tipo='.$type.'">'.h($item['label']).' <strong>'.$item['n'].'</strong>'),'atalho e contagem: '.$name.' / '.$type);
            }
            [$s,$filtered]=ia_req($c,'p=pendencias-servico&tipo=agenda_atrasada');
            ia_check($s===200&&str_contains($filtered,'value="agenda_atrasada" selected'),'atalho abre filtro correto: '.$name);
        }
    }
    ia_check(rows($db,'SELECT * FROM empresa_integracoes ORDER BY empresa_id')===$states&&rows($db,'SELECT * FROM empresa_integracoes_auditoria ORDER BY id')===$audit,'controle e auditoria administrativa inalterados');
    ia_check(pe_snapshot($d)===$before&&pe_snapshot($bd)===$beforeB,'todos os registros operacionais das duas empresas preservados');
}catch(Throwable $ex){$failed=true;fwrite(STDERR,'FALHA: '.$ex->getMessage().PHP_EOL);}
finally{
    foreach($sessions as [$c,$csrf]){if($csrf!==null){try{ia_req($c,'p=logout',['csrf'=>$csrf]);}catch(Throwable){}}curl_close($c);}
    if($db)foreach($ids as [$id,$email]){try{if(q($db,'DELETE FROM usuarios WHERE id=? AND email=? AND nome=?',[$id,$email,$token])->rowCount()!==1)throw new RuntimeException('Conta alterada.');}catch(Throwable){$failed=true;fwrite(STDERR,'Verificar usuário temporário #'.$id.PHP_EOL);}}
}
if($failed)exit(1);
echo "OK: homologação HTTP RC9.2 concluída; usuários temporários removidos, integrações e registros preservados.\n";
