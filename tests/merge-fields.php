<?php
declare(strict_types=1);
require __DIR__.'/../private/client-merge.php';
$p=['principal'=>['id'=>1,'nome'=>'Pessoa A','telefone'=>'','email'=>'a@example.test','endereco'=>'Rua A'],'secundario'=>['id'=>2,'nome'=>'Pessoa B','telefone'=>'123','email'=>'','endereco'=>'Rua B']];
$r=merge_fields($p,['nome'=>'secundario','telefone'=>'secundario','email'=>'principal','endereco'=>'secundario']);
if($r!==['id'=>1,'nome'=>'Pessoa B','telefone'=>'123','email'=>'a@example.test','endereco'=>'Rua B'])throw new RuntimeException('Seleção incorreta.');
if(merge_fields($p,[])!==$p['principal'])throw new RuntimeException('Padrão incompatível.');
foreach([['id'=>'secundario'],['nome'=>'outro'],['nome'=>[]]] as $c){
    try{merge_fields($p,$c);throw new LogicException('Escolha inválida aceita.');}catch(InvalidArgumentException){}
}
echo "OK: escolha individual, preservação do ID e rejeição de campos inválidos.\n";
