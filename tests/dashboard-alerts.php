<?php
declare(strict_types=1);
require __DIR__.'/../private/listings.php';
require __DIR__.'/../private/service-pending.php';
function h(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function da_check(bool $ok,string $label):void{if(!$ok)throw new LogicException($label);}
$s=['agenda_atrasada'=>2,'receita_vencida'=>3,'estoque_revisar'=>4,'receita_manual'=>5,'garantia_manual'=>6,'agenda_faltante'=>7,'consumo_faltante'=>8,'receita_faltante'=>9,'garantia_faltante'=>10,'desconhecida'=>100];
$g=pending_dashboard_groups($s);
da_check(array_column($g,'n')===[5,15,34],'Totais por prioridade incorretos');
$types=[];foreach($g as $group)$types=array_merge($types,array_keys($group['items']));
da_check($types===array_keys(pending_categories()),'Categoria omitida ou duplicada');
$html=pending_dashboard_html($s);
da_check(str_contains($html,'id="dashboard-alertas"')&&str_contains($html,'data-alerta="atencao">5</span>')&&str_contains($html,'data-alerta="revisao">15</span>')&&str_contains($html,'data-alerta="pendente">34</span>'),'Indicadores incorretos');
foreach($types as $type)da_check(substr_count($html,'href="?p=pendencias-servico&amp;tipo='.$type.'"')===1,'Atalho inválido');
$empty=pending_dashboard_html([]);
da_check(str_contains($empty,'Nenhuma pendência identificada')&&!str_contains($empty,'data-alerta='),'Estado vazio incorreto');
da_check(array_sum(array_column(pending_dashboard_groups(['agenda_atrasada'=>-1]),'n'))===0,'Contagem negativa');
echo "OK: nove categorias, prioridades, totais, atalhos filtrados e estado vazio do dashboard.\n";
