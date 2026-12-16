<?php
declare(strict_types=1);
date_default_timezone_set('America/Bahia');
function h(mixed $x): string {return htmlspecialchars((string)$x, ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function money(mixed $n): string {return 'R$ '.number_format((float)$n,2,',','.');}
function num(mixed $v): float { $v=trim((string)$v); if(str_contains($v,',')) $v=str_replace(',','.',str_replace('.','',$v)); if(!is_numeric($v)||!is_finite((float)$v)) throw new InvalidArgumentException('Número inválido.'); return (float)$v; }
function positive(mixed $v,float $max=1000000): float {$n=num($v);if($n<0||$n>$max)throw new InvalidArgumentException('Valor fora do intervalo.');return $n;}
function calc(array $items,mixed $discount): array { $d=positive($discount,100);$out=[];$a=0;$b=0;foreach($items as $i){$local=trim((string)($i['local']??''));if($local==='')continue;$w=round(positive($i['largura'],10000),3);$t=round(positive($i['altura'],10000),3);$p=round(positive($i['preco'],100000),2);if(!$w||!$t)throw new InvalidArgumentException('Medidas devem ser positivas.');$area=round($w*$t,3);$total=round($area*$p,2);$out[]=['local'=>$local,'largura'=>$w,'altura'=>$t,'preco'=>$p,'area'=>$area,'total'=>$total];$a+=$area;$b+=$total;}if(!$out||count($out)>300||$b>9999999999)throw new InvalidArgumentException('Informe de 1 a 300 ambientes com valores válidos.');return ['items'=>$out,'area'=>round($a,3),'bruto'=>round($b,2),'total'=>round($b*(1-$d/100),2),'desconto'=>$d];}
function config(): array {static $c;if(!$c){$path=__DIR__.'/config.php';if(!is_file($path))throw new RuntimeException('Configuração ausente');$c=require $path;}return $c;}
function connect(string $db,string $user,string $pw): PDO {if(!preg_match('/^[A-Za-z0-9_]+$/D',$db))throw new RuntimeException('Banco inválido');$c=config();return new PDO('mysql:host='.$c['host'].';port='.$c['port'].';dbname='.$db.';charset=utf8mb4',$user,$pw,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);}
function central(): PDO {static $d;if(!$d){$c=config();$d=connect($c['database'],$c['user'],$c['password']);}return $d;}
function keybytes(): string {$k=hex2bin(config()['key']);if($k===false||strlen($k)!==32)throw new RuntimeException('Chave inválida');return $k;}
function encrypt(string $s): string {
    $n=random_bytes(12); $tag='';
    $v=openssl_encrypt($s,'aes-256-gcm',keybytes(),OPENSSL_RAW_DATA,$n,$tag,'rede-express:v1',16);
    if($v===false||strlen($tag)!==16)throw new RuntimeException('Falha de criptografia');
    return 'gcm1:'.base64_encode($n.$tag.$v);
}
function decrypt(string $s): string {
    if(!str_starts_with($s,'gcm1:')){
        if(!function_exists('sodium_crypto_secretbox_open'))throw new RuntimeException('Credencial legada exige Sodium para migração');
        $b=base64_decode($s,true);if($b===false||strlen($b)<40)throw new RuntimeException('Segredo inválido');
        $v=sodium_crypto_secretbox_open(substr($b,24),substr($b,0,24),keybytes());
    }else{
        $b=base64_decode(substr($s,5),true);if($b===false||strlen($b)<28)throw new RuntimeException('Segredo inválido');
        $v=openssl_decrypt(substr($b,28),'aes-256-gcm',keybytes(),OPENSSL_RAW_DATA,substr($b,0,12),substr($b,12,16),'rede-express:v1');
    }
    if($v===false)throw new RuntimeException('Segredo inválido');return $v;
}
function q(PDO $d,string $sql,array $params=[]): PDOStatement {$s=$d->prepare($sql);$s->execute($params);return $s;}
function one(PDO $d,string $sql,array $p=[]): ?array {return q($d,$sql,$p)->fetch()?:null;}
function rows(PDO $d,string $sql,array $p=[]): array {return q($d,$sql,$p)->fetchAll();}
function company(int $id): ?array{return one(central(),'SELECT * FROM empresas WHERE id=?',[$id]);}
function tenant(array $e): PDO {return connect($e['db_name'],$e['db_user'],decrypt($e['db_secret']));}
function schema(PDO $d,string $name): void {foreach(explode(';',file_get_contents(__DIR__.'/'.$name.'.sql')) as $s)if(trim($s)!=='')$d->exec($s);}
function audit(PDO $d,int $uid,string $a):void{q($d,'INSERT INTO logs(usuario_id,acao) VALUES(?,?)',[$uid,$a]);}
function password_ok(string $s):void {if(strlen($s)<12||strlen($s)>72)throw new InvalidArgumentException('Senha deve ter de 12 a 72 bytes.');}
function save_quote(PDO $d,array $p,array $items,int $id=0):int {$c=calc($items,$p['desconto']);$client=(int)$p['cliente_id'];$imovel=(int)($p['imovel_id']??0)?:null;if(!one($d,'SELECT id FROM clientes WHERE id=?',[$client]))throw new InvalidArgumentException('Cliente inválido.');if($imovel&&!one($d,'SELECT id FROM imoveis WHERE id=? AND cliente_id=?',[$imovel,$client]))throw new InvalidArgumentException('Imóvel não pertence ao cliente.');$status=$p['status']??'Rascunho';if(!in_array($status,['Rascunho','Enviado','Negociação','Aprovado','Recusado','Concluído'],true))throw new InvalidArgumentException('Status inválido.');$installments=(int)$p['parcelas'];if($installments<1||$installments>24)throw new InvalidArgumentException('Parcelas inválidas.');$title=trim((string)$p['titulo']);if($title==='')throw new InvalidArgumentException('Informe o título.');$v=[$client,$imovel,$title,$p['malha']??'',$p['cor']??'',$p['gancho']??'',$c['desconto'],$installments,$status,$p['obs']??'',$c['area'],$c['bruto'],$c['total']];$d->beginTransaction();try{if($id){if(!one($d,'SELECT id FROM orcamentos WHERE id=?',[$id]))throw new InvalidArgumentException('Orçamento inexistente.');q($d,'UPDATE orcamentos SET cliente_id=?,imovel_id=?,titulo=?,malha=?,cor=?,gancho=?,desconto=?,parcelas=?,status=?,obs=?,area=?,bruto=?,total=? WHERE id=?',[...$v,$id]);q($d,'DELETE FROM orcamento_itens WHERE orcamento_id=?',[$id]);}else{q($d,'INSERT INTO orcamentos(cliente_id,imovel_id,titulo,malha,cor,gancho,desconto,parcelas,status,obs,area,bruto,total) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',$v);$id=(int)$d->lastInsertId();}foreach($c['items'] as $i)q($d,'INSERT INTO orcamento_itens(orcamento_id,local,largura,altura,preco,area,total) VALUES(?,?,?,?,?,?,?)',[$id,...array_values($i)]);$d->commit();return $id;}catch(Throwable $e){$d->rollBack();throw $e;}}
