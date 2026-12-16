<?php
require __DIR__.'/../private/bootstrap.php';
if(PHP_SAPI!=='cli')exit(1);
try {
$e=one(central(),'SELECT * FROM empresas WHERE slug=?',['demo-segura']);
if(!$e || $e['db_name']!=='bacuridi_rede_demo_b')throw new RuntimeException('Ambiente demonstrativo não encontrado.');
$d=tenant($e);
if(one($d,'SELECT DATABASE() AS db')['db']!=='bacuridi_rede_demo_b')throw new RuntimeException('Banco inesperado.');
$d->beginTransaction();
if(one($d,'SELECT id FROM clientes WHERE email=?',['demo-001@example.test']))throw new RuntimeException('Carga já aplicada; nenhum registro alterado.');
$clients=[];$homes=[];$teams=[];$materials=[];$quotes=[];$inst=[];
for($i=1;$i<=34;$i++){q($d,'INSERT INTO clientes(nome,email,endereco) VALUES(?,?,?)',[sprintf('Cliente Exemplo %02d',$i),sprintf('demo-%03d@example.test',$i),'Rua Demonstração, '.(100+$i)]);$clients[]=(int)$d->lastInsertId();}
for($i=0;$i<39;$i++){ $c=$clients[$i%34];q($d,'INSERT INTO imoveis(cliente_id,nome,endereco) VALUES(?,?,?)',[$c,'Residencial Modelo '.($i+1),'Rua Demonstração, '.(100+$i%34+1)]);$homes[]=[(int)$d->lastInsertId(),$c];}
foreach(['Sul','Leste','Oeste'] as $n){q($d,'INSERT INTO equipes(nome,responsavel) VALUES(?,?)',['Equipe '.$n,'Técnico Exemplo '.$n]);$teams[]=(int)$d->lastInsertId();}
$names=['Rede 3 cm branca','Rede 3 cm preta','Rede 5 cm branca','Rede 5 cm preta','Rede 7 cm branca','Rede esportiva 15 cm','Gancho inox','Gancho galvanizado','Corda branca','Corda preta','Bucha 8 mm','Bucha 10 mm','Abraçadeira','Cabo de fixação'];
foreach($names as $i=>$n){q($d,'INSERT INTO materiais(nome,unidade,minimo,custo) VALUES(?,?,?,?)',[$n,$i<6?'m²':($i===8||$i===9||$i===13?'m':'un'),10,5+$i*2]);$materials[]=(int)$d->lastInsertId();}
$statuses=['Aprovado','Concluído','Aprovado','Concluído','Negociação','Enviado','Rascunho','Recusado'];$titles=['Proteção de varanda','Redes para janelas','Proteção residencial','Proteção para animais','Rede de segurança'];
for($i=0;$i<57;$i++){[$home,$client]=$homes[$i%39];$items=[];for($j=0;$j<($i<3?4:3);$j++)$items[]=['local'=>['Varanda','Janela sala','Janela quarto','Área de serviço'][$j],'largura'=>1.2+($i+$j)%6*.6,'altura'=>1.1+($i+2*$j)%4*.35,'preco'=>55+($i%4)*5];$c=calc($items,5);$st=$statuses[$i%8];q($d,'INSERT INTO orcamentos(cliente_id,imovel_id,titulo,malha,cor,gancho,desconto,parcelas,status,obs,area,bruto,total,criado) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[$client,$home,$titles[$i%5].' — Demo '.($i+1),'5 cm',$i%2?'Branca':'Preta','Inox',5,3,$st,'Dados fictícios para demonstração',$c['area'],$c['bruto'],$c['total'],date('Y-m-d H:i:s',strtotime('-'.($i%60).' days'))]);$id=(int)$d->lastInsertId();foreach($c['items'] as $item)q($d,'INSERT INTO orcamento_itens(orcamento_id,local,largura,altura,preco,area,total) VALUES(?,?,?,?,?,?,?)',[$id,...array_values($item)]);$quotes[]=['id'=>$id,'status'=>$st,'total'=>$c['total']];}
$completed=array_values(array_filter($quotes,fn($x)=>$x['status']==='Concluído'));$approved=array_values(array_filter($quotes,fn($x)=>$x['status']==='Aprovado'));
$chosen=array_merge($completed,$approved);foreach(array_slice($chosen,0,24) as $i=>$o){$done=$o['status']==='Concluído';$date=date('Y-m-d',strtotime(($done?'-':'+').($i+1).' days'));q($d,'INSERT INTO instalacoes(orcamento_id,equipe_id,data,horario,status,observacoes) VALUES(?,?,?,?,?,?)',[$o['id'],$teams[$i%3],$date,'09:00',$done?'Concluída':'Agendada','Demonstração']);$id=(int)$d->lastInsertId();$inst[]=$id;if($done)q($d,'INSERT INTO garantias(instalacao_id,validade,status,obs) VALUES(?,?,?,?)',[$id,date('Y-m-d',strtotime($date.' +1 year')),'Ativa','Garantia demonstrativa']);}
foreach($materials as $m)q($d,'INSERT INTO estoque_movimentacoes(material_id,tipo,quantidade,data,obs) VALUES(?,?,?,?,?)',[$m,'Entrada',200,date('Y-m-d'),'Demonstração']);
for($i=0;$i<30;$i++)q($d,'INSERT INTO estoque_movimentacoes(material_id,tipo,quantidade,data,obs) VALUES(?,?,?,?,?)',[$materials[$i%14],'Saída',2+$i%8,date('Y-m-d'),'Consumo demonstrativo']);
foreach($chosen as $i=>$o){$date=date('Y-m-d',strtotime(($o['status']==='Concluído'?'-':'+').($i+1).' days'));q($d,'INSERT INTO financeiro(orcamento_id,descricao,tipo,valor,vencimento,pago_em) VALUES(?,?,?,?,?,?)',[$o['id'],'Serviço demonstrativo','Receita',$o['total'],$date,$o['status']==='Concluído'?$date:null]);}
for($i=count($chosen);$i<49;$i++){$date=date('Y-m-d',strtotime('-'.($i%15).' days'));q($d,'INSERT INTO financeiro(descricao,tipo,valor,vencimento,pago_em) VALUES(?,?,?,?,?)',['Despesa demonstrativa '.($i+1),'Despesa',45+$i*3,$date,$date]);}
$d->commit();echo "Carga demonstrativa concluída.\n";
}catch(Throwable $ex){if(isset($d)&&$d->inTransaction())$d->rollBack();fwrite(STDERR,'Falha: '.$ex->getMessage().PHP_EOL);exit(1);}
