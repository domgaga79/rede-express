<?php
declare(strict_types=1);
function list_text(mixed $v):string {return is_string($v)?mb_substr(trim($v),0,150):'';}
function list_date(mixed $v):string {
    if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v))return '';
    return checkdate((int)substr($v,5,2),(int)substr($v,8,2),(int)substr($v,0,4))?$v:'';
}
function list_like(string $v):string {return '%'.strtr($v,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';}
function list_paging(int $total,mixed $page,mixed $size):array {
    $size=is_scalar($size)&&(in_array((int)$size,[25,50,100],true))?(int)$size:25;
    $pages=max(1,(int)ceil($total/$size));
    $page=is_scalar($page)?max(1,min($pages,(int)$page)):1;
    return ['page'=>$page,'size'=>$size,'pages'=>$pages,'offset'=>($page-1)*$size,'total'=>$total];
}
function list_spec(string $kind,array $g):array {
    $search=list_text($g['q']??null);$where=[];$params=[];$state=['p'=>$kind,'q'=>$search];
    $sort=is_string($g['sort']??null)?$g['sort']:'';
    if($kind==='orcamentos'){
        $from='orcamentos o JOIN clientes c ON c.id=o.cliente_id';
        $select='o.id,o.cliente_id,o.titulo,o.area,o.total,o.status,o.criado,c.nome AS cliente';
        $orders=['recentes'=>'o.criado DESC,o.id DESC','antigos'=>'o.criado ASC,o.id ASC','cliente'=>'c.nome ASC,o.id DESC','valor'=>'o.total DESC,o.id DESC'];
        if($search!==''){$where[]="(o.titulo LIKE ? ESCAPE '!' OR c.nome LIKE ? ESCAPE '!' OR CAST(o.id AS CHAR) LIKE ? ESCAPE '!')";$params=array_fill(0,3,list_like(ltrim($search,'#')));}
        $status=list_text($g['status']??null);
        if(in_array($status,['Rascunho','Enviado','Negociação','Aprovado','Recusado','Concluído'],true)){$where[]='o.status=?';$params[]=$status;$state['status']=$status;}
        $start=list_date($g['inicio']??null);$end=list_date($g['fim']??null);
        if($start!==''){$where[]='o.criado>=?';$params[]=$start.' 00:00:00';$state['inicio']=$start;}
        if($end!==''){$where[]='o.criado<=?';$params[]=$end.' 23:59:59';$state['fim']=$end;}
        $default='recentes';
    }elseif($kind==='clientes'){
        $from='clientes c';$select='c.*';
        $orders=['nome'=>'c.nome ASC,c.id ASC','recentes'=>'c.id DESC','antigos'=>'c.id ASC'];$default='nome';
        if($search!==''){$where[]="(c.nome LIKE ? ESCAPE '!' OR c.telefone LIKE ? ESCAPE '!' OR c.email LIKE ? ESCAPE '!' OR c.endereco LIKE ? ESCAPE '!')";$params=array_fill(0,4,list_like($search));}
    }elseif($kind==='imoveis'){
        $from='imoveis i JOIN clientes c ON c.id=i.cliente_id';$select='i.*';
        $orders=['nome'=>'i.nome ASC,i.id ASC','recentes'=>'i.id DESC','antigos'=>'i.id ASC'];$default='nome';
        if($search!==''){$where[]="(i.nome LIKE ? ESCAPE '!' OR c.nome LIKE ? ESCAPE '!' OR i.endereco LIKE ? ESCAPE '!')";$params=array_fill(0,3,list_like($search));}
    }else throw new InvalidArgumentException('Listagem inválida');
    if(!isset($orders[$sort]))$sort=$default;
    $state['sort']=$sort;
    return ['from'=>$from,'select'=>$select,'where'=>$where?' WHERE '.implode(' AND ',$where):'','params'=>$params,'order'=>$orders[$sort],'state'=>$state];
}
function list_load(PDO $d,string $kind,array $g):array {
    $s=list_spec($kind,$g);
    $total=(int)one($d,'SELECT COUNT(*) AS n FROM '.$s['from'].$s['where'],$s['params'])['n'];
    $p=list_paging($total,$g['pg']??1,$g['per']??25);
    $rs=rows($d,'SELECT '.$s['select'].' FROM '.$s['from'].$s['where'].' ORDER BY '.$s['order'].' LIMIT '.$p['size'].' OFFSET '.$p['offset'],$s['params']);
    return ['rows'=>$rs,'paging'=>$p,'state'=>$s['state']];
}
function list_url(array $state):string{return '?'.h(http_build_query($state));}
function list_controls(array $result):void{
    $s=$result['state'];$p=$result['paging'];$kind=$s['p'];
    echo '<form method="get" class="list-controls"><input type="hidden" name="p" value="'.h($kind).'"><label>Pesquisar<input type="search" name="q" maxlength="150" value="'.h($s['q']).'" placeholder="Nome, cliente ou referência"></label>';
    if($kind==='orcamentos'){
        $st=['Rascunho','Enviado','Negociação','Aprovado','Recusado','Concluído'];
        echo '<label>Situação<select name="status"><option value="">Todas</option>';
        foreach($st as $v)echo '<option'.(($s['status']??'')===$v?' selected':'').' value="'.h($v).'">'.h($v).'</option>';
        echo '</select></label>';
        field('inicio','De',$s['inicio']??'','date');field('fim','Até',$s['fim']??'','date');
    }
    $sorts=$kind==='orcamentos'?['recentes'=>'Mais recentes','antigos'=>'Mais antigos','cliente'=>'Cliente A–Z','valor'=>'Maior valor']:['nome'=>'Nome A–Z','recentes'=>'Mais recentes','antigos'=>'Mais antigos'];
    echo '<label>Ordenar<select name="sort">';
    foreach($sorts as $k=>$v)echo '<option value="'.h($k).'"'.($s['sort']===$k?' selected':'').'>'.h($v).'</option>';
    echo '</select></label><label>Por página<select name="per">';
    foreach([25,50,100] as $n)echo '<option'.($p['size']===$n?' selected':'').'>'.$n.'</option>';
    echo '</select></label><div class="actions"><button>Buscar</button><a class="btn secondary" href="?p='.h($kind).'">Limpar</a></div></form>';
}
function list_nav(array $result):void {
    $p=$result['paging'];$s=$result['state'];$s['per']=$p['size'];
    $first=$p['total']?$p['offset']+1:0;$last=min($p['total'],$p['offset']+$p['size']);
    echo '<nav class="list-pagination" aria-label="Paginação"><small>'.$first.'–'.$last.' de '.$p['total'].' registros · Página '.$p['page'].' de '.$p['pages'].'</small><div class="actions">';
    if($p['page']>1)echo '<a class="btn secondary" href="'.list_url($s+['pg'=>1]).'">Primeira</a><a class="btn secondary" href="'.list_url($s+['pg'=>$p['page']-1]).'">Anterior</a>';
    if($p['page']<$p['pages'])echo '<a class="btn secondary" href="'.list_url($s+['pg'=>$p['page']+1]).'">Próxima</a><a class="btn secondary" href="'.list_url($s+['pg'=>$p['pages']]).'">Última</a>';
    echo '</div></nav>';
}
function client_history(PDO $d,int $id,array $g):void {
    $c=one($d,'SELECT * FROM clientes WHERE id=?',[$id]);
    if(!$c){http_response_code(404);echo '<p>Cliente inexistente neste ambiente.</p>';return;}
    echo '<div class="panel"><h2>'.h($c['nome']).'</h2><p>'.h($c['telefone']).' · '.h($c['email']).'<br>'.h($c['endereco']).'</p><div class="actions"><a class="btn secondary" href="?p=clientes&id='.$id.'">Editar cliente</a><a href="?p=clientes">Voltar aos clientes</a></div></div>';
    $stats=one($d,'SELECT COUNT(*) AS n,COALESCE(SUM(total),0) AS total FROM orcamentos WHERE cliente_id=?',[$id]);
    $props=one($d,'SELECT COUNT(*) AS n FROM imoveis WHERE cliente_id=?',[$id]);
    echo '<div class="grid">';metric('Orçamentos',(string)$stats['n']);metric('Valor orçado',money($stats['total']),'Não representa receita');metric('Imóveis',(string)$props['n']);echo '</div>';
    $pg=list_paging((int)$stats['n'],$g['pg']??1,25);
    $quotes=rows($d,'SELECT o.id,o.cliente_id,o.titulo,o.area,o.total,o.status,o.criado,c.nome AS cliente FROM orcamentos o JOIN clientes c ON c.id=o.cliente_id WHERE o.cliente_id=? ORDER BY o.criado DESC,o.id DESC LIMIT '.$pg['size'].' OFFSET '.$pg['offset'],[$id]);
    echo '<div class="panel"><h2>Histórico de orçamentos</h2>';qtable($quotes);list_nav(['paging'=>$pg,'state'=>['p'=>'cliente-historico','id'=>$id]]);echo '</div>';
    $pg2=list_paging((int)$props['n'],$g['ipg']??1,25);
    echo '<div class="panel"><h2>Imóveis vinculados</h2><div class="table"><table><tr><th>Imóvel</th><th>Endereço</th><th>Ações</th></tr>';
    foreach(rows($d,'SELECT id,nome,endereco FROM imoveis WHERE cliente_id=? ORDER BY nome,id LIMIT '.$pg2['size'].' OFFSET '.$pg2['offset'],[$id]) as $r)echo '<tr><td>'.h($r['nome']).'</td><td>'.h($r['endereco']).'</td><td><a href="?p=imoveis&id='.$r['id'].'">Editar</a></td></tr>';
    echo '</table></div><div class="list-pagination"><small>Página '.$pg2['page'].' de '.$pg2['pages'].'</small><div class="actions">';
    foreach(['Anterior'=>$pg2['page']-1,'Próxima'=>$pg2['page']+1] as $label=>$n)if($n>=1&&$n<=$pg2['pages'])echo '<a class="btn secondary" href="'.list_url(['p'=>'cliente-historico','id'=>$id,'pg'=>$pg['page'],'ipg'=>$n]).'">'.h($label).'</a>';
    echo '</div></div></div>';
}

/* Data registrada: a importação mantém a data_cadastro original em criado. */
function quote_list_date(mixed $value):string {
    if(!is_string($value)||!preg_match('/^\d{4}-\d{2}-\d{2}(?:[ T]\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?)?$/D',$value))return '—';
    $date=list_date(substr($value,0,10));
    return $date===''?'—':substr($date,8,2).'/'.substr($date,5,2).'/'.substr($date,0,4);
}
function quote_list_table(array $rs):void{
    echo '<div class="table quote-list"><table><thead><tr><th>Orçamento</th><th>Cliente</th><th class="quote-date">Medição / cadastro</th><th class="quote-number">Área</th><th class="quote-number">Valor à vista</th><th>Situação</th><th>Ações</th></tr></thead><tbody>';
    foreach($rs as $r){
        $id=(int)$r['id'];
        $status=array_search($r['status'],['Rascunho','Enviado','Negociação','Aprovado','Recusado','Concluído'],true);
        $date=quote_list_date($r['criado']??null);
        echo '<tr><td class="quote-name"><a href="?p=orcamento&amp;id='.$id.'">#'.$id.' · '.h($r['titulo']).'</a></td><td class="quote-customer">'.h($r['cliente']).'</td><td class="quote-date">'.h($date).'</td><td class="quote-number">'.number_format((float)$r['area'],2,',','.').'&nbsp;m²</td><td class="quote-number">'.h(str_replace(' ', "\u{00A0}", money($r['total']))).'</td><td><span class="tag quote-status status-'.($status===false?'unknown':$status).'">'.h($r['status']).'</span></td><td><div class="quote-actions"><a class="btn quote-edit" href="?p=orcamento&amp;id='.$id.'">Editar</a><a class="btn" href="?p=proposta&amp;id='.$id.'">Ver proposta</a></div></td></tr>';
    }
    echo '</tbody></table></div>';
    if(!$rs)echo '<p class="muted">Nenhum orçamento cadastrado.</p>';
    else echo '<p class="muted quote-date-note">Data registrada no orçamento (cadastro original nos importados); não há data de medição separada.</p>';
}
