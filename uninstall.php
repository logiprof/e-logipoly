<?php
/**
 * Désinstallation d'e-logiPOLY : supprime l'état des plateaux virtuels.
 * Les parties, joueurs, tirages et titres restent dans LogiPOLY.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
global $wpdb;
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'elp_plateaux' ); // phpcs:ignore
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'elp_annuler' ); // phpcs:ignore
delete_option( 'elp_db_version' );
delete_option( 'elp_rewrite' );
delete_option( 'elogipoly_github_release' );
