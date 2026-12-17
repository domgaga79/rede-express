# Histórico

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
