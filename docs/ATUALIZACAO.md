# Atualização da instalação existente

O pacote de atualização contém apenas código e documentação, sem `private/config.php` e sem SQL de instalação. Não execute `init` nem a carga demo novamente. Preserve a chave de criptografia, bancos, usuários e Document Root.

```bash
cd "$HOME/rede.bacuridigital.com" &&
mkdir -p "$HOME/backups" &&
tar -czf "$HOME/backups/rede-antes-rc1-$(date +%Y%m%d-%H%M%S).tar.gz" public private cli &&
unzip -t "$HOME/Rede-Express-1.0.0-rc1-Atualizacao.zip" &&
unzip -o "$HOME/Rede-Express-1.0.0-rc1-Atualizacao.zip" &&
php -l public/index.php && php -l private/bootstrap.php
```

O backup contém configuração privada: mantenha fora da raiz web, com acesso restrito. Faça também backup dos bancos antes da homologação. Atualize o navegador e valide login, orçamento, proposta, CRM e mobile.

## RC.2
Atualize juntos `cli/import-legacy.php`, `private/legacy-validation.php`, `public/assets/app.css`, `tests/legacy-validation.php`, `VERSION` e a documentação. Execute `php -l` nos PHP alterados e os dois testes (`php tests/calc.php` e `php tests/legacy-validation.php`) antes de aceitar a atualização. Preserve `private/config.php`, bancos e chave. Não repita a migração. Para novas migrações, use cópia do legado e usuário somente leitura, simule sem `--apply` e revise todas as linhas `REVISAR` antes de aplicar. Compare bruto, líquido e área; valores históricos podem representar bruto ou líquido. Mantenha backups restritos e teste a restauração em banco descartável. Remova cópias temporárias somente após homologação e retenção autorizada.

## RC.6
A série RC.6 não altera o schema. Atualize em conjunto `public/index.php`, `public/assets/app.css`, `private/commercial.php`, `private/financial-report.php`, `private/operational-report.php`, `private/stock-report.php`, `private/management-report.php` e os testes correspondentes, a partir de um mesmo commit. Requer a base RC.5.1 íntegra. Preserve `private/config.php`, chave, bancos e usuários; não execute init, carga demo ou nova importação.
Faça backup privado antes de atualizar, aplique lint e execute os testes de relatórios e regressão. A homologação HTTP específica da instalação está em `tests/reports-http.php`; confira suas condições em TESTES.md. Valide visualmente a central e o PDF no navegador. Após a consolidação, use `php cli/backup.php` para backup dos bancos e configuração (retenção da rotina já documentada) e verifique o manifesto. Use restauração somente em ambiente descartável. Não habilite unificação de clientes em empresas reais sem autorização.

## RC.7 — piloto integrado
Requer RC.6 íntegra. Atualizar juntos public/index.php, public/assets/app.css e os módulos private/schedule-pilot.php, private/consumption-pilot.php, private/receivable-pilot.php, private/service-cost-report.php, private/warranty-pilot.php e private/service-flow.php, respectivos schemas e testes, a partir de um commit integrado. Preservar private/config.php, credenciais, chave e dados. Não executar init, importação ou carga demo novamente.

O piloto usa slug demo-segura, banco bacuridi_rede_demo_b e perfil gestor, verificados pelo código. Não trocar as condições no código para liberar produção. As tabelas novas são preparadas exclusivamente na demonstração, sob trava e com backup prévio, por `php cli/consumption-prepare.php demo-segura`, `php cli/receivable-prepare.php demo-segura` e `php cli/warranty-prepare.php demo-segura`. No servidor já homologado não há necessidade de executar esses comandos novamente na consolidação da versão. RC.7.1, RC.7.4 e RC.7.6 não precisam de novas tabelas.

Arquivos privados e backups: restringir permissões (0600 para arquivos privados, conforme ambiente). Arquivos estáticos de public/assets acessados diretamente pelo Apache: 0644 e diretórios acessíveis; não instalar CSS/JS/imagens com 0600. PHP executado pelo usuário do site pode permanecer em 0600 conforme a configuração homologada. Após alteração de CSS, atualizar cache e conferir HTTP 200 e Content-Type text/css. Não tornar configuração ou dumps legíveis publicamente.

Executar lint, testes de regras e regressão; para integração utilizar somente bancos descartáveis e os testes HTTP de demonstração em janela ociosa, conforme TESTES.md. Não reproduzir testes destrutivos em empresas reais. A consolidação documental não ativa nenhum piloto em produção. Realizar backup final com `php cli/backup.php` e conferir a saída, armazenamento restrito e manifesto. A restauração deve ser validada em ambiente descartável.
