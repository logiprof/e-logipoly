<?php
/**
 * Plugin Name: e-logiPOLY
 * Plugin URI: https://github.com/logiprof/e-logipoly
 * Description: La version entièrement virtuelle de logiPOLY : le plateau, les dés, les pions et l'argent passent sur le téléphone des élèves, et l'enseignant projette les plateaux au beamer. S'appuie entièrement sur LogiPOLY (parties, cartes Question de LogiQ, cartes Chance, titres, PDF des questions).
 * Version: 1.14.0
 * Author: Carlos Fontes Oliveira
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Requires Plugins: logipoly
 * License: GPLv2 or later
 * Text Domain: e-logipoly
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ELP_VERSION', '1.14.0' );
define( 'ELP_FILE', __FILE__ );
define( 'ELP_DIR', plugin_dir_path( __FILE__ ) );
define( 'ELP_URL', plugin_dir_url( __FILE__ ) );

/** Version minimale de LogiPOLY (points d'accroche pour e-logiPOLY). */
define( 'ELP_LP_MIN', '1.9.2' );

require_once ELP_DIR . 'includes/class-elp-updater.php';
new ELP_Updater( __FILE__, ELP_VERSION );

/**
 * LogiPOLY est-il présent, dans une version qui connaît e-logiPOLY ?
 */
function elp_ready() {
	return defined( 'LP_VERSION' ) && class_exists( 'LP_Game' ) && version_compare( LP_VERSION, ELP_LP_MIN, '>=' );
}

add_action(
	'plugins_loaded',
	function () {
		if ( ! elp_ready() ) {
			add_action(
				'admin_notices',
				function () {
					if ( current_user_can( 'activate_plugins' ) ) {
						echo '<div class="notice notice-error"><p><strong>e-logiPOLY</strong> a besoin de <strong>LogiPOLY ' . esc_html( ELP_LP_MIN ) . '</strong> ou plus récent, activé : e-logiPOLY s’appuie sur ses parties, ses cartes et ses titres.</p></div>';
					}
				}
			);
			return;
		}
		require_once ELP_DIR . 'includes/class-elp-db.php';
		require_once ELP_DIR . 'includes/class-elp-board.php';
		require_once ELP_DIR . 'includes/class-elp-cards.php';
		require_once ELP_DIR . 'includes/class-elp-engine.php';
		require_once ELP_DIR . 'includes/class-elp-rest.php';
		require_once ELP_DIR . 'includes/class-elp-front.php';
		require_once ELP_DIR . 'includes/class-elp-hooks.php';
		require_once ELP_DIR . 'includes/class-elp-online.php';
		require_once ELP_DIR . 'includes/class-elp-solo.php';
		require_once ELP_DIR . 'includes/class-elp-teacher.php';
		ELP_Online::init();
		ELP_Teacher::init();
		ELP_DB::maybe_upgrade();
		ELP_Rest::init();
		ELP_Front::init();
		ELP_Hooks::init();
	},
	20
);

register_activation_hook(
	__FILE__,
	function () {
		if ( ! defined( 'LP_VERSION' ) ) {
			return;
		}
		require_once ELP_DIR . 'includes/class-elp-db.php';
		require_once ELP_DIR . 'includes/class-elp-front.php';
		ELP_DB::create_tables();
		ELP_Front::rewrite();
		flush_rewrite_rules();
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		flush_rewrite_rules();
	}
);
