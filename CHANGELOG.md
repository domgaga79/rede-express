# Histórico

## 1.0.0 — 2026-12-17 (lançamento controlado)
- Identificação do nome, perfil e e-mail da sessão no cabeçalho; Minha conta com dados do usuário e troca de senha.
- Login com botão acessível para mostrar/ocultar senha localmente, ocultação inicial e após envio.
- Proposta em formato brasileiro para medidas, área e desconto, dados empresariais vazios sem separadores soltos, garantia não informada explícita, tabela com rolagem independente e estilo de impressão.
- Regressões de cálculo/listagem e lint confirmadas no cPanel após os ajustes; revisão visual desktop da demonstração, prévia de impressão de uma proposta e amostras responsivas de proposta/edição em 429 × 667.
- Consolidação sem DDL, recálculo, ativação ou alteração de permissões. Aprovação/instalação controlada pelo operador; limitações de cobertura documentadas em docs/TESTES.md.

## 1.0.0-rc.10 — 2026-12-17
- RC.10.1: auditoria somente leitura, 126 verificações e revisão de diferenças históricas da Rede&Cia sem alterar os valores.
- RC.10.2: 27 verificações da implantação HTTP e configuração, zero pendências.
- RC.10.3: manifesto e gzip dos quatro dumps, restauração isolada da demonstração, 18 tabelas e 481 registros conferidos, limpeza confirmada.
- RC.10.4: 33 operações e 99 amostras locais PHP/SQL, nenhuma revisão/falha, máximo observado 40,89 ms.
- RC.10.5: 32 scripts de regressão aprovados, correção de inclusão duplicada do verificador, gate e segurança aprovados e backup final anterior à consolidação conferido.
- Sem DDL, mudança de permissões ou permissões adicionais de integração/unificação. A etapa de publicação estável é separada; limites de homologação constam em docs/TESTES.md.

## 1.0.0-rc.9 — 2026-12-17
- RC.9.1: central de pendências por serviço (nove categorias, busca literal, escopo aprovado/concluído, prioridade e paginação).
- RC.9.2: alertas operacionais no dashboard com totais de atrasos, revisões e etapas pendentes e atalhos filtrados.
- RC.9.3: indicadores de acompanhamento por orçamento elegível no fluxo por serviço, período, denominador comum e etapas independentes.
- RC.9.4: CSV UTF-8 com BOM, filtros, todas as páginas, ordenação, proteção contra fórmulas, cache desabilitado e cabeçalho para resultado vazio.
- Testes de regras, MariaDB descartável (RC.9.1, 9.3 e 9.4) e HTTP das quatro etapas confirmados pelo operador. Contas temporárias removidas, bancos de teste excluídos, registros operacionais de demo-segura e bacuri e auditoria administrativa preservados.
- Somente leitura, sem migração de schema ou alteração de permissões. Bacuri e demonstração habilitadas, Rede&Cia fora do escopo. Não houve homologação operacional de escrita integrada em empresa real. Auditoria independente, carga, restauração integral e validação visual/mobile/impressão continuam pendentes.

## 1.0.0-rc.8 — 2026-12-17
- RC.8.1: controle central explícito por empresa, bloqueio padrão, auditoria e desativação imediata dos fluxos sem remover proteções.
- RC.8.2: administração visual com confirmação por slug e senha, proteção contra estado divergente e histórico; ajustes da tabela de orçamentos, data de cadastro original, área e moeda sem quebra, status separado de ações.
- RC.8.3: diagnóstico somente leitura de estrutura por empresa.
- RC.8.4: preparação restrita a cinco tabelas mediante backup conferido, trava e retomada segura. As três empresas passaram no diagnóstico 12/12 + 5/5; registros da Rede&Cia comparados antes/depois sem divergência.
- RC.8.5: liberação seletiva da Bacuri, controles independentes e manutenção das proteções manuais após desativação. Testes preliminares, MariaDB descartável e HTTP confirmados pelo operador. A Bacuri foi desabilitada ao final, contas temporárias removidas e auditoria preservada. Rede&Cia permanece bloqueada.
- Sem homologação de escrita operacional integrada em empresa real; não houve liberação permanente automática. Auditoria independente, carga, restauração integral e validação mobile/impressão continuam pendentes.

## 1.0.0-rc.7 — 2026-12-17
- RC.7.1: agendamento a partir de orçamento aprovado, prévia, confirmação e conflitos de agenda.
- RC.7.2: consumo por instalação, saldo, custo unitário histórico e bloqueios de duplicidade.
- RC.7.3: recebíveis à vista/cartão, centavos exatos, vencimentos mensais e pagamento manual.
- RC.7.4: custos históricos de materiais, referência comercial, margem parcial, N/D e caixa separado; relatório somente leitura.
- RC.7.5: emissão de garantia com validade explícita, origem auditada, proteção do vínculo e acompanhamento pelo pós-venda.
- RC.7.6: visão centralizada do fluxo, filtro, pendências, etapas independentes, atalhos e tabela responsiva; correção de quebra de cabeçalhos e versão de cache do CSS.
- Homologação PHP, MariaDB e HTTP das seis etapas confirmada pelo operador em 17/12/2026, com dados fictícios e limpeza das contas de teste. Piloto permanece exclusivo do gestor de demo-segura, sem habilitação real.
- Arquivos estáticos públicos devem ser legíveis pelo Apache (0644); correção confirmada por HTTP 200, Content-Type text/css e captura desktop. Banco real não recebeu as novas tabelas do piloto.
- Permanecem pendentes a homologação mobile/ impressão completa, auditoria independente, teste de carga e liberação controlada para empresas reais.

## 1.0.0-rc.6 — 2026-12-17
- RC.6.1–6.2: dashboard comercial, comparação de períodos equivalentes, funil por situação, ranking de clientes/ambientes, oportunidades e tratamento de históricos sem revisão.
- RC.6.3: inteligência financeira com pagamentos realizados, pendências, vencimentos e horizontes de 7/15/30 dias.
- RC.6.4: desempenho operacional por equipe, agenda, conclusão e pendências, sem inferir prazo real de conclusão.
- RC.6.5: saldo, consumo, alertas de reposição e valor estimado ao custo atual cadastrado.
- RC.6.6: central gerencial (36 indicadores), filtros, CSV com proteção de textos contra fórmulas e impressão/PDF pelo navegador; acesso exclusivo de gestor e sem alteração de schema.
- Cards de relatórios responsivos e valores monetários sem quebra intencional.
- Homologação funcional e HTTP confirmada em 17/12/2026 pelo operador; exportação filtrada comparada ao resultado local, isolamento entre duas empresas e usuários temporários removidos. Unificação continua bloqueada nas empresas reais.
- Homologação visual completa e impressão, auditoria independente e teste de carga permanecem pendentes.

## 1.0.0-rc.5.1 — 2026-12-17
- Unificação manual de clientes com escolha dos campos, prévia validada, preservação dos vínculos e auditoria transacional.
- Reversão com verificações de alterações posteriores; histórico filtrável; confirmação explícita e autorização de gestor por empresa.
- Trava cooperativa nos POSTs empresariais e scripts oficiais de importação/provisionamento; SQL direto e scripts externos exigem manutenção.
- Ativação administrativa individual, desabilitada por padrão. Migração da tabela de auditoria por empresa.
- Homologação em MariaDB e HTTP na demonstração: operador bloqueado, CSRF, contenção CLI/HTTP, dois POSTs concorrentes com um único sucesso, reversão integral dos registros testados. Não constitui auditoria independente nem teste de carga.

## 1.0.0-rc.5 — 2026-12-17
- Painel de qualidade de clientes, exclusivo do gestor, com comparação lado a lado e acesso ao histórico.
- Normalização de nomes e contatos, sugestões por pontuação e tratamento separado de identificações genéricas.
- Diagnóstico somente leitura, limitado a 2.000 clientes; sem alteração de schema. Unificação e reversão ainda não implementadas.

## 1.0.0-rc.4 — 2026-12-16
- Pesquisa parametrizada, ordenação e paginação no banco para clientes, imóveis e orçamentos.
- Filtros de situação e data de criação dos orçamentos; histórico paginado por cliente, com imóveis e valor orçado.
- Importador usa identificação histórica do imóvel quando o nome do cliente está vazio; sem deduplicação automática nesse caso.
- Rotina opcional de backup local dos bancos cadastrados, configuração e manifesto, com retenção diária/semanal/mensal.
- Sem alterações de schema. Testes unitários de listagens adicionados; homologação autenticada e visual pendente.

## 1.0.0-rc.3 — 2026-12-16
- Limitação adicional de autenticação por IP (40 solicitações em 15 minutos), mantendo o limite de 8 por IP/e-mail; IP contabiliza também logins bem-sucedidos.
- Sessões autenticadas expiram após 30 minutos de inatividade ou 12 horas de duração; sessões anteriores exigem novo login. Logout remove o cookie. Sessões somente por cookies.
- Testes sintéticos de regras de autenticação. Sem alteração de schema. Homologação autenticada e concorrência em MariaDB pendentes; backups automáticos ainda não implementados.

## 1.0.0-rc.2 — 2026-12-16
- Importação legada: fallback do preço geral, bloqueio de valores zerados indevidamente, divergências financeiras superiores a R$ 10 e divergências de área acima da tolerância. Registros discrepantes exigem revisão manual; não há conversão automática de unidades.
- Prompts no STDERR para preservar o CSV; testes sintéticos de regressão e validação compartilhada.
- Ações das tabelas: rótulos sem quebra de palavra em tela.
- Nenhuma alteração de schema. Não reimporte bancos já migrados.
- Hotfixes anteriores implantados em cPanel, conforme relatório do operador. Testes da RC.2 e homologação autenticada ainda pendentes.

## 1.0.0-rc.1 — 2026-12-16
Consolidação dos patches distribuídos: OpenSSL AES-256-GCM; navegação orçamento/proposta; menu e marca; cálculos individuais; landing animada; layout responsivo; CRM com busca, totais, expansão e grade sem rolagem horizontal. CSS específico do CRM 0.1.9 prevalece sobre regras anteriores. Carga demonstrativa opcional preservada. Nenhuma migração de schema nova.

Candidata à homologação: testes de navegador mobile, isolamento e operações autenticadas em MariaDB continuam necessários.
