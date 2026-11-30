<?php
/**
 * Remoção limpa. Por segurança, NADA é apagado a menos que o administrador
 * tenha marcado a flag em Configurações (option `chronotask_purge_on_uninstall`).
 * Os arquivos do vault só são apagados com a flag extra `chronotask_purge_vault`.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( ! get_option( 'chronotask_purge_on_uninstall' ) ) {
	return;
}

require_once __DIR__ . '/includes/Database/Schema.php';
require_once __DIR__ . '/includes/Security/PermissionManager.php';
require_once __DIR__ . '/includes/Security/SecureStorage.php';

\ChronoTask\Database\Schema::drop_all();
\ChronoTask\Security\PermissionManager::remove_roles();

if ( get_option( 'chronotask_purge_vault' ) ) {
	\ChronoTask\Security\SecureStorage::purge();
}

foreach ( array(
	'chronotask_db_version',
	'chronotask_vault_path',
	'chronotask_vault_resolved',
	'chronotask_vault_suffix',
	'chronotask_max_upload_mb',
	'chronotask_purge_on_uninstall',
	'chronotask_purge_vault',
) as $option ) {
	delete_option( $option );
}
