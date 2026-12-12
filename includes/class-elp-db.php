<?php
/**
 * e-logiPOLY : une seule table, l'état de jeu de chaque plateau virtuel.
 * Tout le reste (parties, joueurs, tirages, cartes en main, titres possédés) est dans les tables de LogiPOLY.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ELP_DB {

	const DB_VERSION = '1';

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
