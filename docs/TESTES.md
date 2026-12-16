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
