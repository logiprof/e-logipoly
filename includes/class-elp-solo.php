<?php
/**
 * Mode « S'entraîner seul » · Mission révision (1.14.0, repris d'alpEDIA 0.10.0) : un élève s'entraîne seul sur le plateau.
 *
 * - Modules choisis, durée en lancers (15, 25 ou 35), niveau (débutant, confirmé, expert).
 * - Quatre étapes, une par côté du plateau (Réception, Stockage, Préparation, Expédition), dans l'ordre.
 * - Carnet d'erreurs : une question ratée revient 3 à 5 lancers plus tard (rattrapage, +50 $ si juste).
 * - Battle : défi chrono (3 questions en 45 secondes).
 * - Dette autorisée, pas de faillite ; médaille et bilan par module à la fin.
 *
 * Le moteur (ELP_Engine) joue la partie ; cette classe crée la partie, règle le niveau et calcule les étapes et le bilan.
 * Une mission est une partie de LogiPOLY sans enseignant (auteur 0, groupe « solo-… ») : elle n'apparaît ni dans
 * les parties des enseignants, ni dans la salle d'attente en ligne.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ELP_Solo {

	const PREFIX           = 'solo-';
	const JOURS            = 7;                   // Reprise possible pendant 7 jours.
	const DUREES           = array( 15, 25, 35 ); // Lancers.
	const DEFI_S           = 45;                  // Battle : 3 questions en 45 secondes.
	const DEFI_N           = 3;
	const RATTRAPAGE_BONUS = 50;
	const CARNET_MAX       = 60;                  // Questions gardées dans le carnet d'une partie.

	/**
	 * Réglages par niveau : argent de départ, secondes par question et objectifs des 4 étapes.
	 * achats : entreprises à posséder (étape 1) ; fortune : fortune à atteindre (étape 2) ;
	 * serie : bonnes réponses d'affilée (étape 3) ; fortune_fin : groupe complet ou cette fortune (étape 4).
	 */
	const NIVEAUX = array(
		'debutant' => array( 'depart' => 2000, 'chrono' => 90, 'achats' => 1, 'fortune' => 2500, 'serie' => 2, 'fortune_fin' => 3500 ),
		'confirme' => array( 'depart' => 1500, 'chrono' => 60, 'achats' => 2, 'fortune' => 2000, 'serie' => 3, 'fortune_fin' => 4000 ),
		'expert'   => array( 'depart' => 1200, 'chrono' => 40, 'achats' => 3, 'fortune' => 2000, 'serie' => 4, 'fortune_fin' => 5000 ),
	);

	/** Les 4 étapes : côté du plateau (dans l'ordre des cases) et objectif. */
	const ETAPES = array( 'Réception', 'Stockage', 'Préparation', 'Expédition' );

	public static function is_solo( $p ) {
		return 0 === strpos( (string) ( $p['groupe'] ?? '' ), self::PREFIX );
	}

	public static function niveau( $k ) {
		return self::NIVEAUX[ $k ] ?? self::NIVEAUX['confirme'];
	}

	/**
	 * Crée la mission et la commence tout de suite.
	 *
	 * @param array $args pseudo, couleur, modules (codes), lancers, niveau, carnet (numéros LogiQ à revoir).
	 * @return array|WP_Error [ jeton, code ]
	 */
	public static function create( $args ) {
		global $wpdb;
		$pseudo = ELP_Online::pseudo( $args['pseudo'] ?? '' );
		if ( is_wp_error( $pseudo ) ) {
			return $pseudo;
		}
		$mods = ELP_Online::clean_modules( $args['modules'] ?? array() );
		if ( is_wp_error( $mods ) ) {
			return $mods;
		}
		if ( ! LP_Bank::with_choices( LP_Bank::pool( $mods ) ) ) {
			return new WP_Error( 'elp_modules', 'Ces modules n’ont pas encore de questions à choix : choisis-en d’autres.', array( 'status' => 400 ) );
		}
		$lancers = in_array( (int) ( $args['lancers'] ?? 0 ), self::DUREES, true ) ? (int) $args['lancers'] : 25;
		$niveau  = isset( self::NIVEAUX[ $args['niveau'] ?? '' ] ) ? $args['niveau'] : 'confirme';
		$cfg     = self::niveau( $niveau );
		$carnet  = array_slice( array_values( array_unique( array_filter( array_map( 'intval', (array) ( $args['carnet'] ?? array() ) ) ) ) ), 0, self::CARNET_MAX );
		$groupe  = self::PREFIX . strtolower( wp_generate_password( 8, false, false ) );
		$wpdb->insert(
			LP_DB::t( 'parties' ),
			array(
				'groupe'   => $groupe,
				'code'     => ELP_Online::code(),
				'nom'      => mb_substr( 'Mission de ' . $pseudo, 0, 190 ),
				'modules'  => implode( ',', $mods ),
				'table_no' => 1,
				'auteur'   => 0,
				'created'  => gmdate( 'Y-m-d H:i:s' ),
				'expires'  => gmdate( 'Y-m-d H:i:s', time() + self::JOURS * DAY_IN_SECONDS ),
				'qcm'      => 1,
				'statut'   => 'active',
			)
		);
		$pid = (int) $wpdb->insert_id;
		if ( ! $pid ) {
			return new WP_Error( 'elp_solo', 'La mission n’a pas pu être créée.', array( 'status' => 500 ) );
		}
		ELP_DB::add( $pid, $groupe );
		$p = LP_DB::partie( $pid );
		$j = LP_Game::add( $p, $pseudo, (string) ( $args['couleur'] ?? '' ), false );
		if ( is_wp_error( $j ) ) {
			$wpdb->delete( LP_DB::t( 'parties' ), array( 'id' => $pid ) );
			ELP_DB::remove_groupe( $groupe );
			return $j;
		}
		$lang = (string) ( $args['lang'] ?? '' );
		$res  = ELP_Engine::with(
			$p,
			function ( $e ) use ( $j, $lancers, $niveau, $cfg, $carnet, $lang ) {
				$id               = (int) $j['id'];
				$e->s['qcm_only'] = true;
				$e->s['j'][ (string) $id ]['argent'] = (int) $cfg['depart'];
				if ( isset( LP_I18N::LANGS[ $lang ] ) ) {
					$e->s['j'][ (string) $id ]['lang'] = $lang;
				}
				$due          = 0;
				$e->s['solo'] = array(
					'niveau' => $niveau,
					'max'    => $lancers,
					'etape'  => 0,       // Étape en cours (0 à 3) ; 4 : mission accomplie.
					'faites' => array(), // Étapes réussies : numéro du lancer.
					'serie'  => 0,
					'best'   => 0,
					'ok'     => 0,
					'n'      => 0,
					'rattr'  => 0,       // Rattrapages réussis.
					'mod'    => array(), // code => [ juste, total ].
					// Carnet repris d'une mission précédente (« Rejouer avec mes erreurs ») : une question par lancer, dès le premier.
					'carnet' => array_map(
						function ( $q ) use ( &$due ) {
							return array( 'id' => $q, 'due' => $due++, 't' => '', 'm' => '' );
						},
						$carnet
					),
					'repris' => count( $carnet ),
				);
				return $e->start();
			}
		);
		if ( is_wp_error( $res ) ) {
			$wpdb->delete( LP_DB::t( 'parties' ), array( 'id' => $pid ) );
			ELP_DB::remove_groupe( $groupe );
			return $res;
		}
		return array( 'jeton' => $j['jeton'], 'code' => $p['code'] );
	}

	/* ------------------------------------------------------- Étapes */

	/** Objectif d'une étape. */
	public static function objectif( $k, $niveau ) {
		$c = self::niveau( $niveau );
		switch ( $k ) {
			case 0:
				return 1 === (int) $c['achats'] ? 'Achète une entreprise.' : 'Possède ' . (int) $c['achats'] . ' entreprises.';
			case 1:
				return 'Atteins ' . (int) $c['fortune'] . ' $ de fortune.';
			case 2:
				return 'Réponds juste ' . (int) $c['serie'] . ' fois d’affilée.';
			default:
				return 'Complète un groupe, ou atteins ' . (int) $c['fortune_fin'] . ' $ de fortune.';
		}
	}

	/** L'étape est-elle réussie ? */
	public static function reached( ELP_Engine $e, $k, $id ) {
		$c = self::niveau( $e->s['solo']['niveau'] ?? 'confirme' );
		switch ( $k ) {
			case 0:
				return $e->nb_entreprises( $id ) >= (int) $c['achats'];
			case 1:
				return $e->fortune( $id ) >= (int) $c['fortune'];
			case 2:
				return (int) ( $e->s['solo']['serie'] ?? 0 ) >= (int) $c['serie'];
			default:
				foreach ( $e->titles_of( $id ) as $t ) {
					if ( ! empty( $t['complet'] ) && 'entreprise' === ( $t['type'] ?? '' ) ) {
						return true;
					}
				}
				return $e->fortune( $id ) >= (int) $c['fortune_fin'];
		}
	}

	/** Médaille d'après les étapes réussies, le taux de bonnes réponses et la dette. */
	public static function medaille( $s, $argent ) {
		$n   = count( (array) ( $s['faites'] ?? array() ) );
		$pct = (int) ( $s['n'] ?? 0 ) ? 100 * (int) $s['ok'] / (int) $s['n'] : 0;
		if ( $n >= 4 && $pct >= 70 && $argent >= 0 ) {
			return 'or';
		}
		if ( $n >= 3 ) {
			return 'argent';
		}
		if ( $n >= 2 ) {
			return 'bronze';
		}
		return '';
	}

	/** Mission pour l'appli : étapes, lancers, série, carnet. */
	public static function view( ELP_Engine $e, $me ) {
		$s   = (array) $e->s['solo'];
		$niv = $s['niveau'] ?? 'confirme';
		$et  = array();
		foreach ( self::ETAPES as $k => $nom ) {
			$et[] = array(
				'nom' => $nom,
				'obj' => self::objectif( $k, $niv ),
				'ok'  => isset( $s['faites'][ $k ] ) || isset( $s['faites'][ (string) $k ] ),
			);
		}
		$lancers = (int) ( $e->s['j'][ (string) (int) $me ]['tours'] ?? 0 );
		$carnet  = array();
		foreach ( (array) ( $s['carnet'] ?? array() ) as $c ) {
			$carnet[] = array(
				'id'   => (int) $c['id'],
				't'    => (string) ( $c['t'] ?? '' ),
				'm'    => (string) ( $c['m'] ?? '' ),
				'dans' => max( 0, (int) $c['due'] - $lancers ),
			);
		}
		$cfg = self::niveau( $niv );
		return array(
			'niveau'   => $niv,
			'max'      => (int) ( $s['max'] ?? 25 ),
			'lancers'  => $lancers,
			'etape'    => (int) ( $s['etape'] ?? 0 ),
			'etapes'   => $et,
			'serie'    => (int) ( $s['serie'] ?? 0 ),
			'best'     => (int) ( $s['best'] ?? 0 ),
			'ok'       => (int) ( $s['ok'] ?? 0 ),
			'n'        => (int) ( $s['n'] ?? 0 ),
			'chrono'   => (int) $cfg['chrono'],
			'carnet'   => $carnet,
			'medaille' => self::medaille( $s, $e->argent( $me ) ),
		);
	}

	/** Bilan de fin : médaille, étapes, taux par module, questions ratées (avec réponse et explication). */
	public static function bilan( ELP_Engine $e, $me ) {
		global $wpdb;
		$v      = self::view( $e, $me );
		$s      = (array) $e->s['solo'];
		$titres = array();
		foreach ( LP_Bank::modules() as $m ) {
			$titres[ $m['code'] ] = $m['titre'];
		}
		$mods = array();
		foreach ( (array) ( $s['mod'] ?? array() ) as $code => $r ) {
			$mods[] = array(
				'code'  => (string) $code,
				'titre' => (string) ( $titres[ $code ] ?? '' ),
				'ok'    => (int) $r[0],
				'n'     => (int) $r[1],
			);
		}
		usort(
			$mods,
			function ( $a, $b ) {
				return ( $a['ok'] / max( 1, $a['n'] ) ) <=> ( $b['ok'] / max( 1, $b['n'] ) );
			}
		);
		// Questions ratées pendant la mission (dernier verdict de chacune) : réponse et explication dans la langue du joueur.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, item_id, verdict FROM ' . LP_DB::t( 'tirages' ) . " WHERE partie_id = %d AND type = 'question' AND verdict IN ('juste','faux') ORDER BY id", (int) $e->p['id'] ), ARRAY_A ); // phpcs:ignore
		$last = array();
		foreach ( $rows as $r ) {
			$last[ (int) $r['item_id'] ] = $r;
		}
		$fautes = array();
		foreach ( $last as $qid => $r ) {
			if ( 'faux' !== $r['verdict'] ) {
				continue;
			}
			$q = LP_Bank::payload( $qid, true, (int) $r['id'], $e->langue( $me ) );
			if ( ! $q || '' === (string) ( $q['texte'] ?? '' ) ) {
				continue;
			}
			$fautes[] = array(
				'id'          => $qid,
				'module'      => (string) ( $q['module'] ?? '' ),
				'texte'       => (string) ( $q['texte'] ?? '' ),
				'reponse'     => array_values( (array) ( $q['reponse'] ?? array() ) ),
				'explication' => (string) ( $q['explication'] ?? '' ),
			);
		}
		$v['modules'] = $mods;
		$v['fautes']  = $fautes;
		$v['argent']  = $e->argent( $me );
		$v['fortune'] = $e->fortune( $me );
		$v['titres']  = count( $e->titles_of( $me ) );
		$v['rattr']   = (int) ( $s['rattr'] ?? 0 );
		$v['raison']  = (string) ( $s['fin'] ?? '' );
		return $v;
	}
}
