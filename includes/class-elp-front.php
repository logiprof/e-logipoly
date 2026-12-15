<?php
/**
 * Pages plein écran : l'appli des élèves (/e-logipoly/) et la vue beamer de l'enseignant (/e-logipoly/beamer/).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ELP_Front {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'render' ), 0 );
	}

	public static function rewrite() {
		add_rewrite_rule( '^e-logipoly/beamer/?$', 'index.php?elp_view=beamer', 'top' );
		add_rewrite_rule( '^e-logipoly/?$', 'index.php?elp_view=app', 'top' );
		if ( get_option( 'elp_rewrite' ) !== ELP_VERSION ) {
			flush_rewrite_rules( false );
			update_option( 'elp_rewrite', ELP_VERSION );
		}
	}

	public static function query_vars( $vars ) {
		$vars[] = 'elp_view';
		return $vars;
	}

	public static function url( $code = '' ) {
		$base = get_option( 'permalink_structure' ) ? home_url( '/e-logipoly/' ) : add_query_arg( 'elp_view', 'app', home_url( '/' ) );
		return $code ? add_query_arg( 'code', $code, $base ) : $base;
	}

	public static function beamer_url( $groupe ) {
		$base = get_option( 'permalink_structure' ) ? home_url( '/e-logipoly/beamer/' ) : add_query_arg( 'elp_view', 'beamer', home_url( '/' ) );
		return add_query_arg( 'g', $groupe, $base );
	}

	public static function render() {
		$view = get_query_var( 'elp_view' );
		$view = $view ? $view : sanitize_key( $_GET['elp_view'] ?? '' ); // phpcs:ignore
		if ( 'app' !== $view && 'beamer' !== $view ) {
			return;
		}
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // extensions de cache (FlyingPress, WP Rocket…) : ne pas garder l'appli en cache
		}
		header( 'X-Robots-Tag: noindex, nofollow' );
		$v   = ELP_VERSION;
		$cfg = array(
			'rest'   => esc_url_raw( rest_url( ELP_Rest::NS ) ),
			'logo'   => LP_URL . 'assets/logo-clair.svg',
			'logo_sombre' => LP_URL . 'assets/logo-sombre.svg',
			'icone'  => LP_URL . 'assets/icone.svg',
			'services' => LP_URL . 'assets/services/',
			'v'        => ELP_VERSION,
		);
		if ( 'beamer' === $view ) {
			$g = sanitize_key( wp_unslash( $_GET['g'] ?? '' ) ); // phpcs:ignore
			if ( ! is_user_logged_in() ) {
				auth_redirect();
			}
			if ( ! $g || ! LP_Admin::can_manage( $g ) || ! ELP_DB::groupe_virtual( $g ) ) {
				wp_die( 'Cette partie e-logiPOLY est introuvable, ou elle appartient à un autre enseignant.', 'e-logiPOLY', array( 'response' => 403 ) );
			}
			$cfg['groupe'] = $g;
			$cfg['nonce']  = wp_create_nonce( 'wp_rest' );
			$ref           = wp_get_referer();
			$cfg['retour'] = $ref ? $ref : admin_url( 'admin.php?page=logipoly&groupe=' . $g );
			$cfg['app']    = self::url();
		} else {
			$cfg['code'] = isset( $_GET['code'] ) ? strtoupper( preg_replace( '/[^A-Za-z]/', '', wp_unslash( $_GET['code'] ) ) ) : ''; // phpcs:ignore
		}
		header( 'Content-Type: text/html; charset=utf-8' );
		?><!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#23272D">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<title><?php echo 'beamer' === $view ? 'e-logiPOLY · Beamer' : 'e-logiPOLY'; ?></title>
<link rel="icon" type="image/svg+xml" href="<?php echo esc_url( LP_URL . 'assets/icone.svg' ); ?>">
<link rel="apple-touch-icon" href="<?php echo esc_url( LP_URL . 'assets/icone-180.png' ); ?>">
<style>
@font-face{font-family:"Archivo Expanded";src:url(<?php echo esc_url( LP_URL . 'assets/fonts/ArchivoExpanded-ExtraBold.woff2' ); ?>) format("woff2");font-weight:800;font-display:swap}
@font-face{font-family:"Archivo Expanded";src:url(<?php echo esc_url( LP_URL . 'assets/fonts/ArchivoExpanded-SemiBold.woff2' ); ?>) format("woff2");font-weight:600;font-display:swap}
@font-face{font-family:"Archivo Expanded";src:url(<?php echo esc_url( LP_URL . 'assets/fonts/ArchivoExpanded-Light.woff2' ); ?>) format("woff2");font-weight:300;font-display:swap}
@font-face{font-family:Inter;src:url(<?php echo esc_url( LP_URL . 'assets/fonts/Inter-Variable.woff2' ); ?>) format("woff2");font-weight:100 900;font-display:swap}
</style>
<link rel="stylesheet" href="<?php echo esc_url( ELP_URL . 'assets/elp.css?v=' . $v ); ?>">
</head>
<body class="elp-<?php echo esc_attr( $view ); ?>">
<div id="elp" aria-live="polite"><div class="elp-boot"><img src="<?php echo esc_url( LP_URL . 'assets/logo-sombre.svg' ); ?>" alt="e-logiPOLY" width="180"><span class="elp-spin" aria-hidden="true"></span></div></div>
<script>window.ELP_CFG = <?php echo wp_json_encode( $cfg ); ?>;</script>
<script src="<?php echo esc_url( ELP_URL . 'assets/elp-board.js?v=' . $v ); ?>"></script>
<script src="<?php echo esc_url( ELP_URL . 'assets/elp-rules.js?v=' . $v ); ?>"></script>
<script src="<?php echo esc_url( ELP_URL . 'assets/elp-' . $view . '.js?v=' . $v ); ?>"></script>
</body>
</html>
		<?php
		exit;
	}
}
