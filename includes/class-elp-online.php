<?php
/**
 * e-logiPOLY en ligne : salle d'attente ouverte à tous (pseudo), parties à distance, joueurs ordinateur.
 *
 * Une partie en ligne est un plateau LogiPOLY sans enseignant (auteur 0, groupe « enligne-… »),
 * avec toutes les questions de la banque, seulement des questions à choix (corrigées par l'appli)
 * et une durée choisie à la création. Pas de messagerie entre joueurs.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ELP_Online {

	const PREFIX     = 'enligne-';
	const MAX_OPEN   = 10;          // Parties en ligne ouvertes en même temps (en attente ou en cours).
	const ATTENTE_H  = 2;           // Une partie qui ne commence pas se ferme après 2 heures.
	const DUREES     = array( 20, 40, 60 );
	const BOT_NAMES  = array( 'Robo-Palette', 'Robo-Quai', 'Robo-Colis', 'Robo-Cargo', 'Robo-Stock' );

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
		add_action( 'admin_post_elp_fermer', array( __CLASS__, 'close_post' ) );
	}

	/* ---------------------------------------------------------- Pseudos */

	/**
	 * Pseudo accepté (nettoyé) ou WP_Error : 2 à 16 caractères, pas de mot grossier, pas de numéro ni d'adresse.
	 */
	public static function pseudo( $raw ) {
		$p = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $raw ) ) );
		if ( mb_strlen( $p ) < 2 || mb_strlen( $p ) > 16 ) {
			return new WP_Error( 'elp_pseudo', 'Ton pseudo doit compter de 2 à 16 caractères.', array( 'status' => 400 ) );
		}
		if ( ! preg_match( '/^[\p{L}\p{N} \-_.]+$/u', $p ) ) {
			return new WP_Error( 'elp_pseudo', 'Utilise seulement des lettres, des chiffres, des espaces et - _ .', array( 'status' => 400 ) );
		}
		if ( preg_match_all( '/\d/', $p ) >= 4 ) {
			return new WP_Error( 'elp_pseudo', 'Pas de numéro dans le pseudo.', array( 'status' => 400 ) );
		}
		if ( substr_count( $p, ' ' ) > 1 ) {
			return new WP_Error( 'elp_pseudo', 'Choisis un pseudo, pas ton nom complet.', array( 'status' => 400 ) );
		}
		$n = strtr( mb_strtolower( remove_accents( $p ) ), array( '0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '@' => 'a', '$' => 's' ) );
		$flat = preg_replace( '/[^a-z]/', '', $n );
		$words = preg_split( '/[^a-z]+/', $n, -1, PREG_SPLIT_NO_EMPTY );
		// Mots refusés partout dans le pseudo (assez longs pour ne pas toucher un prénom).
		$inside = array( 'connard', 'connasse', 'putain', 'salope', 'encul', 'niquer', 'nique', 'batard', 'couille', 'pede', 'tapette', 'gouine', 'negro', 'negre', 'bougnoul', 'nazi', 'hitler', 'arschloch', 'scheiss', 'schlampe', 'wichser', 'fotze', 'hurensohn', 'stronzo', 'puttana', 'vaffanculo', 'cazzo', 'fuck', 'bitch', 'asshole', 'porn', 'suicide', 'merde', 'pute', 'enfoir', 'fdp', 'ntm', 'tamere', 'tonpere' );
		foreach ( $inside as $w ) {
			if ( false !== strpos( $flat, $w ) ) {
				return new WP_Error( 'elp_pseudo', 'Ce pseudo n’est pas accepté : choisis-en un autre.', array( 'status' => 400 ) );
			}
		}
		// Mots courts refusés seulement seuls.
		$alone = array( 'con', 'conne', 'pd', 'bite', 'cul', 'sex', 'sexe', 'kill', 'shit', 'dick', 'cunt', 'hure', 'fick', 'merda', 'tg', 'ta gueule' );
		foreach ( $words as $w ) {
			if ( in_array( $w, $alone, true ) ) {
				return new WP_Error( 'elp_pseudo', 'Ce pseudo n’est pas accepté : choisis-en un autre.', array( 'status' => 400 ) );
			}
		}
		if ( preg_match( '/^(robo|ordi|admin|prof|enseignant)/', $flat ) ) {
			return new WP_Error( 'elp_pseudo', 'Ce pseudo est réservé : choisis-en un autre.', array( 'status' => 400 ) );
		}
		return $p;
	}

	/* ---------------------------------------------------- Un téléphone, une partie */

	private static function dev_key( $dev ) {
		$dev = preg_replace( '/[^a-f0-9]/', '', (string) $dev );
		return strlen( $dev ) >= 16 ? 'elp_dev_' . substr( md5( $dev ), 0, 20 ) : '';
	}

	/** Partie en ligne en cours sur ce téléphone (id de plateau) ou 0. */
	public static function device_game( $dev ) {
		$k = self::dev_key( $dev );
		if ( ! $k ) {
			return 0;
		}
		$pid = (int) get_transient( $k );
		$p   = $pid ? LP_DB::partie( $pid ) : null;
		return ( $p && empty( $p['expired'] ) ) ? $pid : 0;
	}

	public static function device_set( $dev, $pid, $seconds ) {
		$k = self::dev_key( $dev );
		if ( $k ) {
			set_transient( $k, (int) $pid, max( 600, (int) $seconds ) );
		}
	}

	public static function device_clear( $dev ) {
		$k = self::dev_key( $dev );
		if ( $k ) {
			delete_transient( $k );
		}
	}

	/* ---------------------------------------------------------- Parties */

	public static function is_online( $p ) {
		return 0 === strpos( (string) $p['groupe'], self::PREFIX );
	}

	/** Plateaux en ligne encore ouverts (en attente ou en cours). */
	public static function open_games() {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'parties' ) . " WHERE groupe LIKE %s AND statut = 'active' AND expires > %s ORDER BY id DESC LIMIT 100", $wpdb->esc_like( self::PREFIX ) . '%', gmdate( 'Y-m-d H:i:s' ) ), ARRAY_A ); // phpcs:ignore
		return $rows;
	}

	private static function code() {
		global $wpdb;
		$letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
		for ( $k = 0; $k < 60; $k++ ) {
			$c = '';
			for ( $i = 0; $i < 4; $i++ ) {
				$c .= $letters[ random_int( 0, strlen( $letters ) - 1 ) ];
			}
			if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . LP_DB::t( 'parties' ) . " WHERE code = %s AND statut = 'active' AND expires > %s", $c, gmdate( 'Y-m-d H:i:s' ) ) ) ) { // phpcs:ignore
				return $c;
			}
		}
		return '';
	}

	/**
	 * Crée une partie en ligne et inscrit son créateur (et les ordinateurs).
	 *
	 * @return array|WP_Error [ jeton, code ]
	 */
	public static function create( $args ) {
		global $wpdb;
		$pseudo = self::pseudo( $args['pseudo'] ?? '' );
		if ( is_wp_error( $pseudo ) ) {
			return $pseudo;
		}
		if ( self::device_game( $args['dev'] ?? '' ) ) {
			return new WP_Error( 'elp_device', 'Tu joues déjà une partie en ligne sur ce téléphone : termine-la ou quitte-la d’abord.', array( 'status' => 409 ) );
		}
		if ( count( self::open_games() ) >= self::MAX_OPEN ) {
			return new WP_Error( 'elp_plein', 'Il y a déjà ' . self::MAX_OPEN . ' parties en ligne ouvertes : rejoins-en une dans la salle d’attente, ou réessaie plus tard.', array( 'status' => 429 ) );
		}
		$duree  = in_array( (int) ( $args['duree'] ?? 0 ), self::DUREES, true ) ? (int) $args['duree'] : 40;
		$bots   = max( 0, min( 5, (int) ( $args['ordis'] ?? 0 ) ) );
		$places = max( 1 + $bots, min( 6, (int) ( $args['places'] ?? 4 ) ) );
		if ( $places < 2 ) {
			return new WP_Error( 'elp_places', 'Il faut au moins 2 joueurs : ajoute des ordinateurs ou des places.', array( 'status' => 400 ) );
		}
		$niveau = in_array( $args['niveau'] ?? '', array( 'facile', 'moyen', 'expert' ), true ) ? $args['niveau'] : 'moyen';
		$code   = self::code();
		$groupe = self::PREFIX . strtolower( wp_generate_password( 8, false, false ) );
		$wpdb->insert(
			LP_DB::t( 'parties' ),
			array(
				'groupe'   => $groupe,
				'code'     => $code,
				'nom'      => mb_substr( 'Partie de ' . $pseudo, 0, 190 ),
				'modules'  => '',
				'table_no' => 1,
				'auteur'   => 0,
				'created'  => gmdate( 'Y-m-d H:i:s' ),
				'expires'  => gmdate( 'Y-m-d H:i:s', time() + 3600 * self::ATTENTE_H ),
				'qcm'      => 1,
				'statut'   => 'active',
			)
		);
		$pid = (int) $wpdb->insert_id;
		ELP_DB::add( $pid, $groupe );
		$p = LP_DB::partie( $pid );
		$j = LP_Game::add( $p, $pseudo, (string) ( $args['couleur'] ?? '' ), false );
		if ( is_wp_error( $j ) ) {
			$wpdb->delete( LP_DB::t( 'parties' ), array( 'id' => $pid ) );
			ELP_DB::remove_groupe( $groupe );
			return $j;
		}
		$res = ELP_Engine::with(
			$p,
			function ( $e ) use ( $bots, $places, $niveau, $duree, $j ) {
				$e->s['online']   = true;
				$e->s['qcm_only'] = true;
				$e->s['places']   = $places;
				$e->s['niveau']   = $niveau;
				$e->s['duree']    = $duree;
				$e->s['createur'] = (int) $j['id'];
				self::add_bots( $e, $bots );
				// Contre l'ordinateur seulement : la partie commence tout de suite.
				if ( $places === 1 + $bots ) {
					$e->start();
				}
				return true;
			}
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		self::device_set( $args['dev'] ?? '', $pid, 3600 * self::ATTENTE_H + 60 * $duree );
		return array( 'jeton' => $j['jeton'], 'code' => $code );
	}

	public static function add_bots( $e, $n ) {
		$taken = array();
		foreach ( $e->lp as $j ) {
			$taken[] = $j['couleur'];
		}
		$names = array_values( array_diff( self::BOT_NAMES, wp_list_pluck( $e->lp, 'prenom' ) ) );
		for ( $k = 0; $k < $n; $k++ ) {
			$col = array_values( array_diff( array_keys( lp_couleurs() ), $taken ) );
			if ( ! $col || ! $names ) {
				break;
			}
			$j = LP_Game::add( $e->p, array_shift( $names ), $col[0], false );
			if ( is_wp_error( $j ) ) {
				break;
			}
			$taken[] = $col[0];
			$e->sync_players();
			$e->s['bots'][ (string) $j['id'] ] = $e->s['niveau'] ?? 'moyen';
		}
	}

	/** Salle d'attente : parties en ligne qui attendent des joueurs, et parties en cours. */
	public static function lobby() {
		$out = array( 'attente' => array(), 'en_cours' => 0, 'max' => self::MAX_OPEN );
		foreach ( self::open_games() as $p ) {
			$s = ELP_DB::load( $p['id'] );
			if ( ! $s ) {
				continue;
			}
			if ( 'attente' !== ( $s['statut'] ?? '' ) ) {
				++$out['en_cours'];
				continue;
			}
			// Partie abandonnée : plus aucun joueur humain vu depuis 5 minutes.
			$last = 0;
			foreach ( LP_Game::joueurs( $p['id'] ) as $j ) {
				if ( ! isset( $s['bots'][ (string) $j['id'] ] ) && $j['vu'] ) {
					$last = max( $last, strtotime( $j['vu'] . ' UTC' ) );
				}
			}
			if ( $last < time() - 300 ) {
				self::close( (int) $p['id'], 'Partie abandonnée avant de commencer.' );
				continue;
			}
			$players = array();
			$cols    = lp_couleurs();
			foreach ( LP_Game::joueurs( $p['id'] ) as $j ) {
				$players[] = array( 'pseudo' => $j['prenom'], 'couleur' => $cols[ $j['couleur'] ]['hex'] ?? '#8A8F98', 'bot' => isset( $s['bots'][ (string) $j['id'] ] ) );
			}
			$out['attente'][] = array(
				'code'    => $p['code'],
				'nom'     => $p['nom'],
				'joueurs' => $players,
				'places'  => (int) ( $s['places'] ?? 6 ),
				'duree'   => (int) ( $s['duree'] ?? 40 ),
				'niveau'  => $s['niveau'] ?? 'moyen',
				'depuis'  => strtotime( $p['created'] . ' UTC' ),
			);
		}
		return $out;
	}

	/** Fermer une partie en ligne (enseignant, ou plus personne). */
	public static function close( $pid, $why ) {
		$p = LP_DB::partie( $pid );
		if ( ! $p || ! self::is_online( $p ) || ! empty( $p['expired'] ) ) {
			return;
		}
		ELP_Engine::with(
			$p,
			function ( $e ) use ( $why ) {
				$e->finish_online( $why );
				return true;
			}
		);
	}

	/* ---------------------------------------------------- Administration */

	public static function menu() {
		add_submenu_page( 'logipoly', 'e-logiPOLY en ligne', 'e-logiPOLY en ligne', 'logipoly_teacher', 'elp-en-ligne', array( __CLASS__, 'page' ) );
	}

	public static function page() {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'parties' ) . ' WHERE groupe LIKE %s ORDER BY id DESC LIMIT 60', $wpdb->esc_like( self::PREFIX ) . '%' ), ARRAY_A ); // phpcs:ignore
		echo '<div class="wrap"><h1>e-logiPOLY en ligne</h1><p>Parties ouvertes à tous depuis <a href="' . esc_url( ELP_Front::url() ) . '" target="_blank" rel="noopener">' . esc_html( ELP_Front::url() ) . '</a> (pseudo, sans compte). Les joueurs n’ont aucune messagerie entre eux. Vous pouvez fermer une partie : le classement s’affiche et le PDF des questions est créé.</p>';
		if ( isset( $_GET['ferme'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-success"><p>Partie fermée.</p></div>';
		}
		echo '<table class="widefat striped"><thead><tr><th>Partie</th><th>Code</th><th>Joueurs</th><th>État</th><th>Créée</th><th></th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="6">Aucune partie en ligne pour l’instant.</td></tr>';
		}
		foreach ( $rows as $p ) {
			$p  = LP_DB::partie( (int) $p['id'] );
			$s  = ELP_DB::load( $p['id'] ) ?? array();
			$js = array();
			foreach ( LP_Game::joueurs( $p['id'] ) as $j ) {
				$js[] = $j['prenom'] . ( isset( $s['bots'][ (string) $j['id'] ] ) ? ' (ordinateur)' : '' );
			}
			$open  = empty( $p['expired'] );
			$state = ! $open ? 'Terminée' : ( 'jeu' === ( $s['statut'] ?? '' ) ? 'En cours · fin ' . wp_date( 'H:i', (int) ( $s['fin_at'] ?? 0 ) ) : 'En attente' );
			echo '<tr><td>' . esc_html( $p['nom'] ) . '</td><td><code>' . esc_html( $p['code'] ) . '</code></td><td>' . esc_html( implode( ', ', $js ) ) . '</td><td>' . esc_html( $state ) . '</td><td>' . esc_html( get_date_from_gmt( $p['created'], 'd.m.Y H:i' ) ) . '</td><td>';
			if ( $open ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
				wp_nonce_field( 'elp_fermer' );
				echo '<input type="hidden" name="action" value="elp_fermer"><input type="hidden" name="partie" value="' . (int) $p['id'] . '"><button class="button" onclick="return confirm(\'Fermer cette partie en ligne ?\')">Fermer</button></form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function close_post() {
		check_admin_referer( 'elp_fermer' );
		if ( ! current_user_can( 'logipoly_teacher' ) ) {
			wp_die( 'Accès refusé.', 'e-logiPOLY', array( 'response' => 403 ) );
		}
		self::close( (int) ( $_POST['partie'] ?? 0 ), 'Partie fermée par un enseignant.' );
		wp_safe_redirect( admin_url( 'admin.php?page=elp-en-ligne&ferme=1' ) );
		exit;
	}
}
