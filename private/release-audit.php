<?php
declare(strict_types=1);
require_once __DIR__.'/integration-readiness.php';

// Catálogo fechado: SELECTs de diagnóstico. Divergência não autoriza correção automática.
function release_audit_rules(string $today):array{
    if($today===''||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$today)||!checkdate((int)substr($today,5,2),(int)substr($today,8,2),(int)substr($today,0,4)))throw new InvalidArgumentException('Data de referência inválida.');
    $r=[];
    $add=static function(string $key,string $group,string $level,string $label,string $sql,array $params=[])use(&$r):void{
        $r[$key]=['group'=>$group,'level'=>$level,'label'=>$label,'sql'=>$sql,'params'=>$params];
    };
    foreach(readiness_spec() as $table=>$spec)foreach($spec['fk'] as $col=>$ref){
        [$target,$field]=explode('.',$ref);
        $add('fk_'.$table.'_'.$col,'Vínculos','integridade',$table.'.'.$col.' sem destino',"SELECT a.id FROM $table a LEFT JOIN $target b ON b.$field=a.$col WHERE a.$col IS NOT NULL AND b.$field IS NULL");
    }
    $add('config','Base','integridade','Configuração principal ausente','SELECT 1 AS id WHERE NOT EXISTS (SELECT 1 FROM configuracoes WHERE id=1)');
    $add('imovel_cliente','Comercial','integridade','Imóvel e orçamento com clientes diferentes','SELECT o.id FROM orcamentos o JOIN imoveis i ON i.id=o.imovel_id WHERE o.cliente_id<>i.cliente_id');
    $add('orcamento_sem_itens','Comercial','revisao','Orçamento sem itens','SELECT o.id FROM orcamentos o WHERE NOT EXISTS (SELECT 1 FROM orcamento_itens i WHERE i.orcamento_id=o.id)');
    $add('orcamento_campos','Comercial','revisao','Situação, desconto, parcelas ou totais fora das regras atuais',"SELECT id FROM orcamentos WHERE status NOT IN ('Rascunho','Enviado','Negociação','Aprovado','Recusado','Concluído') OR desconto<0 OR desconto>100 OR parcelas<1 OR parcelas>24 OR area<0 OR bruto<0 OR total<0");
    $add('item_calculo','Comercial','revisao','Medidas ou cálculo do item divergentes','SELECT id FROM orcamento_itens WHERE largura<=0 OR altura<=0 OR preco<0 OR area<>ROUND(largura*altura,3) OR total<>ROUND(area*preco,2)');
    $add('orcamento_calculo','Comercial','revisao','Totais do orçamento divergentes dos itens ou desconto','SELECT o.id FROM orcamentos o JOIN (SELECT orcamento_id,SUM(area) AS area,SUM(total) AS bruto FROM orcamento_itens GROUP BY orcamento_id) i ON i.orcamento_id=o.id WHERE o.area<>i.area OR o.bruto<>i.bruto OR o.total<>ROUND(o.bruto*(100-o.desconto)/100,2)');
    $add('instalacao_status','Operacional','revisao','Instalação com situação inválida ou conclusão futura',"SELECT id FROM instalacoes WHERE status NOT IN ('Agendada','Em execução','Concluída','Cancelada') OR (status='Concluída' AND data>?)",[$today]);
    $add('estoque_movimento','Estoque','revisao','Movimentação com tipo ou quantidade inválida',"SELECT id FROM estoque_movimentacoes WHERE tipo NOT IN ('Entrada','Saída') OR quantidade<=0");
    $add('estoque_negativo','Estoque','revisao','Material com saldo negativo até a referência',"SELECT material_id AS id FROM estoque_movimentacoes WHERE data<=? GROUP BY material_id HAVING SUM(CASE WHEN tipo='Entrada' THEN quantidade WHEN tipo='Saída' THEN -quantidade ELSE 0 END)<0",[$today]);
    $add('financeiro_campos','Financeiro','revisao','Tipo ou valor financeiro inválido',"SELECT id FROM financeiro WHERE tipo NOT IN ('Receita','Despesa') OR valor<0");
    $add('financeiro_futuro','Financeiro','revisao','Pagamento registrado com data futura','SELECT id FROM financeiro WHERE pago_em>?',[$today]);
    $add('garantia_campos','Garantias','revisao','Situação inválida ou validade anterior à instalação',"SELECT g.id FROM garantias g JOIN instalacoes i ON i.id=g.instalacao_id WHERE g.status NOT IN ('Ativa','Acionada','Encerrada') OR g.validade<i.data");
    $add('consumo_vazio','Integrações','integridade','Lote de consumo sem itens','SELECT c.id FROM instalacao_consumos c WHERE NOT EXISTS (SELECT 1 FROM instalacao_consumo_itens x WHERE x.consumo_id=c.id)');
    $add('consumo_vinculo','Integrações','integridade','Item integrado diverge da movimentação de estoque',"SELECT x.id FROM instalacao_consumo_itens x JOIN instalacao_consumos c ON c.id=x.consumo_id JOIN estoque_movimentacoes m ON m.id=x.movimento_id WHERE m.instalacao_id IS NULL OR m.instalacao_id<>c.instalacao_id OR m.material_id<>x.material_id OR m.tipo<>'Saída' OR m.quantidade<>x.quantidade OR x.quantidade<=0");
    $add('consumo_custo','Integrações','revisao','Item integrado sem custo histórico positivo','SELECT id FROM instalacao_consumo_itens WHERE custo_unitario IS NULL OR custo_unitario<=0');
    $add('consumo_manual','Integrações','revisao','Movimentação manual adicional em instalação com consumo integrado','SELECT m.id FROM estoque_movimentacoes m JOIN instalacao_consumos c ON c.instalacao_id=m.instalacao_id LEFT JOIN instalacao_consumo_itens x ON x.movimento_id=m.id WHERE x.id IS NULL');
    $add('recebiveis_lote','Integrações','integridade','Lote com parcelas, soma ou modalidade divergentes',"SELECT r.id FROM orcamento_recebiveis r LEFT JOIN (SELECT recebivel_id,COUNT(*) AS n,MIN(numero) AS primeiro,MAX(numero) AS ultimo,SUM(valor) AS valor FROM orcamento_recebivel_parcelas GROUP BY recebivel_id) p ON p.recebivel_id=r.id WHERE r.modalidade NOT IN ('vista','cartao') OR r.parcelas<1 OR r.parcelas>24 OR r.total<=0 OR p.n IS NULL OR p.n<>r.parcelas OR p.primeiro<>1 OR p.ultimo<>r.parcelas OR p.valor<>r.total");
    $add('recebiveis_parcela','Integrações','integridade','Parcela integrada diverge da receita vinculada',"SELECT p.id FROM orcamento_recebivel_parcelas p JOIN orcamento_recebiveis r ON r.id=p.recebivel_id JOIN financeiro f ON f.id=p.financeiro_id WHERE f.orcamento_id IS NULL OR f.orcamento_id<>r.orcamento_id OR f.tipo<>'Receita' OR f.valor<>p.valor OR f.vencimento<>p.vencimento OR p.valor<=0");
    $add('recebiveis_referencia','Integrações','revisao','Valor comercial atual difere do lote histórico',"SELECT r.id FROM orcamento_recebiveis r JOIN orcamentos o ON o.id=r.orcamento_id WHERE r.total<>CASE WHEN r.modalidade='vista' THEN o.total ELSE o.bruto END");
    $add('recebiveis_manual','Integrações','revisao','Receita manual adicional em orçamento com recebíveis integrados',"SELECT f.id FROM financeiro f JOIN orcamento_recebiveis r ON r.orcamento_id=f.orcamento_id LEFT JOIN orcamento_recebivel_parcelas p ON p.financeiro_id=f.id WHERE f.tipo='Receita' AND p.id IS NULL");
    $add('garantia_vinculo','Integrações','integridade','Garantia integrada diverge da instalação, orçamento ou validade','SELECT w.id FROM instalacao_garantias w JOIN instalacoes i ON i.id=w.instalacao_id JOIN garantias g ON g.id=w.garantia_id WHERE g.instalacao_id<>i.id OR w.orcamento_id<>i.orcamento_id OR w.data_instalacao<>i.data OR w.validade<>g.validade');
    $add('garantia_cliente','Integrações','revisao','Cliente atual difere da referência histórica da emissão','SELECT w.id FROM instalacao_garantias w JOIN instalacoes i ON i.id=w.instalacao_id JOIN orcamentos o ON o.id=i.orcamento_id WHERE w.cliente_id<>o.cliente_id');
    $add('garantia_manual','Integrações','revisao','Outra garantia na instalação com garantia integrada','SELECT g.id FROM garantias g JOIN instalacao_garantias w ON w.instalacao_id=g.instalacao_id WHERE g.id<>w.garantia_id');
    return $r;
}
function release_audit_summary(array $checks):array{
    $out=['checks'=>count($checks),'com_ocorrencias'=>0,'integridade'=>0,'revisao'=>0];
    foreach($checks as $c)if($c['n']>0){$out['com_ocorrencias']++;$out[$c['level']]+=$c['n'];}
    return $out;
}
function release_audit_load(PDO $d,string $expected,string $today):array{
    $rules=release_audit_rules($today);
    $structure=readiness_assess(readiness_metadata($d,$expected));
    if(!$structure['compatible'])return ['structure'=>$structure,'checks'=>[],'summary'=>null];
    if($d->inTransaction())throw new RuntimeException('Use conexão independente para diagnóstico.');
    // Uma fotografia consistente do InnoDB, exclusivamente leitura; sem bloqueio de escritores.
    $d->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $d->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
    try{
        $checks=[];
        foreach($rules as $key=>$rule){
            $n=(int)one($d,'SELECT COUNT(*) AS n FROM ('.$rule['sql'].') audit_rows',$rule['params'])['n'];
            $checks[$key]=['group'=>$rule['group'],'level'=>$rule['level'],'label'=>$rule['label'],'n'=>$n];
        }
        return ['structure'=>$structure,'checks'=>$checks,'summary'=>release_audit_summary($checks)];
    }finally{$d->exec('ROLLBACK');}
}
