<?php
declare(strict_types=1);
require __DIR__.'/../private/merge-pilot.php';
$e=['id'=>3,'slug'=>'redeecia','db_name'=>'test_db'];
$u=['perfil'=>'gestor','empresa_id'=>3];
if(merge_marker($e)===null||merge_marker($e)===merge_marker(array_replace($e,['db_name'=>'other_db'])))throw new RuntimeException('Identidade do ambiente inválida.');
if(merge_marker(array_replace($e,['slug'=>'../x']))!==null)throw new RuntimeException('Slug inválido aceito.');
if(merge_authorized($e,$u))throw new RuntimeException('Habilitação por padrão indevida.');
if(merge_authorized($e,['perfil'=>'operador','empresa_id'=>3])||merge_authorized($e,['perfil'=>'gestor','empresa_id'=>2]))throw new RuntimeException('Permissão indevida.');
// Test positive and negative cases with a synthetic unique marker; never enable a real tenant.
$t=['id'=>2147483647,'slug'=>'teste-'.bin2hex(random_bytes(6)),'db_name'=>'synthetic_test'];
$marker=merge_marker($t);
try{
    if(!touch($marker))throw new RuntimeException('Não foi possível criar marcador sintético.');
    if(!merge_authorized($t,['perfil'=>'gestor','empresa_id'=>$t['id']]))throw new RuntimeException('Gestor autorizado bloqueado.');
    foreach([['perfil'=>'operador','empresa_id'=>$t['id']],['perfil'=>'gestor','empresa_id'=>1],['perfil'=>'super','empresa_id'=>$t['id']]] as $x)if(merge_authorized($t,$x))throw new RuntimeException('Perfil ou empresa incorreta autorizada.');
}finally{if(is_file($marker))unlink($marker);}
echo "OK: habilitação por empresa, perfil e isolamento de identidade.\n";
