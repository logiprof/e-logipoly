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
		$bots   = 0; // 1.12.0 : plus de joueurs ordinateur ni de partie contre l'ordinateur (un joueur absent reste remplacé par l'ordinateur)
		$places = max( 1, min( 6, (int) ( $args['places'] ?? 4 ) ) );
		if ( $places < 2 ) {
			return new WP_Error( 'elp_places', 'Il faut au moins 2 joueurs.', array( 'status' => 400 ) );
		}
		$niveau = in_array( $args['niveau'] ?? '', array( 'facile', 'moyen', 'expert' ), true ) ? $args['niveau'] : 'moyen';
		$mods   = self::clean_modules( $args['modules'] ?? array() );
		if ( is_wp_error( $mods ) ) {
			return $mods;
		}
		$code   = self::code();
		$groupe = self::PREFIX . strtolower( wp_generate_password( 8, false, false ) );
		$wpdb->insert(
			LP_DB::t( 'parties' ),
			array(
				'groupe'   => $groupe,
				'code'     => $code,
				'nom'      => mb_substr( 'Partie de ' . $pseudo, 0, 190 ),
				'modules'  => implode( ',', $mods ),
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
	/**
	 * Modules jouables pour le choix en ligne : seulement ceux de LogiQ qui ont des questions à propositions
	 * (les parties en ligne ne tirent que des QCM et des vrai/faux), avec l'année et l'orientation.
	 */
	public static function catalogue() {
		static $out = null;
		if ( null !== $out ) {
			return $out;
		}
		$out = array();
		foreach ( LP_Bank::modules() as $m ) {
			if ( (int) ( $m['choix'] ?? $m['n'] ) < 1 ) {
				continue;
			}
			$o = sanitize_title( (string) $m['orientation'] );
			$o = in_array( $o, array( 'tc', 'tronc-commun', 'tronc', 'commun' ), true ) ? 'tc' : $o;
			$out[] = array(
				'code'  => $m['code'],
				'titre' => $m['titre'],
				'annee' => in_array( (string) $m['annee'], array( '1', '2', '3' ), true ) ? (string) $m['annee'] : 'x',
				'ori'   => $o,
			);
		}
		return $out;
	}

	/** Liste de modules choisie par le créateur : codes connus ; vide = toute la banque. */
	public static function clean_modules( $mods ) {
		$mods = is_array( $mods ) ? $mods : explode( ',', (string) $mods );
		$ok   = array_column( self::catalogue(), 'code' );
		$mods = array_values( array_intersect( $ok, array_map( 'sanitize_text_field', $mods ) ) );
		if ( count( $mods ) === count( $ok ) ) {
			return array(); // Tous les modules = toute la banque.
		}
		if ( $mods && LP_Bank::with_choices( LP_Bank::pool( array() ) ) && ! LP_Bank::with_choices( LP_Bank::pool( $mods ) ) ) {
			return new WP_Error( 'elp_modules', 'Ces modules n’ont pas encore de questions à choix : ajoute d’autres modules.', array( 'status' => 400 ) );
		}
		return $mods;
	}

	/** Texte court des modules d'une partie (salle d'attente, administration). */
	public static function modules_label( $p ) {
		$mods = array_filter( explode( ',', (string) ( $p['modules'] ?? '' ) ) );
		if ( ! $mods ) {
			return 'Toute la banque';
		}
		return count( $mods ) <= 4 ? implode( ', ', $mods ) : implode( ', ', array_slice( $mods, 0, 3 ) ) . ' et ' . ( count( $mods ) - 3 ) . ' autres';
	}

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
				'modules' => self::modules_label( $p ),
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

	public static function close_post() {
		check_admin_referer( 'elp_fermer' );
		if ( ! current_user_can( 'logipoly_teacher' ) ) {
			wp_die( 'Accès refusé.', 'e-logiPOLY', array( 'response' => 403 ) );
		}
		self::close( (int) ( $_POST['partie'] ?? 0 ), 'Partie fermée par un enseignant.' );
		wp_safe_redirect( admin_url( 'admin.php?page=elp-en-ligne&ferme=1' ) ); // Page de ELP_Teacher.
		exit;
	}
}
