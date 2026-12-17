<?php
declare(strict_types=1);
// Cooperative lock for tenant writes; direct SQL and older code must be stopped separately.
function tenant_write_lock(PDO $d,int $timeout=5):string {
    $db=one($d,'SELECT DATABASE() AS db')['db']??'';
    if(!is_string($db)||$db==='')throw new RuntimeException('Banco não identificado.');
    $key='rede:'.substr(hash('sha256',$db),0,48);
    $result=one($d,'SELECT GET_LOCK(?,?) AS acquired',[$key,$timeout]);
    if((int)($result['acquired']??0)!==1)throw new InvalidArgumentException('Outra alteração está em andamento. Tente novamente.');
    return $key;
}
function tenant_write_unlock(PDO $d,string $key):void {
    q($d,'SELECT RELEASE_LOCK(?)',[$key]);
}
