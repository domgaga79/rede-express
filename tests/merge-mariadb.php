<?php
declare(strict_types=1);
// Dedicated empty test database only. Never run against a registered tenant.
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../private/bootstrap.php';
require __DIR__.'/../private/client-merge.php';
function check_merge(bool $v,string $msg):void {if(!$v)throw new RuntimeException($msg);}
try {
    $name=$argv[1]??'';
    if(!preg_match('/^[A-Za-z0-9_]+_rede_mergetest$/D',$name))throw new RuntimeException('Use banco exclusivo terminado em _rede_mergetest.');
    $c=central();
    if($name===config()['database']||one($c,'SELECT id FROM empresas WHERE db_name=?',[$name]))throw new RuntimeException('Banco registrado não permitido.');
    $user=trim((string)($argv[2]??''));
    fwrite(STDERR,'Senha do banco de teste: ');
    $tty=function_exists('stream_isatty')&&stream_isatty(STDIN);
    if($tty)system('stty -echo');
    try{$pass=rtrim((string)fgets(STDIN),"\r\n");}finally{if($tty)system('stty echo');fwrite(STDERR,PHP_EOL);}
    $d=connect($name,$user,$pass);
    if(rows($d,'SHOW TABLES'))throw new RuntimeException('Banco de teste deve estar vazio.');
    schema($d,'tenant');merge_schema($d);
    q($d,"INSERT INTO clientes(id,nome,endereco) VALUES(1,'Pessoa Exemplo','Rua A'),(2,'Pessoa Exemplo','Rua B'),(3,'Outro Exemplo','Rua C')");
    q($d,"INSERT INTO imoveis(id,cliente_id,nome) VALUES(1,1,'Imóvel A'),(2,2,'Imóvel B')");
    foreach([1,2] as $id)save_quote($d,['cliente_id'=>$id,'imovel_id'=>$id,'titulo'=>'Teste '.$id,'desconto'=>5,'parcelas'=>1,'status'=>'Rascunho'],[['local'=>'Janela','largura'=>2,'altura'=>3,'preco'=>50]]);
    $before=rows($d,'SELECT id,cliente_id,imovel_id,area,bruto,total FROM orcamentos ORDER BY id');
    $items=rows($d,'SELECT * FROM orcamento_itens ORDER BY id');
    $plan=merge_plan($d,1,2);
    check_merge($plan['vinculos_secundario']['imoveis']===[2],'Plano imóveis');
    $choices=['endereco'=>'secundario'];
    $m=merge_apply($d,1,2,'teste',merge_fingerprint($plan),$choices);
    check_merge(merge_client($d,1)['endereco']==='Rua B','Campo escolhido não aplicado');
    check_merge(!merge_client($d,2)&&merge_links($d,1)['orcamentos']===[1,2],'Transferência');
    try{merge_apply($d,1,3,'teste');throw new LogicException('Encadeamento permitido');}catch(InvalidArgumentException){}
    q($d,"UPDATE clientes SET nome='Alterado' WHERE id=1");
    try{merge_undo($d,$m,'teste');throw new LogicException('Reversão incompatível permitida');}catch(InvalidArgumentException){}
    check_merge(!merge_client($d,2),'Rollback reversão');
    q($d,"UPDATE clientes SET nome='Pessoa Exemplo' WHERE id=1");
    merge_undo($d,$m,'teste');
    check_merge(merge_client($d,2)===$plan['secundario'],'Cadastro restaurado');
    check_merge(merge_client($d,1)===$plan['principal'],'Campos do principal restaurados');
    check_merge(rows($d,'SELECT id,cliente_id,imovel_id,area,bruto,total FROM orcamentos ORDER BY id')===$before,'Orçamentos preservados');
    check_merge(rows($d,'SELECT * FROM orcamento_itens ORDER BY id')===$items,'Medições preservadas');
    check_merge(merge_links($d,2)['imoveis']===[2],'Imóvel restaurado');
    check_merge(one($d,'SELECT revertido FROM cliente_unificacoes WHERE id=?',[$m])['revertido']!==null,'Auditoria');
    try{merge_undo($d,$m,'teste');throw new LogicException('Dupla reversão permitida');}catch(InvalidArgumentException){}
    try{merge_apply($d,1,2,'teste',merge_fingerprint($plan),['id'=>'secundario']);throw new LogicException('Campo inválido permitido');}catch(InvalidArgumentException){}
    check_merge(merge_client($d,1)===$plan['principal']&&merge_client($d,2)===$plan['secundario'],'Rollback de escolha inválida');
    echo "OK: unificação, campos escolhidos, rollback, reversão, auditoria e preservação financeira.\n";
}catch(Throwable $e){fwrite(STDERR,"FALHA: ".$e->getMessage().PHP_EOL);exit(1);}
