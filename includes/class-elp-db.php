<?php
/**
 * e-logiPOLY : une seule table, l'état de jeu de chaque plateau virtuel.
 * Tout le reste (parties, joueurs, tirages, cartes en main, titres possédés) est dans les tables de LogiPOLY.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ELP_DB {

	const DB_VERSION = '2';

	public static function t() {
		global $wpdb;
		return $wpdb->prefix . 'elp_plateaux';
	}

	public static function maybe_upgrade() {
		if ( get_option( 'elp_db_version' ) !== self::DB_VERSION ) {
			self::create_tables();
		}
	}

	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			'CREATE TABLE ' . self::t() . " (
			partie_id bigint(20) unsigned NOT NULL,
			groupe varchar(32) NOT NULL DEFAULT '',
			etat longtext,
			version bigint(20) unsigned NOT NULL DEFAULT 0,
			maj datetime NOT NULL,
			PRIMARY KEY  (partie_id),
			KEY groupe (groupe)
			) " . $wpdb->get_charset_collate() . ';'
		);
		// 1.9.0 : « Annuler » (état d'avant chaque action).
		dbDelta(
			'CREATE TABLE ' . self::t_undo() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			partie_id bigint(20) unsigned NOT NULL,
			joueur_id bigint(20) unsigned NOT NULL DEFAULT 0,
			label varchar(190) NOT NULL DEFAULT '',
			kind varchar(10) NOT NULL DEFAULT 'joueur',
			version bigint(20) unsigned NOT NULL DEFAULT 0,
			created datetime NOT NULL,
			etat longtext,
			PRIMARY KEY  (id),
			KEY partie (partie_id)
			) " . $wpdb->get_charset_collate() . ';'
		);
		update_option( 'elp_db_version', self::DB_VERSION );
	}

	/** Ce plateau de LogiPOLY est-il joué en e-logiPOLY ? */
	public static function is_virtual( $partie_id ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . self::t() . ' WHERE partie_id = %d', $partie_id ) ); // phpcs:ignore
	}

	/** La partie (groupe de plateaux) est-elle virtuelle ? */
	public static function groupe_virtual( $groupe ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . self::t() . ' WHERE groupe = %s LIMIT 1', $groupe ) ); // phpcs:ignore
	}

	/** Déclare un plateau virtuel (état vide, la partie n'a pas commencé). */
	public static function add( $partie_id, $groupe ) {
		global $wpdb;
		if ( self::is_virtual( $partie_id ) ) {
			return;
		}
		$wpdb->insert(
			self::t(),
			array(
				'partie_id' => (int) $partie_id,
				'groupe'    => $groupe,
				'etat'      => wp_json_encode( ELP_Engine::blank() ),
				'version'   => 1,
				'maj'       => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}

	public static function remove_groupe( $groupe ) {
		global $wpdb;
		$wpdb->delete( self::t(), array( 'groupe' => $groupe ) );
	}

	public static function load( $partie_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT etat, version FROM ' . self::t() . ' WHERE partie_id = %d', $partie_id ), ARRAY_A ); // phpcs:ignore
		if ( ! $row ) {
			return null;
		}
		$s = json_decode( (string) $row['etat'], true );
		return is_array( $s ) ? $s : ELP_Engine::blank();
	}

	public static function save( $partie_id, $s ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t() . ' SET etat = %s, version = version + 1, maj = %s WHERE partie_id = %d', wp_json_encode( $s ), gmdate( 'Y-m-d H:i:s' ), $partie_id ) ); // phpcs:ignore
		self::bump( $partie_id );
	}

	public static function version( $partie_id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT version FROM ' . self::t() . ' WHERE partie_id = %d', $partie_id ) ); // phpcs:ignore
	}

	public static function t_undo() {
		global $wpdb;
		return $wpdb->prefix . 'elp_annuler';
	}

	/* ---------- Fichier de révision (1.9.0) : lu par les téléphones sans démarrer WordPress ---------- */

	private static function rev_dir() {
		$u = wp_upload_dir( null, false );
		return array( trailingslashit( $u['basedir'] ) . 'elogipoly-rev', trailingslashit( $u['baseurl'] ) . 'elogipoly-rev' );
	}

	private static function rev_name( $pid ) {
		return 'e' . (int) $pid . '-' . substr( md5( 'elp' . (int) $pid . wp_salt( 'auth' ) ), 0, 12 ) . '.txt';
	}

	public static function bump( $pid ) {
		list( $dir ) = self::rev_dir();
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			@file_put_contents( $dir . '/index.html', '' ); // phpcs:ignore
		}
		@file_put_contents( $dir . '/' . self::rev_name( $pid ), microtime( true ) . '-' . wp_rand( 1000, 9999 ) ); // phpcs:ignore
	}

	public static function rev_url( $pid ) {
		list( $dir, $url ) = self::rev_dir();
		if ( ! file_exists( $dir . '/' . self::rev_name( $pid ) ) ) {
			self::bump( $pid );
		}
		return file_exists( $dir . '/' . self::rev_name( $pid ) ) ? $url . '/' . self::rev_name( $pid ) : '';
	}

	/**
	 * Verrou par plateau (une option ajoutée = verrou pris ; l'insertion est atomique, même sous SQLite).
	 */
	public static function lock( $partie_id ) {
		$key = 'elp_lock_' . (int) $partie_id;
		for ( $i = 0; $i < 40; $i++ ) {
			if ( add_option( $key, time(), '', 'no' ) ) {
				return true;
			}
			$since = (int) get_option( $key );
			if ( $since && $since < time() - 10 ) {
				delete_option( $key ); // Verrou oublié (requête interrompue).
				continue;
			}
			usleep( 100000 );
			wp_cache_delete( $key, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		return false;
	}

	public static function unlock( $partie_id ) {
		delete_option( 'elp_lock_' . (int) $partie_id );
	}
}
