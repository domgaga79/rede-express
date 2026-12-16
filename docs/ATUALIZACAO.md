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
