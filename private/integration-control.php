<?php
declare(strict_types=1);

// RC8.1: a chave administrativa não amplia o perímetro homologado.
function integration_scope(?array $e):bool{
    return $e!==null&&(int)($e['id']??0)>0&&($e['slug']??null)==='demo-segura'&&($e['db_name']??null)==='bacuridi_rede_demo_b';
}
function integration_policy(?array $e,?array $state):bool{
    return integration_scope($e)&&!empty($e['ativo'])&&$state!==null&&(int)($state['empresa_id']??0)===(int)$e['id']&&($state['slug']??null)===$e['slug']&&($state['db_name']??null)===$e['db_name']&&(int)($state['habilitada']??0)===1;
}
function integration_control_state(PDO $db,array $e):?array{
    if(!integration_scope($e))return null;
    return one($db,'SELECT * FROM empresa_integracoes WHERE empresa_id=?',[$e['id']]);
}
function integration_enrich(PDO $db,array $e):array{
    $e['integracoes_enabled']=false;
    if(!integration_scope($e))return $e;
    try{$e['integracoes_enabled']=integration_policy($e,integration_control_state($db,$e));}
    catch(PDOException $ex){error_log('Controle de integrações indisponível: piloto bloqueado.');}
    return $e;
}
function integration_authorized(?array $e,array $u):bool{
    return integration_scope($e)&&!empty($e['ativo'])&&($e['integracoes_enabled']??false)===true&&($u['perfil']??null)==='gestor'&&(int)($u['empresa_id']??0)===(int)$e['id'];
}
function integration_missing(PDO $d):array{
    $required=['instalacao_consumos','instalacao_consumo_itens','orcamento_recebiveis','orcamento_recebivel_parcelas','instalacao_garantias'];
    $existing=array_column(rows($d,'SELECT TABLE_NAME AS nome FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()'),'nome');
    return array_values(array_diff($required,$existing));
}
// Chamador CLI mantém trava no tenant. Estado e auditoria no banco central são atômicos.
function integration_set(PDO $db,array $e,bool $enable,bool $ready,string $actor):bool{
    if(!integration_scope($e))throw new InvalidArgumentException('RC8.1 permite alteração somente na demonstração homologada.');
    if($enable&&(!$ready||empty($e['ativo'])))throw new InvalidArgumentException('Empresa inativa ou tabelas piloto não preparadas.');
    if($actor===''||strlen($actor)>100)throw new InvalidArgumentException('Operador administrativo inválido.');
    $db->beginTransaction();
    try{
        $current=one($db,'SELECT id,slug,db_name,ativo FROM empresas WHERE id=? FOR UPDATE',[$e['id']]);
        if(!integration_scope($current)||($enable&&empty($current['ativo'])))throw new InvalidArgumentException('Identidade da empresa alterada ou inativa.');
        $r=one($db,'SELECT * FROM empresa_integracoes WHERE empresa_id=? FOR UPDATE',[$e['id']]);
        if($r&&($r['slug']!==$current['slug']||$r['db_name']!==$current['db_name']))throw new InvalidArgumentException('Identidade de controle divergente; revisão administrativa necessária.');
        $before=(int)($r['habilitada']??0);$after=$enable?1:0;
        if($before===$after){$db->commit();return false;}
        if($r)q($db,'UPDATE empresa_integracoes SET habilitada=? WHERE empresa_id=?',[$after,$e['id']]);
        else q($db,'INSERT INTO empresa_integracoes(empresa_id,slug,db_name,habilitada) VALUES(?,?,?,?)',[$e['id'],$current['slug'],$current['db_name'],$after]);
        q($db,'INSERT INTO empresa_integracoes_auditoria(empresa_id,slug,db_name,anterior,nova,operador) VALUES(?,?,?,?,?,?)',[$e['id'],$current['slug'],$current['db_name'],$before,$after,$actor]);
        $db->commit();return true;
    }catch(Throwable $ex){if($db->inTransaction())$db->rollBack();throw $ex;}
}
