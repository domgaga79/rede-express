# Validação da versão 0.1.0

| Teste | Resultado |
|---|---|
| PHP lint | OK |
| Cálculo por item, desconto, 21 ambientes, medidas inválidas | OK |
| Login e sessão, dados demo, renderização HTML | OK em adaptação SQLite local |
| Criação de orçamento de R$ 300,00 e visualização da proposta | OK em adaptação SQLite local |
| Empresa B não acessa orçamento exclusivo da empresa A | OK em adaptação SQLite local |
| Requisição POST com CSRF inválido | HTTP 403 |
| Superadministrador não acessa rota operacional | HTTP 404 |
| MySQL/MariaDB e deploy cPanel | Pendente de homologação |
| Interação JavaScript / navegador Chromium / mobile | Pendente (política local bloqueou navegação) |
| Migração real e divergências históricas | Pendente de revisão com cópia do banco |
| Auditoria independente / teste de carga / gateway de cobrança | Não realizados |

As imagens foram obtidas renderizando HTML/CSS produzido pela aplicação com dados fictícios. O renderizador não executa JavaScript; o layout flexível foi adaptado para a ferramenta de renderização. Não são capturas de um ambiente de produção nem evidência de aprovação visual em navegadores.

## Consolidação 1.0.0-rc.1
- Sintaxe de todos os PHP e JavaScript: OK.
- Cálculos, desconto, 21 ambientes e medidas inválidas: OK.
- OpenSSL AES-GCM: ida e volta e rejeição de adulteração: OK.
- Produção: registros demonstrativos e instalação dos patches confirmados pelo operador; CRM 0.1.9 aprovado visualmente no desktop.
- Integração MariaDB da versão consolidada, testes mobile, isolamento autenticado e auditoria de segurança: pendentes. Não é uma certificação de segurança.

## 1.0.0-rc.2
- Operador confirmou HTTP 200, lint do importador anterior à refatoração, conexões a bancos distintos, migração e auditoria financeira por tolerância, e integridade gzip do backup pós-migração. Não equivale a teste de restauração nem a teste de autorização entre sessões.
- Executar `php tests/calc.php` e `php tests/legacy-validation.php` na versão RC.2.
- Homologar importação com dados sintéticos em banco descartável, incluindo repetição sem duplicação, falhas de gravação e revisão manual de discrepâncias. Importação não é atômica por registro de ponta a ponta; conferir clientes/imóveis órfãos em caso de falha.
- Testar login gestor/operador, CSRF, sessão, tentativa de acesso a ID de outra empresa, orçamento, proposta, CRM, botão Editar e mobile. Não executar testes destrutivos sobre dados reais.

## RC.3
A RC.2 teve lint e testes de cálculo/validação executados com sucesso no ambiente implantado, conforme relato do operador. O backup de um banco operacional foi restaurado em banco descartável e os totais e contagens coincidiram. As rotas privadas testadas responderam 403/404. Isso não equivale a certificação de segurança.
Para RC.3: `php tests/auth-security.php` verifica regras puras. Testar login, logout, expiração, bloqueio e concorrência em ambiente descartável; não provocar bloqueios em usuários/IPs de produção. Testar autorização autenticada entre tenants. Nenhuma migração de schema necessária.

## RC.4
RC.3 teve lint, testes de regras e atributos de cookie confirmados pelo operador. Backup multitenant executado manualmente e hashes conferidos; cron configurado, execução periódica ainda não comprovada. Importador recebeu ajuste de identificação histórica. Para RC.4 executar `php tests/listings.php` e testes anteriores. Homologar filtros, paginação, histórico, CSV completo, navegação mobile e isolamento autenticado. Não confundir teste de regras puras com teste SQL real.

## RC.5
RC.4 teve lint, testes de regras e disponibilidade HTTP confirmados pelo operador. RC.5: executar `php tests/quality.php` e os testes anteriores; validar painel com gestor, ausência de acesso por operador, paginação e isolamento de empresas em sessão autenticada. O diagnóstico é heurístico e limitado a 2.000 clientes; não altera registros. A unificação transacional e a reversão ficam para uma etapa posterior.

## RC.5.1 — prévia de unificação
O teste isolado `tests/merge-mariadb.php` foi aprovado em MariaDB pelo operador; banco descartável removido. A rota `?p=revisar-unificacao&a=ID&b=ID` é somente leitura e restrita ao gestor. Execute `php tests/merge-review.php`; homologue seleção do principal, pares inválidos, acesso por operador e isolamento entre empresas. A execução da unificação e da reversão não está disponível na interface. Não executar o núcleo em produção sem janela de manutenção e controle dos escritores concorrentes. VERSION permanece RC.5 até conclusão.

### Trava cooperativa de escrita
Execute `php tests/tenant-write-lock.php` em horário ocioso: duas conexões ao banco demo-segura, sem alterações de dados. Valida exclusão mútua e liberação. POSTs autenticados de empresas passam a adquirir a trava; scripts CLI e SQL direto ainda não participam. A interface de revisão segue somente leitura; não habilitar unificação até integrar os escritores restantes e testar conflitos entre requisições HTTP. VERSION permanece RC.5.

### Piloto RC.5.1 — confirmação e reversão
Instalar client-merge.php, merge-pilot.php, merge-review.php e index.php. A execução exige gestor, slug demo-segura, tabela cliente_unificacoes e marcador privado merge-pilot.enabled. Criar tabela exclusivamente na demo sob trava cooperativa; manter scripts CLI de escrita e SQL direto parados durante o piloto. Testar com dois clientes fictícios novos, cada um com imóvel e orçamento; confirmar, conferir totais e reverter imediatamente. Testar também POST sem confirmação, operador, mudança de dados após prévia e acesso por outra empresa. Remover marcador ao concluir. Não habilita empresas reais. VERSION permanece RC.5 até homologação final.

### RC.5.1 — scripts administrativos
`cli/import-legacy.php` adquire trava no destino inclusive em simulação; `cli/manage.php empresa|demo` adquire trava no banco empresarial. SQL direto, scripts antigos ou locais e comandos de restauração não são cobertos: devem ser executados em manutenção, com outros escritores interrompidos. Não repetir importação real como teste. Homologação em 17/12/2026: operações demo #1 e #2 revertidas pela interface e vínculos e valores conferidos pelo operador, inclusive endereço escolhido na segunda operação. Repetir teste de integração descartável após mudança dos campos e validar permissões e concorrência HTTP antes da liberação real.

## RC.5.1 — conclusão da homologação em 17/12/2026
O operador confirmou lint, regressões, teste MariaDB descartável, combinação de campos e reversão pela interface, autorização por perfil, CSRF, contenção CLI/HTTP e concorrência de dois POSTs independentes: uma operação aceita e uma rejeitada, auditoria única, restauração integral dos registros fictícios comparados. A tabela de auditoria foi preparada em todas as empresas, com habilitação restrita à demonstração. Contagens e agregados da empresa real conferidos sem divergências; não equivale a checksum de todos os registros. `tests/merge-http.php` e `tests/merge-http-race.php` são específicos da demonstração implantada, criam contas temporárias e exigem janela ociosa. Não executar contra dados reais. Comando de ativação administrativa introduzido após esses testes: requer validação antes de uso real. Testes de carga, auditoria independente e homologação mobile completa permanecem pendentes.

## RC.6 — homologação de inteligência gerencial (17/12/2026)
Conforme saídas do terminal fornecidas pelo operador, lint e regressões das seis etapas aprovados no servidor cPanel/MariaDB. Consultas de todos os módulos e CSV gerencial confirmados nas três empresas.

| Validação | Resultado |
|---|---|
| `php tests/commercial.php` | OK: períodos, métricas, comparação |
| `php tests/financial-report.php` | OK: filtros, referências, horizontes |
| `php tests/operational-report.php` | OK: filtros, equipes, conclusão |
| `php tests/stock-report.php` | OK: filtros, saldo, reposição e estimativas |
| `php tests/management-report.php` | OK: 36 indicadores, CSV, fórmulas e N/D |
| Consulta SQL dos relatórios nas três empresas | OK |
| `php tests/reports-http.php` | OK: anônimo/operador bloqueados, gestor autorizado, CSRF e método POST rejeitado |
| CSV HTTP | OK: data inválida rejeitada, download sem cache, conteúdo idêntico à consulta local |
| Isolamento HTTP | OK: parâmetros de outra empresa não alteram CSV em ambas as sessões testadas |
| Usuários temporários | Removidos pelo teste |
| Unificação | Habilitada somente em demo-segura; bacuri e redeecia desabilitadas |
| Conferência visual, mobile e PDF | Pendente |
| Carga, auditoria independente e homologação completa do produto | Pendente |

A demonstração retornou 62 orçamentos, 25 instalações e 15 materiais; o relatório da Rede&Cia retornou 856 orçamentos, 786 clientes com orçamento e R$ 1.658.249,01 de volume líquido histórico, sem revisão da situação comercial. Os agregados coincidiram com verificações anteriores, não equivalendo a checksum de todos os registros.

`tests/reports-http.php` é um teste CLI específico da instalação homologada. Executar em horário ocioso, com cURL, HTTPS e as empresas demo-segura e bacuri ativas. Cria contas temporárias nesses ambientes e as remove; não acessa Rede&Cia durante o teste HTTP. Não use o teste para provocar bloqueios de autenticação. Dados comerciais não são gravados pelo teste. A comparação exata de CSV pressupõe ausência de alterações simultâneas durante a execução.

Checklist visual: nos cinco relatórios, validar desktop e mobile, filtro e limpar, legibilidade dos cards monetários e rolagem de tabelas; na central, imprimir/salvar PDF e conferir ausência de menu, cortes de colunas e identificação de empresa/período. Não considerar o marcador data-print como confirmação de saída PDF.

## RC.7 — homologação do piloto (17/12/2026)

Conforme saídas de terminal fornecidas pelo operador, as seis etapas foram aprovadas na instalação cPanel/MariaDB, com usuários temporários e dados fictícios removidos. Testes de banco foram executados em bancos descartáveis e removidos. A demonstração foi o único tenant com novas tabelas RC.7.

| Etapa | Regras PHP | MariaDB descartável | HTTP na demonstração |
|---|---|---|---|
| RC.7.1 Agendamento | `tests/schedule-pilot.php` OK | `tests/schedule-mariadb.php` OK | `tests/schedule-http.php` OK |
| RC.7.2 Consumo | `tests/consumption-pilot.php` OK | `tests/consumption-mariadb.php` OK | `tests/consumption-http.php` OK |
| RC.7.3 Recebíveis | `tests/receivable-pilot.php` OK | `tests/receivable-mariadb.php` OK | `tests/receivable-http.php` OK |
| RC.7.4 Custos e margem | `tests/service-cost-report.php` OK | `tests/service-cost-mariadb.php` OK | `tests/service-cost-http.php` OK |
| RC.7.5 Garantias | `tests/warranty-pilot.php` OK | `tests/warranty-mariadb.php` OK | `tests/warranty-http.php` OK |
| RC.7.6 Fluxo | `tests/service-flow.php` OK | `tests/service-flow-mariadb.php` OK | `tests/service-flow-http.php` OK |

- Testes de integração usam bancos descartáveis vazios com sufixo específico e recusam bancos cadastrados. Nunca apontar para bancos operacionais. Os testes HTTP são específicos da instalação HTTPS com demo-segura e bacuri ativas; exigem janela ociosa, cURL, permissões e tabelas piloto preparadas. Criam contas temporárias, dados fictícios e, onde aplicável, auditoria; verificam a limpeza. Em caso de falha de limpeza, revisar os identificadores reportados, sem exclusão genérica.
- Confirmados bloqueio anônimo, operador na nova emissão/consulta, gestor de outra empresa, CSRF, confirmação e prévia conforme etapa; consumo/recebíveis/garantia de vínculo único, rollback pelo teste SQL, e fluxos de leitura sem mutação. O agendamento impede conflitos e não usa data real de conclusão (a data da agenda não comprova a execução).
- Pagamento manual permanece separado do valor comercial. A margem após materiais não é lucro; dados incompletos retornam N/D. O fluxo não executa etapas automaticamente nem presume pagamento/validade atual.
- A captura desktop da listagem de fluxo confirmou cabeçalho Custos sem quebra; após corrigir a permissão pública de app.css para 0644, HTTP 200 e Content-Type text/css foram confirmados. Não usar 0600 para CSS, JS, imagens e outros arquivos estáticos servidos pelo Apache.
- Backup anterior à tabela de garantia confirmado: rede-20261217-154038-bd26ae. Backup final da RC.7 será executado no servidor após a consolidação. Teste de restauração desta versão, carga, auditoria independente e homologação integral mobile/impressão não foram concluídos.

## RC.8 — consolidação da administração de integrações (17/12/2026)

Resultados informados pelo operador da instalação cPanel, sem certificação independente:

| Etapa | Resultado |
|---|---|
| RC.8.1 controle central | testes de regras, MariaDB descartável e HTTP OK |
| RC.8.2 administração visual | confirmação, senha, CSRF, estado divergente, HTTP OK |
| RC.8.3 prontidão | regras e HTTP OK; metadados somente leitura |
| RC.8.4 preparação | regras, MariaDB descartável, idempotência e preparação estrutural das três empresas OK |
| RC.8.5 liberação Bacuri | regras, MariaDB descartável, regressão e HTTP OK |

- RC.8.4: backup da Rede&Cia rede-20261217-163506-f8ff4c; comparação por assinatura dos registros originais antes/depois passou. As três empresas apresentaram 12/12 tabelas básicas e 5/5 integradas.
- RC.8.5: backup prévio rede-20261217-164925-42b0a1; teste HTTP habilitou/desabilitou apenas Bacuri, eventos centrais #6 e #7, confirmou isolamento, preservou registros operacionais, removeu contas temporárias.
- Estado final: demo-segura habilitada, bacuri desabilitada mas elegível, redeecia bloqueada. A unificação mantém seu controle separado.
- Executar testes HTTP somente em janela ociosa, com Bacuri inicialmente desabilitada e demo-segura habilitada; não abrir sessão operacional real enquanto o teste ativar temporariamente a Bacuri. Não executar testes MariaDB em banco cadastrado. A homologação HTTP RC.8.5 não gerou lançamentos operacionais reais.
- Testar regras: integration-control.php, integration-admin.php, integration-readiness.php, integration-prepare.php e regressões schedule-pilot.php, consumption-pilot.php, receivable-pilot.php, warranty-pilot.php, service-cost-report.php e service-flow.php em tests/.
- Teste completo de restauração, auditoria independente, carga, mobile e impressão continuam pendentes.

## RC.9 — acompanhamento operacional (17/12/2026)

Resultados confirmados nos logs fornecidos pelo operador do servidor cPanel; não equivalem a certificação independente.

| Etapa | Regras PHP | MariaDB descartável | HTTP |
|---|---|---|---|
| RC.9.1 Pendências | `tests/service-pending.php` OK | `tests/service-pending-mariadb.php` OK | `tests/service-pending-http.php` OK |
| RC.9.2 Alertas | `tests/dashboard-alerts.php` OK | Reutiliza consultas homologadas da RC.9.1 | `tests/dashboard-alerts-http.php` OK |
| RC.9.3 Indicadores | `tests/service-tracking.php` OK | `tests/service-tracking-mariadb.php` OK | `tests/service-tracking-http.php` OK |
| RC.9.4 CSV | `tests/service-pending-csv.php` OK | `tests/service-pending-csv-mariadb.php` OK | `tests/service-pending-csv-http.php` OK |

- Bancos descartáveis com sufixos _rede_pendingtest, _rede_trackingtest e _rede_pendingcsvtest: criação, execução e remoção confirmadas. Nunca usar banco cadastrado.
- HTTP: acesso gestor nas empresas habilitadas, superadministrador/operador/Rede&Cia bloqueados nas rotas de serviço, busca e filtros, identidade externa ignorada, CSRF e POST autenticado bloqueados nas rotas de leitura. RC.9.2 ocultou alertas em perfis não autorizados.
- RC.9.3: múltiplas instalações, cancelamentos, registros manuais, datas futuras, período, percentuais independentes da paginação e ausência de serviços. RC.9.4: comparação do CSV HTTP com consulta local, todas as páginas, ordem, UTF-8, caracteres especiais e proteção contra fórmulas (regras e MariaDB), filtros, cache desabilitado e arquivo vazio com cabeçalho.
- HTTP verificou assinaturas das tabelas operacionais de demo-segura e bacuri e preservação do controle/auditoria administrativa. Contas temporárias removidas. Testes não alteram lançamentos nem alternam habilitações; não executar em horário com usuários gravando dados, pois a verificação de integridade compara o estado antes/depois.
- Estado ao final: bacuri CONTROLADO/SIM, demo-segura PILOTO/SIM, redeecia BLOQUEADO/NAO. Não executar automaticamente o teste RC.8.5 que exige Bacuri inicialmente desabilitada. A unificação tem controle independente.
- Sem DDL novo. A consolidação documental e backup final não substituem o teste de restauração em ambiente descartável. Homologação visual/mobile/impressão completa, carga, auditoria independente e escrita operacional integrada em empresa real não foram concluídas.

## RC.10.1 — auditoria de integridade (17/12/2026)

- Regras PHP e MariaDB descartável aprovados segundo os logs do servidor; banco de teste removido.
- `php cli/release-audit.php`: 42 verificações em cada empresa; 12/12 tabelas básicas e 5/5 integradas; nenhuma ocorrência de integridade nas três empresas. Bacuri e demo-segura sem ocorrências de revisão.
- Rede&Cia: 81 ocorrências de cálculo de itens (46 orçamentos afetados; todos os itens históricos), 72 de área (diferença máxima de 0,001 m²), 9 de valor (máximo R$ 0,01), nenhuma medida ou preço inválido. Outros 11 apontamentos de totais de orçamento: área e bruto iguais à soma dos itens, líquido armazenado R$ 0,01 menor que o recalculado em cada caso (R$ 0,11 no conjunto).
- As diferenças são compatíveis com precisão/arredondamento históricos, sem comprovação definitiva da regra de origem. Preservar os valores importados; não recalcular, sobrescrever ou habilitar integrações da Rede&Cia automaticamente. As ocorrências são contagens por regra, não registros únicos.
- Auditoria e diagnóstico complementar executados em leitura; nenhuma alteração operacional relatada. Relatório local: rede-auditoria-20261217-173708.txt.

## RC.10.2 — verificação do perímetro HTTP (preparada)

- `php tests/release-security.php`: testes locais dos classificadores de estado HTTP, redirecionamento, cabeçalhos, CSP, cookie e catálogo de sondas.
- `php cli/release-security.php`: configuração privada, HTTPS com certificado validado, HEAD de caminhos privados, login anônimo, cabeçalhos, atributos do cookie, rotas protegidas, POST sem CSRF e CSS público.
- Sem autenticação, sem tentativas de senha, sem seguir redirecionamentos e sem exibir corpo de resposta ou cookies. O aplicativo pode criar sessões anônimas normalmente. O CLI não escreve dados operacionais e não altera permissões.
- HTTP 403/404 em caminhos privados é o resultado esperado. Outros estados são pendências a investigar, não prova por si só de vazamento. O teste é específico da instalação rede.bacuridigital.com, precisa da extensão curl e não substitui auditoria independente, testes autenticados, restauração de backup ou carga. Homologação no cPanel pendente.

### Resultado RC.10.2 (17/12/2026)

- Lint e testes de regras aprovados no cPanel; 27 verificações HTTP/locais executadas, zero pendências.
- Onze caminhos privados retornaram 403/404, cinco rotas protegidas redirecionaram para login (303), POST sem CSRF retornou 403, CSS retornou 200 com tipo esperado. Cabeçalhos, CSP e atributos do cookie aprovados. Sem tentativas de login.

## RC.10.3 — verificação e restauração isolada (preparada)

- `php tests/release-restore.php` valida manifesto fechado, nomes, hashes e escopo das permissões.
- `php cli/release-restore.php verify BACKUP_ID` confere acesso privado, SHA-256 da configuração e dos quatro dumps, integridade gzip e bloqueio concorrente da rotina de backup. Não executa a configuração do backup nem importa dados.
- O ensaio `php cli/release-restore.php demo BACKUP_ID --confirm=bacuridi_rede_restoretest` recebe por stdin a senha de um usuário descartável exclusivamente dedicado a esse banco de teste e exige banco vazio não cadastrado, origem demo-segura com identidade exata e ausência de privilégios extras. Nenhum banco cadastrado é destino.
- Executar em janela ociosa com backup recente. Compara a estrutura (SHOW CREATE TABLE), contagens e hash de todas as linhas, ordenadas pela chave primária, entre a demonstração atual e a restauração. Também compara a origem antes/depois. Não imprime linhas, hashes de dados ou senhas. Se a origem mudou desde o backup, a comparação pode falhar mesmo com dump recuperável. Em falha após início da importação, recriar exclusivamente o destino descartável antes de repetir.
- Verificar todos os dumps não equivale a restaurá-los: somente demo-segura é importada neste ensaio. Não testa recuperação integral do central, da chave ou dos bancos reais, nem a aplicação em um ambiente restaurado. Remover banco e usuário descartáveis após aprovação; nenhuma habilitação modificada pela rotina.

### Resultado RC.10.3 (17/12/2026)

- Lint, testes preliminares, quatro dumps gzip/SHA-256 e hash da configuração aprovados, backup rede-20261217-173115-b04a6d.
- Banco e usuário exclusivos bacuridi_rede_restoretest criados. Restauração de demo-segura aprovada: 18 tabelas, 481 registros, estrutura e conteúdo integralmente iguais, origem preservada.
- A recuperação dos demais bancos não foi executada; limpeza do destino e usuário descartáveis ainda precisa ser confirmada.

## RC.10.4 — baseline de desempenho (preparada)

- `php tests/release-performance.php`: primeira amostra, mediana, máximo, três execuções, resultado estável e critérios de revisão.
- `php cli/release-performance.php`: três medições sequenciais de cada função de listagem (25 registros), relatórios e central gerencial, nas três empresas com identidade fixa. Pendências, indicadores e alertas apenas nas empresas habilitadas. Transações READ ONLY com snapshot; limite de 3 segundos por instrução MariaDB, configuração apenas da sessão.
- Registra primeira execução, mediana e máximo, sem imprimir registros. Limiar de triagem escolhido para este ensaio: mediana >= 500 ms ou máximo >= 1000 ms. EXPLAIN resume passos, varreduras ALL, temporárias, filesort e maior estimativa de linhas. Tais indicadores não justificam índices automaticamente.
- Executar em horário ocioso. Código de saída 0 sem revisões/falhas; 1 falha; 2 revisão de latência. Sem DDL, alteração de permissões ou escrita de dados empresariais.
- Mede PHP/SQL localmente, sem renderização, HTTP autenticado, concorrência, estresse ou garantias de escalabilidade. Homologação no servidor pendente.

### Resultado RC.10.4 (17/12/2026)

- Lint e testes preliminares aprovados. 33 operações, 99 amostras sequenciais, zero revisões de latência e zero falhas.
- Maior tempo observado: 40,89 ms (central gerencial, demo-segura); maior mediana 35,31 ms (funil e rankings, Rede&Cia). Na Bacuri, maior tempo 12,93 ms.
- EXPLAIN identificou varreduras, temporárias e ordenações; com os volumes atuais não houve motivo medido para DDL/novos índices. Reavaliar quando o volume crescer. Não é teste de carga ou tempo de página.
- Integrações permaneceram habilitadas na Bacuri e demonstração, bloqueadas na Rede&Cia. O operador confirmou remoção do banco e usuário descartáveis da RC.10.3 (status 1 em ambos).

## RC.10.5 — revisão final da instalação (preparada)

- `php tests/release-gate.php`: regra de baseline fechado.
- `php cli/release-gate.php`: confere catálogo das três empresas, identidade, conta ativa, estado independente das integrações/unificações, compatibilidade estrutural, 42 regras por empresa e ocorrências do baseline. Na Rede&Cia exige 81 itens e 11 totais históricos, sem medidas/preços inválidos, diferenças de área até 0,001 m² por item, valores até R$ 0,01 por item e diferença de R$ 0,01 por orçamento com bruto/área preservados. A comparação é de regras e contagens, não certificação individual dos registros históricos.
- Executar em janela ociosa; qualquer divergência de baseline requer diagnóstico humano. Não altera registros, permissões, módulos ou versão.
- Regredir testes unitários locais indicados na instalação, verificar perímetro HTTP e gerar/validar backup final. Não repetir testes que criam usuários ou alteram estado de empresas sem planejamento.
- Limites remanescentes: segurança independente, carga simultânea, recuperação integral de bancos reais/central em ambiente isolado, validação visual mobile/impressão completa e escrita integrada em empresa real. A revisão não autoriza liberar Rede&Cia ou habilitar unificação em empresa real. O comando legado de habilitação de unificação ainda exige VERSION RC.5.1; a revisão não modifica esse controle.
- A revisão final ainda não foi executada no servidor; VERSION permanece 1.0.0-rc.9 até a consolidação posterior.

### Resultado RC.10.5 — 17/12/2026

- 32 scripts de regressão aprovados. A tentativa inicial do gate parou antes do diagnóstico por inclusão duplicada de integration-control.php; correção com require_once e teste de dependências publicada em b71101a949dfeb838fda3ba89ab527f39ce93cf4. Novo teste e execução PHP aprovados.
- Gate: catálogo, identidade, conta ativa, estados administrativos, 42 regras por empresa e limites das 92 ocorrências históricas da Rede&Cia confirmados; zero pendências. Segurança HTTP repetida: 27/27, zero pendências.
- Backup rede-20261217-202409-6b572d: quatro dumps gzip/SHA-256 e configuração íntegros. Este backup antecede a consolidação de VERSION; gerar e conferir novo backup após a atualização documental.
- Estado confirmado: bacuri e demo-segura com integrações habilitadas; redeecia bloqueada. Unificação habilitada apenas na demonstração, tabelas preparadas nas três. Nenhuma alteração de estado.
- RC.10 tecnicamente homologada nos critérios acima. Antes de declarar 1.0.0 estável, obter aprovação explícita da validação visual desktop/mobile e impressão/PDF em demonstração e do escopo de lançamento. Testes de carga concorrente, auditoria independente, recuperação integral e operação integrada em empresa real permanecem limitações, e não são certificados por este gate.

### Checklist de aceitação manual

Em demo-segura, com dados fictícios: login/logout e navegação via desktop/mobile; listagem de orçamentos, filtros, moeda/área/data, versões e ações; edição e proposta/impressão PDF, sem dados cortados; CRM, agenda, financeiro, estoque, garantias e relatórios; dashboards, pendências e fluxo por serviço; telas administrativas com perfis autorizados. Não utilizar registros reais para validações de escrita nem liberar empresas adicionais. Registrar resultado e eventuais correções antes da decisão de lançamento.

## 1.0.0 — aceitação visual e lançamento controlado (17/12/2026)

| Verificação | Evidência |
|---|---|
| RC.10.5 | 32 scripts de regressão aprovados; gate 0 pendências; segurança 27/27 |
| Identificação de sessão | Instalação e lint confirmados pelo operador; superadministrador e gestor observados no cabeçalho; Minha conta verificada na demonstração |
| Visibilidade da senha | Lint no servidor; controle ao vivo alternou password → text → password, sem inserir senha durante o teste |
| Navegação desktop | 25 telas do gestor em demo-segura, além de edição e proposta; inspeção visual e de largura sem estouro horizontal observado nessas páginas |
| Ajustes da proposta | Lint, cálculo e listagem aprovados pelo operador; CSS HTTP 200; proposta #4 revisada com valores originais e formato brasileiro |
| Impressão | Captura do operador mostra prévia de proposta #4 com uma página, tabela e totais completos, sem menu e ações |
| Responsividade amostral | Capturas do operador, viewport emulado 429 × 667: topo da proposta #4 e início/rodapé do formulário #62, campos e ações adaptados |

A cobertura móvel é amostral; não houve verificação visual integral de todas as tabelas, abertura do menu emulada, PDF multipágina, dispositivos físicos ou todos os navegadores. A prévia de impressão não equivale a validar um arquivo PDF salvo. O lançamento 1.0.0 é controlado, com escopo administrativo preservado; não implica auditoria independente, teste de carga concorrente, recuperação integral dos quatro bancos em ambiente isolado ou certificação de escrita integrada em empresa real.

A instalação final requer nova execução do gate, perímetro HTTP, testes e backup verificado. Se houver nova ocorrência ou mudança de estado administrativo, interrompa e diagnostique. A aprovação de lançamento não autoriza integrações na Rede&Cia nem unificação em empresas reais.
