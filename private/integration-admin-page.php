<?php
declare(strict_types=1);
require_once __DIR__.'/integration-control.php';

function integration_super(array $u):bool{
    return (int)($u['id']??0)>0&&($u['perfil']??null)==='super'&&array_key_exists('empresa_id',$u)&&$u['empresa_id']===null&&!empty($u['ativo']);
}
function integration_admin_payload(array $e,array $u,array $g):array{
    if(!integration_super($u)||!integration_scope($e))throw new InvalidArgumentException('Operação administrativa não permitida.');
    $action=$g['acao']??null;$expected=$g['estado_anterior']??null;
    if(!in_array($action,['enable','disable'],true)||!in_array($expected,['0','1'],true)||($action==='enable')===($expected==='1'))throw new InvalidArgumentException('Estado ou ação inválida. Atualize a página.');
    if(($g['confirmacao']??null)!==$e['slug'])throw new InvalidArgumentException('Digite o identificador da empresa para confirmar.');
    $password=$g['senha_atual']??null;
    if(!is_string($password)||strlen($password)>72||!password_verify($password,(string)($u['senha']??'')))throw new InvalidArgumentException('Senha administrativa inválida.');
    return ['enable'=>$action==='enable','expected'=>(int)$expected];
}
function integration_admin_stored(array $e,?array $r):int{
    if($r===null)return 0;
    if((int)$r['empresa_id']!==(int)$e['id']||$r['slug']!==$e['slug']||$r['db_name']!==$e['db_name']||!in_array((int)$r['habilitada'],[0,1],true))throw new InvalidArgumentException('Identidade de controle divergente; revisão administrativa necessária.');
    return (int)$r['habilitada'];
}
function integration_admin_apply(PDO $db,array $u,int $id,array $g):void{
    if(!integration_super($u))throw new InvalidArgumentException('Operação administrativa não permitida.');
    $e=one($db,'SELECT * FROM empresas WHERE id=?',[$id]);
    if(!integration_scope($e)||$e['db_name']===config()['database'])throw new InvalidArgumentException('Empresa fora do escopo de liberação controlada.');
    $p=integration_admin_payload($e,$u,$g);
    $d=tenant($e);$key=tenant_write_lock($d,5);
    try{
        $current=integration_control_state($db,$e);
        if(integration_admin_stored($e,$current)!==$p['expected'])throw new InvalidArgumentException('Estado alterado por outro operador. Atualize a página.');
        $ready=$p['enable']?integration_ready($d,$e):false;
        if(!integration_set($db,$e,$p['enable'],$ready,'WEB super #'.(int)$u['id']))throw new InvalidArgumentException('Estado já alterado. Atualize a página.');
    }finally{tenant_write_unlock($d,$key);}
}
function integration_admin_page(PDO $db,array $u,int $id):void{
    if(!integration_super($u)){http_response_code(404);return;}
    try{
        $companies=rows($db,'SELECT id,nome,slug,db_name,ativo FROM empresas ORDER BY nome,id');
        $history=rows($db,'SELECT id,slug,anterior,nova,operador,criado FROM empresa_integracoes_auditoria ORDER BY id DESC LIMIT 50');
        $data=[];$target=null;
        foreach($companies as $e){
            $scope=integration_scope($e);$r=$scope?integration_control_state($db,$e):null;
            $stored=$scope?integration_admin_stored($e,$r):0;$effective=integration_policy($e,$r);
            $item=['empresa'=>$e,'scope'=>$scope,'stored'=>$stored,'effective'=>$effective];$data[]=$item;
            if((int)$e['id']===$id)$target=$item;
        }
    }catch(Throwable $ex){error_log('Controle administrativo indisponível.');notice('Controle central indisponível. Execute a preparação administrativa no terminal.',true);return;}
    $enabled=count(array_filter($data,fn($x)=>$x['effective']));
    echo '<div class="grid report-metrics">';metric('Empresas',(string)count($data));metric('Integrações habilitadas',(string)$enabled);metric('Integrações bloqueadas',(string)(count($data)-$enabled));echo '</div>';
    echo '<div class="panel"><h2>Integrações por empresa</h2><p class="muted">A demonstração e a Bacuri Digital podem ser habilitadas individualmente mediante confirmação. A Rede&Cia permanece bloqueada.</p><div class="table"><table><tr><th>Empresa</th><th>Conta</th><th>Escopo</th><th>Integrações</th><th>Ação</th></tr>';
    foreach($data as $item){
        $e=$item['empresa'];$status=$item['effective']?'Habilitadas':($item['stored']?'Bloqueadas pela conta':'Desabilitadas');
        echo '<tr><td>'.h($e['nome']).' <small>('.h($e['slug']).')</small></td><td>'.($e['ativo']?'Ativa':'Bloqueada').'</td><td>'.h(integration_scope_label($e)).'</td><td><span class="tag">'.h($status).'</span></td><td>'.($item['scope']?'<a href="?p=integracoes-admin&amp;id='.(int)$e['id'].'">Gerenciar</a>':'Bloqueado').'</td></tr>';
    }
    echo '</table></div></div>';
    if($id){
        if(!$target){http_response_code(404);notice('Empresa inexistente.',true);}
        elseif(!$target['scope']){http_response_code(404);notice('Empresa fora do piloto.',true);}
        else{
            $e=$target['empresa'];$ready=false;
            try{$full=one($db,'SELECT * FROM empresas WHERE id=?',[$e['id']]);if(integration_scope($full))$ready=integration_ready(tenant($full),$full);}catch(Throwable $ex){error_log('Não foi possível verificar tabelas piloto.');}
            $enable=$target['stored']===0;$allowed=!$enable||($ready&&!empty($e['ativo']));
            echo '<div class="panel"><h2>'.h($e['nome']).'</h2><p>Estrutura de integração: '.($ready?'Preparadas':'Indisponíveis ou incompletas').'</p><p class="muted">A desativação bloqueia os novos fluxos integrados, sem remover dados, proteções ou o acesso manual ao pós-venda.</p>';
            if($allowed){
                echo '<form method="post" action="?p=integracoes-admin&amp;id='.(int)$e['id'].'">'.csrf().'<input type="hidden" name="acao" value="'.($enable?'enable':'disable').'"><input type="hidden" name="estado_anterior" value="'.$target['stored'].'"><div class="fields">';
                field('confirmacao','Digite '.(string)$e['slug'],'','text',true);field('senha_atual','Sua senha administrativa','','password',true);
                echo '</div><div class="actions"><button class="'.($enable?'':'secondary').'">'.($enable?'Habilitar integrações':'Desabilitar integrações').'</button><a href="?p=integracoes-admin">Cancelar</a></div></form>';
            }else notice('Não é possível habilitar: conta bloqueada ou tabelas não preparadas.',true);
            echo '</div>';
        }
    }
    echo '<div class="panel"><h2>Histórico administrativo</h2><p class="muted">Últimas 50 mudanças efetivas. Tentativas rejeitadas não modificam este histórico.</p><div class="table"><table><tr><th>Data</th><th>Empresa</th><th>Anterior</th><th>Novo</th><th>Operador</th></tr>';
    foreach($history as $r)echo '<tr><td>'.h($r['criado']).'</td><td>'.h($r['slug']).'</td><td>'.($r['anterior']?'Habilitada':'Desabilitada').'</td><td>'.($r['nova']?'Habilitada':'Desabilitada').'</td><td>'.h($r['operador']).'</td></tr>';
    echo '</table></div>';if(!$history)echo '<p>Nenhuma mudança registrada.</p>';echo '</div>';
}
