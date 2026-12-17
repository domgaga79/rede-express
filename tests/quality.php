<?php
declare(strict_types=1);
require __DIR__.'/../private/quality.php';
function qc(bool $ok,string $label):void{if(!$ok)throw new LogicException($label);}
function sample(int $id,string $n,string $a='',string $t='',string $e=''):array{return ['id'=>$id,'nome'=>$n,'endereco'=>$a,'telefone'=>$t,'email'=>$e];}
qc(quality_norm('  João  da Sílva ')==='JOAO DA SILVA','Normalização');
qc(quality_phone('+55 (71) 91234-5678')==='71912345678','Telefone');
qc(quality_phone('00000000000')==='','Telefone inválido');
$a=quality_prepare(sample(1,'João da Silva','Rua A'));
$b=quality_prepare(sample(2,'Joao da Silva','Rua A'));
qc(quality_match($a,$b)['score']===60,'Nome e endereço');
qc(quality_match($a,quality_prepare(sample(3,'Outra Pessoa','Rua A')))['score']===20,'Endereço isolado');
qc(quality_match(quality_prepare(sample(4,'NOVO CLIENTE','Rua A')),quality_prepare(sample(5,'Novo cliente','Rua A')))['score']===0,'Genérico');
$r=quality_candidates([sample(1,'João da Silva','Rua A'),sample(2,'Joao da Silva','Rua A'),sample(3,'NOVO CLIENTE'),sample(4,'Outra Pessoa','Rua A')]);
qc($r['total']===1&&count($r['generic'])===1,'Candidatos');
$r=quality_candidates([sample(1,'Ana Souza','','','a@example.invalid'),sample(2,'Maria Souza','','','a@example.invalid')]);
qc($r['total']===1,'Contato com inicial distinta');
echo "OK: normalização, contatos, nomes genéricos e candidatos.\n";
