<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../private/release-security.php';
if($argc!==1||!extension_loaded('curl')){fwrite(STDERR,"Uso: php cli/release-security.php (extensão curl necessária)\n");exit(2);}
$fail=0;$n=0;
$check=static function(string $label,bool $ok)use(&$fail,&$n):void{
    $n++;if(!$ok)$fail++;
    echo ($ok?'OK: ':'REVISAR: ').$label.PHP_EOL;
};
echo "=== SEGURANÇA DA IMPLANTAÇÃO — SEM LOGIN ===\n";
try{
    $p=__DIR__.'/../private/config.php';
    $mode=@fileperms($p);
    $check('Configuração privada: sem permissão para grupo/outros',is_file($p)&&$mode!==false&&($mode&0077)===0);
    $config=is_file($p)?require $p:[];
    $check('Configuração HTTPS habilitada',is_array($config)&&($config['https']??null)===true);
    unset($config);
    foreach(release_security_private_paths() as $path){
        $r=release_security_request($path,'HEAD');
        $check('HEAD '.$path.' — HTTP '.$r['status'],release_security_blocked($r['status']));
    }
    $r=release_security_request('/index.php?p=login','GET');
    $check('Login anônimo — HTTP '.$r['status'],$r['status']===200);
    foreach(release_security_headers($r['headers']) as $label=>$ok)$check($label,$ok);
    unset($r);
    foreach(['dashboard','orcamentos','integracoes-admin','fluxo-servico','pendencias-servico-csv'] as $route){
        $r=release_security_request('/index.php?p='.$route,'GET');
        $check('Rota anônima '.$route.' — HTTP '.$r['status'],release_security_login_redirect($r['status'],$r['headers']));
    }
    $r=release_security_request('/index.php?p=dashboard','POST');
    $check('POST sem CSRF — HTTP '.$r['status'],$r['status']===403);
    $r=release_security_request('/assets/app.css','HEAD');
    $type=strtolower($r['headers']['content-type'][0]??'');
    $check('CSS público — HTTP '.$r['status'],$r['status']===200&&preg_match('~^text/css(?:;|$)~',$type)===1);
}catch(Throwable $e){
    $check('Sonda interrompida (verificar configuração ou transporte HTTPS)',false);
}
echo "Verificações: $n | Pendências: $fail\n";
echo "Nenhuma credencial, cookie, corpo de resposta ou dado empresarial exibido. Sem tentativas de login.\n";
exit($fail?1:0);
