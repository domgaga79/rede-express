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
