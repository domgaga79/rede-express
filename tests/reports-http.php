<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/commercial.php';
require __DIR__.'/../private/financial-report.php';
require __DIR__.'/../private/operational-report.php';
require __DIR__.'/../private/stock-report.php';
require __DIR__.'/../private/management-report.php';

function report_http_check(bool $ok,string $label):void {
    if(!$ok)throw new RuntimeException($label);
    echo 'OK: '.$label.PHP_EOL;
}
function report_http_session():CurlHandle {
    $c=curl_init();
    curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_COOKIEFILE=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>30,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
    return $c;
}
function report_http(CurlHandle $c,string $route,?array $post=null):array {
    curl_setopt($c,CURLOPT_URL,'https://rede.bacuridigital.com/index.php?'.$route);
    if($post!==null){
        curl_setopt($c,CURLOPT_POST,true);
        curl_setopt($c,CURLOPT_POSTFIELDS,http_build_query($post));
    }else curl_setopt($c,CURLOPT_HTTPGET,true);
    $raw=curl_exec($c);
    if($raw===false)throw new RuntimeException('Falha de transporte HTTP.');
    $size=(int)curl_getinfo($c,CURLINFO_HEADER_SIZE);
    return ['status'=>(int)curl_getinfo($c,CURLINFO_RESPONSE_CODE),'headers'=>substr($raw,0,$size),'body'=>substr($raw,$size)];
}
function report_http_csrf(string $body):string {
    if(!preg_match('/name="csrf" value="([a-f0-9]{64})"/',$body,$m))throw new RuntimeException('CSRF não encontrado.');
    return $m[1];
}
function report_http_login(CurlHandle $c,string $email,string $pw):string {
    $r=report_http($c,'p=login');
    if($r['status']!==200)throw new RuntimeException('Login indisponível.');
    $r=report_http($c,'p=login',['csrf'=>report_http_csrf($r['body']),'email'=>$email,'senha'=>$pw]);
    if($r['status']!==303)throw new RuntimeException('Login temporário falhou. Verifique também o limite de tentativas.');
    $r=report_http($c,'p=dashboard');
    if($r['status']!==200)throw new RuntimeException('Dashboard indisponível.');
    return report_http_csrf($r['body']);
}
function report_http_expected(array $e,array $g,string $today):string {
    $d=tenant($e);$s=one($d,'SELECT nome FROM configuracoes WHERE id=1');
    $p=commercial_period($g);$groups=management_report_load($d,$p,$today);
    $f=fopen('php://temp','w+');
    management_report_csv($f,(string)($s['nome']??$e['nome']),$p,$today,$groups);
    rewind($f);$csv=stream_get_contents($f);fclose($f);
    if($csv===false)throw new RuntimeException('Falha ao gerar comparação local.');
    return $csv;
}

$db=null;$ids=[];$sessions=[];$failed=false;
try{
    if(!extension_loaded('curl'))throw new RuntimeException('Extensão PHP cURL necessária.');
    $db=central();
    $demo=one($db,'SELECT * FROM empresas WHERE slug=?',['demo-segura']);
    $other=one($db,'SELECT * FROM empresas WHERE slug=?',['bacuri']);
    if(!$demo||!$other||$demo['db_name']!=='bacuridi_rede_demo_b'||$other['db_name']!=='bacuridi_rede_demo_a'||!$demo['ativo']||!$other['ativo'])throw new RuntimeException('Ambientes permitidos não correspondem aos esperados.');
    $routes=[
        'relatorios-comerciais'=>'Período de criação dos orçamentos',
        'relatorios-financeiros'=>'Período financeiro',
        'relatorios-operacionais'=>'Período operacional',
        'relatorios-estoque'=>'Movimentações no período',
        'relatorios-gerenciais'=>'Período do relatório',
        'relatorios-gerenciais-csv'=>null
    ];
    $anon=report_http_session();$sessions[]=[$anon,null];
    foreach($routes as $route=>$marker){
        $r=report_http($anon,'p='.$route);
        report_http_check($r['status']===303&&preg_match('/^Location:\s*\?p=login\s*$/mi',$r['headers'])===1,'anônimo bloqueado: '.$route);
    }
    $accounts=[];
    foreach(['gestor'=>[$demo,'gestor'],'operador'=>[$demo,'operador'],'outro'=>[$other,'gestor']] as $name=>[$e,$role]){
        $email='rc6-http-'.bin2hex(random_bytes(12)).'@example.test';$pw=bin2hex(random_bytes(24));
        q($db,'INSERT INTO usuarios(empresa_id,email,nome,senha,perfil) VALUES(?,?,?,?,?)',[$e['id'],$email,'Teste HTTP RC6',password_hash($pw,PASSWORD_DEFAULT),$role]);
        $ids[]=[(int)$db->lastInsertId(),$email];
        $c=report_http_session();$sessions[]=[$c,null];$last=count($sessions)-1;
        $csrf=report_http_login($c,$email,$pw);
        $sessions[$last][1]=$csrf;$accounts[$name]=[$c,$csrf];
    }
    [$g,$gc]=$accounts['gestor'];[$op,$oc]=$accounts['operador'];[$otherSession]=$accounts['outro'];
    foreach($routes as $route=>$marker){
        $r=report_http($op,'p='.$route);
        report_http_check($r['status']===404,'operador bloqueado: '.$route);
        if($marker!==null){
            $r=report_http($g,'p='.$route);
            report_http_check($r['status']===200&&str_contains($r['body'],$marker),'gestor autorizado: '.$route);
        }
    }
    $r=report_http($g,'p=relatorios-gerenciais');
    report_http_check(str_contains($r['body'],'data-print')&&str_contains($r['body'],'relatorios-gerenciais-csv'),'ações de impressão e CSV disponíveis');
    $r=report_http($g,'p=relatorios-gerenciais-csv&inicio=2026-02-30');
    report_http_check($r['status']===400,'CSV rejeita data inválida');
    foreach(['relatorios-gerenciais','relatorios-gerenciais-csv'] as $route){
        $r=report_http($g,'p='.$route,['csrf'=>'invalido']);
        report_http_check($r['status']===403,'POST sem CSRF bloqueado: '.$route);
        $r=report_http($g,'p='.$route,['csrf'=>$gc]);
        report_http_check($r['status']===405,'POST não permitido: '.$route);
    }
    $today=date('Y-m-d');
    $filter=['inicio'=>date('Y-m-01'),'fim'=>$today];
    $expected=report_http_expected($demo,$filter,$today);
    $expectedOther=report_http_expected($other,$filter,$today);
    report_http_check($expected!==$expectedOther,'empresas têm respostas de referência distintas');
    $qs='p=relatorios-gerenciais-csv&'.http_build_query($filter);
    $r=report_http($g,$qs);
    report_http_check($r['status']===200&&preg_match('/^Content-Type:\s*text\/csv\b/mi',$r['headers'])===1&&preg_match('/^Content-Disposition:\s*attachment;/mi',$r['headers'])===1&&preg_match('/^Cache-Control:[^\r\n]*\bno-store\b/mi',$r['headers'])===1,'CSV entregue como download sem cache');
    report_http_check($r['body']===$expected,'CSV filtrado idêntico ao resultado local da demonstração');
    $r=report_http($g,$qs.'&empresa_id='.(int)$other['id'].'&slug=bacuri');
    report_http_check($r['status']===200&&$r['body']===$expected,'parâmetros de outra empresa não alteram o CSV da demonstração');
    $r=report_http($otherSession,$qs.'&empresa_id='.(int)$demo['id'].'&slug=demo-segura');
    report_http_check($r['status']===200&&$r['body']===$expectedOther,'segunda empresa isolada no CSV mesmo com parâmetros da demonstração');
}catch(Throwable $e){$failed=true;fwrite(STDERR,'FALHA: '.$e->getMessage().PHP_EOL);}
finally{
    foreach($sessions as [$c,$csrf]){
        if($csrf!==null){try{report_http($c,'p=logout',['csrf'=>$csrf]);}catch(Throwable){}}
        curl_close($c);
    }
    if($db)foreach($ids as [$id,$email]){
        try{
            $n=q($db,'DELETE FROM usuarios WHERE id=? AND email=? AND nome=?',[$id,$email,'Teste HTTP RC6'])->rowCount();
            if($n!==1)throw new RuntimeException('Usuário temporário não removido.');
        }catch(Throwable){$failed=true;fwrite(STDERR,'Verifique limpeza de usuário temporário #'.$id.PHP_EOL);}
    }
}
if($failed)exit(1);
echo "OK: homologação HTTP dos relatórios, filtros, exportação e isolamento concluída; usuários temporários removidos.\n";
