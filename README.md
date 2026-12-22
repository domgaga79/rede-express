# Rede Express — Gestão de redes de proteção

[Arquitetura e ambiente de homologação](docs/ARQUITETURA.md)

[![Rede Express - qualidade](https://github.com/domgaga79/rede-express/actions/workflows/quality.yml/badge.svg)](https://github.com/domgaga79/rede-express/actions/workflows/quality.yml)

**Bacuri Digital | versão 1.0.0 — lançamento controlado**

Aplicação web responsiva em PHP 8.2+ e MariaDB/MySQL, sem VPS e sem dependências Composer. Reimplementação do fluxo de orçamento do sistema Rede & Cia com arquitetura SaaS. Não sobrescreve o legado.

[Conhecer os módulos da Rede Express](https://rede.bacuridigital.com/) · A página também permite solicitar uma demonstração.

## Funcionalidades
- Administração geral: empresas ativas/bloqueadas, plano, mensalidade contratada e vencimento. Provisionamento manual seguro via terminal.
- Banco central com usuários e cadastro de empresas, mais um banco operacional exclusivo por empresa e credenciais cifradas. Cada requisição operacional resolve o banco pela sessão e cadastro central; não pelo ID informado na URL.
- Clientes, imóveis, orçamentos com até 300 ambientes, cálculo por item, desconto à vista, parcelamento sem desconto, duplicação, CSV, proposta imprimível (salvar em PDF pelo navegador), link WhatsApp com mensagem.
- CRM por situação com pesquisa, totais, cinco oportunidades iniciais por etapa e expansão individual, agenda, equipes, materiais, movimentações de estoque e saldos, financeiro com contas e pagamentos registrados manualmente, garantias, auditoria básica.
- Inteligência comercial, financeira, operacional e de estoque; central gerencial com 36 indicadores, filtros, CSV UTF-8 protegido contra fórmulas e impressão/PDF pelo navegador. Relatórios exclusivos do gestor, por empresa.
- Fluxo integrado RC.7/RC.8, exclusivo do gestor de empresa expressamente habilitada: agendamento, consumo integrado, recebíveis, custos históricos de materiais, garantias e fluxo centralizado por serviço.
- Central de pendências por serviço, nove categorias, prioridades no dashboard, indicadores de cobertura por etapa e exportação CSV filtrada, somente leitura e exclusiva do gestor habilitado.
- Personalização da marca, preço padrão e informações comerciais da empresa, usuários gestor/operador, mudança de senha.
- Landing page animada e identidade visual próprias. Galeria com captura real do CRM em produção e imagens históricas renderizadas localmente.

## Instalação
Leia [docs/INSTALACAO-CPANEL.md](docs/INSTALACAO-CPANEL.md). O diretório público deve ser exclusivamente `public/`. Nunca exponha `private/`, `cli/`, arquivos SQL ou o config com credenciais. O ZIP não inclui dados reais, senhas originais ou configuração de produção.

## Desenvolvimento
`php tests/calc.php` verifica as regras principais de cálculo. `php tests/legacy-validation.php` cobre o fallback de preço e a rejeição de divergências financeiras e de área com dados sintéticos. Execute ambos antes do deploy. Os testes HTTP locais foram executados em uma cópia com adaptador SQLite de teste (arquivo tests/sqlite-adapter.php), pois o ambiente local não disponibilizava PDO MySQL. O adaptador não é carregado pelo produto. O deploy MariaDB e a homologação HTTP de unificação na demonstração e dos relatórios RC.6, do piloto RC.7, do controle RC.8 e do acompanhamento RC.9 foram confirmados pelo operador em 17/12/2026; a homologação visual e de impressão recebeu validação amostral posterior (ver seção 1.0.0 e checklist). Na etapa inicial, o JavaScript e a responsividade em navegador não foram testados de ponta a ponta; verificações visuais posteriores no servidor estão registradas na seção 1.0.0. As telas PNG foram renderizadas a partir do HTML/CSS retornado pelo PHP com dados fictícios, com ajustes de layout para o renderizador e sem execução de JS.

## Escopo e limites
MVP implantado, com versão 1.0.0 preparada para lançamento controlado; homologação integral de todos os cenários não realizada. Cobrança manual (sem gateway, fatura ou suspensão automática por vencimento), CRM de orçamentos (sem leads externos), PDF pelo navegador (sem arquivo PDF gerado no servidor), WhatsApp por link (sem API), estoque e financeiro básicos (sem NF-e, conciliação, trava geral de saldo negativo, integração bancária ou apuração contábil por serviço; no piloto RC.7 há bloqueio de baixa integrada sem saldo e custo histórico de materiais), auditoria parcial. Não há upload de anexos, recuperação por e-mail, MFA ou gestão granular de permissões. O operador acessa os módulos operacionais, inclusive financeiro, e o gestor também configura usuários e marca. Sem exclusão de registros na interface. A migração precisa de revisão de divergências de valores, registros inválidos e dados duplicados. Não importa senhas legadas, logs ou arquivos anexos; usuários novos devem ser cadastrados.

## Direitos autorais e licenciamento

Copyright (c) 2026 Bacuri Digital - Iuri Abreu Garcia.

Todos os direitos reservados sobre o codigo
proprietario de titularidade de seus autores.

A disponibilizacao publica do repositorio nao
constitui concessao de licenca comercial gratuita.

O uso comercial do codigo proprietario depende
de autorizacao expressa ou licenciamento.

Licencas anteriores, componentes de terceiros
e direitos previstos nos termos do GitHub
permanecem respeitados.

Contratacao: https://bacuridigital.com

All rights reserved over original proprietary code.
Third-party licenses remain unaffected.

Consulte [COPYRIGHT.md](COPYRIGHT.md).

Não inclui arquivos de terceiros do sistema antigo.

## Galeria

### CRM / Funil — captura real da versão 0.1.9

![CRM em produção com dados fictícios](docs/screenshots/crm-producao.webp)

### Histórico visual — versão inicial

As imagens abaixo são prévias históricas renderizadas a partir do HTML/CSS do sistema, com dados fictícios e sem execução de JavaScript. Elas ilustram os módulos, mas não representam a interface atual da versão 1.0.0.

| Painel | Orçamentos |
|---|---|
| ![Painel histórico](docs/screenshots/dashboard.png) | ![Orçamentos históricos](docs/screenshots/orcamentos.png) |

| Agenda | Estoque |
|---|---|
| ![Agenda histórica](docs/screenshots/agenda.png) | ![Estoque histórico](docs/screenshots/estoque.png) |

| Financeiro | Garantias |
|---|---|
| ![Financeiro histórico](docs/screenshots/financeiro.png) | ![Garantias históricas](docs/screenshots/garantias.png) |

## Atualizações

Consulte [CHANGELOG.md](CHANGELOG.md) e [docs/ATUALIZACAO.md](docs/ATUALIZACAO.md).

### Segurança da RC.3
Limites de login por IP/e-mail e por IP, expiração por inatividade (30 minutos) e duração máxima (12 horas), remoção do cookie ao sair. Sessões anteriores exigem novo login. Execute `php tests/auth-security.php`. A validação HTTP autenticada e concorrência da unificação passaram na demonstração na RC.5.1; os relatórios RC.6 passaram na homologação HTTP. Esses testes não cobrem todas as operações nem substituem auditoria independente.

### Produtividade RC.4
Clientes, imóveis e orçamentos com pesquisa no banco, paginação de 25/50/100 linhas e ordenação. Orçamentos com filtros de situação e período; CSV continua exportando todos os registros. Histórico por cliente com imóveis e orçamentos. Valores orçados não são receitas. Rotina opcional `php cli/backup.php` para backups locais; configure cron após teste. Importador utiliza identificação do imóvel quando o cliente histórico não foi informado, sem unificar tais clientes automaticamente.

### Qualidade RC.5
Painel de revisão exclusivo do gestor: normalização, sugestões de duplicidade, identificação genérica e comparação de contatos e vínculos. Diagnóstico somente leitura, limitado a 2.000 clientes por empresa. Nomes semelhantes são comparados por inicial; contatos exatos também cruzam iniciais. Não confirma identidade nem unifica registros automaticamente. Execute `php tests/quality.php`.

### Unificação RC.5.1
Unificação manual exclusiva do gestor, com escolha de campos, auditoria e reversão condicionada à integridade dos vínculos. Consulte `php cli/merge-admin.php status`; prepare com `prepare SLUG` e habilite explicitamente com `enable SLUG --confirm=SLUG` após backup e autorização do responsável. `disable SLUG` bloqueia novas operações, desde que não haja unificação ativa. Não habilite empresas reais automaticamente. Testes MariaDB, permissões HTTP e concorrência entre dois POSTs aprovados na demonstração em 17/12/2026. SQL direto e scripts externos exigem manutenção. Ainda não é uma certificação de segurança nem homologação integral do produto.

### Inteligência gerencial RC.6
- Comercial: métricas por criação do orçamento, comparação do intervalo anterior, funil, rankings e oportunidades. Rascunhos históricos sem revisão não compõem o denominador de aprovação.
- Financeiro: caixa realizado por pagamento, pendências e vencimentos; resultado de caixa não equivale a lucro contábil ou saldo bancário.
- Operacional: agenda, situação atual, equipes, pendências em atraso e próximos sete dias; sem data real de conclusão, não mede pontualidade.
- Estoque: saldo até hoje, consumo no período, reposição e estimativas ao custo cadastrado. Não é avaliação contábil nem soma unidades diferentes.
- Central gerencial: 36 indicadores, exportação CSV por período e empresa, impressão pelo navegador. O filtro de período não transforma saldos ou situações atuais em fotografias históricas.
- Sem migração de schema; unificação permanece habilitada somente na demonstração na instalação homologada.
- Em 17/12/2026 o operador confirmou consultas e CSV nas três empresas, regressões e homologação HTTP (acesso gestor, bloqueio anônimo/operador, CSRF, filtro inválido, exportação sem cache e isolamento de CSV em duas empresas). Testes de impressão, responsividade/mobile, carga e auditoria independente não concluídos. A versão é uma candidata a lançamento, não uma certificação de segurança.

### Fluxo integrado RC.7 e controle RC.8
- RC.7.1: gestor agenda instalação a partir de orçamento aprovado, com prévia, confirmação, trava e verificação de conflitos.
- RC.7.2: baixa de materiais por instalação em execução ou concluída; quantidade decimal, saldo suficiente, custo unitário histórico, vínculo e bloqueio de duplicidade.
- RC.7.3: geração de contas a receber à vista pelo valor líquido ou cartão pelo bruto, parcelas em centavos e vencimentos mensais; pagamento efetivo continua manual.
- RC.7.4: custos por serviço, referência comercial e margem após materiais, N/D para dados incompletos; despesas financeiras separadas para evitar dupla contagem. Não calcula lucro líquido.
- RC.7.5: emissão de garantia com validade explícita, instalação concluída, origem auditada e proteção contra duplicidades; situação e observações ficam no pós-venda.
- RC.7.6: fluxo centralizado somente leitura, filtros, etapas independentes e acesso aos módulos; integração não significa pagamento integral nem garantia vigente. Cabeçalhos da tabela corrigidos e CSS confirmado no desktop.
- Homologação PHP, MariaDB descartável e HTTP das seis etapas confirmada pelo operador em 17/12/2026. A homologação funcional do piloto ocorreu em demo-segura. Na RC.8, a Bacuri Digital (`bacuri`) foi incluída no escopo controlado e a ativação/desativação administrativa foi homologada, sem gerar lançamentos reais. A Rede&Cia permanece fora do escopo. Os módulos manuais continuam disponíveis.
- As novas tabelas de consumo, recebíveis e garantias integradas foram inicialmente preparadas na demonstração; na RC.8.4 a estrutura também foi preparada nas outras duas empresas, sem ativação automática. Não executar migrações indiscriminadas. Prévia, CSRF, isolamento, transações, testes de duplicidade e limpeza de registros fictícios não substituem auditoria independente, teste de carga ou homologação mobile completa.

### Administração e prontidão RC.8
- Controle por empresa, bloqueio por padrão, confirmação por identificador e senha administrativa, auditoria e desativação que alcança sessões existentes.
- Diagnóstico estrutural somente leitura: tabelas, colunas, chaves, vínculos e InnoDB. Não constitui certificação de integridade operacional.
- Preparação RC.8.4 restringe o DDL a cinco tabelas integradas, com backup recente e trava de escrita. As três empresas possuem 12 tabelas básicas e 5 integradas compatíveis; os registros da Rede&Cia foram confrontados por assinatura antes e depois.
- Estado ao concluir RC.8.5: demo-segura habilitada, bacuri elegível e desabilitada, redeecia bloqueada. Posteriormente o administrador habilitou explicitamente Bacuri; na RC.9 os dois ambientes habilitados passaram pela homologação de leitura. A Rede&Cia permanece bloqueada. A unificação de cadastros tem controle separado, não alterado aqui.
- A homologação HTTP da liberação Bacuri verificou permissões, ativação/desativação, auditoria e preservação de registros; não executou escrita operacional integrada na empresa real. Testes de carga, restauração integral, auditoria independente e homologação mobile/impressão continuam pendentes.

### Acompanhamento operacional RC.9
- Central de pendências (`?p=pendencias-servico`): nove categorias, busca literal, filtro por categoria, paginação e ordem por prioridade. Cada ocorrência representa uma categoria por orçamento aprovado ou concluído; o número de registros envolvidos é exibido separadamente.
- Alertas na visão geral: atrasos, revisões de registros e etapas pendentes com atalhos filtrados. Estado vazio explícito; não confundir ausência de ocorrências com certificação de integridade.
- Fluxo por serviço (`?p=fluxo-servico`): indicadores para instalação ativa, conclusão, consumo validado, recebíveis e garantias integradas, com denominador comum de orçamentos elegíveis no período de criação. Situação atual, sem contar instalações canceladas como ativas. Etapas independentes: recebíveis não significam pagamento; garantia emitida não significa vigência; indicadores não certificam lucro ou integração completa.
- CSV de pendências (`?p=pendencias-servico-csv`): todos os resultados dos filtros, sem limite de página; UTF-8 com BOM, separador ponto e vírgula, proteção contra fórmulas em campos de texto, cache privado desabilitado e cabeçalho mesmo sem registros.
- RC.9 é somente leitura, sem migração de schema e sem alteração das permissões. Na implantação homologada em 17/12/2026, demo-segura e bacuri estavam habilitadas e redeecia bloqueada; regressões e testes HTTP confirmados pelo operador, com registros operacionais e auditoria administrativa preservados. Testes MariaDB usaram bancos descartáveis removidos. Não houve homologação de escrita integrada em empresa real.
- A validação visual completa em desktop/mobile, impressão, carga, restauração integral da versão e auditoria independente continuam pendentes. Consulte TESTES.md e ATUALIZACAO.md em docs/.

### RC.10 — revisão para lançamento

- Integridade: 126 verificações nos três bancos operacionais (42 por empresa), sem ocorrências de integridade. Na Rede&Cia, 92 apontamentos históricos de cálculo foram revisados: 81 itens e 11 totais, dentro dos limites documentados; valores originais preservados.
- Segurança da implantação: 27 verificações locais/HTTP, zero pendências, incl. bloqueio de arquivos privados, cabeçalhos, cookies, rotas anônimas e CSRF.
- Recuperação: quatro dumps e configuração conferidos; restauração demonstrativa em banco exclusivo, 18 tabelas e 481 registros idênticos à origem; banco e usuário descartáveis removidos.
- Desempenho: 33 operações/99 amostras sequenciais, zero falhas ou revisões; maior tempo local PHP/SQL 40,89 ms. Sem teste de carga.
- Revisão final: 32 scripts de regressão aprovados, gate com zero pendências, perímetro reconfirmado e backup rede-20261217-202409-6b572d íntegro.
- Estado da implantação: integrações Bacuri e demo-segura habilitadas; Rede&Cia bloqueada. Unificações só na demonstração. Nenhuma ativação, DDL ou recálculo histórico nesta versão.
- A RC.10 é candidata a lançamento, não certificação de segurança nem lançamento comercial irrestrito. A aprovação visual desktop/mobile/impressão completa, carga simultânea, auditoria independente, recuperação integral em ambiente isolado e escrita integrada real ainda têm escopos pendentes. Consulte docs/TESTES.md.

### 1.0.0 — lançamento controlado (17/12/2026)

- Base de código: RC.10 consolidada, com identificação da sessão no cabeçalho e Minha conta, visibilidade de senha no login e apresentação brasileira da proposta. Não houve alteração de autenticação, schema, regras de cálculo ou permissões por esses ajustes.
- Homologação visual na demonstração: 25 telas de navegação, edição e proposta em desktop; controle mostrar/ocultar senha verificado ao vivo; prévia de impressão de proposta #4 em uma página, sem corte aparente; tela inicial da proposta e edição #62 (início e rodapé) verificadas pelo operador em viewport emulado de 429 × 667. Não se afirma cobertura de todas as telas mobile, dispositivos físicos, PDF multipágina ou execução de escrita real.
- Escopo de implantação: Bacuri e demo-segura com integrações habilitadas; Rede&Cia bloqueada; unificação habilitada só na demonstração. A versão não libera novos fluxos nem altera dados históricos.
- A designação 1.0.0 identifica o lançamento controlado do MVP, não auditoria independente, certificação, SLA ou aceite de implantação irrestrita. Carga concorrente, recuperação integral em ambiente isolado dos bancos reais/central e escrita integrada em empresa real continuam pendentes.
- A consolidação documental precisa de aprovação do operador, revisão final no cPanel e backup verificado; siga docs/ATUALIZACAO.md. Os resultados de cada etapa RC acima são históricos.

## CI no GitHub

O [workflow de qualidade](.github/workflows/quality.yml) executa lint PHP 8.4 e cinco testes de regras com dados fictícios: cálculos, limites de login e sessão, validação de importação histórica, listagens e qualidade cadastral. Não conecta ao banco nem executa testes HTTP, migrações ou deploy. A homologação de integração continua descrita em [docs/TESTES.md](docs/TESTES.md).
