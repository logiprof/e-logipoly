<?php
/**
 * Branchement sur LogiPOLY : choix du mode à la création d'une partie, badge, vue beamer, QR codes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ELP_Hooks {

	public static function init() {
		add_action( 'logipoly_partie_form', array( __CLASS__, 'form' ) );
		add_action( 'logipoly_partie_saved', array( __CLASS__, 'saved' ), 10, 2 );
		add_action( 'logipoly_partie_deleted', array( __CLASS__, 'deleted' ) );
		add_action( 'logipoly_partie_actions', array( __CLASS__, 'actions' ), 10, 2 );
		add_filter( 'logipoly_partie_badge', array( __CLASS__, 'badge' ), 10, 2 );
		add_filter( 'logipoly_partie_row_actions', array( __CLASS__, 'row_actions' ), 10, 3 );
		add_filter( 'logipoly_app_redirect', array( __CLASS__, 'redirect' ), 10, 2 );
		add_filter( 'logipoly_round_done', array( __CLASS__, 'round_done' ), 10, 2 );
		add_filter( 'logipoly_classement', array( __CLASS__, 'classement' ), 10, 2 );
	}

	/** « Nouvelle partie » : plateau physique ou e-logiPOLY. */
	public static function form( $g ) {
		if ( $g ) {
			$virtual = ELP_DB::groupe_virtual( $g['groupe'] );
			echo '<p><strong>Plateau</strong><br>' . ( $virtual ? '<span class="lp-pill lp-ok">e-logiPOLY</span> Plateau virtuel : dés, pions et argent dans l’appli. Les plateaux ajoutés sont aussi virtuels.' : 'Plateau physique (cartes sur le téléphone).' ) . '</p>';
			return;
		}
		echo '<fieldset class="lp-radio"><legend><strong>Plateau</strong></legend>';
		$v = class_exists( 'ELP_Teacher' ) && ELP_Teacher::$space;
		echo '<label><input type="radio" name="elp_mode" value="physique"' . ( $v ? '' : ' checked' ) . '> <strong>Plateau physique</strong> : plateau, pions, dés et billets sur la table ; les cartes sur le téléphone.</label><br>';
		echo '<label><input type="radio" name="elp_mode" value="virtuel"' . ( $v ? ' checked' : '' ) . '> <strong>e-logiPOLY</strong> : tout dans l’appli (plateau, dés, pions, argent), et une vue beamer pour la classe. Pas de banquier : la banque est automatique.</label>';
		echo '</fieldset>';
	}

	public static function saved( $groupe, $new ) {
		global $wpdb;
		$virtual = $new ? ( 'virtuel' === sanitize_key( wp_unslash( $_POST['elp_mode'] ?? '' ) ) ) : ELP_DB::groupe_virtual( $groupe ); // phpcs:ignore
		if ( ! $virtual ) {
			return;
		}
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . LP_DB::t( 'parties' ) . ' WHERE groupe = %s', $groupe ) ) as $pid ) { // phpcs:ignore
			ELP_DB::add( (int) $pid, $groupe );
		}
	}

	public static function deleted( $groupe ) {
		ELP_DB::remove_groupe( $groupe );
	}

	public static function actions( $groupe, $active ) {
		if ( ELP_DB::groupe_virtual( $groupe ) ) {
			echo ' <a class="button button-primary" target="_blank" rel="noopener" href="' . esc_url( ELP_Front::beamer_url( $groupe ) ) . '">Vue beamer e-logiPOLY</a>';
		}
	}

	public static function badge( $html, $groupe ) {
		return ELP_DB::groupe_virtual( $groupe ) ? $html . ' <span class="lp-pill lp-ok">e-logiPOLY</span>' : $html;
	}

	public static function row_actions( $html, $groupe, $active ) {
		if ( $active && ELP_DB::groupe_virtual( $groupe ) ) {
			$html .= '<a class="button" target="_blank" rel="noopener" href="' . esc_url( ELP_Front::beamer_url( $groupe ) ) . '">Beamer</a> ';
		}
		return $html;
	}

	/** QR code ou code tapé dans /logipoly/ : un plateau virtuel ouvre e-logiPOLY. */
	public static function redirect( $url, $code ) {
		$p = LP_DB::partie_by_code( $code );
		return ( $p && ELP_DB::is_virtual( $p['id'] ) ) ? ELP_Front::url( $code ) : $url;
	}

	/** LogiPOLY 1.11 : pour un plateau virtuel, le tour de table est compté par e-logiPOLY. */
	public static function round_done( $done, $pid ) {
		static $busy = false;
		if ( $busy || ! ELP_DB::is_virtual( $pid ) ) {
			return $done;
		}
		$busy = true;
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'parties' ) . ' WHERE id = %d', (int) $pid ), ARRAY_A ); // phpcs:ignore
		$s   = ELP_DB::load( $pid );
		$out = $done;
		if ( $row && is_array( $s ) ) {
			$e   = new ELP_Engine( $row, $s );
			$out = 'jeu' !== $e->s['statut'] || $e->round_done();
		}
		$busy = false;
		return $out;
	}

	/** Classement du PDF des questions : argent tenu par l'appli, toujours complet. */
	public static function classement( $rk, $p ) {
		$pid = (int) $p['id'];
		if ( ! ELP_DB::is_virtual( $pid ) ) {
			return $rk;
		}
		$s = ELP_DB::load( $pid );
		if ( ! is_array( $s ) ) {
			return $rk;
		}
		$e    = new ELP_Engine( $p, $s );
		$byid = array();
		foreach ( (array) $rk['joueurs'] as $x ) {
			$byid[ (int) $x['id'] ] = $x;
		}
		$out = array();
		foreach ( $e->ranking() as $r ) {
			$base  = $byid[ (int) $r['id'] ] ?? array( 'justes' => 0, 'vues' => 0, 'nb_titres' => 0 );
			$out[] = array_merge(
				$base,
				array(
					'id'      => (int) $r['id'],
					'prenom'  => $r['prenom'],
					'couleur' => $r['couleur'],
					'argent'  => (int) $r['argent'],
					'titres'  => (int) $r['titres'],
					'fortune' => (int) $r['fortune'],
					'elim'    => ! empty( $r['elim'] ),
				)
			);
		}
		return $out ? array( 'complet' => true, 'joueurs' => $out ) : $rk;
	}
}
