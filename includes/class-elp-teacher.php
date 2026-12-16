<?php
/**
 * Espace enseignant e-logiPOLY : code court [elogipoly_enseignant] et menu « e-logiPOLY » de l'administration.
 *
 * Mes parties e-logiPOLY (vue beamer, résultats, fiches A4, modifier, terminer, supprimer), Nouvelle partie
 * (e-logiPOLY choisi d'avance), Parties en ligne (suivi et fermeture), Guide. Les parties restent celles de
 * LogiPOLY : création, fiches, PDF et bilan passent par LogiPOLY (LP_Admin), rien n'est copié.
 * Chaque enseignant ne voit que ses parties ; un administrateur les voit toutes.
 *
 * @package e-logiPOLY
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ELP_Teacher {

	const TAG = 'elogipoly_enseignant';

	/** Vrai pendant l'affichage de l'espace e-logiPOLY : « Nouvelle partie » propose e-logiPOLY d'avance. */
	public static $space = false;

	public static function init() {
		add_shortcode( self::TAG, array( __CLASS__, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'template_redirect', array( __CLASS__, 'actions' ), 5 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 25 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
		add_filter( 'logipoly_admin_page', array( __CLASS__, 'map_page' ) );
	}

	/* ------------------------------------------------------------ Pages du site */

	private static function on_page() {
		$post = get_post();
		return is_singular() && $post && has_shortcode( (string) $post->post_content, self::TAG );
	}

	private static function base() {
		return remove_query_arg( array( 'lp', 'groupe', 'edit', 'table', 'lp_msg', '_wpnonce', 'ferme' ), get_permalink() );
	}

	public static function assets() {
		if ( ! self::on_page() || ! current_user_can( 'logipoly_teacher' ) ) {
			return;
		}
		wp_enqueue_style( 'lp-admin', LP_URL . 'assets/admin.css', array(), LP_VERSION );
		wp_enqueue_style( 'lp-teacher-front', LP_URL . 'assets/teacher-front.css', array( 'lp-admin' ), LP_VERSION );
		wp_enqueue_style( 'elp-teacher', ELP_URL . 'assets/elp-teacher.css', array( 'lp-teacher-front' ), ELP_VERSION );
	}

	public static function admin_assets( $hook ) {
		if ( false !== strpos( (string) $hook, 'elp-' ) || false !== strpos( (string) $hook, 'e-logipoly' ) ) {
			wp_enqueue_style( 'lp-admin', LP_URL . 'assets/admin.css', array(), LP_VERSION );
			wp_enqueue_style( 'elp-teacher', ELP_URL . 'assets/elp-teacher.css', array( 'lp-admin' ), ELP_VERSION );
		}
	}

	/** Formulaires et liens d'action de la page : mêmes traitements que l'espace LogiPOLY. */
	public static function actions() {
		if ( ! self::on_page() || ! is_user_logged_in() || ! current_user_can( 'logipoly_teacher' ) ) {
			return;
		}
		LP_Admin::$front = self::base();
		self::$space     = true;
		$lp  = sanitize_key( $_GET['lp'] ?? '' ); // phpcs:ignore
		$get = array(
			'fiches'       => 'fiches',
			'pdf'          => 'pdf',
			'export_bilan' => 'export_bilan',
		);
		if ( isset( $get[ $lp ] ) && ! empty( $_GET['_wpnonce'] ) ) { // phpcs:ignore
			call_user_func( array( 'LP_Admin', $get[ $lp ] ) );
			exit;
		}
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['action'] ) ) { // phpcs:ignore
			return;
		}
		$a = sanitize_key( wp_unslash( $_POST['action'] ) ); // phpcs:ignore
		if ( 'elp_fermer' === $a ) {
			check_admin_referer( 'elp_fermer' );
			ELP_Online::close( (int) ( $_POST['partie'] ?? 0 ), 'Partie fermée par un enseignant.' ); // phpcs:ignore
			wp_safe_redirect( add_query_arg( array( 'lp' => 'enligne', 'ferme' => 1 ), self::base() ) );
			exit;
		}
		$map = array(
			'lp_create_partie' => 'create_partie',
			'lp_update_partie' => 'update_partie',
			'lp_delete_partie' => 'delete_partie',
			'lp_end_partie'    => 'end_partie',
		);
		if ( isset( $map[ $a ] ) ) {
			call_user_func( array( 'LP_Admin', $map[ $a ] ) );
			exit;
		}
	}

	public static function render() {
		$logo = '<img src="' . esc_url( LP_URL . 'assets/logo-clair.svg' ) . '" alt="e-logiPOLY" style="height:40px;width:auto;display:block;margin:0 0 10px">';
		if ( ! is_user_logged_in() ) {
			return '<div class="lp-gate">' . $logo . '<p><strong>Espace enseignant e-logiPOLY</strong></p><p>Connectez-vous avec votre compte enseignant pour créer et gérer vos parties e-logiPOLY.</p><p><a class="lp-gate-btn" href="' . esc_url( wp_login_url( get_permalink() ) ) . '">Se connecter</a></p></div>';
		}
		if ( ! current_user_can( 'logipoly_teacher' ) ) {
			return '<div class="lp-gate">' . $logo . '<p><strong>Accès réservé</strong></p><p>Cet espace est réservé aux enseignants de logistique et aux administrateurs.</p></div>';
		}
		LP_Admin::$front = self::base();
		self::$space     = true;
		$lp              = sanitize_key( $_GET['lp'] ?? 'parties' ); // phpcs:ignore
		ob_start();
		if ( 'nouvelle' === $lp ) {
			LP_Admin::page_new();
		} elseif ( 'guide' === $lp ) {
			self::page_guide();
		} elseif ( 'enligne' === $lp ) {
			self::page_online();
		} elseif ( ! empty( $_GET['groupe'] ) ) { // phpcs:ignore
			LP_Admin::page_list(); // Détail d'une partie : la page de LogiPOLY (plateaux, résultats, bouton beamer).
		} else {
			self::page_list();
		}
		return ob_get_clean();
	}

	/* ------------------------------------------------------------ Administration */

	public static function menu() {
		$cap = 'logipoly_teacher';
		add_menu_page( 'e-logiPOLY', 'e-logiPOLY', $cap, 'elp-parties', array( __CLASS__, 'admin_list' ), 'dashicons-games', 33 );
		add_submenu_page( 'elp-parties', 'Mes parties e-logiPOLY', 'Mes parties', $cap, 'elp-parties', array( __CLASS__, 'admin_list' ) );
		add_submenu_page( 'elp-parties', 'Nouvelle partie e-logiPOLY', 'Nouvelle partie', $cap, 'elp-nouvelle', array( __CLASS__, 'admin_new' ) );
		add_submenu_page( 'elp-parties', 'Parties en ligne', 'Parties en ligne', $cap, 'elp-en-ligne', array( __CLASS__, 'admin_online' ) );
		// 1.14.1 : même menu que LogiPOLY. Ces pages sont celles de LogiPOLY (mêmes cartes, titres, banque et réglages).
		foreach ( self::LP_PAGES as $slug => $page ) {
			if ( 'elp-guide' === $slug ) {
				add_submenu_page( 'elp-parties', 'Guide de l’enseignant e-logiPOLY', 'Guide de l’enseignant', $cap, 'elp-guide', array( __CLASS__, 'admin_guide' ) );
				continue;
			}
			if ( ! method_exists( 'LP_Admin', $page[1] ) ) {
				continue;
			}
			add_submenu_page( 'elp-parties', $page[0], $page[0], 'elp-reglages' === $slug ? 'manage_options' : $cap, $slug, array( __CLASS__, 'lp_page' ) );
		}
	}

	/** Menu e-logiPOLY : page => [ titre, page de LogiPOLY ], dans l'ordre du menu de LogiPOLY. */
	const LP_PAGES = array(
		'elp-cartes'   => array( 'Cartes Chance', 'page_cards', 'logipoly-cartes' ),
		'elp-banque'   => array( 'Banque de questions', 'page_bank', 'logipoly-banque' ),
		'elp-titres'   => array( 'Titres de propriété', 'page_titles', 'logipoly-titres' ),
		'elp-guide'    => array( 'Guide de l’enseignant', '', '' ),
		'elp-reglages' => array( 'Réglages', 'page_settings', 'logipoly-reglages' ),
	);

	/** Affiche dans le menu e-logiPOLY la page correspondante de LogiPOLY. */
	public static function lp_page() {
		$slug = sanitize_key( (string) ( $_GET['page'] ?? '' ) ); // phpcs:ignore
		$page = self::LP_PAGES[ $slug ] ?? null;
		if ( ! $page || ! $page[1] ) {
			return;
		}
		LP_Admin::$front = '';
		call_user_func( array( 'LP_Admin', $page[1] ) );
	}

	/**
	 * Les liens et les retours après un enregistrement (LogiPOLY 1.15.1) restent dans le menu e-logiPOLY
	 * quand on y est : logipoly-titres → elp-titres, etc.
	 */
	public static function map_page( $page ) {
		$cur = (string) ( $_GET['page'] ?? '' ); // phpcs:ignore
		if ( '' === $cur || 'admin-post.php' === basename( (string) ( $_SERVER['SCRIPT_NAME'] ?? '' ) ) ) { // phpcs:ignore
			wp_parse_str( (string) wp_parse_url( (string) wp_get_referer(), PHP_URL_QUERY ), $q );
			$cur = (string) ( $q['page'] ?? $cur );
		}
		if ( 0 !== strpos( $cur, 'elp-' ) ) {
			return $page;
		}
		foreach ( self::LP_PAGES as $slug => $p ) {
			if ( $p[2] && $p[2] === $page ) {
				return $slug;
			}
		}
		return $page;
	}

	public static function admin_list() {
		LP_Admin::$front = '';
		self::page_list();
	}

	public static function admin_new() {
		LP_Admin::$front = '';
		self::$space     = true;
		LP_Admin::page_new();
	}

	public static function admin_online() {
		LP_Admin::$front = '';
		self::page_online();
	}

	public static function admin_guide() {
		LP_Admin::$front = '';
		self::page_guide();
	}

	/* ------------------------------------------------------------ Liens */

	private static function url( $view, $args = array() ) {
		if ( LP_Admin::$front ) {
			return add_query_arg( array_merge( array( 'lp' => $view ), $args ), LP_Admin::$front );
		}
		$pages = array(
			'parties'  => 'elp-parties',
			'nouvelle' => 'elp-nouvelle',
			'enligne'  => 'elp-en-ligne',
			'guide'    => 'elp-guide',
		);
		return add_query_arg( array_merge( array( 'page' => $pages[ $view ] ?? 'elp-parties' ), $args ), admin_url( 'admin.php' ) );
	}

	/** Détail d'une partie (page de LogiPOLY). */
	private static function groupe_url( $groupe ) {
		return LP_Admin::page_url( 'logipoly', array( 'groupe' => $groupe ) );
	}

	private static function header( $title, $sub, $cur ) {
		echo '<div class="wrap lp-wrap elp-wrap' . ( LP_Admin::$front ? ' lp-front' : '' ) . '">';
		echo '<nav class="lp-nav" aria-label="Espace enseignant e-logiPOLY">';
		foreach ( array(
			'parties'  => 'Mes parties',
			'nouvelle' => 'Nouvelle partie',
			'enligne'  => 'Parties en ligne',
			'guide'    => 'Guide',
		) as $v => $lab ) {
			echo '<a href="' . esc_url( self::url( $v ) ) . '"' . ( $v === $cur ? ' aria-current="page"' : '' ) . '>' . esc_html( $lab ) . '</a>';
		}
		echo '<a href="' . esc_url( ELP_Front::url() ) . '" target="_blank" rel="noopener">Appli des joueurs</a></nav>';
		echo '<div class="lp-head"><div class="lp-logo"><img src="' . esc_url( LP_URL . 'assets/logo-sombre.svg' ) . '" alt="logiPOLY" height="35"></div><div><h1>' . esc_html( $title ) . '</h1>' . ( $sub ? '<p class="lp-sub">' . esc_html( $sub ) . '</p>' : '' ) . '</div></div><hr class="wp-header-end">';
		if ( ! empty( $_GET['lp_msg'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( wp_unslash( $_GET['lp_msg'] ) ) . '</p></div>'; // phpcs:ignore
		}
	}

	/* ------------------------------------------------------------ Mes parties */

	/** Parties e-logiPOLY de classe (pas les parties en ligne) de l'enseignant, ou de tous pour un administrateur. */
	private static function rows() {
		global $wpdb;
		$tp   = LP_DB::t( 'parties' );
		$te   = ELP_DB::t();
		$mine = lp_is_admin() ? '' : $wpdb->prepare( ' AND p.auteur = %d', get_current_user_id() );
		return (array) $wpdb->get_results( "SELECT p.groupe, MIN(p.nom) AS nom, MIN(p.modules) AS modules, MIN(p.created) AS created, MAX(p.expires) AS expires, COUNT(*) AS tables, MIN(p.statut) AS statut, MAX(p.auteur) AS auteur FROM $tp p JOIN $te e ON e.partie_id = p.id WHERE p.auteur > 0$mine GROUP BY p.groupe ORDER BY created DESC LIMIT 200", ARRAY_A ); // phpcs:ignore
	}

	public static function page_list() {
		global $wpdb;
		self::header( 'Mes parties e-logiPOLY', 'Plateaux virtuels : les élèves jouent sur leur téléphone, la classe suit sur le beamer.', 'parties' );
		$rows = self::rows();
		echo '<div class="lp-card"><div class="lp-card-head"><h2>Parties de classe</h2><a class="button button-primary lp-yellow" href="' . esc_url( self::url( 'nouvelle' ) ) . '">Nouvelle partie e-logiPOLY</a></div>';
		if ( ! $rows ) {
			echo '<p class="lp-muted">Aucune partie e-logiPOLY pour le moment : créez-en une avec « Nouvelle partie e-logiPOLY ». Elle aura un plateau virtuel par groupe d’élèves, avec son code et sa fiche A4 à QR code.</p></div>';
			self::online_summary();
			echo '</div>';
			return;
		}
		echo '<table class="widefat striped lp-table elp-table"><thead><tr><th>Partie</th><th>Plateaux</th><th>Modules</th><th>État</th><th>Actions</th></tr></thead><tbody>';
		foreach ( $rows as $g ) {
			$active = 'active' === $g['statut'] && strtotime( $g['expires'] . ' UTC' ) > time();
			$tables = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'parties' ) . ' WHERE groupe = %s ORDER BY table_no', $g['groupe'] ), ARRAY_A ); // phpcs:ignore
			$plats  = array();
			$en_jeu = 0;
			$fini   = 0;
			foreach ( $tables as $p ) {
				$s  = ELP_DB::load( (int) $p['id'] );
				$st = $s['statut'] ?? 'attente';
				$en_jeu += 'jeu' === $st ? 1 : 0;
				$fini   += 'fin' === $st ? 1 : 0;
				$nb      = count( LP_Game::joueurs( (int) $p['id'] ) );
				$plats[] = '<span class="elp-plat"><code>' . esc_html( $p['code'] ) . '</code> ' . (int) $nb . ' joueur' . ( $nb > 1 ? 's' : '' ) . ' · ' . esc_html( 'jeu' === $st ? 'en jeu' : ( 'fin' === $st ? 'terminé' : 'en attente' ) ) . '</span>';
			}
			$mods = LP_Draw::modules_of( $g );
			$who  = ( lp_is_admin() && (int) $g['auteur'] !== get_current_user_id() ) ? get_userdata( (int) $g['auteur'] ) : null;
			$etat = ! $active ? '<span class="lp-pill">Terminée</span>' : ( $en_jeu ? '<span class="lp-pill lp-ok">En jeu</span>' : '<span class="lp-pill lp-ok">Ouverte</span>' ) . '<br><span class="lp-muted">' . $en_jeu . ' en jeu · ' . ( count( $tables ) - $en_jeu - $fini ) . ' en attente</span>';
			echo '<tr><td><a href="' . esc_url( self::groupe_url( $g['groupe'] ) ) . '"><strong>' . esc_html( $g['nom'] ) . '</strong></a><br><span class="lp-muted">' . esc_html( get_date_from_gmt( $g['created'], 'd.m.Y H:i' ) ) . ( $who ? ' · ' . esc_html( $who->display_name ) : '' ) . '</span></td>';
			echo '<td>' . implode( '<br>', $plats ) . '</td>'; // phpcs:ignore
			echo '<td>' . esc_html( $mods ? implode( ', ', array_slice( $mods, 0, 8 ) ) . ( count( $mods ) > 8 ? '…' : '' ) : 'Tous les modules' ) . '</td>';
			echo '<td>' . $etat . '</td>'; // phpcs:ignore
			echo '<td class="lp-row-actions">';
			if ( $active ) {
				echo '<a class="button button-primary" target="_blank" rel="noopener" href="' . esc_url( ELP_Front::beamer_url( $g['groupe'] ) ) . '">Vue beamer</a> ';
			}
			echo '<a class="button" href="' . esc_url( self::groupe_url( $g['groupe'] ) ) . '">Résultats</a> ';
			echo '<a class="button" target="_blank" rel="noopener" href="' . esc_url( LP_Admin::action_url( 'fiches', array( 'groupe' => $g['groupe'] ) ) ) . '">Fiches A4</a> ';
			echo '<a class="button" href="' . esc_url( LP_Admin::page_url( 'logipoly-nouvelle', array( 'edit' => $g['groupe'] ) ) ) . '">Modifier</a> ';
			if ( $active ) {
				echo '<form method="post" action="' . esc_url( LP_Admin::post_url() ) . '" style="display:inline">';
				wp_nonce_field( 'lp_end_partie' );
				echo '<input type="hidden" name="action" value="lp_end_partie"><input type="hidden" name="groupe" value="' . esc_attr( $g['groupe'] ) . '"><button class="button" onclick="return confirm(\'Terminer la partie sur tous les plateaux ? Le classement final s’affiche et chaque plateau reçoit son PDF des questions.\') &amp;&amp; confirm(\'Vraiment terminer ? Cette action ne peut pas être annulée.\')">Terminer</button></form> ';
			}
			echo '<form method="post" action="' . esc_url( LP_Admin::post_url() ) . '" style="display:inline">';
			wp_nonce_field( 'lp_delete_partie' );
			$q1 = 'Supprimer « ' . $g['nom'] . ' » ? Les plateaux, les joueurs et les résultats seront effacés.';
			echo '<input type="hidden" name="action" value="lp_delete_partie"><input type="hidden" name="groupe" value="' . esc_attr( $g['groupe'] ) . '"><button class="button lp-danger" onclick="return confirm(' . esc_attr( wp_json_encode( $q1 ) ) . ') &amp;&amp; confirm(\'Vraiment supprimer ? Cette action ne peut pas être annulée.\')">Supprimer</button></form>';
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
		self::online_summary();
		echo '</div>';
	}

	/** Encadré : nombre de parties en ligne, lien vers leur page. */
	private static function online_summary() {
		$open = ELP_Online::open_games();
		echo '<div class="lp-card"><div class="lp-card-head"><h2>Parties en ligne</h2><a class="button" href="' . esc_url( self::url( 'enligne' ) ) . '">Voir les parties en ligne</a></div><p class="lp-muted" style="margin:0">' . count( $open ) . ' partie' . ( count( $open ) > 1 ? 's' : '' ) . ' ouverte' . ( count( $open ) > 1 ? 's' : '' ) . ' en ce moment (sur ' . (int) ELP_Online::MAX_OPEN . ' au maximum). Les élèves y jouent entre eux avec un pseudo, depuis « Jouer en ligne ».</p></div>';
	}

	/* ------------------------------------------------------------ En ligne */

	public static function page_online() {
		global $wpdb;
		self::header( 'Parties en ligne', 'Ouvertes à tous depuis la page e-logiPOLY, avec un pseudo et sans compte. Aucune messagerie entre les joueurs.', 'enligne' );
		if ( isset( $_GET['ferme'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-success"><p>Partie fermée : le classement s’affiche chez les joueurs et le PDF des questions est créé.</p></div>';
		}
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id FROM ' . LP_DB::t( 'parties' ) . ' WHERE groupe LIKE %s ORDER BY id DESC LIMIT 60', $wpdb->esc_like( ELP_Online::PREFIX ) . '%' ), ARRAY_A ); // phpcs:ignore
		echo '<div class="lp-card"><table class="widefat striped lp-table elp-table"><thead><tr><th>Partie</th><th>Code</th><th>Joueurs</th><th>Modules</th><th>État</th><th>Créée</th><th></th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="7">Aucune partie en ligne pour l’instant.</td></tr>';
		}
		foreach ( $rows as $r ) {
			$p  = LP_DB::partie( (int) $r['id'] );
			$s  = ELP_DB::load( (int) $p['id'] ) ?? array();
			$js = array();
			foreach ( LP_Game::joueurs( $p['id'] ) as $j ) {
				$js[] = $j['prenom'] . ( isset( $s['bots'][ (string) $j['id'] ] ) ? ' (ordinateur)' : '' );
			}
			$open  = empty( $p['expired'] );
			$state = ! $open ? 'Terminée' : ( 'jeu' === ( $s['statut'] ?? '' ) ? 'En cours · fin à ' . wp_date( 'H:i', (int) ( $s['fin_at'] ?? 0 ) ) : 'En attente' );
			$pdf   = ! $open && ! empty( $p['pdf'] ) ? ' · <a href="' . esc_url( $p['pdf'] ) . '" target="_blank" rel="noopener">PDF</a>' : '';
			echo '<tr><td>' . esc_html( $p['nom'] ) . '</td><td><code>' . esc_html( $p['code'] ) . '</code></td><td>' . esc_html( implode( ', ', $js ) ) . '</td><td>' . esc_html( ELP_Online::modules_label( $p ) ) . '</td><td>' . esc_html( $state ) . $pdf . '</td><td>' . esc_html( get_date_from_gmt( $p['created'], 'd.m.Y H:i' ) ) . '</td><td>'; // phpcs:ignore
			if ( $open ) {
				echo '<form method="post" action="' . esc_url( LP_Admin::$front ? LP_Admin::$front : admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
				wp_nonce_field( 'elp_fermer' );
				echo '<input type="hidden" name="action" value="elp_fermer"><input type="hidden" name="partie" value="' . (int) $p['id'] . '"><button class="button" onclick="return confirm(\'Fermer cette partie en ligne ? Le classement s’affiche chez les joueurs.\')">Fermer</button></form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div></div>';
	}

	/* ------------------------------------------------------------ Guide */

	public static function page_guide() {
		self::header( 'Guide e-logiPOLY', 'L’essentiel pour lancer une partie en classe ou laisser jouer en ligne.', 'guide' );
		$app = ELP_Front::url();
		echo '<div class="lp-card elp-guide"><h2>Une partie en classe</h2><ol>';
		echo '<li><strong>Nouvelle partie</strong> : nom, modules, propositions de réponse, nombre de plateaux (un par groupe de 2 à 6 élèves). e-logiPOLY est déjà choisi.</li>';
		echo '<li><strong>Fiches A4</strong> : une fiche par plateau, avec son code et son QR code. Les élèves scannent le QR, ou ouvrent ' . esc_html( $app ) . ' et tapent le code.</li>';
		echo '<li><strong>Vue beamer</strong> : tous les plateaux en mosaïque, avec le classement ; cliquez un plateau pour l’agrandir (question en cours, correction, journal). Depuis le beamer : démarrer un plateau, passer un tour, retirer un joueur, terminer la partie.</li>';
		echo '<li><strong>Pendant le jeu</strong> : dés, pions, argent, achats, enchères et cartes Chance sont gérés par l’appli. Après chaque question, la correction s’affiche sur tous les téléphones et au beamer ; le jeu reprend après 15 s, ou dès que tous ont touché « J’ai vu ».</li>';
		echo '<li><strong>Fin</strong> : « Terminer » (ici ou au beamer) affiche le classement par fortune ; chaque plateau reçoit le PDF de ses questions avec les réponses. Les résultats restent dans « Résultats ».</li></ol>';
		echo '<h2>Les parties en ligne</h2><ul><li>Sur ' . esc_html( $app ) . ', « Jouer en ligne » : les élèves créent ou rejoignent une partie avec un pseudo, choisissent les modules et la durée (20, 40 ou 60 min). Il n’y a pas de joueur ordinateur : un joueur qui quitte la partie ou n’est plus connecté depuis 3 minutes sort de la partie (ses titres reviennent à la banque).</li>';
		echo '<li>Questions à choix seulement, corrigées par l’appli. Pseudos filtrés, aucune messagerie, une partie à la fois par téléphone, ' . (int) ELP_Online::MAX_OPEN . ' parties ouvertes au maximum.</li>';
		echo '<li>Dans « Parties en ligne », vous voyez les parties ouvertes et pouvez en fermer une.</li></ul>';
		echo '<h2>Mettre cet espace sur une page</h2><p>Créez une page du site et ajoutez-y le code court <code>[' . esc_html( self::TAG ) . ']</code>. Seuls les enseignants et les administrateurs connectés y ont accès.</p></div></div>';
	}
}
