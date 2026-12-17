<?php
declare(strict_types=1);
require __DIR__.'/../private/integration-admin-page.php';
function ia_ok(bool $v):void{if(!$v)throw new RuntimeException('Falha nas regras administrativas.');}
function ia_deny(callable $f):void{try{$f();throw new LogicException('Operação indevida aceita.');}catch(InvalidArgumentException){}}
$e=['id'=>2,'slug'=>'demo-segura','db_name'=>'bacuridi_rede_demo_b','ativo'=>1];
$u=['id'=>7,'empresa_id'=>null,'perfil'=>'super','ativo'=>1,'senha'=>password_hash('Teste-sintetico-123',PASSWORD_DEFAULT)];
$g=['acao'=>'enable','estado_anterior'=>'0','confirmacao'=>'demo-segura','senha_atual'=>'Teste-sintetico-123'];
ia_ok(integration_super($u)&&integration_admin_payload($e,$u,$g)===['enable'=>true,'expected'=>0]);
ia_ok(integration_admin_payload($e,$u,array_replace($g,['acao'=>'disable','estado_anterior'=>'1']))===['enable'=>false,'expected'=>1]);
foreach([['perfil'=>'gestor'],['empresa_id'=>2],['ativo'=>0],['id'=>0]] as $change)ia_deny(fn()=>integration_admin_payload($e,array_replace($u,$change),$g));
foreach([['acao'=>'delete'],['estado_anterior'=>'1'],['estado_anterior'=>[]],['confirmacao'=>'bacuri'],['senha_atual'=>'errada'],['senha_atual'=>[]]] as $change)ia_deny(fn()=>integration_admin_payload($e,$u,array_replace($g,$change)));
ia_deny(fn()=>integration_admin_payload(array_replace($e,['slug'=>'redeecia']),$u,$g));
$r=['empresa_id'=>2,'slug'=>'demo-segura','db_name'=>'bacuridi_rede_demo_b','habilitada'=>1];
ia_ok(integration_admin_stored($e,null)===0&&integration_admin_stored($e,$r)===1);
ia_deny(fn()=>integration_admin_stored($e,array_replace($r,['db_name'=>'outro'])));
echo "OK: administração geral, confirmação, senha, estado anterior e identidade do piloto.\n";

$b=['id'=>3,'slug'=>'bacuri','db_name'=>'bacuridi_rede_demo_a','ativo'=>1];
ia_ok(integration_admin_payload($b,$u,array_replace($g,['confirmacao'=>'bacuri']))===['enable'=>true,'expected'=>0]);
ia_deny(fn()=>integration_admin_payload($b,$u,$g));
echo "OK: confirmação administrativa individual da Bacuri.\n";
