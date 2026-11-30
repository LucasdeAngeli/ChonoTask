<?php
/**
 * Shell da SPA. Isolado do tema: NÃO chama wp_head()/wp_footer().
 */
defined( 'ABSPATH' ) || exit;

use ChronoTask\Core\Helper;
use ChronoTask\Core\Router;

$config = wp_json_encode( Router::client_config(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
$theme  = Router::client_config()['theme'];
?><!DOCTYPE html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>" class="<?php echo 'dark' === $theme ? 'dark' : ''; ?>">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex,nofollow">
	<title>ChronoTask</title>
	<link rel="preconnect" href="https://fonts.googleapis.com">
	<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@600;700;800&family=Material+Symbols+Outlined">
	<link rel="stylesheet" href="<?php echo esc_url( Helper::asset_url( 'css/chronotask.css' ) ); ?>?v=<?php echo esc_attr( Helper::asset_version( 'css/chronotask.css' ) ); ?>">
</head>
<body class="bg-surface text-on-surface">
	<div id="ct-app"></div>
	<script type="application/json" id="ct-config"><?php echo $config; // phpcs:ignore WordPress.Security.EscapeOutput -- JSON com flags HEX_*. ?></script>
	<?php if ( is_readable( CHRONOTASK_DIR . 'assets/js/app.js' ) ) : ?>
	<script type="module" src="<?php echo esc_url( Helper::asset_url( 'js/app.js' ) ); ?>?v=<?php echo esc_attr( Helper::asset_version( 'js/app.js' ) ); ?>"></script>
	<?php endif; ?>
</body>
</html>
