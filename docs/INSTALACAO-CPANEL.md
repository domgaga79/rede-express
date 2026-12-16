# Instalação em rede.bacuridigital.com

## Pré-requisitos
- cPanel SoftHost, PHP 8.2+ (recomendado 8.4), extensões PDO, pdo_mysql, sessão, OpenSSL, JSON.
- SSL válido para o subdomínio, acesso ao terminal e MySQL Databases.
- Banco central e banco **separado** por empresa, cada um com usuário MySQL restrito exclusivamente ao próprio banco. Não reutilizar o usuário do legado, nem fornecer privilégios globais. Confirme a quantidade de bancos permitida pelo plano.
- Backup do sistema e banco originais. Não extraia o pacote no domínio redeecia.bacuridigital.com.

## 1. Envio e estrutura
Envie `Rede-Express-1.0.0-rc1-cPanel.zip` para o diretório HOME pelo Gerenciador de Arquivos e abra o terminal:

```bash
cd "$HOME"
unzip -n Rede-Express-1.0.0-rc1-cPanel.zip
cd "$HOME/rede-express"
php -v
php -m | grep -Ei 'pdo_mysql|openssl|session'
```

No menu Domínios do cPanel, crie `rede.bacuridigital.com` com document root **`/home/bacuridi/rede-express/public`** (ajuste o usuário se for outro). Não compartilhe o document root. Se o domínio já existir e a interface não permitir alterar a raiz, solicite a alteração ao suporte; não publique a pasta inteira nem mova `private` para dentro da raiz web. Se a versão CLI do PHP for diferente da versão MultiPHP, use o executável correspondente fornecido pela hospedagem (ex. `/opt/cpanel/ea-php84/root/usr/bin/php`).

## 2. Banco central
Crie um banco vazio, por exemplo `bacuridi_rede_core`, e um usuário com acesso somente a ele. Em seguida:

```bash
cd "$HOME/rede-express"
cp -n private/config.example.php private/config.php
chmod 600 private/config.php
php -r '$p="private/config.php";$c=require $p;if($c["key"]==="GERAR_COM_COMANDO"){$c["key"]=bin2hex(random_bytes(32));file_put_contents($p,"<?php\nreturn ".var_export($c,true).";\n");chmod($p,0600);}' 
```

Edite `private/config.php` (Gerenciador de Arquivos, não cole a senha no chat). Configure database, user e password; preserve a chave gerada automaticamente. Mantenha `https => true` em produção. Faça backup seguro e separado dessa chave; perder a chave impede a leitura das credenciais dos tenants.

```bash
php cli/manage.php init
```

Informe e-mail e senha forte inédita do administrador geral (12–72 bytes). Não use credenciais do legado. Execute `init` apenas uma vez, em banco vazio. Se falhar durante a criação das tabelas, confira o banco e recomece em um banco vazio antes de inserir dados.

## 3. Empresas de teste
Crie no cPanel dois bancos vazios e usuários distintos, por exemplo `bacuridi_rede_demo_a` e `bacuridi_rede_demo_b`. Para cada um, rode:

```bash
php cli/manage.php empresa
```

Para a primeira empresa, use slug `demo-horizonte`, nome `Horizonte Redes - Demonstração`, banco e usuário exclusivos, e-mail de gestor exclusivo e senha forte. Para a segunda, slug `demo-segura`, nome `Rede Segura - Demonstração`, outro banco/usuário/e-mail/senha. Senhas são solicitadas pelo terminal, sem eco.

```bash
php cli/manage.php demo demo-horizonte
php cli/manage.php demo demo-segura
```

Esse comando somente aceita slugs `demo-*` e bases ainda sem clientes. Não use em produção real.

## 4. Teste e acesso
- Landing: https://rede.bacuridigital.com/
- Login: https://rede.bacuridigital.com/?p=login
- Administração: https://rede.bacuridigital.com/admin/ (login com conta superadministradora)
- Confira SSL, login/logout, criação e alteração de usuário, logo, preço, cliente, imóvel, orçamento com 21 ambientes, desconto, cartão, impressão/PDF, CSV e WhatsApp. Confira também CRM, agenda, equipe, materiais, movimentação, financeiro e garantia.
- Em duas janelas privadas, entre em cada empresa e crie um registro exclusivo na A. Confirme que não está visível na B e que alterar o ID em URL não acessa o banco da A. Confirme que bloquear empresa no painel geral derruba o acesso e que operador não acessa personalização/usuários/auditoria.
- Valide os cálculos contra orçamentos conhecidos, erros do PHP, exibição no desktop e no celular, e geração do PDF pelo navegador. Confira se as URLs `/private/config.php`, `/cli/manage.php` e `/private/central.sql` retornam 404/403. Não disponibilize comercialmente antes de concluir a homologação.

## 5. Migração opcional da Rede & Cia
A migração não é automática. Crie uma empresa real com banco próprio vazio, usando `php cli/manage.php empresa`. Solicite ao suporte um usuário de leitura do banco legado ou restaure uma cópia em banco isolado. Não use as credenciais expostas no dump. Faça primeiro uma simulação (não grava):

```bash
php cli/import-legacy.php redeecia > "$HOME/rede-migracao-previa.csv"
```

Informe banco de origem, usuário e senha. Revise os totais históricos versus os recalculados, as linhas inválidas e os preços por ambiente. O legado tem dados incompletos e preços que podem divergir entre os modos individual e múltiplo. O importador utiliza preço por item quando informado, com fallback para o preço padrão, recalcula áreas e valores e mantém valores históricos nas observações. Não converte status antigos inexistentes: usa Rascunho. Não importa senhas ou logs. O identificador legado é único; não execute importações simultâneas.

Após backup do destino e conferência da prévia, execute:

```bash
php cli/import-legacy.php redeecia --apply > "$HOME/rede-migracao-aplicada.csv"
```

Confira os registros que precisam de revisão. Não elimine o original. A rotina escreve somente no destino. Não publique os CSV de migração.

## 6. Operação
- Novas empresas: crie banco e usuário exclusivos no cPanel e execute `php cli/manage.php empresa`.
- Reset de senha: `php cli/manage.php reset` (somente administrador do servidor).
- Backup: dump do central e de cada banco, mais chave e config guardados criptografados e fora da raiz web; teste restauração regularmente.
- Antes de atualizar, faça backup e não sobrescreva `private/config.php`. Não use `unzip -o` no original.
- Defina política de privacidade, termos, preço, fluxo de cobrança e canal comercial antes do lançamento. O e-mail de contato da landing é `iuri@bacuridigital.com` (consta do projeto original; confirme se é o canal comercial desejado).
