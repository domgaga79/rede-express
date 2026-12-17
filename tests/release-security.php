<?php
declare(strict_types=1);
require __DIR__.'/../private/release-security.php';
function check(bool $ok,string $label):void{if(!$ok){fwrite(STDERR,"FALHA: $label\n");exit(1);}}
check(release_security_blocked(403)&&release_security_blocked(404),'bloqueio');
foreach([200,301,302,500] as $status)check(!release_security_blocked($status),'status não comprova bloqueio');
check(release_security_login_redirect(303,['location'=>['?p=login']]),'login');
check(!release_security_login_redirect(303,['location'=>['https://outra.example/?p=login']]),'origem');
check(!release_security_login_redirect(200,[]),'sem redirect');
$h=[
'x-content-type-options'=>['nosniff'],'x-frame-options'=>['DENY'],
'referrer-policy'=>['same-origin'],'cache-control'=>['private, no-store'],
'content-security-policy'=>["default-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'"],
'set-cookie'=>['redeexpress=ficticio; Path=/; Secure; HttpOnly; SameSite=Lax']
];
check(!in_array(false,release_security_headers($h),true),'cabeçalhos válidos');
foreach(['x-frame-options','content-security-policy','set-cookie','cache-control'] as $key){
    $bad=$h;unset($bad[$key]);check(in_array(false,release_security_headers($bad),true),'ausência detectada');
}
$bad=$h;$bad['set-cookie']=['redeexpress=ficticio; Path=/; HttpOnly; SameSite=Lax'];
check(in_array(false,release_security_headers($bad),true),'Secure obrigatório');
$bad=$h;$bad['set-cookie'][0].='; Domain=bacuridigital.com';
check(in_array(false,release_security_headers($bad),true),'cookie restrito à origem');
$bad=$h;$bad['content-security-policy'][0].="; script-src *";
check(in_array(false,release_security_headers($bad),true),'CSP divergente');
try{release_security_request('/private/config.php','GET');check(false,'GET privado proibido');}catch(InvalidArgumentException $e){}
try{release_security_request('/fora-do-catalogo','HEAD');check(false,'rota desconhecida');}catch(InvalidArgumentException $e){}
echo "OK: bloqueio HTTP, redirecionamentos, cabeçalhos, CSP, cookies e catálogo fechado.\n";
