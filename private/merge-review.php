<?php
declare(strict_types=1);
// Review only. No database writes are permitted by this controller.
function merge_review_id(mixed $v):int {
    return is_string($v)&&preg_match('/^[1-9][0-9]{0,9}$/D',$v)&&(float)$v<=2147483647?(int)$v:0;
}
function merge_review_page(PDO $d,array $g,array $e=[]):void {
    $a=merge_review_id($g['a']??null);$b=merge_review_id($g['b']??null);
    echo '<div class="panel"><a href="?p=qualidade">← Voltar à qualidade dos cadastros</a><h2>Revisar possível unificação</h2><p class="muted">Confira os dois históricos. A execução está restrita ao piloto demonstrativo habilitado.</p>';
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
    echo '</div><div class="table"><table><thead><tr><th>Campo</th><th>Principal (original)</th><th>Secundário (original)</th></tr></thead><tbody>';
    foreach(['nome'=>'Nome','telefone'=>'Telefone','email'=>'E-mail','endereco'=>'Endereço'] as $key=>$label)echo '<tr><th>'.h($label).'</th><td>'.h($map[$primary][$key]).'</td><td>'.h($map[$secondary][$key]).'</td></tr>';
    echo '</tbody></table></div><p class="muted">Confira os históricos dos dois clientes. Nenhum cadastro foi modificado.</p>';
    if(merge_pilot($e)&&merge_ready($d)){
        try{
            $plan=merge_plan($d,$primary,$secondary);
            if($plan['principal']!==array_intersect_key($map[$primary],$plan['principal'])||$plan['secundario']!==array_intersect_key($map[$secondary],$plan['secundario'])||count($plan['vinculos_principal']['orcamentos'])!==(int)$map[$primary]['quotes']||count($plan['vinculos_secundario']['orcamentos'])!==(int)$map[$secondary]['quotes']||count($plan['vinculos_principal']['imoveis'])!==(int)$map[$primary]['props']||count($plan['vinculos_secundario']['imoveis'])!==(int)$map[$secondary]['props'])throw new InvalidArgumentException('Dados mudaram. Atualize a prévia.');
            echo '<form method="post" action="?p=revisar-unificacao" onsubmit="if(this.dataset.sent)return false;this.dataset.sent=1;this.querySelector(\'button\').disabled=true;">'.csrf().'<input type="hidden" name="action" value="merge"><input type="hidden" name="principal" value="'.$primary.'"><input type="hidden" name="secundario" value="'.$secondary.'"><input type="hidden" name="fingerprint" value="'.h(merge_fingerprint($plan)).'"><h3>Escolher informações a preservar</h3>';
            foreach(['nome'=>'Nome','telefone'=>'Telefone','email'=>'E-mail','endereco'=>'Endereço'] as $field=>$label){
                echo '<label>'.h($label).'<select name="campos['.$field.']"><option value="principal">Principal: '.h($plan['principal'][$field]?:'Não informado').'</option><option value="secundario">Secundário: '.h($plan['secundario'][$field]?:'Não informado').'</option></select></label>';
            }
            echo '<label>Digite CONFIRMO para unificar<input name="confirmacao" required autocomplete="off"></label><button>Confirmar unificação de demonstração</button></form><p><a href="?p=historico-unificacoes">Histórico e reversão</a></p>';
        }catch(InvalidArgumentException $ex){echo '<p class="muted">'.h($ex->getMessage()).'</p>';}
    }else echo '<button disabled aria-disabled="true">Unificação ainda não liberada</button>';
    echo '</div>';
}
