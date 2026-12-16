<?php
/**
 * API e-logipoly/v1 : téléphones des élèves (jeton de LogiPOLY) et vue beamer de l'enseignant (connecté).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ELP_Rest {

	const NS = 'e-logipoly/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		foreach ( array( 'join', 'register', 'reclaim', 'state', 'act', 'salle', 'creer', 'quitter', 'annuler', 'journal', 'solo' ) as $r ) {
			register_rest_route(
				self::NS,
				'/' . $r,
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'r_' . $r ),
					'permission_callback' => '__return_true',
				)
			);
		}
		foreach ( array( 'beamer', 'beamer_act' ) as $r ) {
			register_rest_route(
				self::NS,
				'/' . $r,
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'r_' . $r ),
					'permission_callback' => function ( $req ) {
						return is_user_logged_in() && class_exists( 'LP_Admin' ) && LP_Admin::can_manage( sanitize_key( (string) $req->get_param( 'groupe' ) ) );
					},
				)
			);
		}
	}

	private static function out( $data ) {
		$r = rest_ensure_response( $data );
		$r->header( 'Cache-Control', 'no-store' );
		$r->header( 'X-Robots-Tag', 'noindex' );
		return $r;
	}

	private static function rate( $key, $max ) {
		$k = 'elp_rl_' . substr( md5( $key ), 0, 16 ) . '_' . gmdate( 'YmdHi' );
		$n = (int) get_transient( $k );
		if ( $n >= $max ) {
			return new WP_Error( 'elp_rate', 'Trop de demandes : patiente quelques secondes.', array( 'status' => 429 ) );
		}
		set_transient( $k, $n + 1, 120 );
		return true;
	}

	/** Plateau en cours ou terminé depuis moins de 14 jours. */
	private static function ended( $p ) {
		return ! empty( $p['expired'] );
	}

	private static function by_code( WP_REST_Request $req ) {
		$code = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $req->get_param( 'code' ) ) );
		if ( strlen( $code ) !== 4 ) {
			return new WP_Error( 'elp_code', 'Le code compte 4 lettres.', array( 'status' => 400 ) );
		}
		$ok = self::rate( 'ip' . ( $_SERVER['REMOTE_ADDR'] ?? '' ) . $code, 60 ); // phpcs:ignore
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$p = LP_DB::partie_by_code( $code );
		if ( ! $p || ! ELP_DB::is_virtual( $p['id'] ) ) {
			return new WP_Error( 'elp_code', 'Code inconnu : vérifie-le sur la fiche du plateau.', array( 'status' => 404 ) );
		}
		if ( self::ended( $p ) ) {
			return new WP_Error( 'elp_fin', 'Cette partie est terminée.', array( 'status' => 410 ) );
		}
		return $p;
	}

	/** @return array|WP_Error [ plateau, joueur ] */
	private static function me( WP_REST_Request $req, $polling = false ) {
		global $wpdb;
		$jeton = preg_replace( '/[^a-f0-9]/', '', (string) $req->get_param( 'jeton' ) );
		$j     = strlen( $jeton ) >= 32 ? LP_Game::by_jeton( $jeton ) : null;
		if ( ! $j ) {
			return new WP_Error( 'elp_jeton', 'Session perdue : rejoins le plateau à nouveau.', array( 'status' => 401 ) );
		}
		$ok = self::rate( $jeton . ( $polling ? 's' : '' ), $polling ? 150 : 90 );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$p = LP_DB::partie( $j['partie_id'] );
		if ( ! $p || ! ELP_DB::is_virtual( $p['id'] ) ) {
			return new WP_Error( 'elp_fin', 'Cette partie est terminée.', array( 'status' => 410 ) );
		}
		if ( ! $j['vu'] || strtotime( $j['vu'] . ' UTC' ) < time() - 10 ) {
			$wpdb->update( LP_DB::t( 'joueurs' ), array( 'vu' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $j['id'] ) );
		}
		return array( $p, $j );
	}

	private static function partie_public( $p ) {
		return array(
			'nom'     => $p['nom'],
			'code'    => $p['code'],
			'plateau' => (int) $p['table_no'],
			'qcm'     => (int) $p['qcm'],
			'online'  => ELP_Online::is_online( $p ),
			'solo'    => ELP_Solo::is_solo( $p ),
		);
	}

	public static function r_join( WP_REST_Request $req ) {
		$p = self::by_code( $req );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$s     = ELP_DB::load( $p['id'] );
		$cols  = array();
		foreach ( lp_couleurs() as $k => $c ) {
			$cols[] = array( 'key' => $k, 'label' => $c['label'], 'hex' => $c['hex'] );
		}
		$players = array();
		foreach ( LP_Game::joueurs( $p['id'] ) as $j ) {
			$players[] = array(
				'id'      => (int) $j['id'],
				'prenom'  => $j['prenom'],
				'couleur' => $j['couleur'],
				'elim'    => ! empty( $s['j'][ (string) $j['id'] ]['elim'] ),
			);
		}
		return self::out(
			array(
				'partie'   => self::partie_public( $p ),
				'joueurs'  => $players,
				'couleurs' => $cols,
				'max'      => LP_Game::MAX_JOUEURS,
				'commence' => 'attente' !== ( $s['statut'] ?? 'attente' ),
				'online'   => ELP_Online::is_online( $p ),
			)
		);
	}

	public static function r_register( WP_REST_Request $req ) {
		$p = self::by_code( $req );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$prenom = (string) $req->get_param( 'prenom' );
		$online = ELP_Online::is_online( $p );
		$dev    = (string) $req->get_param( 'dev' );
		if ( $online ) {
			$prenom = ELP_Online::pseudo( $prenom );
			if ( is_wp_error( $prenom ) ) {
				return $prenom;
			}
			if ( ELP_Online::device_game( $dev ) ) {
				return new WP_Error( 'elp_device', 'Tu joues déjà une partie en ligne sur ce téléphone : termine-la ou quitte-la d’abord.', array( 'status' => 409 ) );
			}
			$s = ELP_DB::load( $p['id'] );
			if ( 'attente' !== ( $s['statut'] ?? '' ) ) {
				return new WP_Error( 'elp_commence', 'Cette partie a déjà commencé : choisis-en une autre dans la salle d’attente.', array( 'status' => 409 ) );
			}
			if ( count( LP_Game::joueurs( $p['id'] ) ) >= (int) ( $s['places'] ?? 6 ) ) {
				return new WP_Error( 'elp_complet', 'Cette partie est complète.', array( 'status' => 409 ) );
			}
		}
		$j = LP_Game::add( $p, $prenom, (string) $req->get_param( 'couleur' ), false );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		ELP_Engine::with(
			$p,
			function ( $e ) use ( $online ) {
				// Le nouveau joueur reçoit sa place et son argent de départ ; une partie en ligne complète commence.
				if ( $online && 'attente' === $e->s['statut'] && count( $e->lp ) >= (int) ( $e->s['places'] ?? 6 ) ) {
					$e->start();
				}
				return true;
			}
		);
		if ( $online ) {
			ELP_Online::device_set( $dev, $p['id'], 3600 * ELP_Online::ATTENTE_H + 3600 );
		}
		return self::out( array( 'jeton' => $j['jeton'] ) );
	}

	/** Salle d'attente des parties en ligne (ouverte à tous). */
	public static function r_salle( WP_REST_Request $req ) {
		$ok = self::rate( 'salle' . ( $_SERVER['REMOTE_ADDR'] ?? '' ), 60 ); // phpcs:ignore
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$out          = ELP_Online::lobby();
		$out['moi']   = ELP_Online::device_game( (string) $req->get_param( 'dev' ) ) ? true : false;
		$cols         = array();
		foreach ( lp_couleurs() as $k => $c ) {
			$cols[] = array( 'key' => $k, 'label' => $c['label'], 'hex' => $c['hex'] );
		}
		$out['couleurs'] = $cols;
		if ( $req->get_param( 'catalogue' ) ) {
			$out['catalogue'] = ELP_Online::catalogue();
		}
		return self::out( $out );
	}

	/** 1.14.0 (alpEDIA 0.10.0) · Mission « S'entraîner seul » : crée la partie et la commence. */
	public static function r_solo( WP_REST_Request $req ) {
		$ok = self::rate( 'solo' . ( $_SERVER['REMOTE_ADDR'] ?? '' ), 10 ); // phpcs:ignore
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$r = ELP_Solo::create(
			array(
				'pseudo'  => $req->get_param( 'pseudo' ),
				'couleur' => $req->get_param( 'couleur' ),
				'modules' => (array) $req->get_param( 'modules' ),
				'lancers' => $req->get_param( 'lancers' ),
				'niveau'  => $req->get_param( 'niveau' ),
				'carnet'  => (array) $req->get_param( 'carnet' ),
				'lang'    => (string) $req->get_param( 'lang' ),
			)
		);
		return is_wp_error( $r ) ? $r : self::out( $r );
	}

	public static function r_creer( WP_REST_Request $req ) {
		$ok = self::rate( 'creer' . ( $_SERVER['REMOTE_ADDR'] ?? '' ), 6 ); // phpcs:ignore
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$r = ELP_Online::create(
			array(
				'pseudo'  => $req->get_param( 'pseudo' ),
				'couleur' => $req->get_param( 'couleur' ),
				'duree'   => $req->get_param( 'duree' ),
				'places'  => $req->get_param( 'places' ),
				'ordis'   => $req->get_param( 'ordis' ),
				'niveau'  => $req->get_param( 'niveau' ),
				'modules' => (array) $req->get_param( 'modules' ),
				'dev'     => $req->get_param( 'dev' ),
			)
		);
		return is_wp_error( $r ) ? $r : self::out( $r );
	}

	/** Quitter une partie en ligne : en attente, la place se libère ; en cours, l'ordinateur prend la place. */
	public static function r_quitter( WP_REST_Request $req ) {
		$m = self::me( $req );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		ELP_Online::device_clear( (string) $req->get_param( 'dev' ) );
		if ( self::ended( $p ) ) {
			return self::out( array( 'ok' => true ) );
		}
		if ( ! ELP_Online::is_online( $p ) ) {
			// Partie de classe : en attente, la place se libère ; en jeu, le joueur est retiré (titres à la banque).
			ELP_Engine::with(
				$p,
				function ( $e ) use ( $j ) {
					$id = (int) $j['id'];
					if ( 'attente' === $e->s['statut'] ) {
						LP_Game::remove( $e->p, $id );
						unset( $e->s['j'][ (string) $id ] );
						$e->sync_players();
					} elseif ( 'jeu' === $e->s['statut'] && isset( $e->s['j'][ (string) $id ] ) && empty( $e->s['j'][ (string) $id ]['elim'] ) ) {
						$e->bankrupt( $id, 'retrait' );
					}
					return true;
				}
			);
			return self::out( array( 'ok' => true ) );
		}
		ELP_Engine::with(
			$p,
			function ( $e ) use ( $j ) {
				$id = (int) $j['id'];
				if ( 'attente' === $e->s['statut'] ) {
					LP_Game::remove( $e->p, $id );
					unset( $e->s['j'][ (string) $id ] );
					$e->sync_players();
					$humans = array_filter( array_keys( $e->lp ), function ( $k ) use ( $e ) { return ! $e->is_bot( $k ); } );
					if ( ! $humans ) {
						$e->finish_online( 'Plus personne dans la partie.' );
					}
				} elseif ( 'jeu' === $e->s['statut'] && empty( $e->s['j'][ (string) $id ]['elim'] ) ) {
					$e->to_bot( $id, $j['prenom'] . ' a quitté la partie.' );
				}
				return true;
			}
		);
		return self::out( array( 'ok' => true ) );
	}

	public static function r_reclaim( WP_REST_Request $req ) {
		$p = self::by_code( $req );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$j = LP_Game::reclaim( $p, (int) $req->get_param( 'joueur' ) );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		return self::out( array( 'jeton' => $j['jeton'] ) );
	}

	/** Fin de partie : classement et PDF des questions de LogiPOLY. */
	private static function end_view( $p, $me = 0 ) {
		$s   = ELP_DB::load( $p['id'] );
		$e   = new ELP_Engine( $p, $s );
		$out = array(
			'fin'        => true,
			'partie'     => self::partie_public( $p ),
			'classement' => $e->ranking(),
			'pdf'        => LP_Pdf::file_url( $p ),
			'moi'        => (int) $me,
		);
		if ( $e->solo() && $me ) {
			$out['solo'] = ELP_Solo::bilan( $e, (int) $me ); // 1.14.0 : bilan de la mission
		}
		return $out;
	}

	public static function r_state( WP_REST_Request $req ) {
		$m = self::me( $req, true );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		if ( self::ended( $p ) ) {
			if ( strtotime( $p['expires'] . ' UTC' ) < time() - 14 * DAY_IN_SECONDS ) {
				return new WP_Error( 'elp_fin', 'Cette partie est terminée.', array( 'status' => 410 ) );
			}
			return self::out( self::end_view( $p, $j['id'] ) );
		}
		$full = (bool) $req->get_param( 'full' );
		$view = function ( $e ) use ( $j, $full ) {
			$e->tick();
			return $e->view( (int) $j['id'], $full );
		};
		// 1.9.0 : sans verrou ni écriture quand rien ne change (le cas le plus fréquent).
		$res = ELP_Engine::peek(
			$p,
			function ( $e ) use ( $j, $full ) {
				return $e->view( (int) $j['id'], $full );
			}
		);
		if ( null === $res ) {
			$res = ELP_Engine::with( $p, $view );
		}
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$res['partie']  = self::partie_public( $p );
		$res['rev']     = ELP_DB::rev_url( (int) $p['id'] );
		$res['annuler'] = self::undo_info( $p, (int) $j['id'], false );
		return self::out( $res );
	}

	/**
	 * 1.13.0 (alpEDIA 0.11.4) · Tout le journal du plateau (onglet Journal), du plus récent au plus ancien,
	 * avec l'heure, par pages de 300 lignes (« avant » = id de la dernière ligne reçue).
	 */
	public static function r_journal( WP_REST_Request $req ) {
		global $wpdb;
		$m = self::me( $req, true );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p ) = $m;
		$avant = (int) $req->get_param( 'avant' );
		$t     = LP_DB::t( 'journal' );
		$rows  = $avant
			? $wpdb->get_results( $wpdb->prepare( "SELECT id, texte, created FROM $t WHERE partie_id = %d AND id < %d ORDER BY id DESC LIMIT 301", $p['id'], $avant ), ARRAY_A ) // phpcs:ignore
			: $wpdb->get_results( $wpdb->prepare( "SELECT id, texte, created FROM $t WHERE partie_id = %d ORDER BY id DESC LIMIT 301", $p['id'] ), ARRAY_A ); // phpcs:ignore
		$rows  = (array) $rows;
		$more  = count( $rows ) > 300;
		$out   = array();
		foreach ( array_slice( $rows, 0, 300 ) as $r ) {
			$out[] = array(
				'id'    => (int) $r['id'],
				't'     => strtotime( $r['created'] . ' UTC' ),
				'texte' => $r['texte'],
			);
		}
		return self::out( array( 'lignes' => $out, 'plus' => $more ) );
	}

	public static function r_act( WP_REST_Request $req ) {
		$m = self::me( $req );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		if ( self::ended( $p ) ) {
			return new WP_Error( 'elp_fin', 'Cette partie est terminée.', array( 'status' => 410 ) );
		}
		$op    = sanitize_key( (string) $req->get_param( 'op' ) );
		$args  = (array) $req->get_param( 'a' );
		$kind  = self::undo_kind( $op );
		$pre   = null;
		$label = '';
		$v0    = ELP_DB::version( (int) $p['id'] );
		$res   = ELP_Engine::with(
			$p,
			function ( $e ) use ( $j, $op, $args, $kind, &$pre, &$label ) {
				$e->tick();
				if ( $kind ) {
					$pre   = array( 's' => $e->s, 'lp' => self::lp_rows( (int) $e->p['id'] ) );
					$label = self::undo_label( $e, (int) $j['id'], $op, $args );
				}
				$r = $e->act( (int) $j['id'], $op, $args );
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				return $e->view( (int) $j['id'] );
			}
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$v1 = ELP_DB::version( (int) $p['id'] );
		if ( $kind && null !== $pre && $v1 !== $v0 ) {
			self::undo_save( $p, (int) $j['id'], $label, $kind, $pre, $v1 );
		}
		$res['partie']  = self::partie_public( $p );
		$res['rev']     = ELP_DB::rev_url( (int) $p['id'] );
		$res['annuler'] = self::undo_info( $p, (int) $j['id'], false );
		return self::out( $res );
	}

	/* ============================================================ Annuler (1.9.0) */

	/**
	 * 'joueur' : le joueur peut annuler sa dernière action tant que rien d'autre ne s'est passé ;
	 * 'enseignant' : seul l'enseignant (vue beamer) : lancer de dés, réponses, votes, enchères (sinon on relancerait
	 * ou on répondrait une deuxième fois en connaissant la réponse). '' : ne s'annule pas.
	 */
	private static function undo_kind( $op ) {
		if ( in_array( $op, array( 'passer', 'hypothequer', 'lever', 'offre', 'offre_rep', 'demande', 'contre', 'choix', 'code', 'fin_tour', 'quarantaine' ), true ) ) {
			return 'joueur';
		}
		// 1.10.0 : « acheter » tire une question (entreprise) : seul l'enseignant l'annule.
		if ( in_array( $op, array( 'acheter', 'lancer', 'choisir', 'repondu', 'vote', 'encherir', 'je_reponds', 'faillite' ), true ) ) {
			return 'enseignant';
		}
		return '';
	}

	private static function undo_label( $e, $id, $op, $a ) {
		$nom   = $e->name( $id );
		$cases = ELP_Board::cases();
		$titre = function ( $tid ) use ( $cases ) {
			$i = ELP_Board::case_of_titre( (int) $tid );
			return $i >= 0 ? $cases[ $i ]['nom'] : 'un titre';
		};
		switch ( $op ) {
			case 'acheter':
				$pos = (int) ( $e->s['j'][ (string) $id ]['pos'] ?? 0 );
				return 'achat de ' . ( $cases[ $pos ]['nom'] ?? 'une entreprise' ) . ' par ' . $nom;
			case 'passer':
				return $nom . ' n’achète pas';
			case 'hypothequer':
				return 'hypothèque de ' . $titre( $a['titre'] ?? 0 );
			case 'lever':
				return 'levée d’hypothèque de ' . $titre( $a['titre'] ?? 0 );
			case 'offre':
				return 'offre de ' . $titre( $a['titre'] ?? 0 );
			case 'offre_rep':
				return 'réponse de ' . $nom . ' à une offre';
			case 'demande':
				return 'demande d’achat de ' . $titre( $a['titre'] ?? 0 );
			case 'contre':
				return 'contre-offre de ' . $nom;
			case 'choix':
				return 'choix de ' . $nom . ' (carte Chance)';
			case 'code':
				return 'carte activée par ' . $nom;
			case 'fin_tour':
				return 'fin du tour de ' . $nom;
			case 'quarantaine':
				return 'quarantaine de ' . $nom;
			case 'lancer':
				return 'lancer de dés de ' . $nom;
			case 'encherir':
				return 'enchère de ' . $nom;
			case 'faillite':
				return 'faillite de ' . $nom;
		}
		return 'réponse de ' . $nom;
	}

	/** Titres possédés et cartes en main : dans les tables de LogiPOLY, hors de l'état d'e-logiPOLY. */
	private static function lp_rows( $pid ) {
		global $wpdb;
		return array(
			'possessions' => (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'possessions' ) . ' WHERE partie_id = %d', $pid ), ARRAY_A ), // phpcs:ignore
			'main'        => (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . LP_DB::t( 'main' ) . ' WHERE partie_id = %d', $pid ), ARRAY_A ), // phpcs:ignore
		);
	}

	private static function undo_save( $p, $jid, $label, $kind, $pre, $version ) {
		global $wpdb;
		$t = ELP_DB::t_undo();
		$wpdb->insert(
			$t,
			array(
				'partie_id' => (int) $p['id'],
				'joueur_id' => $jid,
				'label'     => mb_substr( $label, 0, 190 ),
				'kind'      => $kind,
				'version'   => $version,
				'created'   => gmdate( 'Y-m-d H:i:s' ),
				'etat'      => wp_json_encode( $pre ),
			)
		);
		$old = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $t WHERE partie_id = %d ORDER BY id DESC LIMIT 100 OFFSET 10", (int) $p['id'] ) ); // phpcs:ignore
		if ( $old ) {
			$wpdb->query( "DELETE FROM $t WHERE id IN (" . implode( ',', array_map( 'intval', $old ) ) . ')' ); // phpcs:ignore
		}
	}

	private static function undo_last( $pid ) {
		global $wpdb;
		$t = ELP_DB::t_undo();
		return $wpdb->get_row( $wpdb->prepare( "SELECT id, joueur_id, label, kind, version, created FROM $t WHERE partie_id = %d ORDER BY id DESC LIMIT 1", (int) $pid ), ARRAY_A ); // phpcs:ignore
	}

	private static function undo_can( $p, $jid, $u, $teacher ) {
		if ( ! $u ) {
			return false;
		}
		if ( $teacher ) {
			return true;
		}
		return 'joueur' === $u['kind'] && (int) $u['joueur_id'] === $jid && (int) $u['version'] === ELP_DB::version( (int) $p['id'] );
	}

	private static function undo_info( $p, $jid, $teacher ) {
		$u = self::undo_last( (int) $p['id'] );
		if ( ! $u || ! self::undo_can( $p, $jid, $u, $teacher ) ) {
			return null;
		}
		return array( 'id' => (int) $u['id'], 'label' => $u['label'] );
	}

	private static function undo_do( $p, $jid, $id, $teacher ) {
		global $wpdb;
		$u = self::undo_last( (int) $p['id'] );
		if ( ! $u || (int) $u['id'] !== (int) $id ) {
			return new WP_Error( 'elp_annuler', 'Cette action ne peut plus être annulée : une autre action a été faite entre-temps.', array( 'status' => 409 ) );
		}
		if ( ! self::undo_can( $p, $jid, $u, $teacher ) ) {
			return new WP_Error( 'elp_annuler', 'Tu ne peux plus annuler cette action (quelque chose a changé depuis, ou c’est l’enseignant qui peut le faire).', array( 'status' => 403 ) );
		}
		$saved = json_decode( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT etat FROM ' . ELP_DB::t_undo() . ' WHERE id = %d', (int) $id ) ), true ); // phpcs:ignore
		$etat  = isset( $saved['s'] ) ? $saved['s'] : $saved;
		$lp    = isset( $saved['lp'] ) ? $saved['lp'] : null;
		$res   = ELP_Engine::with(
			$p,
			function ( $e ) use ( $etat, $lp, $u, $jid, $teacher ) {
				global $wpdb;
				if ( is_array( $lp ) ) {
					foreach ( array( 'possessions', 'main' ) as $table ) {
						$wpdb->delete( LP_DB::t( $table ), array( 'partie_id' => (int) $e->p['id'] ) );
						foreach ( (array) $lp[ $table ] as $r ) {
							$wpdb->insert( LP_DB::t( $table ), $r );
						}
					}
				}
				$log     = $e->s['log'];
				$e->s    = array_merge( $e->s, (array) $etat );
				$e->s['log'] = $log; // le journal garde la trace
				$e->sync_players();
				$e->log( ( $teacher ? 'L’enseignant' : $e->name( $jid ) ) . ' a annulé : ' . $u['label'] . '.' );
				return true;
			}
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$wpdb->delete( ELP_DB::t_undo(), array( 'id' => (int) $id ) );
		return array( 'label' => $u['label'] );
	}

	public static function r_annuler( WP_REST_Request $req ) {
		$m = self::me( $req );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $p, $j ) = $m;
		if ( self::ended( $p ) ) {
			return new WP_Error( 'elp_fin', 'Cette partie est terminée.', array( 'status' => 410 ) );
		}
		$r = self::undo_do( $p, (int) $j['id'], (int) $req->get_param( 'id' ), false );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return self::out( array( 'ok' => true, 'message' => 'Annulé : ' . $r['label'] . '.' ) );
	}

	/* ============================================================ Beamer */

	private static function plateaux( $groupe ) {
		global $wpdb;
		$ids = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT p.id FROM ' . LP_DB::t( 'parties' ) . ' p JOIN ' . ELP_DB::t() . ' e ON e.partie_id = p.id WHERE p.groupe = %s ORDER BY p.table_no', $groupe ) ); // phpcs:ignore
		$out = array();
		foreach ( $ids as $id ) {
			$p = LP_DB::partie( (int) $id );
			if ( $p ) {
				$out[] = $p;
			}
		}
		return $out;
	}

	public static function r_beamer( WP_REST_Request $req ) {
		$g    = sanitize_key( (string) $req->get_param( 'groupe' ) );
		$full = (bool) $req->get_param( 'full' );
		$out  = array( 'plateaux' => array(), 'now' => time() );
		foreach ( self::plateaux( $g ) as $p ) {
			if ( self::ended( $p ) ) {
				$v = self::end_view( $p );
			} else {
				$v = ELP_Engine::with(
					$p,
					function ( $e ) use ( $full ) {
						$e->tick();
						$v               = $e->view( 0, $full );
						$v['classement'] = $e->ranking();
						return $v;
					}
				);
				if ( is_wp_error( $v ) ) {
					continue;
				}
			}
			$v['partie']       = self::partie_public( $p );
			$v['id']           = (int) $p['id'];
			$v['annuler']      = self::ended( $p ) ? null : self::undo_info( $p, 0, true );
			$out['plateaux'][] = $v;
			$out['nom']        = $p['nom'];
		}
		if ( $full ) {
			$out['cases'] = ELP_Board::cases();
		}
		return self::out( $out );
	}

	public static function r_beamer_act( WP_REST_Request $req ) {
		global $wpdb;
		$g  = sanitize_key( (string) $req->get_param( 'groupe' ) );
		$op = sanitize_key( (string) $req->get_param( 'op' ) );
		if ( 'terminer' === $op ) {
			if ( 'TERMINER' !== (string) $req->get_param( 'confirmation' ) ) {
				return new WP_Error( 'elp_confirm', 'Confirmation manquante.', array( 'status' => 400 ) );
			}
			if ( 'tour' === (string) $req->get_param( 'mode' ) ) {
				// 1.9.0 : chaque plateau finit son tour de table (même nombre de tours pour chacun).
				$wait = 0;
				foreach ( self::plateaux( $g ) as $p ) {
					if ( self::ended( $p ) ) {
						continue;
					}
					$r = ELP_Engine::with(
						$p,
						function ( $e ) {
							return $e->request_end( 'La partie est terminée par l’enseignant.' );
						}
					);
					$wait += false === $r ? 1 : 0;
				}
				return self::out( array( 'ok' => true, 'attente' => $wait ) );
			}
			$wpdb->update( LP_DB::t( 'parties' ), array( 'statut' => 'terminee', 'expires' => gmdate( 'Y-m-d H:i:s' ) ), array( 'groupe' => $g, 'statut' => 'active' ) );
			foreach ( self::plateaux( $g ) as $p ) {
				LP_Pdf::file_url( LP_DB::partie( (int) $p['id'] ) );
			}
			return self::out( array( 'ok' => true ) );
		}
		$pid = (int) $req->get_param( 'plateau' );
		$p   = null;
		foreach ( self::plateaux( $g ) as $pp ) {
			if ( (int) $pp['id'] === $pid ) {
				$p = $pp;
			}
		}
		if ( ! $p || self::ended( $p ) ) {
			return new WP_Error( 'elp_plateau', 'Plateau introuvable ou terminé.', array( 'status' => 404 ) );
		}
		$jid = (int) $req->get_param( 'joueur' );
		if ( 'annuler' === $op ) {
			$r = self::undo_do( $p, 0, (int) $req->get_param( 'id' ), true );
			return is_wp_error( $r ) ? $r : self::out( array( 'ok' => true, 'message' => 'Annulé : ' . $r['label'] . '.' ) );
		}
		$res = ELP_Engine::with(
			$p,
			function ( $e ) use ( $op, $jid ) {
				switch ( $op ) {
					case 'demarrer':
						return 'attente' === $e->s['statut'] ? $e->start() : true;
					case 'passer':
						if ( 'jeu' !== $e->s['statut'] ) {
							return true;
						}
						$e->log( 'L’enseignant passe le tour de ' . $e->name( $e->current() ) . '.' );
						$e->next_turn();
						return true;
					case 'retirer':
						if ( ! isset( $e->s['j'][ (string) $jid ] ) || ! empty( $e->s['j'][ (string) $jid ]['elim'] ) ) {
							return new WP_Error( 'elp_joueur', 'Joueur introuvable.', array( 'status' => 404 ) );
						}
						if ( 'attente' === $e->s['statut'] ) {
							LP_Game::remove( $e->p, $jid );
							unset( $e->s['j'][ (string) $jid ] );
							return true;
						}
						$e->bankrupt( $jid, 'retrait' );
						return true;
				}
				return new WP_Error( 'elp_op', 'Action inconnue.', array( 'status' => 400 ) );
			}
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return self::out( array( 'ok' => true ) );
	}
}
