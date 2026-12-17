<?php
declare(strict_types=1);

function management_report_load(PDO $d,array $p,string $today):array {
    if($p['error']!=='')throw new InvalidArgumentException($p['error']);
    $g=['inicio'=>$p['inicio'],'fim'=>$p['fim']];
    return management_report_rows(
        commercial_load($d,$p),
        financial_load($d,$p,$today),
        operational_load($d,operational_period($g),$today),
        stock_report_load($d,stock_report_period($g,$today))
    );
}
function management_report_rows(array $commercial,array $financial,array $operational,array $stock):array {
    $c=$commercial['totais'];$cm=$commercial['metricas'];
    $f=$financial['realizado'];$a=$financial['pendentes']['Receita'];$b=$financial['pendentes']['Despesa'];
    $o=$operational['totais'];$s=$stock['totais'];
    $eligible=(int)$c['n']-(int)$c['historicos'];
    return [
        'Comercial'=>[
            ['Orçamentos',(int)$c['n'],'un','Data de criação'],
            ['Clientes com orçamento',(int)$c['clientes'],'un','Clientes distintos no período'],
            ['Área orçada',(float)$c['area'],'m²','Área total dos orçamentos'],
            ['Volume líquido orçado',(float)$c['liquido'],'R$','Não representa recebimentos'],
            ['Ticket médio orçado',(float)$cm['ticket'],'R$','Volume líquido / quantidade'],
            ['Valor aprovado ou concluído',(float)$c['valor_aprovado'],'R$','Situação atual dos orçamentos'],
            ['Proporção aprovada ou concluída',$eligible>0?100*(int)$c['aprovados']/$eligible:null,'%','Exclui rascunhos históricos sem revisão'],
            ['Rascunhos históricos',(int)$c['historicos'],'un','Situação comercial não confirmada'],
        ],
        'Financeiro'=>[
            ['Receitas recebidas',(float)$f['receitas'],'R$','Por data de pagamento até hoje'],
            ['Despesas pagas',(float)$f['despesas'],'R$','Por data de pagamento até hoje'],
            ['Resultado de caixa',(float)$financial['saldo'],'R$','Recebimentos menos pagamentos; não é lucro contábil'],
            ['Contas a receber',(float)$a['total'],'R$','Pendências atuais pelo vencimento'],
            ['Contas a pagar',(float)$b['total'],'R$','Pendências atuais pelo vencimento'],
            ['Recebíveis vencidos',(float)$a['vencido'],'R$','Vencimento anterior a hoje'],
            ['Despesas vencidas',(float)$b['vencido'],'R$','Vencimento anterior a hoje'],
            ['Pagamentos com data futura',(int)$financial['pagamentos_futuros'],'un','Todos os registros; excluídos do realizado'],
        ],
        'Operacional'=>[
            ['Instalações registradas',(int)$o['n'],'un','Pela data agendada'],
            ['Concluídas',(int)$o['concluidas'],'un','Situação atual'],
            ['Agendadas',(int)$o['agendadas'],'un','Situação atual'],
            ['Em execução',(int)$o['execucao'],'un','Situação atual'],
            ['Pendentes em atraso',(int)$o['atrasadas'],'un','Agendadas ou em execução com data anterior a hoje'],
            ['Pendentes até D+7',(int)$o['proximas'],'un','De hoje até sete dias à frente, dentro do filtro'],
            ['Canceladas',(int)$o['canceladas'],'un','Situação atual'],
            ['Taxa de conclusão',$operational['metricas']['conclusao'],'%','Exclui canceladas e situações desconhecidas; não mede pontualidade'],
            ['Equipes com registros',(int)$o['equipes'],'un','Equipes distintas no período'],
            ['Situações desconhecidas',(int)$o['outras'],'un','Requer revisão'],
        ],
        'Estoque'=>[
            ['Materiais cadastrados',(int)$s['materiais'],'un','Cadastro atual, sem filtro de período'],
            ['Atenção à reposição',(int)$s['reposicao'],'un','Saldo negativo, zerado ou positivo no mínimo ou abaixo'],
            ['Estoque zerado',(int)$s['zerados'],'un','Saldo atual'],
            ['Saldo negativo',(int)$s['negativos'],'un','Saldo atual'],
            ['Valor estimado em estoque',(float)$s['valor'],'R$','Saldo positivo × custo atual; sem filtro de período'],
            ['Movimentações válidas',(int)$s['movimentos'],'un','Pela data da movimentação até hoje'],
            ['Custo estimado das saídas',(float)$s['consumo_estimado'],'R$','Saídas no período ao custo unitário atual'],
            ['Materiais sem custo positivo',(int)$s['sem_custo'],'un','Estimativas financeiras parciais'],
            ['Movimentações futuras',(int)$s['futuros'],'un','Excluídas dos indicadores'],
            ['Movimentações inválidas',(int)$s['invalidos'],'un','Tipo ou quantidade inválida; excluídas dos cálculos'],
        ],
    ];
}
function management_report_value(int|float|null $value,string $unit,bool $csv=false):string {
    if($value===null)return 'N/D';
    $digits=match($unit){'R$','%'=>2,'m²'=>3,default=>0};
    $n=number_format($value,$digits,',',$csv?'':'.');
    if($csv)return $n;
    return match($unit){'R$'=>'R$ '.$n,'%'=>$n.'%','m²'=>$n.' m²',default=>$n};
}
function management_report_csv_text(string $s):string {
    // Desarmar fórmulas em textos controlados por cadastros.
    return preg_match('/^(?:[\x00-\x20\x7f\p{Z}\x{FEFF}]*[=+\-@＝＋－＠]|[\t\r\n])/u',$s)?"'".$s:$s;
}
function management_report_csv($stream,string $company,array $p,string $today,array $groups):void {
    fwrite($stream,"\xEF\xBB\xBF");
    fputcsv($stream,['Empresa','Início','Fim','Referência','Módulo','Indicador','Valor','Unidade','Critério'],';','"','');
    foreach($groups as $section=>$items)foreach($items as [$label,$value,$unit,$note]){
        fputcsv($stream,[
            management_report_csv_text($company),$p['inicio'],$p['fim'],$today,
            management_report_csv_text($section),management_report_csv_text($label),
            management_report_value($value,$unit,true),management_report_csv_text($unit),management_report_csv_text($note)
        ],';','"','');
    }
}
function management_report_export(PDO $d,array $g,string $company):never {
    $p=commercial_period($g);$today=date('Y-m-d');
    if($p['error']!==''){http_response_code(400);exit('Período inválido.');}
    try{$groups=management_report_load($d,$p,$today);}
    catch(Throwable $e){error_log($e->getMessage());http_response_code(503);exit('Não foi possível emitir o relatório.');}
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="rede-express-gerencial-'.$today.'.csv"');
    $stream=fopen('php://output','w');
    management_report_csv($stream,$company,$p,$today,$groups);
    fclose($stream);exit;
}
function management_report_page(PDO $d,array $g,string $company):void {
    $p=commercial_period($g);$today=date('Y-m-d');
    echo '<div class="panel no-print"><h2>Período do relatório</h2><form method="get" class="list-controls"><input type="hidden" name="p" value="relatorios-gerenciais"><label>De<input type="date" name="inicio" value="'.h($p['inicio']).'"></label><label>Até<input type="date" name="fim" value="'.h($p['fim']).'"></label><div class="actions"><button>Filtrar</button><a class="btn secondary" href="?p=relatorios-gerenciais">Limpar</a></div></form>';
    if($p['error']!==''){echo '</div>';notice($p['error'],true);return;}
    $query=http_build_query(['p'=>'relatorios-gerenciais-csv','inicio'=>$p['inicio'],'fim'=>$p['fim']],'','&',PHP_QUERY_RFC3986);
    try{$groups=management_report_load($d,$p,$today);}
    catch(Throwable $e){error_log($e->getMessage());echo '</div>';notice('Não foi possível carregar o relatório.',true);return;}
    echo '<div class="actions"><a class="btn" href="?'.h($query).'">Exportar CSV</a><button class="secondary" type="button" data-print>Imprimir / salvar PDF</button></div></div>';
    echo '<div class="management-report"><div class="panel management-report-header"><small>Rede Express</small><h2>Relatório gerencial · '.h($company).'</h2><p>Período: '.h($p['inicio']?date('d/m/Y',strtotime($p['inicio'])):'Sem início').' a '.h($p['fim']?date('d/m/Y',strtotime($p['fim'])):'Sem fim').' · Referência: '.h(date('d/m/Y')).'</p><p class="muted">Os indicadores usam datas e critérios específicos de cada módulo. Situações e saldos atuais não são fotografias de períodos passados.</p></div>';
    $links=['Comercial'=>'relatorios-comerciais','Financeiro'=>'relatorios-financeiros','Operacional'=>'relatorios-operacionais','Estoque'=>'relatorios-estoque'];
    foreach($groups as $section=>$items){
        $detail=http_build_query(['p'=>$links[$section],'inicio'=>$p['inicio'],'fim'=>$p['fim']],'','&',PHP_QUERY_RFC3986);
        echo '<section class="panel management-report-section"><div class="actions management-report-heading"><h2>'.h($section).'</h2><a class="no-print" href="?'.h($detail).'">Ver detalhes</a></div><div class="table"><table><thead><tr><th>Indicador</th><th>Valor</th><th>Critério</th></tr></thead><tbody>';
        foreach($items as [$label,$value,$unit,$note])echo '<tr><td>'.h($label).'</td><td class="management-value">'.h(management_report_value($value,$unit)).'</td><td>'.h($note).'</td></tr>';
        echo '</tbody></table></div></section>';
    }
    echo '<p class="muted">Relatório de gestão. Orçamentos não equivalem a receitas recebidas; estimativas de estoque não equivalem a valor contábil.</p></div>';
}
