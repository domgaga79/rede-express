# Arquitetura Rede Express

SaaS PHP/MySQL para gestão de empresas de redes de proteção, com separação de banco por empresa.

```mermaid
flowchart LR
  U[Gestor ou operador] --> W["Aplicação PHP public/"]
  G[Administrador geral] --> W
  W --> B[Bootstrap e autenticação]
  B --> C[(Banco central)]
  B --> T[Contexto da empresa]
  T --> A[(Banco empresa A)]
  T --> D[(Banco empresa B)]
  T --> M[CRM, orçamento, operação e financeiro]
  M --> T
  CLI[CLI de administração e migração] --> C
  CLI --> T
```

| Componente | Responsabilidade |
|---|---|
| [public/](../public/) | Única raiz web; interface e recursos públicos |
| [private/bootstrap.php](../private/bootstrap.php) | Inicialização da aplicação |
| [private/central.sql](../private/central.sql) | Estrutura central |
| [private/tenant.sql](../private/tenant.sql) | Estrutura da empresa |
| [private/auth-security.php](../private/auth-security.php) | Controles de autenticação |
| [private/commercial.php](../private/commercial.php) | Regras comerciais |
| [private/service-flow.php](../private/service-flow.php) | Fluxo de operação |
| [cli/](../cli/) | Administração, migração, backup e verificações |
| [tests/](../tests/) | Testes de domínio, integração e HTTP |

## Decisões

- Bancos separados reduzem a exposição cruzada; o contexto e as permissões ainda precisam ser verificados.
- O arquivo privado de configuração e a chave de criptografia são externos ao Git e à raiz web. Sua restauração deve acompanhar o plano de recuperação.
- PHP compartilhado no cPanel; não depende de um servidor de aplicação Node residente.
- A migração do Rede & Cia é opcional e controlada, com prévia e revisão de valores históricos.

## Operação e evidências

Utilize os guias existentes: [instalação](INSTALACAO-CPANEL.md), [atualização](ATUALIZACAO.md) e [testes](TESTES.md). Prepare o banco central e os bancos fictícios em ambiente isolado, sem reutilizar credenciais do legado. O [CI aprovado](https://github.com/domgaga79/rede-express/actions/runs/50427081987) cobre lint e cinco testes isolados; não substitui os testes HTTP/MariaDB, auditoria, carga e restauração documentados.

Não implica implantação, auditoria ou homologação comercial irrestrita.
