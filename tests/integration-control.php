<?php
declare(strict_types=1);
require __DIR__.'/../private/integration-control.php';
function ic_ok(bool $ok):void{if(!$ok)throw new RuntimeException('Falha no controle RC8.1.');}
$e=['id'=>2,'slug'=>'demo-segura','db_name'=>'bacuridi_rede_demo_b','ativo'=>1];
$r=['empresa_id'=>2,'slug'=>'demo-segura','db_name'=>'bacuridi_rede_demo_b','habilitada'=>1];
$u=['empresa_id'=>2,'perfil'=>'gestor'];
ic_ok(integration_policy($e,$r));
foreach([null,array_replace($r,['habilitada'=>0]),array_replace($r,['empresa_id'=>3]),array_replace($r,['slug'=>'bacuri']),array_replace($r,['db_name'=>'outro'])] as $v)ic_ok(!integration_policy($e,$v));
foreach([array_replace($e,['ativo'=>0]),array_replace($e,['slug'=>'redeecia']),array_replace($e,['db_name'=>'bacuridi_rede_cliente01'])] as $v)ic_ok(!integration_policy($v,$r));
ic_ok(!integration_authorized($e,$u));
$e['integracoes_enabled']=true;ic_ok(integration_authorized($e,$u));
foreach([['perfil'=>'operador','empresa_id'=>2],['perfil'=>'gestor','empresa_id'=>3],['perfil'=>'super','empresa_id'=>2]] as $v)ic_ok(!integration_authorized($e,$v));
ic_ok(!integration_authorized(array_replace($e,['integracoes_enabled'=>false]),$u));
echo "OK: controle administrativo explícito, identidade, perfil, escopo fechado e bloqueio por padrão.\n";

$b=['id'=>3,'slug'=>'bacuri','db_name'=>'bacuridi_rede_demo_a','ativo'=>1];
$br=['empresa_id'=>3,'slug'=>'bacuri','db_name'=>'bacuridi_rede_demo_a','habilitada'=>1];
ic_ok(integration_scope($b)&&!integration_policy($b,null)&&integration_policy($b,$br));
ic_ok(!integration_policy($b,$r)&&!integration_policy($e,$br));
ic_ok(!integration_scope(array_replace($b,['db_name'=>'bacuridi_rede_demo_b'])));
$b['integracoes_enabled']=true;ic_ok(integration_authorized($b,['empresa_id'=>3,'perfil'=>'gestor']));
ic_ok(!integration_authorized($b,['empresa_id'=>2,'perfil'=>'gestor']));
echo "OK: liberação Bacuri individual, bloqueio por padrão e isolamento entre empresas.\n";
