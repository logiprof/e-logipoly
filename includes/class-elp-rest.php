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
		foreach ( array( 'join', 'register', 'reclaim', 'state', 'act' ) as $r ) {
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
			)
		);
	}

	public static function r_register( WP_REST_Request $req ) {
		$p = self::by_code( $req );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$j = LP_Game::add( $p, (string) $req->get_param( 'prenom' ), (string) $req->get_param( 'couleur' ), false );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		ELP_Engine::with(
			$p,
			function ( $e ) {
				return true; // Le nouveau joueur reçoit sa place et son argent de départ.
			}
		);
		return self::out( array( 'jeton' => $j['jeton'] ) );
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
		$s = ELP_DB::load( $p['id'] );
		$e = new ELP_Engine( $p, $s );
		return array(
			'fin'        => true,
			'partie'     => self::partie_public( $p ),
			'classement' => $e->ranking(),
			'pdf'        => LP_Pdf::file_url( $p ),
			'moi'        => (int) $me,
		);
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
		$res  = ELP_Engine::with(
			$p,
			function ( $e ) use ( $j, $full ) {
				$e->tick();
				return $e->view( (int) $j['id'], $full );
			}
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$res['partie'] = self::partie_public( $p );
		return self::out( $res );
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
		$op   = sanitize_key( (string) $req->get_param( 'op' ) );
		$args = (array) $req->get_param( 'a' );
		$res  = ELP_Engine::with(
			$p,
			function ( $e ) use ( $j, $op, $args ) {
				$e->tick();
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
		$res['partie'] = self::partie_public( $p );
		return self::out( $res );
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
