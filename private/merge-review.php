<?php
declare(strict_types=1);
// Review only. No database writes are permitted by this controller.
function merge_review_id(mixed $v):int {
    return is_string($v)&&preg_match('/^[1-9][0-9]{0,9}$/D',$v)&&(float)$v<=2147483647?(int)$v:0;
}
function merge_review_page(PDO $d,array $g):void {
    $a=merge_review_id($g['a']??null);$b=merge_review_id($g['b']??null);
    echo '<div class="panel"><a href="?p=qualidade">← Voltar à qualidade dos cadastros</a><h2>Revisar possível unificação</h2><p class="muted">Prévia somente leitura. A unificação definitiva permanece indisponível até a homologação de concorrência.</p>';
    if(!$a||!$b||$a===$b){echo '<p>Selecione dois clientes diferentes.</p></div>';return;}
    $rs=rows($d,'SELECT c.*, (SELECT COUNT(*) FROM orcamentos o WHERE o.cliente_id=c.id) AS quotes,(SELECT COUNT(*) FROM imoveis i WHERE i.cliente_id=c.id) AS props FROM clientes c WHERE c.id IN (?,?)',[$a,$b]);
    $map=array_column($rs,null,'id');
    if(!isset($map[$a],$map[$b])){http_response_code(404);echo '<p>Cadastro inexistente neste ambiente.</p></div>';return;}
    $primary=merge_review_id($g['principal']??null);
    if(!in_array($primary,[$a,$b],true))$primary=$a;
    $secondary=$primary===$a?$b:$a;
    echo '<form method="get"><input type="hidden" name="p" value="revisar-unificacao"><input type="hidden" name="a" value="'.$a.'"><input type="hidden" name="b" value="'.$b.'"><div class="quality-compare">';
    foreach([$a,$b] as $id){
        echo '<div><label><input style="width:auto;min-height:0;display:inline" type="radio" name="principal" value="'.$id.'"'.($primary===$id?' checked':'').'> Manter cadastro #'.$id.'</label>';
        quality_card($map[$id]);echo '</div>';
    }
    echo '</div><button>Atualizar prévia</button></form></div>';
    echo '<div class="panel"><h2>Resultado previsto</h2><p><b>Cadastro principal: #'.$primary.' · '.h($map[$primary]['nome']).'</b><br>Secundário: #'.$secondary.' · '.h($map[$secondary]['nome']).'</p><div class="grid">';
    metric('Orçamentos',(string)((int)$map[$a]['quotes']+(int)$map[$b]['quotes']));
    metric('Imóveis',(string)((int)$map[$a]['props']+(int)$map[$b]['props']));
    echo '</div><div class="table"><table><thead><tr><th>Campo</th><th>Preservado</th><th>Arquivado na auditoria</th></tr></thead><tbody>';
    foreach(['nome'=>'Nome','telefone'=>'Telefone','email'=>'E-mail','endereco'=>'Endereço'] as $key=>$label)echo '<tr><th>'.h($label).'</th><td>'.h($map[$primary][$key]).'</td><td>'.h($map[$secondary][$key]).'</td></tr>';
    echo '</tbody></table></div><p class="muted">Confira os históricos dos dois clientes. Nenhum cadastro foi modificado.</p><button disabled aria-disabled="true">Unificação ainda não liberada</button></div>';
}
