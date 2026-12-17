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

## RC.8 — controle por empresa e preparação estrutural

Atualizar os arquivos RC.8 em conjunto conforme a versão homologada, preservando config.php, chaves, contas e bancos. O painel administrativo Integrações exige superadministrador; a prontidão é somente leitura e não habilita empresas.

- Preparar controle central uma única vez com `php cli/integration-admin.php prepare` quando não existir; não é necessário no servidor homologado.
- Diagnóstico: `php cli/integration-readiness.php`. Plano de DDL: `php cli/integration-prepare.php plan SLUG`. Aplicação somente após backup fresco verificado, confirmação explícita e janela de manutenção; DDL não é transacional e pode ser retomado. No servidor homologado, as cinco tabelas já foram preparadas nas três empresas; não repetir sem necessidade.
- Status: `php cli/integration-admin.php status`; histórico: `php cli/integration-admin.php history`. Habilitar e desabilitar Bacuri somente por decisão explícita de superadministrador, via interface ou CLI com confirmação; a Rede&Cia continua fora do escopo de liberação. Não ampliar a lista por edição manual do código.
- O teste `php tests/integration-release-http.php` exige Bacuri desabilitada e demonstração habilitada; ativa Bacuri temporariamente e retorna ao estado desabilitado, preservando auditoria. Executar apenas em janela ociosa. Testes MariaDB exigem bancos descartáveis não cadastrados.
- O backup e a consolidação do VERSION não habilitam nenhuma empresa. Estender o escopo ou liberar fluxo real exige avaliação separada. Validar restauração em ambiente descartável.

## RC.9 — acompanhamento e exportação de pendências

Requer a base RC.8 íntegra, com controle de integrações e tabelas já preparadas para as empresas habilitadas. Atualize em conjunto `private/service-pending-export.php`, `private/service-pending.php`, `private/service-tracking.php`, `private/service-flow.php`, `public/index.php` e os testes RC.9 do mesmo commit. Instale os novos módulos privados antes dos arquivos chamadores; o CSV reutiliza a proteção de textos de `private/management-report.php`.

- Não existe migração de schema RC.9. Não execute init, importação, carga demo, preparação estrutural ou habilitação automática. Preserve config.php, chaves, contas e bancos.
- Aplique lint e os testes PHP indicados em TESTES.md. Os testes MariaDB usam banco descartável não cadastrado. Testes HTTP exigem cURL, HTTPS da instalação e janela ociosa; usam contas temporárias e não alternam o estado administrativo.
- Para uma instalação com RC.9.1 a RC.9.4 já homologadas, a consolidação atualiza apenas VERSION, README.md, CHANGELOG.md, docs/TESTES.md e docs/ATUALIZACAO.md. Faça backup prévio desses arquivos, regressão e backup final privado com `php cli/backup.php`. Confirme status das integrações e das unificações separadamente. Preserve permissões de arquivos estáticos existentes.
- Se necessário, reverta os arquivos alterados a partir do backup anterior correspondente, sem restaurar indiscriminadamente bancos de dados. Valide a restauração de bancos em ambiente descartável; não modifique as habilitações para realizar a consolidação.

## RC.10 — consolidação técnica

A RC.10 não altera schema, permissões ou interface. Os novos módulos são CLI de auditoria, segurança, recuperação, desempenho e revisão, e seus testes. Depois que RC.10.1–10.5 estiverem homologadas, instalar apenas VERSION, README.md, CHANGELOG.md, docs/TESTES.md e docs/ATUALIZACAO.md do mesmo commit. Preservar configuração privada, bancos, chaves e arquivos públicos.

Antes da instalação documental: executar release-gate.php e release-security.php (ambos CLI), e conferir status de integrações e unificações. Depois: conferir VERSION = 1.0.0-rc.10, gerar backup com cli/backup.php e verificar seu identificador com cli/release-restore.php verify BACKUP_ID. Não executar restauração em bancos cadastrados nem repetir testes destrutivos. Não executar init, importação, carga demo ou habilitação automática. Se o backup falhar, investigar antes de considerar a implantação concluída. Em rollback documental, preservar os bancos e a configuração.

Esta consolidação é uma candidata a lançamento; valide o checklist visual e a decisão de escopo em TESTES.md antes da versão estável.

## 1.0.0 — lançamento controlado

Pré-requisitos: RC.10 consolidada e ajustes de Minha conta, olho da senha e proposta implantados (até commit 52b176d2bace54c52cf12ec0ccdcbe200f852a5c), confirmação do escopo controlado pelo operador e janela ociosa. A consolidação troca apenas VERSION, README.md, CHANGELOG.md, docs/TESTES.md e docs/ATUALIZACAO.md. Não altera código operacional, registros, configuração, credenciais, schema ou permissões. Preserve os arquivos estáticos públicos e as habilitações.

Antes de consolidar: backup dos cinco arquivos, lint de public/index.php, regressão local (não repetir testes de escrita em produção), cli/release-gate.php e cli/release-security.php; status de integração/unificação. Se qualquer teste falhar, interrompa. Gerar e verificar backup dos quatro bancos com cli/backup.php e cli/release-restore.php verify BACKUP_ID. Conferir VERSION = 1.0.0 depois da instalação, sem executar init, importação, DDL, restauração real ou ativação automática. Se houver necessidade de rollback documental, restaurar os cinco arquivos do backup anterior e investigar sem sobrescrever bancos.

A versão estável destina-se ao lançamento controlado descrito em TESTES.md; a validação móvel e de impressão é amostral e os demais limites de homologação permanecem.
