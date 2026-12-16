<?php
return [
'clientes'=>['Clientes','clientes',['nome'=>'Nome','telefone'=>'WhatsApp','email'=>'E-mail','endereco'=>'Endereço']],
'imoveis'=>['Imóveis','imoveis',['cliente_id'=>['Cliente','clientes','nome'],'nome'=>'Imóvel','endereco'=>'Endereço']],
'equipes'=>['Equipes','equipes',['nome'=>'Equipe','responsavel'=>'Responsável','telefone'=>'Telefone']],
'instalacoes'=>['Agenda de instalações','instalacoes',['orcamento_id'=>['Orçamento','orcamentos','titulo'],'equipe_id'=>['Equipe','equipes','nome'],'data'=>'Data','horario'=>'Horário','status'=>['Situação',['Agendada','Em execução','Concluída','Cancelada']],'observacoes'=>'Observações']],
'materiais'=>['Materiais','materiais',['nome'=>'Material','unidade'=>'Unidade','minimo'=>'Estoque mínimo','custo'=>'Custo unitário']],
'estoque'=>['Movimentações de estoque','estoque_movimentacoes',['material_id'=>['Material','materiais','nome'],'instalacao_id'=>['Instalação (opcional)','instalacoes','id',true],'tipo'=>['Tipo',['Entrada','Saída']],'quantidade'=>'Quantidade','data'=>'Data','obs'=>'Observações']],
'financeiro'=>['Financeiro','financeiro',['orcamento_id'=>['Orçamento (opcional)','orcamentos','titulo',true],'descricao'=>'Descrição','tipo'=>['Tipo',['Receita','Despesa']],'valor'=>'Valor','vencimento'=>'Vencimento','pago_em'=>'Pago em (opcional)']],
'garantias'=>['Garantias e pós-venda','garantias',['instalacao_id'=>['Instalação','instalacoes','id'],'validade'=>'Validade','status'=>['Situação',['Ativa','Acionada','Encerrada']],'obs'=>'Observações']]];
