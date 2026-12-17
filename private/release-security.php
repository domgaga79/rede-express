<?php
declare(strict_types=1);

/** Read-only checks of the deployed perimeter; never return secret values. */
function release_security_private_paths(): array {
    return ['/private/config.php','/private/bootstrap.php','/private/central.sql',
        '/private/tenant.sql','/cli/manage.php','/cli/backup.php',
        '/tests/release-audit.php','/.git/config','/docs/TESTES.md','/VERSION','/backups/'];
}
function release_security_blocked(int $status): bool {
    return in_array($status,[403,404],true);
}
function release_security_login_redirect(int $status, array $headers): bool {
    if ($status!==303 || count($headers['location']??[])!==1) return false;
    return in_array($headers['location'][0],['?p=login','/index.php?p=login',
        'https://rede.bacuridigital.com/index.php?p=login'],true);
}
function release_security_headers(array $headers): array {
    $single=static fn(string $key): string => count($headers[$key]??[])===1 ?
        strtolower(trim($headers[$key][0])) : '';
    $csp=[];
    foreach(explode(';',$single('content-security-policy')) as $directive) {
        $parts=preg_split('/\s+/',trim($directive),-1,PREG_SPLIT_NO_EMPTY);
        if (!$parts) continue;
        $name=array_shift($parts);
        if (isset($csp[$name])) $csp[$name]=[];
        else $csp[$name]=$parts;
    }
    $cookies=[];
    foreach($headers['set-cookie']??[] as $line) {
        $parts=explode(';',$line);
        if (!str_starts_with(trim(array_shift($parts)),'redeexpress=')) continue;
        $attrs=[];
        foreach($parts as $part) {
            $pair=explode('=',trim($part),2);
            $key=strtolower(trim($pair[0]));
            $attrs[$key]=isset($attrs[$key])?'duplicate':strtolower(trim($pair[1]??''));
        }
        $cookies[]=$attrs;
    }
    $cookie=count($cookies)===1?$cookies[0]:[];
    return [
        'X-Content-Type-Options: nosniff'=>$single('x-content-type-options')==='nosniff',
        'X-Frame-Options: DENY'=>$single('x-frame-options')==='deny',
        'Referrer-Policy: same-origin'=>$single('referrer-policy')==='same-origin',
        'Cache-Control: no-store'=>in_array('no-store',array_map('trim',explode(',',$single('cache-control'))),true),
        'CSP: origem, script, formulário, frame e base'=>
            ($csp['default-src']??[])===["'self'"] &&
            ($csp['script-src']??[])===["'self'"] &&
            ($csp['form-action']??[])===["'self'"] &&
            ($csp['frame-ancestors']??[])===["'none'"] &&
            ($csp['base-uri']??[])===["'none'"],
        'Sessão: Secure, HttpOnly, SameSite=Lax, Path=/, sem Domain'=>
            array_key_exists('secure',$cookie) && $cookie['secure']==='' &&
            array_key_exists('httponly',$cookie) && $cookie['httponly']==='' &&
            ($cookie['samesite']??'')==='lax' && ($cookie['path']??'')==='/' &&
            !array_key_exists('domain',$cookie)
    ];
}
function release_security_request(string $path,string $method): array {
    // Only the installation's exact HTTPS origin; no redirects or user-supplied URLs.
    $allowed=array_merge(release_security_private_paths(),['/index.php?p=login',
        '/index.php?p=dashboard','/index.php?p=orcamentos','/index.php?p=integracoes-admin',
        '/index.php?p=fluxo-servico','/index.php?p=pendencias-servico-csv','/assets/app.css']);
    if(!in_array($path,$allowed,true)||!in_array($method,['GET','HEAD','POST'],true)
        ||(in_array($path,release_security_private_paths(),true)&&$method!=='HEAD')
        ||($method==='POST'&&$path!=='/index.php?p=dashboard')) {
        throw new InvalidArgumentException('Sonda fora do catálogo.');
    }
    $headers=[];
    $ch=curl_init('https://rede.bacuridigital.com'.$path);
    curl_setopt_array($ch,[
        CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,
        CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>15,
        CURLOPT_NOBODY=>$method==='HEAD',CURLOPT_CUSTOMREQUEST=>$method,
        CURLOPT_HEADERFUNCTION=>static function($ch,string $line)use(&$headers):int {
            if(str_starts_with($line,'HTTP/')) $headers=[];
            elseif(str_contains($line,':')){
                [$name,$value]=explode(':',$line,2);
                $headers[strtolower(trim($name))][]=trim($value);
            }
            return strlen($line);
        },
        CURLOPT_WRITEFUNCTION=>static fn($ch,string $chunk):int=>strlen($chunk)
    ]);
    if($method==='POST') curl_setopt($ch,CURLOPT_POSTFIELDS,'csrf=');
    $ok=curl_exec($ch);
    $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if($ok===false||$status===0) throw new RuntimeException('Falha de transporte HTTPS.');
    return ['status'=>$status,'headers'=>$headers];
}
