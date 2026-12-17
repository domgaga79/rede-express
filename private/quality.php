<?php
declare(strict_types=1);
function quality_norm(string $s):string {
    $s=mb_strtoupper(trim($s),'UTF-8');
    $s=strtr($s,['Á'=>'A','À'=>'A','Â'=>'A','Ã'=>'A','Ä'=>'A','É'=>'E','È'=>'E','Ê'=>'E','Ë'=>'E','Í'=>'I','Ì'=>'I','Î'=>'I','Ï'=>'I','Ó'=>'O','Ò'=>'O','Ô'=>'O','Õ'=>'O','Ö'=>'O','Ú'=>'U','Ù'=>'U','Û'=>'U','Ü'=>'U','Ç'=>'C','Ñ'=>'N']);
    return trim(preg_replace('/[^\p{L}\p{N}]+/u',' ',$s)??'');
}
function quality_generic(string $name):bool {
    return in_array($name,['','NOVO CLIENTE','CLIENTE','ADMINISTRACAO','ADMINISTRADOR','INTERNET','NAO INFORMADO','SEM NOME'],true)||str_starts_with($name,'CLIENTE LEGADO ');
}
function quality_phone(string $s):string {
    $s=preg_replace('/\D/','',$s)??'';
    if(in_array(strlen($s),[12,13],true)&&str_starts_with($s,'55'))$s=substr($s,2);
    return in_array(strlen($s),[10,11],true)&&count(array_unique(str_split($s)))>1?$s:'';
}
function quality_prepare(array $r):array {
    $r['norm']=quality_norm($r['nome']);
    $r['addr']=quality_norm($r['endereco']);
    $r['phone']=quality_phone($r['telefone']);
    $email=mb_strtolower(trim($r['email']),'UTF-8');
    $r['mail']=filter_var($email,FILTER_VALIDATE_EMAIL)?$email:'';
    $r['generic']=quality_generic($r['norm']);
    return $r;
}
function quality_match(array $a,array $b):array {
    if($a['generic']||$b['generic'])return ['score'=>0,'reasons'=>[]];
    $score=0;$why=[];
    if($a['mail']!==''&&$a['mail']===$b['mail']){$score+=60;$why[]='E-mail igual';}
    if($a['phone']!==''&&$a['phone']===$b['phone']){$score+=60;$why[]='Telefone igual';}
    if($a['norm']!==''&&$a['norm']===$b['norm']){$score+=40;$why[]='Nome igual';}
    elseif(strlen($a['norm'])>=8&&strlen($b['norm'])>=8&&str_contains($a['norm'],' ')&&str_contains($b['norm'],' ')&&abs(strlen($a['norm'])-strlen($b['norm']))<=2&&levenshtein($a['norm'],$b['norm'])<=2){$score+=25;$why[]='Nome semelhante';}
    if($a['addr']!==''&&$a['addr']===$b['addr']){$score+=20;$why[]='Endereço igual';}
    return ['score'=>$score,'reasons'=>$why];
}
function quality_candidates(array $rows):array {
    $rows=array_map('quality_prepare',$rows);
    $pairs=[];$generic=[];$seen=[];$total=0;
    // Bound interactive output and work. Compare within first-letter blocks, plus exact contacts.
    $blocks=[];
    foreach($rows as $i=>$r){
        if($r['generic']){$generic[]=$r;continue;}
        $keys=['n:'.mb_substr($r['norm'],0,1)];
        if($r['mail']!=='')$keys[]='e:'.$r['mail'];
        if($r['phone']!=='')$keys[]='t:'.$r['phone'];
        foreach($keys as $k)$blocks[$k][]=$i;
    }
    foreach($blocks as $ids){
        $n=count($ids);
        for($i=0;$i<$n;$i++)for($j=$i+1;$j<$n;$j++){
            $a=$rows[$ids[$i]];$b=$rows[$ids[$j]];
            $key=$a['id'].':'.$b['id'];
            if(isset($seen[$key]))continue;
            $seen[$key]=true;
            $m=quality_match($a,$b);
            if($m['score']<40)continue;
            $total++;
            $pairs[]=['a'=>$a,'b'=>$b]+$m;
        }
    }
    usort($pairs,fn($a,$b)=>($b['score']<=>$a['score'])?:($a['a']['id']<=>$b['a']['id'])?:($a['b']['id']<=>$b['b']['id']));
    return ['pairs'=>$pairs,'generic'=>$generic,'total'=>$total];
}
function quality_card(array $r):void {
    echo '<div class="quality-person"><h3>'.h($r['nome']).' <small>#'.(int)$r['id'].'</small></h3><p>'.h($r['endereco']).'<br>Telefone: '.h($r['telefone']?:'Não informado').'<br>E-mail: '.h($r['email']?:'Não informado').'</p><small>'.(int)$r['quotes'].' orçamento(s) · '.(int)$r['props'].' imóvel(is)</small><div class="actions"><a href="?p=clientes&id='.(int)$r['id'].'">Editar</a><a href="?p=cliente-historico&id='.(int)$r['id'].'">Histórico</a></div></div>';
}
function quality_page(PDO $d,array $g):void {
    $stats=one($d,"SELECT COUNT(*) AS n,COALESCE(SUM(TRIM(telefone)<>''),0) AS phones,COALESCE(SUM(TRIM(email)<>''),0) AS emails,COALESCE(SUM(TRIM(endereco)<>''),0) AS addresses FROM clientes");
    echo '<div class="grid">';metric('Clientes',(string)$stats['n']);metric('Com telefone',(string)$stats['phones']);metric('Com e-mail',(string)$stats['emails']);metric('Com endereço',(string)$stats['addresses']);echo '</div>';
    echo '<div class="panel"><h2>Revisão de cadastros</h2><p class="muted">Sugestões, não confirmações de identidade. Nenhum registro é alterado nesta tela.</p><a href="?p=clientes">Voltar aos clientes</a></div>';
    if((int)$stats['n']>2000){echo '<div class="panel">O diagnóstico interativo está limitado a 2.000 clientes. Use a pesquisa de clientes para revisão individual.</div>';return;}
    $rs=rows($d,'SELECT c.*, (SELECT COUNT(*) FROM orcamentos o WHERE o.cliente_id=c.id) AS quotes,(SELECT COUNT(*) FROM imoveis i WHERE i.cliente_id=c.id) AS props FROM clientes c ORDER BY c.id LIMIT 2001');
    if(count($rs)>2000){echo '<div class="panel">Limite de diagnóstico excedido.</div>';return;}
    $result=quality_candidates($rs);
    $mode=($g['mode']??'')==='generic'?'generic':'pairs';
    echo '<div class="panel"><div class="actions"><a class="btn'.($mode==='pairs'?'':' secondary').'" href="?p=qualidade">Possíveis duplicidades ('.$result['total'].')</a><a class="btn'.($mode==='generic'?'':' secondary').'" href="?p=qualidade&amp;mode=generic">Identificações genéricas ('.count($result['generic']).')</a></div><p class="muted">Nomes genéricos ficam separados. Endereço igual sozinho não gera candidato. Nomes semelhantes são comparados dentro da mesma inicial; sem garantia de encontrar todas as duplicidades.</p>';
    $items=$result[$mode==='generic'?'generic':'pairs'];$pg=list_paging(count($items),$g['pg']??1,25);
    foreach(array_slice($items,$pg['offset'],$pg['size']) as $item){
        if($mode==='generic'){quality_card($item);continue;}
        echo '<section class="quality-pair"><div class="actions"><b>'.(int)$item['score'].' pontos</b><span class="muted">'.h(implode(' · ',$item['reasons'])).'</span></div><div class="quality-compare">';quality_card($item['a']);quality_card($item['b']);echo '</div><a class="btn secondary" href="?p=revisar-unificacao&amp;a='.(int)$item['a']['id'].'&amp;b='.(int)$item['b']['id'].'">Revisar unificação</a></section>';
    }
    if(!$items)echo '<p>Nenhum candidato encontrado.</p>';
    list_nav(['paging'=>$pg,'state'=>['p'=>'qualidade','mode'=>$mode]]);echo '</div>';
}
