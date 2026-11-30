# ChronoTask (plugin WordPress)

SPA de tarefas, projetos, timesheet, calendário e Gantt em `/chronotask/`.

## Estado
- [x] Núcleo: `Activator`, `Schema` (15 tabelas), `Router`, `SecureStorage`, `PermissionManager`, `Plugin`, `Helper`
- [ ] Controllers REST (`includes/Api`) e `AuthGuard`
- [ ] Módulos JS (`assets/js`) e CSS compilado

## Vault de anexos
Ordem de resolução: `CHRONOTASK_VAULT_PATH` (wp-config.php) → option `chronotask_vault_path` →
`dirname(ABSPATH)/chronotask-vault/` → fallback em `wp-content/chronotask-vault-<aleatório>/`
(usado quando `open_basedir` bloqueia acima de ABSPATH). Todo vault recebe `.htaccess`, `web.config` e `index.php`.
Em **Nginx** o `.htaccess` não vale: bloqueie o fallback com `location ~ /chronotask-vault- { deny all; }`.

## Testes
```bash
php tests/vault-test.php default /caminho/temporario
php -d open_basedir=/caminho/temporario/site/public_html:$PWD tests/vault-test.php default /caminho/temporario
```
