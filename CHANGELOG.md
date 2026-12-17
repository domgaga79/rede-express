# Histórico

## 1.0.0-rc.2 — 2026-12-16
- Importação legada: fallback do preço geral, bloqueio de valores zerados indevidamente, divergências financeiras superiores a R$ 10 e divergências de área acima da tolerância. Registros discrepantes exigem revisão manual; não há conversão automática de unidades.
- Prompts no STDERR para preservar o CSV; testes sintéticos de regressão e validação compartilhada.
- Ações das tabelas: rótulos sem quebra de palavra em tela.
- Nenhuma alteração de schema. Não reimporte bancos já migrados.
- Hotfixes anteriores implantados em cPanel, conforme relatório do operador. Testes da RC.2 e homologação autenticada ainda pendentes.

## 1.0.0-rc.1 — 2026-12-16
Consolidação dos patches distribuídos: OpenSSL AES-256-GCM; navegação orçamento/proposta; menu e marca; cálculos individuais; landing animada; layout responsivo; CRM com busca, totais, expansão e grade sem rolagem horizontal. CSS específico do CRM 0.1.9 prevalece sobre regras anteriores. Carga demonstrativa opcional preservada. Nenhuma migração de schema nova.

Candidata à homologação: testes de navegador mobile, isolamento e operações autenticadas em MariaDB continuam necessários.
