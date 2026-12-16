<?php
/**
 * Moteur de jeu d'un plateau virtuel.
 *
 * L'état (positions, argent, phase du tour, décision en attente) est un tableau JSON par plateau (table elp_plateaux).
 * Les joueurs, les tirages de questions et de cartes, les cartes en main et les titres possédés restent dans LogiPOLY.
 * Chaque action se fait sous verrou : charger, appliquer, enregistrer.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ELP_Engine {

	const ENCHERE_S  = 30;   // Durée des enchères.
	const PROPRIO_S  = 10;   // Fenêtre « le propriétaire répond à sa place » (1.13.0 : 10 s, après le déplacement du pion, comme alpEDIA 0.11.2).
	const VOTE_S     = 30;   // Vote des autres joueurs (réponse libre).
	const CHOIX_S    = 60;   // Choix d'un joueur, d'une case ou d'un titre.
	const INACTIF_S  = 120;  // Tour passé après 2 minutes sans action.
	const QUAR_MAX   = 3;    // Quarantaine : 3 tours au maximum.

	/** @var array plateau (ligne parties de LogiPOLY) */
	public $p;
	/** @var array état */
	public $s;
	/** @var array joueurs LogiPOLY par id */
	public $lp = array();
	/** @var string message pour le joueur qui agit */
	public $msg = '';

	public static function blank() {
		return array(
			'bots'   => array(),
			'statut' => 'attente',
			'j'      => array(),
			'tour'   => 0,
			'phase'  => 'lancer',
			'des'    => array( 0, 0 ),
			'rejouer' => false,
			'p'      => null,
			'effets' => array(),
			'offres' => array(),
			'log'    => array(),
			'evt'    => 0,
			'dernier' => null,
			'corr'    => null,
			'actif'  => 0,
			'seq'    => 0,
		);
	}

	public function __construct( $p, $s ) {
		$this->p = $p;
		$this->s = array_merge( self::blank(), (array) $s );
		$this->sync_players();
	}

	/* ================================================================ Outils */

	/** Recharge les joueurs de LogiPOLY et ajoute les nouveaux à l'état. */
	public function sync_players() {
		$this->lp = array();
		foreach ( LP_Game::joueurs( $this->p['id'] ) as $j ) {
			$this->lp[ (int) $j['id'] ] = $j;
			$k = (string) $j['id'];
			if ( ! isset( $this->s['j'][ $k ] ) ) {
				$mins = array();
				foreach ( $this->s['j'] as $o ) {
					if ( empty( $o['elim'] ) ) {
						$mins[] = (int) ( $o['tours'] ?? 0 );
					}
				}
				$this->s['j'][ $k ] = array(
					'tours' => $mins ? min( $mins ) : 0, // 1.9.0 : un joueur qui arrive démarre au niveau du plus en retard
					'pos'   => 0,
					'argent' => ELP_Board::DEPART,
					'elim'  => false,
					'qin'   => false,
					'qn'    => 0,
					'skip'  => 0,
				);
				if ( 'jeu' === $this->s['statut'] ) {
					$this->log( $j['prenom'] . ' rejoint la partie avec ' . ELP_Board::DEPART . ' $.' );
				}
			}
		}
		// Joueurs retirés de LogiPOLY.
		foreach ( array_keys( $this->s['j'] ) as $k ) {
			if ( ! isset( $this->lp[ (int) $k ] ) ) {
				$this->s['j'][ $k ]['elim'] = true;
			}
		}
	}

	public function name( $id ) {
		return $this->lp[ (int) $id ]['prenom'] ?? 'Un joueur';
	}

	public function &pl( $id ) {
		return $this->s['j'][ (string) (int) $id ];
	}

	/** Joueurs encore en jeu, dans l'ordre de jeu. */
	public function actifs() {
		$out = array();
		foreach ( $this->lp as $id => $j ) {
			if ( empty( $this->s['j'][ (string) $id ]['elim'] ) ) {
				$out[] = (int) $id;
			}
		}
		return $out;
	}

	public function others( $id ) {
		return array_values( array_diff( $this->actifs(), array( (int) $id ) ) );
	}

	public function log( $txt, $kind = '' ) {
		array_unshift( $this->s['log'], array( time(), $txt, $kind ) );
		$this->s['log'] = array_slice( $this->s['log'], 0, 40 );
		LP_DB::log( $this->p['id'], 0, $txt );
	}

	/** [ joueur, case ] où une carte Chance vient d'être tirée pendant cette requête (1.13.0). */
	private $carte_de = null;
	/** N° de l'évènement « chance » créé pendant cette requête (0 : aucun). */
	private $req_keep = 0;

	/** Évènement affiché sur les téléphones et au beamer (carte, dés, verdict…). */
	public function event( $data ) {
		// 1.13.0 (alpEDIA 0.11.1) · Un évènement qui suit une carte Chance dans la même action (question, achat…) la garde
		// dans « avant » : sinon la carte n'était jamais montrée.
		$prev = $this->s['dernier'] ?? null;
		if ( $this->req_keep && is_array( $prev ) && 'chance' !== ( $data['type'] ?? '' ) && empty( $data['avant'] ) ) {
			$v = 'chance' === ( $prev['type'] ?? '' ) ? $prev : ( $prev['avant'] ?? null );
			if ( is_array( $v ) && (int) ( $v['n'] ?? 0 ) === $this->req_keep ) {
				unset( $v['avant'] );
				$data['avant'] = $v;
			}
		}
		++$this->s['evt'];
		$data['n']          = $this->s['evt'];
		$data['t']          = time();
		$this->s['dernier'] = $data;
	}

	public function argent( $id ) {
		return (int) ( $this->s['j'][ (string) (int) $id ]['argent'] ?? 0 );
	}

	/** Mouvement d'argent. $from ou $to = 0 : la banque. */
	public function pay( $from, $to, $m, $why = '' ) {
		$m = (int) $m;
		if ( $m <= 0 || $from === $to ) {
			return;
		}
		if ( $from ) {
			$this->s['j'][ (string) $from ]['argent'] -= $m;
		}
		if ( $to ) {
			$this->s['j'][ (string) $to ]['argent'] += $m;
		}
		$a = $from ? $this->name( $from ) : 'La banque';
		$b = $to ? $this->name( $to ) : 'la banque';
		$this->log( $a . ' → ' . $b . ' : ' . $m . ' $' . ( $why ? ' (' . $why . ')' : '' ) . '.', 'argent' );
	}

	/* --------------------------------------------------------------- Titres */

	/** Possessions du plateau (LogiPOLY), par titre. */
	public function owners() {
		$out = array();
		foreach ( LP_Game::possessions( $this->p ) as $o ) {
			$out[ (int) $o['id'] ] = array(
				'owner'      => (int) $o['joueur_id'],
				'possession' => (int) $o['possession_id'],
				'hypo'       => (bool) (int) $o['hypotheque_flag'],
			);
		}
		return $out;
	}

	public function titles_of( $id ) {
		return LP_Game::titles_of( $this->p, $id );
	}

	/** Frais à payer sur la case d'un titre (groupe complet ×2, barème des services, Black Friday). */
	public function frais( $titre_id, $owner ) {
		foreach ( $this->titles_of( $owner ) as $t ) {
			if ( (int) $t['id'] === (int) $titre_id ) {
				$f = (int) $t['frais'];
				if ( $this->has_effet( 'black_friday', $owner ) ) {
					$f *= 2;
				}
				return $f;
			}
		}
		return 0;
	}

	public function give_title( $titre_id, $to ) {
		global $wpdb;
		$tp  = LP_DB::t( 'possessions' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM $tp WHERE partie_id = %d AND titre_id = %d", $this->p['id'], $titre_id ), ARRAY_A ); // phpcs:ignore
		if ( $row ) {
			if ( $to ) {
				$wpdb->update( $tp, array( 'joueur_id' => (int) $to ), array( 'id' => $row['id'] ) );
			} else {
				$wpdb->delete( $tp, array( 'id' => $row['id'] ) );
			}
		} elseif ( $to ) {
			$wpdb->insert(
				$tp,
				array(
					'partie_id' => (int) $this->p['id'],
					'joueur_id' => (int) $to,
					'titre_id'  => (int) $titre_id,
					'hypotheque' => 0,
					'created'   => gmdate( 'Y-m-d H:i:s' ),
				)
			);
		}
	}

	public function set_hypo( $titre_id, $flag ) {
		global $wpdb;
		$wpdb->update( LP_DB::t( 'possessions' ), array( 'hypotheque' => $flag ? 1 : 0 ), array( 'partie_id' => (int) $this->p['id'], 'titre_id' => (int) $titre_id ) );
	}

	/** Titre dans un groupe complet (ne peut pas être échangé ni pris). */
	public function in_full_group( $titre_id, $owner ) {
		foreach ( $this->titles_of( $owner ) as $t ) {
			if ( (int) $t['id'] === (int) $titre_id ) {
				return ! empty( $t['complet'] ) && 'entreprise' === $t['type'];
			}
		}
		return false;
	}

	public function nb_entreprises( $id ) {
		$n = 0;
		foreach ( $this->titles_of( $id ) as $t ) {
			if ( 'entreprise' === $t['type'] ) {
				++$n;
			}
		}
		return $n;
	}

	public function fortune( $id ) {
		$f = $this->argent( $id );
		foreach ( $this->titles_of( $id ) as $t ) {
			$f += (int) $t['prix'];
		}
		return $f;
	}

	/* --------------------------------------------------------------- Effets */

	public function has_effet( $type, $id ) {
		foreach ( $this->s['effets'] as $e ) {
			if ( $e['type'] === $type && (int) $e['j'] === (int) $id ) {
				return true;
			}
		}
		return false;
	}

	public function add_effet( $type, $id ) {
		if ( ! $this->has_effet( $type, $id ) ) {
			$this->s['effets'][] = array( 'type' => $type, 'j' => (int) $id );
		}
	}

	public function take_effet( $type, $id ) {
		foreach ( $this->s['effets'] as $k => $e ) {
			if ( $e['type'] === $type && (int) $e['j'] === (int) $id ) {
				array_splice( $this->s['effets'], $k, 1 );
				return true;
			}
		}
		return false;
	}

	/* ============================================================== Le tour */

	public function current() {
		return (int) $this->s['tour'];
	}

	/**
	 * 1.13.0 (alpEDIA 0.10.2) · Secondes d'animation à l'écran quand une question ou la fenêtre du propriétaire
	 * suit tout de suite un lancer de ce joueur : les dés roulent, puis le pion avance case par case.
	 * Ce temps est ajouté au chrono : l'élève garde tout son temps de réponse.
	 */
	private function anim_s( $qui ) {
		$extra = 0;
		if ( $this->carte_de && (int) $this->carte_de[0] === (int) $qui ) {
			// Carte Chance lue, puis le pion avance jusqu'à la case de la carte.
			$d     = ( (int) ( $this->s['j'][ (string) $qui ]['pos'] ?? 0 ) - (int) $this->carte_de[1] + ELP_Board::N ) % ELP_Board::N;
			$d     = $d > 20 ? ELP_Board::N - $d : $d;
			$extra = (int) ceil( 8 + 0.25 * $d );
		}
		$l = $this->s['lance'] ?? null;
		if ( ! $l || (int) ( $l['j'] ?? 0 ) !== (int) $qui || time() - (int) ( $l['t'] ?? 0 ) > 1 ) {
			return $extra;
		}
		$n = min( 12, array_sum( array_map( 'intval', (array) ( $l['des'] ?? array() ) ) ) );
		return (int) ceil( 3.2 + 0.25 * $n ) + $extra;
	}

	/** Voisins dans l'ordre de jeu : « droite » = joueur précédent, « gauche » = joueur suivant (la main passe à gauche). */
	public function voisin( $id, $cote ) {
		$a = $this->actifs();
		$n = count( $a );
		$k = array_search( (int) $id, $a, true );
		if ( $n < 2 || false === $k ) {
			return 0;
		}
		return 'droite' === $cote ? $a[ ( $k + $n - 1 ) % $n ] : $a[ ( $k + 1 ) % $n ];
	}

	/** Mission « S'entraîner seul » (1.14.0). */
	public function solo() {
		return ! empty( $this->s['solo'] );
	}

	public function start() {
		$a = $this->actifs();
		if ( count( $a ) < ( $this->solo() ? 1 : 2 ) ) {
			return new WP_Error( 'elp_joueurs', 'Il faut au moins 2 joueurs pour commencer.', array( 'status' => 400 ) );
		}
		$this->s['statut'] = 'jeu';
		$this->s['tour']   = $a[0];
		if ( ! empty( $this->s['online'] ) ) {
			global $wpdb;
			$this->s['fin_at'] = time() + 60 * (int) $this->s['duree'];
			$wpdb->update( LP_DB::t( 'parties' ), array( 'expires' => gmdate( 'Y-m-d H:i:s', $this->s['fin_at'] + 600 ) ), array( 'id' => (int) $this->p['id'] ) );
		}
		$this->s['phase']  = 'lancer';
		$this->s['actif']  = time();
		if ( $this->solo() ) {
			$this->log( 'Mission révision : ' . $this->name( $a[0] ) . ' commence avec ' . $this->argent( $a[0] ) . ' $.' );
			$this->event( array( 'type' => 'debut' ) );
			$this->solo_rattrapage();
			return true;
		}
		$this->log( 'La partie commence ! Chaque joueur reçoit ' . ELP_Board::DEPART . ' $. ' . $this->name( $a[0] ) . ' commence.' );
		$this->event( array( 'type' => 'debut' ) );
		return true;
	}

	public function next_turn() {
		if ( $this->solo() ) {
			$this->solo_next_turn();
			return;
		}
		$a = $this->actifs();
		if ( count( $a ) < 2 ) {
			$this->finish_last();
			return;
		}
		$k = array_search( $this->current(), $a, true );
		$k = false === $k ? -1 : $k;
		// 1.9.0 : chaque fin de tour compte (un tour passé aussi) : tout le monde joue le même nombre de tours.
		if ( $k >= 0 ) {
			$cur = &$this->pl( $a[ $k ] );
			$cur['tours'] = (int) ( $cur['tours'] ?? 0 ) + 1;
			unset( $cur );
		}
		$next = 0;
		for ( $step = 1; $step <= count( $a ) * 2; $step++ ) {
			$id = $a[ ( $k + $step ) % count( $a ) ];
			$pl = &$this->pl( $id );
			if ( $pl['skip'] > 0 ) {
				$pl['tours'] = (int) ( $pl['tours'] ?? 0 ) + 1;
				--$pl['skip'];
				$this->log( $this->name( $id ) . ' passe son tour.' );
				continue;
			}
			$next = $id;
			break;
		}
		if ( ! $next ) {
			$next = $a[ ( $k + 1 ) % count( $a ) ];
		}
		$this->s['tour']    = $next;
		$this->s['phase']   = 'lancer';
		$this->s['rejouer'] = false;
		$this->s['relance'] = 0;
		$this->s['p']       = null;
		$this->s['actif']   = time();
		$this->s['des']     = array( 0, 0 );
		$this->s['qok']     = false;
		if ( $this->take_effet( 'black_friday', $next ) ) {
			$this->log( 'Fin du Black Friday de ' . $this->name( $next ) . '.' );
		}
		$this->event( array( 'type' => 'tour', 'j' => $next ) );
		// Fin de partie demandée (enseignant, temps écoulé) : elle arrive à la fin du tour de table.
		if ( $this->end_wanted() && $this->round_done() ) {
			$this->finish_round();
		}
	}

	/** Tous les joueurs en jeu ont-ils joué le même nombre de tours ? */
	public function round_done() {
		$t = array();
		foreach ( $this->actifs() as $id ) {
			$t[] = (int) ( $this->s['j'][ (string) $id ]['tours'] ?? 0 );
		}
		return ! $t || max( $t ) === min( $t );
	}

	/** Tour de table en cours (1, 2, 3…). */
	public function manche() {
		$t = array();
		foreach ( $this->actifs() as $id ) {
			$t[] = (int) ( $this->s['j'][ (string) $id ]['tours'] ?? 0 );
		}
		return ( $t ? min( $t ) : 0 ) + 1;
	}

	public function end_wanted() {
		return ! empty( $this->s['fin_tour'] ) || ! empty( $this->p['fin_tour'] ) || ! empty( $this->p['dernier_tour'] );
	}

	/** Demande de fin : tout de suite si le tour de table est complet, sinon à sa fin. */
	public function request_end( $msg ) {
		if ( 'jeu' !== $this->s['statut'] || $this->round_done() ) {
			$this->finish_round( $msg );
			return true;
		}
		if ( empty( $this->s['fin_tour'] ) ) {
			$this->s['fin_tour'] = true;
			$this->log( 'Dernier tour de table : la partie se termine quand chacun a joué le même nombre de tours.' );
			$this->event( array( 'type' => 'fin_tour' ) );
		}
		return false;
	}

	/** Fin de partie (classe ou en ligne) : classement, plateau fermé dans LogiPOLY (écran de fin et PDF). */
	public function finish_round( $msg = '' ) {
		if ( $this->solo() ) {
			$this->finish_solo( 'temps' );
			return;
		}
		if ( ! empty( $this->s['online'] ) ) {
			$this->finish_online( $msg ? $msg : 'Le tour de table est terminé : fin de la partie.' );
			return;
		}
		global $wpdb;
		$this->s['statut']   = 'fin';
		$this->s['p']        = null;
		$this->s['fin_tour'] = false;
		$this->log( $msg ? $msg : 'Le tour de table est terminé : la partie est finie.' );
		$this->event( array( 'type' => 'fin' ) );
		$wpdb->update( LP_DB::t( 'parties' ), array( 'statut' => 'terminee', 'expires' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => (int) $this->p['id'] ) );
		LP_Pdf::file_url( LP_DB::partie( (int) $this->p['id'] ) );
	}

	/** Un seul joueur reste : il gagne. */
	public function finish_last() {
		if ( $this->solo() ) {
			$this->finish_solo( 'temps' );
			return;
		}
		$a = $this->actifs();
		if ( ! empty( $this->s['online'] ) ) {
			$this->finish_online( $a ? $this->name( $a[0] ) . ' est le dernier joueur en jeu.' : 'Plus aucun joueur en jeu.' );
			return;
		}
		if ( 'fin' !== $this->s['statut'] ) {
			$this->s['statut'] = 'fin';
			$this->s['p']      = null;
			$this->log( $a ? $this->name( $a[0] ) . ' est le dernier joueur en jeu : bravo !' : 'Plus aucun joueur en jeu.' );
			$this->event( array( 'type' => 'fin', 'j' => $a[0] ?? 0 ) );
		}
	}

	/* ========================================================= Déplacements */

	public function roll() {
		$d1 = random_int( 1, 6 );
		$d2 = random_int( 1, 6 );
		$id = $this->current();
		$this->s['des'] = array( $d1, $d2 );
		$double6        = 6 === $d1 && 6 === $d2 && empty( $this->s['relance'] );
		$this->s['rejouer'] = $double6;
		if ( $double6 ) {
			$this->s['relance'] = 1;
		}
		$this->log( $this->name( $id ) . ' lance les dés : ' . $d1 . ' + ' . $d2 . ' = ' . ( $d1 + $d2 ) . ( $double6 ? ' (double 6 : il rejouera)' : '' ) . '.', 'des' );
		$this->event( array( 'type' => 'des', 'j' => $id, 'des' => array( $d1, $d2 ) ) );
		$this->s['lance'] = $this->s['dernier']; // 1.11.1 : gardé à part, la case jouée (carte Chance…) ne cache plus l'animation des dés
		$this->move( $id, $d1 + $d2 );
	}

	/** Avance (ou recule) de n cases, avec le salaire de GO en avançant. */
	public function move( $id, $n, $land = true ) {
		$pl   = &$this->pl( $id );
		$from = (int) $pl['pos'];
		$to   = ( ( $from + $n ) % ELP_Board::N + ELP_Board::N ) % ELP_Board::N;
		$pl['pos'] = $to;
		if ( $n > 0 && $from + $n >= ELP_Board::N ) {
			$this->salaire( $id );
		}
		if ( $land ) {
			$this->land( $id );
		}
	}

	/** Va directement sur une case (en avançant ; $salaire : touche les 200 $ en passant par GO). */
	public function go_to( $id, $case, $salaire, $land = true ) {
		$pl   = &$this->pl( $id );
		$from = (int) $pl['pos'];
		$pl['pos'] = (int) $case;
		if ( $salaire && ( $case <= $from ) ) {
			$this->salaire( $id );
		}
		if ( $land ) {
			$this->land( $id );
		}
	}

	public function salaire( $id ) {
		$m = ELP_Board::SALAIRE;
		if ( ELP_Cards::consume( $id, 'contrat' ) ) {
			$m = 400;
			$this->log( $this->name( $id ) . ' utilise « Contrat longue durée ».' );
		}
		$this->pay( 0, $id, $m, 'passage par GO' );
	}

	public function enter_quarantine( $id ) {
		$pl        = &$this->pl( $id );
		$pl['pos'] = ELP_Board::QUARANTAINE;
		$pl['qin'] = true;
		$pl['qn']  = 0;
		$this->log( $this->name( $id ) . ' part en Zone quarantaine.', 'quarantaine' );
		if ( (int) $id === $this->current() ) {
			$this->s['rejouer'] = false;
		}
	}

	/* ============================================================== Cases */

	public function land( $id ) {
		$c  = ELP_Board::get( $this->s['j'][ (string) $id ]['pos'] );
		$this->s['p'] = null;
		switch ( $c['type'] ) {
			case 'titre':
				$this->land_titre( $id, $c );
				break;
			case 'chance':
				$this->draw_chance( $id );
				break;
			case 'taxe':
				if ( ELP_Cards::consume( $id, 'exoneration' ) ) {
					$this->log( $this->name( $id ) . ' utilise « Exonération fiscale » : pas de ' . $c['nom'] . '.' );
				} else {
					$this->pay( $id, 0, $c['montant'], $c['nom'] );
				}
				break;
			case 'battle':
				$this->start_battle( $id, $c );
				break;
			case 'quarantaine':
				$this->enter_quarantine( $id );
				break;
			case 'stockage':
				$pl = &$this->pl( $id );
				++$pl['skip'];
				$this->log( $this->name( $id ) . ' est en Stockage temporaire : il passera son prochain tour.' );
				break;
			case 'express':
				$this->log( $this->name( $id ) . ' prend la Livraison express jusqu’à GO (sans les 200 $).' );
				$this->go_to( $id, ELP_Board::GO, false, false );
				break;
		}
		$this->after_action();
	}

	/** Plus rien en attente : le joueur peut finir son tour (ou relancer après un double 6). */
	public function after_action() {
		if ( $this->solo() && 'jeu' === $this->s['statut'] ) {
			if ( $this->solo_turned ) {
				return; // Le tour est déjà passé pendant cette action (after_action appelé deux fois).
			}
			$this->solo_check();
		}
		if ( $this->s['p'] || 'jeu' !== $this->s['statut'] ) {
			return;
		}
		$this->s['phase'] = $this->s['rejouer'] ? 'lancer' : 'fin';
		$this->s['rejouer'] = false;
		// Solo : personne n'attend son tour, le tour passe tout de suite (les titres se gèrent avant de lancer les dés).
		if ( $this->solo() && 'fin' === $this->s['phase'] ) {
			$this->s['fin_auto'] = 0;
			$this->next_turn();
			return;
		}
		// Fin de tour automatique : 10 s après la dernière action (question répondue, achat, case jouée).
		$this->s['fin_auto'] = 'fin' === $this->s['phase'] ? time() + self::FIN_AUTO_S : 0;
	}

	/** Secondes avant la fin de tour automatique. */
	const FIN_AUTO_S = 10;

	private function land_titre( $id, $c ) {
		$owners = $this->owners();
		$o      = $owners[ (int) $c['titre'] ] ?? null;
		if ( ! $o ) {
			$this->s['p'] = array(
				'type'  => 'achat',
				'j'     => $id,
				'case'  => (int) $c['i'],
				'titre' => (int) $c['titre'],
				'prix'  => (int) $c['prix'],
				'fin'   => time() + self::INACTIF_S,
			);
			return;
		}
		if ( $o['owner'] === (int) $id ) {
			// Solo : sur ses propres titres, l'élève encaisse les frais (comme un client qui passe).
			if ( $this->solo() && ! $o['hypo'] ) {
				$this->pay( 0, $id, $this->frais( $c['titre'], $id ), 'frais ' . $c['nom'] . ' encaissés' );
			}
			return;
		}
		if ( $o['hypo'] ) {
			$this->log( $c['nom'] . ' est hypothéquée : ' . $this->name( $id ) . ' ne paie rien.' );
			return;
		}
		if ( ! empty( $this->s['j'][ (string) $o['owner'] ]['elim'] ) ) {
			return;
		}
		$frais = $this->frais( $c['titre'], $o['owner'] );
		if ( 'service' === $c['kind'] ) {
			$this->pay_frais( $id, $o['owner'], $frais, $c['nom'] );
			return;
		}
		// Entreprise d'un concurrent : Carte Question, après la fenêtre du propriétaire.
		$this->s['p'] = array(
			'type'  => 'proprio',
			'j'     => $id,
			'owner' => $o['owner'],
			'case'  => (int) $c['i'],
			'titre' => (int) $c['titre'],
			'frais' => $frais,
			// 1.13.0 : la fenêtre commence quand le pion est arrivé (le temps des dés et du déplacement est ajouté).
			'fin'   => time() + self::PROPRIO_S + $this->anim_s( $id ),
			'codes' => array(),
		);
	}

	/** Frais logistiques (l'assurance les paie à la place du joueur). */
	public function pay_frais( $from, $to, $m, $nom ) {
		if ( ELP_Cards::consume( $from, 'assurance' ) ) {
			$this->log( $this->name( $from ) . ' utilise « Assurance marchandise » : ' . $m . ' $ payés par l’assurance à ' . $this->name( $to ) . '.' );
			$this->pay( 0, $to, $m, 'frais ' . $nom . ', payés par l’assurance' );
			return;
		}
		$this->pay( $from, $to, $m, 'frais ' . $nom );
	}

	/* ============================================================ Questions */

	/**
	 * Tire une question (LogiPOLY : sans répétition sur le plateau, statistiques LogiQ).
	 *
	 * @param int   $qui     joueur qui répond.
	 * @param array $ctx     ce qui se passe après le verdict.
	 * @param array $opts    duel => [a, b] ; aide => joueur ; heures, promo, chrono.
	 */
	public function ask( $qui, $ctx, $opts = array() ) {
		$j   = $this->lp[ (int) $qui ] ?? null;
		$qcm_only = ! empty( $this->s['qcm_only'] );
		$choix    = $qcm_only || ! empty( $opts['duel'] );
		// LogiQ 1.2.0 : le tirage ne prend que des questions à propositions ; les essais restent pour une banque plus ancienne.
		$tries    = $qcm_only ? 12 : ( ! empty( $opts['duel'] ) ? 3 : 1 );
		$r   = null;
		for ( $k = 0; $k < $tries; $k++ ) {
			$r = null;
			if ( ! empty( $opts['qid'] ) ) {
				// Solo : question du carnet d'erreurs (rattrapage). Introuvable : une autre question.
				$r = $this->draw_qid( $j, (int) $opts['qid'] );
				if ( ! $r ) {
					$ctx['perdue'] = (int) $opts['qid'];
				}
				unset( $opts['qid'] );
			}
			$r = $r ? $r : LP_Draw::question( $this->p, $j, 'quarantaine' === ( $ctx['k'] ?? '' ) ? 'quarantaine' : 'normal', $choix ? array( 'choix' => true ) : array() );
			if ( is_wp_error( $r ) ) {
				$this->log( $r->get_error_message() );
				$this->s['p'] = null;
				return false;
			}
			$q = LP_Bank::payload( (int) $this->tirage_item( $r['tirage'] ), true, (int) $r['tirage'], $this->langue( $qui ) );
			if ( ( empty( $opts['duel'] ) && ! $qcm_only ) || $this->qcm( $q ) || $k === $tries - 1 ) {
				break;
			}
			$this->cancel_tirage( $r['tirage'] );
		}
		if ( ! empty( $opts['duel'] ) && ! $this->qcm( $q ) ) {
			// Pas de QCM : duel à l'oral, comme sur la table. Le joueur qui défie répond, puis l'autre s'il se trompe.
			$opts['duel']      = array();
			$ctx['oral_duel'] = true;
			$qui               = (int) $ctx['a'];
		}
		$chrono = (int) $r['chrono'];
		if ( $this->solo() ) {
			$chrono = (int) ELP_Solo::niveau( $this->s['solo']['niveau'] ?? '' )['chrono'];
		}
		if ( $this->take_effet( 'flux_tendu', $qui ) ) {
			$chrono          = 30;
			$ctx['flux_tendu'] = true;
		}
		if ( ! empty( $opts['heures'] ) ) {
			$chrono *= 2;
		}
		$anim = $this->anim_s( $qui );
		$this->s['p'] = array(
			'type'   => 'question',
			'j'      => $this->current(),
			'qui'    => (int) $qui,
			'tid'    => (int) $r['tirage'],
			'q'      => $q,
			'qcm'    => $this->qcm( $q ) && ( (int) $this->p['qcm'] || ! empty( $opts['duel'] ) || $qcm_only ),
			'bonnes' => LP_Draw::good_letters( $q ),
			'lang'   => (string) ( $q['langue'] ?? $this->langue( $qui ) ),
			'chrono' => $chrono,
			'debut'  => time() + $this->corr_left(),
			'fin'    => time() + $this->corr_left() + $chrono + $anim,
			'phase'  => 'repondre',
			'votes'  => array(),
			'ctx'    => $ctx,
			'duel'   => array_values( array_map( 'intval', (array) ( $opts['duel'] ?? array() ) ) ),
			'reps'   => array(),
			'aide'   => (int) ( $opts['aide'] ?? 0 ),
		);
		if ( 'defi' === ( $ctx['k'] ?? '' ) ) {
			// Défi chrono : toutes les questions partagent les 45 secondes.
			$this->s['p']['fin']    = max( time() + 3, (int) $ctx['dl'] );
			$this->s['p']['chrono'] = max( 1, (int) $ctx['dl'] - time() );
		}
		$this->event( array( 'type' => 'question', 'j' => (int) $qui, 'tid' => (int) $r['tirage'] ) );
		return true;
	}

	/** Solo : tire une question précise (carnet d'erreurs) ; null si elle n'est plus jouable dans LogiQ. */
	private function draw_qid( $j, $qid ) {
		global $wpdb;
		if ( ! $j || ! $qid || ! LP_Bank::available() || ! in_array( $qid, LP_Bank::pool( array() ), true ) ) {
			return null;
		}
		$row = LP_Bank::row( $qid );
		$s   = lp_settings();
		$wpdb->insert(
			LP_DB::t( 'tirages' ),
			array(
				'partie_id' => (int) $this->p['id'],
				'joueur_id' => (int) $j['id'],
				'type'      => 'question',
				'item_id'   => $qid,
				'contexte'  => 'normal',
				'chrono'    => LP_Bank::is_long( $row ) ? (int) $s['chrono_long'] : (int) $s['chrono'],
				'meta'      => wp_json_encode( array( 'rattrapage' => true ) ),
				'drawn_at'  => gmdate( 'Y-m-d H:i:s' ),
				'verdict'   => '',
			)
		);
		$tid = (int) $wpdb->insert_id;
		LP_Bank::record( $qid );
		return LP_Draw::result( LP_Draw::tirage( $this->p, $tid ), false );
	}

	private function qcm( $q ) {
		return in_array( $q['type'] ?? '', array( 'multiple-choice', 'boolean' ), true ) && ! empty( $q['choix'] );
	}

	private function tirage_item( $tid ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT item_id FROM ' . LP_DB::t( 'tirages' ) . ' WHERE id = %d', $tid ) ); // phpcs:ignore
	}

	private function cancel_tirage( $tid ) {
		global $wpdb;
		$wpdb->update( LP_DB::t( 'tirages' ), array( 'verdict' => 'annule' ), array( 'id' => (int) $tid ) );
	}

	/** Verdict d'une question : LogiPOLY (tirage, PDF, bilan) et statistiques communes de LogiQ. */
	private function record( $q, $juste, $qui ) {
		global $wpdb;
		$wpdb->update( LP_DB::t( 'tirages' ), array( 'verdict' => $juste ? 'juste' : 'faux', 'joueur_id' => (int) $qui ), array( 'id' => (int) $q['tid'] ) );
		LP_Bank::record( (int) ( $q['q']['id'] ?? 0 ), (bool) $juste );
	}

	/** Réponse touchée (QCM). */
	public function choose( $id, $letters ) {
		$q = &$this->s['p'];
		if ( ! $q || 'question' !== $q['type'] || 'repondre' !== $q['phase'] || ! $q['qcm'] ) {
			return new WP_Error( 'elp_q', 'Pas de question à choix en cours.', array( 'status' => 409 ) );
		}
		$letters = array_values( array_unique( array_intersect( array_map( 'strval', (array) $letters ), wp_list_pluck( $q['q']['choix'], 'lettre' ) ) ) );
		sort( $letters );
		$good = $q['bonnes'];
		sort( $good );
		$ok = $letters && $letters === $good;
		if ( $q['duel'] ) {
			if ( ! in_array( (int) $id, $q['duel'], true ) || isset( $q['reps'][ (string) $id ] ) ) {
				return new WP_Error( 'elp_q', 'Tu as déjà répondu.', array( 'status' => 409 ) );
			}
			$q['reps'][ (string) $id ] = array( 'l' => $letters, 'ok' => $ok );
			if ( $ok ) {
				$this->verdict( true, (int) $id, $letters );
			} elseif ( count( $q['reps'] ) >= count( $q['duel'] ) ) {
				$this->verdict( false, 0, $letters );
			}
			return true;
		}
		if ( (int) $id !== (int) $q['qui'] ) {
			return new WP_Error( 'elp_q', 'Ce n’est pas ta question.', array( 'status' => 403 ) );
		}
		$this->verdict( $ok, (int) $id, $letters );
		return true;
	}

	/** Réponse orale donnée : les autres joueurs votent. */
	public function answered( $id ) {
		$q = &$this->s['p'];
		if ( ! $q || 'question' !== $q['type'] || 'repondre' !== $q['phase'] || (int) $id !== (int) $q['qui'] ) {
			return new WP_Error( 'elp_q', 'Pas de réponse attendue de ta part.', array( 'status' => 409 ) );
		}
		$this->to_vote();
		return true;
	}

	private function to_vote() {
		$q          = &$this->s['p'];
		$q['phase'] = 'vote';
		$q['fin']   = time() + self::VOTE_S;
		$q['votants'] = $this->others( $q['qui'] );
		if ( ! $q['votants'] ) {
			$q['votants'] = array( (int) $q['qui'] ); // Seul en jeu : il se corrige lui-même.
		}
	}

	public function vote( $id, $juste ) {
		$q = &$this->s['p'];
		if ( ! $q || 'question' !== $q['type'] || 'vote' !== $q['phase'] || ! in_array( (int) $id, $q['votants'], true ) ) {
			return new WP_Error( 'elp_q', 'Pas de vote pour toi.', array( 'status' => 409 ) );
		}
		$q['votes'][ (string) $id ] = (bool) $juste;
		if ( count( $q['votes'] ) >= count( $q['votants'] ) ) {
			$this->close_vote();
		}
		return true;
	}

	private function close_vote() {
		$q   = $this->s['p'];
		$yes = count( array_filter( $q['votes'] ) );
		$no  = count( $q['votes'] ) - $yes;
		$this->verdict( $yes >= $no, (int) $q['qui'], array(), $q['votes'] ? ( $yes . ' juste · ' . $no . ' faux' ) : 'aucun vote' );
	}

	/**
	 * Verdict : enregistre, affiche, puis applique les conséquences selon le contexte.
	 */
	public function verdict( $juste, $qui, $letters = array(), $votes = '' ) {
		$q = $this->s['p'];
		if ( ! $q || 'question' !== $q['type'] ) {
			return;
		}
		$qui = $qui ? $qui : (int) $q['qui'];
		// Duel à l'oral : après une erreur, l'autre joueur tente la même question.
		if ( ! $juste && ! empty( $q['ctx']['oral_duel'] ) && empty( $q['ctx']['tour2'] ) ) {
			$other = (int) $q['qui'] === (int) $q['ctx']['a'] ? (int) $q['ctx']['b'] : (int) $q['ctx']['a'];
			$this->log( $this->name( $q['qui'] ) . ' se trompe : ' . $this->name( $other ) . ' tente la même question.' );
			$this->s['p']['qui']         = $other;
			$this->s['p']['phase']       = 'repondre';
			$this->s['p']['votes']       = array();
			$this->s['p']['fin']         = time() + (int) $q['chrono'];
			$this->s['p']['debut']       = time();
			$this->s['p']['ctx']['tour2'] = true;
			return;
		}
		// Seconde chance : nouvelle question après une erreur (pas en duel).
		if ( ! $juste && ! $q['duel'] && empty( $q['ctx']['seconde'] ) && 'achat' !== ( $q['ctx']['k'] ?? '' ) && ELP_Cards::consume( $q['qui'], 'seconde' ) ) {
			$this->record( $q, false, $q['qui'] );
			$this->log( $this->name( $q['qui'] ) . ' utilise « Seconde chance » : nouvelle question.' );
			$ctx            = $q['ctx'];
			$ctx['seconde'] = true;
			$this->ask( $q['qui'], $ctx );
			return;
		}
		$this->record( $q, $juste, $qui );
		$this->event(
			array(
				'type'        => 'verdict',
				'j'           => $qui,
				'juste'       => (bool) $juste,
				'texte'       => $q['q']['texte'] ?? '',
				'reponse'     => $q['q']['reponse'] ?? array(),
				'explication' => $q['q']['explication'] ?? '',
				'choisis'     => $letters,
				'bonnes'      => $q['bonnes'],
				'votes'       => $votes,
				'duel'        => $q['duel'],
			)
		);
		$this->log( $this->name( $qui ) . ( $juste ? ' répond juste.' : ' se trompe.' ), $juste ? 'juste' : 'faux' );
		$this->correction( $q, (bool) $juste, $qui, $letters, $votes );
		$this->s['p'] = null;
		$ctx          = $q['ctx'];
		if ( $this->solo() ) {
			$this->solo_note( $q, (bool) $juste );
		}
		if ( ! empty( $ctx['flux_tendu'] ) && $juste ) {
			$this->pay( 0, $qui, 100, 'Flux tendu réussi' );
		}
		if ( $q['aide'] && $juste ) {
			$this->pay( $q['qui'], $q['aide'], 50, 'Hotline logistique' );
		}
		$this->consequence( $ctx, (bool) $juste, $qui, $q );
		$this->after_action();
	}

	/** Durée de la correction affichée à tous (s) : le jeu attend, sauf si chacun a touché « J'ai vu ». */
	const CORRECTION_S = 15;

	/**
	 * Correction montrée sur tous les téléphones et au beamer : question, propositions (bonnes en vert),
	 * réponse attendue et explication. Les dés et les ordinateurs attendent la fin de la pause.
	 */
	private function correction( $q, $juste, $qui, $letters, $votes ) {
		$qq                = (array) ( $q['q'] ?? array() );
		$this->s['corr']   = array(
			'n'           => (int) $this->s['evt'],
			'j'           => (int) $qui,
			'duel'        => $q['duel'] ? array_map( 'intval', (array) $q['duel'] ) : array(),
			'juste'       => (bool) $juste,
			'repere'      => $qq['repere'] ?? '',
			'theme'       => $qq['theme'] ?? '',
			'texte'       => $qq['texte'] ?? '',
			'contenu'     => $qq['contenu'] ?? '',
			'image'       => $qq['image'] ?? '',
			'choix'       => array_values( (array) ( $qq['choix'] ?? array() ) ),
			'bonnes'      => array_values( (array) ( $q['bonnes'] ?? array() ) ),
			'choisis'     => array_values( (array) $letters ),
			'reponse'     => array_values( (array) ( $qq['reponse'] ?? array() ) ),
			'explication' => $qq['explication'] ?? '',
			'votes'       => $votes,
			'fin'         => time() + self::CORRECTION_S,
			'vus'         => array(),
			'qid'         => (int) ( $qq['id'] ?? 0 ),
			'tid'         => (int) ( $q['tid'] ?? 0 ),
			'lang'        => (string) ( $q['lang'] ?? 'fr' ),
			'qcm'         => ! empty( $q['qcm'] ),
		);
	}

	/** Secondes de correction restantes (0 : le jeu continue). */
	public function corr_left() {
		$c = $this->s['corr'] ?? null;
		return $c ? max( 0, (int) $c['fin'] - time() ) : 0;
	}

	/** « J'ai vu » : quand tous les joueurs humains encore en jeu ont vu la correction, le jeu reprend. */
	private function corr_seen( $id ) {
		if ( ! $this->corr_left() ) {
			return true;
		}
		$vus   = array_map( 'intval', (array) $this->s['corr']['vus'] );
		$vus[] = (int) $id;
		$this->s['corr']['vus'] = array_values( array_unique( $vus ) );
		foreach ( $this->s['j'] as $jid => $j ) {
			if ( empty( $j['elim'] ) && ! $this->is_bot( (int) $jid ) && ! in_array( (int) $jid, $this->s['corr']['vus'], true ) ) {
				return true;
			}
		}
		$this->s['corr']['fin'] = time();
		return true;
	}

	private function consequence( $ctx, $juste, $qui, $q ) {
		$cur = $this->current();
		switch ( $ctx['k'] ?? '' ) {
			case 'achat':
				$owners = $this->owners();
				if ( ! empty( $owners[ (int) $ctx['titre'] ]['owner'] ) ) {
					break;
				}
				$prix = $juste ? (int) floor( (int) $ctx['prix'] / 2 ) : (int) $ctx['prix'];
				$this->pay( $qui, 0, $prix, 'achat de ' . $ctx['nom'] . ( $juste ? ' à moitié prix' : ' au prix plein' ) );
				$this->give_title( (int) $ctx['titre'], $qui );
				$this->event( array( 'type' => 'achat', 'j' => $qui, 'case' => (int) $ctx['case'] ) );
				if ( $this->argent( $qui ) < 0 ) {
					$this->log( $this->name( $qui ) . ' a une dette de ' . -$this->argent( $qui ) . ' $ : hypothèque ou vends des titres.' );
				}
				break;
			case 'loyer':
				$v = (int) $ctx['visiteur'];
				$o = (int) $ctx['owner'];
				if ( $qui === $v ) {
					if ( $juste && ! empty( $ctx['promo'] ) ) {
						$this->pay( $o, $v, 2 * (int) $ctx['frais'], 'Code promo' );
					} elseif ( ! $juste ) {
						$this->pay_frais( $v, $o, (int) $ctx['frais'], $ctx['nom'] );
					}
				} elseif ( $juste ) {
					$this->pay_frais( $v, $o, (int) $ctx['frais'], $ctx['nom'] );
				} elseif ( ELP_Cards::consume( $o, 'expert' ) ) {
					$this->log( $this->name( $o ) . ' utilise « Expert reconnu » : rien à verser.' );
				} else {
					// 1.13.0 (alpEDIA 0.11.2) : le propriétaire qui se trompe verse au visiteur la moitié des frais qu'il aurait encaissés.
					$this->pay( $o, $v, (int) round( (int) $ctx['frais'] / 2 ), 'le propriétaire s’est trompé (moitié des frais)' );
				}
				break;
			case 'quarantaine':
				$pl = &$this->pl( $qui );
				++$pl['qn'];
				if ( $juste ) {
					$pl['qin'] = false;
					$this->log( $this->name( $qui ) . ' sort de quarantaine.' );
					$this->s['phase'] = 'lancer';
					$this->s['qok']   = true;
				} elseif ( $pl['qn'] >= self::QUAR_MAX ) {
					$pl['qin'] = false;
					$this->log( $this->name( $qui ) . ' sort de quarantaine après ' . self::QUAR_MAX . ' tours (au prochain tour).' );
				}
				break;
			case 'serie':
				$ok = (int) $ctx['ok'] + ( $juste ? 1 : 0 );
				$n  = (int) $ctx['n'] + 1;
				if ( ! $juste ) {
					$this->pay( $cur, 0, (int) $ctx['perte'], $ctx['carte'] );
				} elseif ( $n >= 2 ) {
					$this->pay( 0, $cur, (int) $ctx['gain'], $ctx['carte'] );
				} else {
					$ctx['ok'] = $ok;
					$ctx['n']  = $n;
					unset( $ctx['seconde'] );
					$this->ask( $cur, $ctx );
				}
				break;
			case 'pari':
				if ( $juste ) {
					$this->pay( (int) $ctx['cible'], $cur, (int) $ctx['m'], $ctx['carte'] );
				}
				break;
			case 'audit':
				if ( $juste ) {
					$this->pay( $cur, (int) $ctx['cible'], 50, 'Audit surprise' );
				} else {
					$this->pay( (int) $ctx['cible'], $cur, 150, 'Audit surprise' );
				}
				break;
			case 'inventaire':
				if ( ! $juste ) {
					$this->pay( $qui, 0, 50, 'Inventaire tournant' );
				}
				$queue = (array) $ctx['queue'];
				if ( $queue ) {
					$next         = array_shift( $queue );
					$ctx['queue'] = $queue;
					unset( $ctx['seconde'] );
					$this->ask( $next, $ctx );
				}
				break;
			case 'rattrapage':
				if ( $juste ) {
					$this->pay( 0, $qui, ELP_Solo::RATTRAPAGE_BONUS, 'question de rattrapage réussie' );
				}
				// Le joueur lance ensuite les dés (after_action remettrait la phase à « fin »).
				$this->s['rejouer'] = true;
				break;
			case 'defi':
				$this->solo_defi_next( $ctx, $juste );
				break;
			case 'solo_carte':
				$m = (int) $ctx['m'];
				if ( $juste && $m > 0 ) {
					$this->pay( 0, $qui, $m, $ctx['carte'] );
				} elseif ( ! $juste && ! empty( $ctx['perte'] ) ) {
					$this->pay( $qui, 0, (int) $ctx['perte'], $ctx['carte'] );
				}
				break;
			case 'duel':
				$a = (int) $ctx['a'];
				$b = (int) $ctx['b'];
				if ( $juste ) {
					$loser = $qui === $a ? $b : $a;
					$this->pay( $loser, $qui, (int) $ctx['mise'], $ctx['carte'] );
				} elseif ( ! empty( $ctx['battle'] ) ) {
					$this->pay( $a, 0, 100, 'Battle : personne n’a trouvé' );
					$this->pay( $b, 0, 100, 'Battle : personne n’a trouvé' );
				}
				break;
		}
	}

	/* ========================================================== Chance */

	public function draw_chance( $id ) {
		$j = $this->lp[ (int) $id ];
		$c = LP_Draw::chance( $this->p, $j );
		if ( is_wp_error( $c ) ) {
			$this->log( $c->get_error_message() );
			return;
		}
		$e = ELP_Cards::effect( $c );
		// 1.13.0 (alpEDIA 0.11.3) : 'de' = case Chance où la carte est tirée ; l'appli y arrête le pion le temps de lire la carte, puis il avance.
		$de             = (int) ( $this->s['j'][ (string) $id ]['pos'] ?? 0 );
		$this->carte_de = array( (int) $id, $de );
		$this->event( array( 'type' => 'chance', 'j' => $id, 'titre' => $c['titre'], 'texte' => $c['texte'], 'garde' => 'code' === $e['k'], 'de' => $de ) );
		$this->req_keep = (int) $this->s['evt'];
		$this->log( $this->name( $id ) . ' tire la carte Chance « ' . $c['titre'] . ' ».', 'chance' );
		$this->apply_card( $id, $e, $c );
	}

	private function apply_card( $id, $e, $c ) {
		$titre = $c['titre'];
		if ( $this->solo() && $this->solo_card( $id, $e, $titre ) ) {
			return;
		}
		switch ( $e['k'] ) {
			case 'aller':
				$this->go_to( $id, $e['case'], ! empty( $e['salaire'] ), false );
				break;
			case 'avancer':
				$this->move( $id, (int) $e['n'] );
				return;
			case 'urgente':
				$case = ELP_Board::case_of_name( $e['nom'] );
				if ( $case >= 0 ) {
					$this->go_to( $id, $case, false );
					return;
				}
				break;
			case 'banque':
				$e['m'] > 0 ? $this->pay( 0, $id, $e['m'], $titre ) : $this->pay( $id, 0, -$e['m'], $titre );
				break;
			case 'chacun':
				foreach ( $this->others( $id ) as $o ) {
					$e['m'] > 0 ? $this->pay( $o, $id, $e['m'], $titre ) : $this->pay( $id, $o, -$e['m'], $titre );
				}
				break;
			case 'par_entreprise':
				$n = $this->nb_entreprises( $id );
				$m = abs( (int) $e['m'] ) * $n;
				if ( $m ) {
					$e['m'] > 0 ? $this->pay( 0, $id, $m, $titre . ' (' . $n . ' entreprises)' ) : $this->pay( $id, 0, $m, $titre . ' (' . $n . ' entreprises)' );
				} else {
					$this->log( $this->name( $id ) . ' n’a aucune entreprise : rien à ' . ( $e['m'] > 0 ? 'recevoir' : 'payer' ) . '.' );
				}
				break;
			case 'ristourne':
				$v = $this->voisin( $id, $e['cote'] );
				if ( $v ) {
					$this->pay( $v, $id, $e['m'], $titre );
				}
				break;
			case 'quarantaine':
				$this->enter_quarantine( $id );
				break;
			case 'greve':
				foreach ( array_unique( array_filter( array( $this->voisin( $id, 'droite' ), $this->voisin( $id, 'gauche' ) ) ) ) as $v ) {
					$pl = &$this->pl( $v );
					++$pl['skip'];
					$this->log( $this->name( $v ) . ' passera son prochain tour (grève).' );
					unset( $pl );
				}
				break;
			case 'chariot':
				$me   = (int) $this->s['j'][ (string) $id ]['pos'];
				$best = 0;
				$dist = 99;
				foreach ( $this->others( $id ) as $o ) {
					$d = ( (int) $this->s['j'][ (string) $o ]['pos'] - $me + ELP_Board::N ) % ELP_Board::N;
					if ( $d > 0 && $d < $dist ) {
						$dist = $d;
						$best = $o;
					}
				}
				if ( $best ) {
					$pl        = &$this->pl( $best );
					$pl['pos'] = ( $pl['pos'] - 3 + ELP_Board::N ) % ELP_Board::N;
					$this->log( $this->name( $best ) . ' recule de 3 cases (Chariot fou).' );
				} else {
					$this->log( 'Aucun pion devant ' . $this->name( $id ) . ' : le chariot passe sans dégâts.' );
				}
				break;
			case 'robin':
				$a = $this->actifs();
				usort(
					$a,
					function ( $x, $y ) {
						return $this->argent( $y ) <=> $this->argent( $x );
					}
				);
				if ( count( $a ) >= 2 ) {
					$this->pay( $a[0], end( $a ), 150, 'Robin des quais' );
				}
				break;
			case 'flux_tendu':
				$this->add_effet( 'flux_tendu', $id );
				break;
			case 'black_friday':
				$this->add_effet( 'black_friday', $id );
				$this->log( 'Black Friday pour ' . $this->name( $id ) . ' : ses frais sont doublés jusqu’à son prochain tour.' );
				break;
			case 'palette':
				$m = (int) ( ceil( max( 0, $this->argent( $id ) ) * 0.1 / 50 ) * 50 );
				$this->pay( $id, 0, $m, $titre );
				break;
			case 'rejouer':
				$this->s['rejouer'] = true;
				break;
			case 'serie':
				$this->ask( $id, array( 'k' => 'serie', 'n' => 0, 'ok' => 0, 'gain' => $e['gain'], 'perte' => $e['perte'], 'carte' => $titre ) );
				break;
			case 'inventaire':
				// Le joueur qui tire la carte répond en premier, puis les autres dans l'ordre de jeu.
				$queue = array_values( array_diff( $this->actifs(), array( $id ) ) );
				$this->ask( $id, array( 'k' => 'inventaire', 'queue' => $queue, 'carte' => $titre ) );
				break;
			case 'duel_riche':
				$o = $this->others( $id );
				usort(
					$o,
					function ( $x, $y ) {
						return $this->fortune( $y ) <=> $this->fortune( $x );
					}
				);
				if ( $o ) {
					$this->ask( $id, array( 'k' => 'duel', 'a' => $id, 'b' => $o[0], 'mise' => 100, 'carte' => $titre ), array( 'duel' => array( $id, $o[0] ) ) );
				}
				break;
			case 'partenaire':
			case 'peu_fiable':
			case 'penalite':
			case 'pari':
			case 'audit':
				$this->choice( $id, 'joueur', $e, $titre, $this->others( $id ) );
				break;
			case 'sur_mesure':
				$opts = array();
				foreach ( ELP_Board::cases() as $cc ) {
					if ( ELP_Board::QUARANTAINE !== (int) $cc['i'] ) {
						$opts[] = (int) $cc['i'];
					}
				}
				$this->choice( $id, 'case', $e, $titre, $opts );
				break;
			case 'echange':
			case 'opa':
			case 'fusion':
				$mine   = array();
				$theirs = array();
				foreach ( $this->owners() as $tid => $o ) {
					if ( ! empty( $this->s['j'][ (string) $o['owner'] ]['elim'] ) ) {
						continue;
					}
					if ( $o['owner'] === (int) $id ) {
						$mine[] = $tid;
					} elseif ( ! $this->in_full_group( $tid, $o['owner'] ) ) {
						$theirs[] = $tid;
					}
				}
				if ( ! $theirs || ( 'echange' === $e['k'] && ! $mine ) ) {
					$this->log( 'Aucun titre ne peut être ' . ( 'echange' === $e['k'] ? 'échangé' : 'pris' ) . ' : la carte « ' . $titre . ' » n’a pas d’effet.' );
					break;
				}
				$this->choice( $id, 'titre', $e, $titre, $theirs, $mine );
				break;
		}
	}

	/** Choix demandé au joueur (concurrent, case, titre). */
	private function choice( $id, $kind, $e, $titre, $options, $mine = array() ) {
		if ( ! $options ) {
			$this->log( 'Personne à choisir : la carte « ' . $titre . ' » n’a pas d’effet.' );
			return;
		}
		$this->s['p'] = array(
			'type'    => 'choix',
			'j'       => $id,
			'kind'    => $kind,
			'e'       => $e,
			'carte'   => $titre,
			'options' => array_values( $options ),
			'mine'    => array_values( $mine ),
			'fin'     => time() + self::CHOIX_S,
		);
	}

	public function do_choice( $id, $val, $val2 = 0 ) {
		$c = $this->s['p'];
		if ( ! $c || 'choix' !== $c['type'] || (int) $c['j'] !== (int) $id ) {
			return new WP_Error( 'elp_choix', 'Aucun choix en attente.', array( 'status' => 409 ) );
		}
		$val = (int) $val;
		if ( ! in_array( $val, $c['options'], true ) ) {
			return new WP_Error( 'elp_choix', 'Choix impossible.', array( 'status' => 400 ) );
		}
		if ( 'echange' === $c['e']['k'] && ! in_array( (int) $val2, $c['mine'], true ) ) {
			return new WP_Error( 'elp_choix', 'Choisis aussi le titre que tu donnes.', array( 'status' => 400 ) );
		}
		$this->s['p'] = null;
		$e     = $c['e'];
		$titre = $c['carte'];
		switch ( $e['k'] ) {
			case 'partenaire':
				$this->pay( 0, $id, 100, $titre );
				$this->pay( 0, $val, 100, $titre );
				break;
			case 'peu_fiable':
				foreach ( $this->actifs() as $o ) {
					if ( $o !== $val ) {
						$this->pay( 0, $o, 50, $titre );
					}
				}
				break;
			case 'penalite':
				foreach ( $this->others( $val ) as $o ) {
					$this->pay( $val, $o, 50, $titre );
				}
				break;
			case 'pari':
				$this->ask( $id, array( 'k' => 'pari', 'cible' => $val, 'm' => $e['m'], 'carte' => $titre ) );
				break;
			case 'audit':
				$this->ask( $val, array( 'k' => 'audit', 'cible' => $val, 'carte' => $titre ) );
				break;
			case 'sur_mesure':
				$this->log( $this->name( $id ) . ' choisit sa livraison : ' . ELP_Board::get( $val )['nom'] . '.' );
				$this->go_to( $id, $val, true );
				return true;
			case 'echange':
			case 'opa':
			case 'fusion':
				$owners = $this->owners();
				$o      = $owners[ $val ]['owner'] ?? 0;
				$nom    = ELP_Board::get( ELP_Board::case_of_titre( $val ) )['nom'] ?? 'un titre';
				if ( 'echange' === $e['k'] ) {
					$this->give_title( $val, $id );
					$this->give_title( (int) $val2, $o );
					$nom2 = ELP_Board::get( ELP_Board::case_of_titre( $val2 ) )['nom'] ?? 'un titre';
					$this->log( $this->name( $id ) . ' échange ' . $nom2 . ' contre ' . $nom . ' de ' . $this->name( $o ) . '.' );
				} elseif ( 'opa' === $e['k'] ) {
					$this->give_title( $val, $id );
					$this->log( $this->name( $id ) . ' prend ' . $nom . ' à ' . $this->name( $o ) . ' (OPA hostile).' );
				} else {
					$prix = (int) ( ELP_Board::get( ELP_Board::case_of_titre( $val ) )['prix'] ?? 0 );
					$this->pay( $id, $o, $prix, 'rachat de ' . $nom );
					$this->give_title( $val, $id );
				}
				break;
		}
		$this->after_action();
		return true;
	}

	/* ============================================================ Battle */

	private function start_battle( $id, $c ) {
		if ( $this->solo() ) {
			$this->solo_defi( $id, (int) $c['mise'] );
			return;
		}
		$opts = array();
		if ( 2 === (int) $c['i'] ) {
			$v = $this->voisin( $id, 'droite' );
			if ( $v ) {
				$this->ask( $id, array( 'k' => 'duel', 'a' => $id, 'b' => $v, 'mise' => $c['mise'], 'battle' => true, 'carte' => 'Battle' ), array( 'duel' => array( $id, $v ) ) );
			}
			return;
		}
		$opts = $this->others( $id );
		$this->s['p'] = array(
			'type'    => 'choix',
			'j'       => $id,
			'kind'    => 'joueur',
			'e'       => array( 'k' => 'battle', 'mise' => $c['mise'] ),
			'carte'   => 'Battle ' . $c['mise'] . ' $',
			'options' => $opts,
			'mine'    => array(),
			'fin'     => time() + self::CHOIX_S,
		);
	}

	/* ============================================================ Achat */

	public function buy( $id, $code ) {
		$a = $this->s['p'];
		if ( ! $a || 'achat' !== $a['type'] || (int) $a['j'] !== (int) $id ) {
			return new WP_Error( 'elp_achat', 'Rien à acheter.', array( 'status' => 409 ) );
		}
		$prix = (int) $a['prix'];
		$why  = '';
		if ( 'liquidation' === $code && ELP_Cards::find( $id, 'liquidation' ) ) {
			$prix = (int) ceil( $prix / 2 );
			ELP_Cards::consume( $id, 'liquidation' );
			$why = ' avec « Liquidation de stock »';
		} elseif ( 'remise' === $code && ELP_Cards::find( $id, 'remise' ) ) {
			$prix = max( 0, $prix - 100 );
			ELP_Cards::consume( $id, 'remise' );
			$why = ' avec « Remise fournisseur »';
		} else {
			// 1.10.0 : entreprise libre : une question avant l'achat. Juste : moitié prix ; faux : prix plein.
			// 1.13.0 (alpEDIA 0.9.1) : un service libre aussi.
			if ( $this->argent( $id ) < (int) floor( $prix / 2 ) ) {
				return new WP_Error( 'elp_argent', 'Tu n’as pas assez d’argent : passe, et l’entreprise sera mise aux enchères.', array( 'status' => 400 ) );
			}
			$c = ELP_Board::get( $a['case'] );
			$this->log( $this->name( $id ) . ' veut acheter ' . $c['nom'] . ' : question (juste : ' . (int) floor( $prix / 2 ) . ' $, faux : ' . $prix . ' $).' );
			$pend         = $this->s['p'];
			$this->s['p'] = null;
			$ok           = $this->ask(
				$id,
				array(
					'k'     => 'achat',
					'case'  => (int) $a['case'],
					'titre' => (int) $a['titre'],
					'prix'  => $prix,
					'nom'   => $c['nom'],
				)
			);
			if ( false !== $ok ) {
				return true;
			}
			// Aucune question disponible (modules de la partie vides dans LogiQ) : achat au prix plein, et on le dit.
			$this->s['p'] = $pend;
			$this->log( 'Aucune question disponible pour les modules de cette partie : ' . $this->name( $id ) . ' achète ' . $c['nom'] . ' au prix plein.' );
		}
		if ( $this->argent( $id ) < $prix ) {
			return new WP_Error( 'elp_argent', 'Tu n’as pas assez d’argent : passe, et l’entreprise sera mise aux enchères.', array( 'status' => 400 ) );
		}
		$c = ELP_Board::get( $a['case'] );
		$this->pay( $id, 0, $prix, 'achat de ' . $c['nom'] . $why );
		$this->give_title( $a['titre'], $id );
		$this->event( array( 'type' => 'achat', 'j' => $id, 'case' => $a['case'] ) );
		$this->s['p'] = null;
		$this->after_action();
		return true;
	}

	public function pass( $id ) {
		$a = $this->s['p'];
		if ( ! $a || 'achat' !== $a['type'] || (int) $a['j'] !== (int) $id ) {
			return new WP_Error( 'elp_achat', 'Rien à acheter.', array( 'status' => 409 ) );
		}
		$c = ELP_Board::get( $a['case'] );
		if ( ! $this->others( $id ) ) {
			$this->s['p'] = null;
			$this->after_action();
			return true;
		}
		$this->log( $this->name( $id ) . ' n’achète pas ' . $c['nom'] . ' : enchères pendant ' . self::ENCHERE_S . ' secondes.' );
		$this->s['p'] = array(
			'type'  => 'enchere',
			'j'     => $id,
			'case'  => $a['case'],
			'titre' => $a['titre'],
			'fin'   => time() + self::ENCHERE_S,
			'best'  => 0,
			'm'     => 0,
		);
		return true;
	}

	public function bid( $id, $m ) {
		$e = &$this->s['p'];
		$m = (int) $m;
		if ( ! $e || 'enchere' !== $e['type'] || (int) $e['j'] === (int) $id || ! in_array( (int) $id, $this->actifs(), true ) ) {
			return new WP_Error( 'elp_enchere', 'Pas d’enchère pour toi.', array( 'status' => 409 ) );
		}
		if ( $m <= (int) $e['m'] ) {
			return new WP_Error( 'elp_enchere', 'Propose plus que ' . (int) $e['m'] . ' $.', array( 'status' => 400 ) );
		}
		if ( $m > $this->argent( $id ) ) {
			return new WP_Error( 'elp_enchere', 'Tu n’as que ' . $this->argent( $id ) . ' $.', array( 'status' => 400 ) );
		}
		$e['best'] = (int) $id;
		$e['m']    = $m;
		$e['fin']  = max( (int) $e['fin'], time() + 5 );
		$this->log( $this->name( $id ) . ' enchérit : ' . $m . ' $.' );
		return true;
	}

	private function close_auction() {
		$e = $this->s['p'];
		$c = ELP_Board::get( $e['case'] );
		$this->s['p'] = null;
		if ( $e['best'] && $this->argent( $e['best'] ) >= $e['m'] ) {
			$this->pay( $e['best'], 0, $e['m'], 'enchère pour ' . $c['nom'] );
			$this->give_title( $e['titre'], $e['best'] );
			$this->event( array( 'type' => 'achat', 'j' => $e['best'], 'case' => $e['case'] ) );
		} else {
			$this->log( 'Personne n’a enchéri : ' . $c['nom'] . ' reste à la banque.' );
		}
		$this->after_action();
	}

	/* ======================================================= Gestion des titres */

	public function mortgage( $id, $titre_id, $lever ) {
		$owners = $this->owners();
		$o      = $owners[ (int) $titre_id ] ?? null;
		$c      = ELP_Board::get( ELP_Board::case_of_titre( $titre_id ) );
		if ( ! $o || $o['owner'] !== (int) $id ) {
			return new WP_Error( 'elp_titre', 'Ce titre n’est pas à toi.', array( 'status' => 403 ) );
		}
		if ( 'service' === ( $c['kind'] ?? '' ) ) {
			return new WP_Error( 'elp_titre', 'Les services complémentaires ne s’hypothèquent pas.', array( 'status' => 400 ) );
		}
		if ( ! $lever && ! $o['hypo'] ) {
			$this->set_hypo( $titre_id, true );
			$this->pay( 0, $id, $c['hypo'], 'hypothèque de ' . $c['nom'] );
		} elseif ( $lever && $o['hypo'] ) {
			$m = (int) $c['hypo'] + (int) lp_settings()['frais_dossier'];
			if ( $this->argent( $id ) < $m ) {
				return new WP_Error( 'elp_argent', 'Il te faut ' . $m . ' $ pour lever l’hypothèque.', array( 'status' => 400 ) );
			}
			$this->pay( $id, 0, $m, 'levée de l’hypothèque de ' . $c['nom'] );
			$this->set_hypo( $titre_id, false );
		}
		return true;
	}

	/** Proposer un titre à un autre joueur, à un prix. */
	/**
	 * Offres entre joueurs. sens 'vente' : le propriétaire (de) propose son titre à un joueur (a).
	 * 1.10.0 : sens 'achat' : un joueur (de) demande à acheter le titre de son propriétaire (a).
	 * Celui qui reçoit l'offre accepte, refuse ou fait une contre-offre (nouveau prix, l'offre change de côté).
	 */
	public function offer( $id, $titre_id, $to, $prix ) {
		$owners = $this->owners();
		if ( ( $owners[ (int) $titre_id ]['owner'] ?? 0 ) !== (int) $id || ! in_array( (int) $to, $this->others( $id ), true ) ) {
			return new WP_Error( 'elp_offre', 'Offre impossible.', array( 'status' => 400 ) );
		}
		$this->add_offer( $id, $to, $titre_id, $prix, 'vente' );
		$this->log( $this->name( $id ) . ' propose ' . $this->titre_nom( $titre_id ) . ' à ' . $this->name( $to ) . ' pour ' . max( 0, (int) $prix ) . ' $.' );
		return true;
	}

	/** Demande d'achat : le titre d'un autre joueur, pour un prix proposé. */
	public function ask_buy( $id, $titre_id, $prix ) {
		$owner = (int) ( $this->owners()[ (int) $titre_id ]['owner'] ?? 0 );
		if ( ! $owner || $owner === (int) $id || ! in_array( $owner, $this->others( $id ), true ) ) {
			return new WP_Error( 'elp_offre', 'Ce titre n’appartient pas à un autre joueur.', array( 'status' => 400 ) );
		}
		if ( $this->argent( $id ) < max( 0, (int) $prix ) ) {
			return new WP_Error( 'elp_argent', 'Tu n’as pas assez d’argent pour ce prix.', array( 'status' => 400 ) );
		}
		$this->add_offer( $id, $owner, $titre_id, $prix, 'achat' );
		$this->log( $this->name( $id ) . ' veut acheter ' . $this->titre_nom( $titre_id ) . ' à ' . $this->name( $owner ) . ' pour ' . max( 0, (int) $prix ) . ' $.' );
		return true;
	}

	/** Contre-offre : celui qui a reçu l'offre propose un autre prix ; c'est à l'autre de répondre. */
	public function counter_offer( $id, $offre, $prix ) {
		foreach ( $this->s['offres'] as $k => $o ) {
			if ( (int) $o['id'] !== (int) $offre ) {
				continue;
			}
			if ( (int) $o['a'] !== (int) $id ) {
				return new WP_Error( 'elp_offre', 'Seul le joueur qui a reçu l’offre peut faire une contre-offre.', array( 'status' => 403 ) );
			}
			$sens = 'achat' === ( $o['sens'] ?? 'vente' ) ? 'vente' : 'achat';
			if ( 'achat' === $sens && $this->argent( $id ) < max( 0, (int) $prix ) ) {
				return new WP_Error( 'elp_argent', 'Tu n’as pas assez d’argent pour ce prix.', array( 'status' => 400 ) );
			}
			array_splice( $this->s['offres'], $k, 1 );
			$this->add_offer( $id, (int) $o['de'], (int) $o['titre'], $prix, $sens, (int) $o['prix'] );
			$this->log( $this->name( $id ) . ' fait une contre-offre pour ' . $this->titre_nom( $o['titre'] ) . ' : ' . max( 0, (int) $prix ) . ' $ (au lieu de ' . (int) $o['prix'] . ' $).' );
			return true;
		}
		return new WP_Error( 'elp_offre', 'Offre introuvable.', array( 'status' => 404 ) );
	}

	private function add_offer( $de, $a, $titre_id, $prix, $sens, $avant = 0 ) {
		++$this->s['seq'];
		// Une seule offre en cours par titre et par paire de joueurs : la nouvelle remplace l'ancienne.
		$this->s['offres'] = array_values(
			array_filter(
				$this->s['offres'],
				function ( $o ) use ( $de, $a, $titre_id ) {
					return ! ( (int) $o['titre'] === (int) $titre_id && in_array( (int) $o['de'], array( (int) $de, (int) $a ), true ) && in_array( (int) $o['a'], array( (int) $de, (int) $a ), true ) );
				}
			)
		);
		$this->s['offres'][] = array(
			'id'    => $this->s['seq'],
			'de'    => (int) $de,
			'a'     => (int) $a,
			'titre' => (int) $titre_id,
			'prix'  => max( 0, (int) $prix ),
			'sens'  => $sens,
			'avant' => (int) $avant,
		);
	}

	private function titre_nom( $titre_id ) {
		return ELP_Board::get( ELP_Board::case_of_titre( (int) $titre_id ) )['nom'] ?? '?';
	}

	public function answer_offer( $id, $offre, $ok ) {
		foreach ( $this->s['offres'] as $k => $o ) {
			if ( (int) $o['id'] !== (int) $offre ) {
				continue;
			}
			if ( (int) $o['a'] !== (int) $id && (int) $o['de'] !== (int) $id ) {
				return new WP_Error( 'elp_offre', 'Offre introuvable.', array( 'status' => 404 ) );
			}
			$owners = $this->owners();
			$nom    = $this->titre_nom( $o['titre'] );
			$achat  = 'achat' === ( $o['sens'] ?? 'vente' );
			$seller = $achat ? (int) $o['a'] : (int) $o['de'];
			$buyer  = $achat ? (int) $o['de'] : (int) $o['a'];
			if ( $ok && (int) $o['a'] === (int) $id && ( $owners[ $o['titre'] ]['owner'] ?? 0 ) === $seller ) {
				if ( $this->argent( $buyer ) < $o['prix'] ) {
					return new WP_Error( 'elp_argent', $buyer === (int) $id ? 'Tu n’as pas assez d’argent.' : $this->name( $buyer ) . ' n’a plus assez d’argent.', array( 'status' => 400 ) );
				}
				array_splice( $this->s['offres'], $k, 1 );
				$this->pay( $buyer, $seller, $o['prix'], 'achat de ' . $nom );
				$this->give_title( $o['titre'], $buyer );
				$this->log( $this->name( $buyer ) . ' achète ' . $nom . ' à ' . $this->name( $seller ) . ' pour ' . (int) $o['prix'] . ' $.' );
			} else {
				array_splice( $this->s['offres'], $k, 1 );
				$this->log( 'Offre pour ' . $nom . ' ' . ( (int) $o['de'] === (int) $id ? 'retirée' : 'refusée' ) . '.' );
			}
			return true;
		}
		return new WP_Error( 'elp_offre', 'Offre introuvable.', array( 'status' => 404 ) );
	}

	/** Faillite : titres rendus à la banque, joueur éliminé. */
	public function bankrupt( $id, $why = 'faillite' ) {
		foreach ( $this->titles_of( $id ) as $t ) {
			$this->give_title( $t['id'], 0 );
		}
		$pl         = &$this->pl( $id );
		$pl['elim'] = true;
		$this->s['offres'] = array_values(
			array_filter(
				$this->s['offres'],
				function ( $o ) use ( $id ) {
					return (int) $o['de'] !== (int) $id && (int) $o['a'] !== (int) $id;
				}
			)
		);
		$this->log( $this->name( $id ) . ( 'faillite' === $why ? ' fait faillite : ses titres reviennent à la banque.' : ' quitte la partie : ses titres reviennent à la banque.' ), 'faillite' );
		$this->event( array( 'type' => 'faillite', 'j' => $id ) );
		if ( count( $this->actifs() ) < 2 ) {
			$this->finish_last();
			return;
		}
		if ( (int) $id === $this->current() ) {
			$this->next_turn();
		}
	}

	/* ============================================================ Actions */

	/**
	 * Action d'un joueur.
	 *
	 * @return true|WP_Error
	 */
	public function act( $id, $op, $a ) {
		$id = (int) $id;
		if ( ! isset( $this->s['j'][ (string) $id ] ) ) {
			return new WP_Error( 'elp_joueur', 'Joueur inconnu.', array( 'status' => 403 ) );
		}
		if ( 'demarrer' === $op ) {
			return 'attente' === $this->s['statut'] ? $this->start() : true;
		}
		if ( 'langue' === $op ) {
			return $this->set_langue( $id, (string) ( $a['l'] ?? '' ) );
		}
		if ( 'jeu' !== $this->s['statut'] ) {
			return new WP_Error( 'elp_statut', 'La partie n’a pas commencé.', array( 'status' => 409 ) );
		}
		if ( ! empty( $this->s['j'][ (string) $id ]['elim'] ) ) {
			return new WP_Error( 'elp_elim', 'Tu n’es plus en jeu.', array( 'status' => 409 ) );
		}
		$mine = $id === $this->current();
		$p    = $this->s['p'];
		if ( $mine ) {
			$this->s['actif'] = time();
			if ( 'fin' === $this->s['phase'] && ! empty( $this->s['fin_auto'] ) && ! in_array( $op, array( 'fin_tour', 'vu' ), true ) ) {
				$this->s['fin_auto'] = time() + self::FIN_AUTO_S; // Il gère ses titres : le décompte repart.
			}
		}
		switch ( $op ) {
			case 'vu':
				return $this->corr_seen( $id );
			case 'lancer':
				if ( ! $mine || 'lancer' !== $this->s['phase'] || $p ) {
					return new WP_Error( 'elp_tour', 'Ce n’est pas le moment de lancer les dés.', array( 'status' => 409 ) );
				}
				if ( $this->corr_left() ) {
					return new WP_Error( 'elp_corr', 'Lecture de la correction : encore ' . $this->corr_left() . ' s.', array( 'status' => 409 ) );
				}
				if ( $this->argent( $id ) < 0 && ! $this->solo() ) {
					return new WP_Error( 'elp_argent', 'Tu dois d’abord rembourser ta dette : hypothèque ou vends des titres, ou déclare faillite.', array( 'status' => 409 ) );
				}
				if ( ! empty( $this->s['j'][ (string) $id ]['qin'] ) && empty( $this->s['qok'] ) ) {
					return new WP_Error( 'elp_quar', 'Tu es en quarantaine : réponds à une question pour sortir.', array( 'status' => 409 ) );
				}
				$this->s['qok'] = false;
				$this->roll();
				return true;
			case 'quarantaine':
				$pl = $this->s['j'][ (string) $id ];
				if ( ! $mine || empty( $pl['qin'] ) || $p || 'lancer' !== $this->s['phase'] ) {
					return new WP_Error( 'elp_quar', 'Tu n’es pas en quarantaine.', array( 'status' => 409 ) );
				}
				$how = (string) ( $a['how'] ?? 'question' );
				if ( 'carte' === $how ) {
					if ( ! ELP_Cards::consume( $id, 'sortie' ) ) {
						return new WP_Error( 'elp_quar', 'Tu n’as pas la carte « Sortie de quarantaine ».', array( 'status' => 400 ) );
					}
					$this->free( $id, 'avec la carte « Sortie de quarantaine »' );
					return true;
				}
				if ( 'payer' === $how ) {
					if ( (int) $pl['qn'] < 2 ) {
						return new WP_Error( 'elp_quar', 'Tu pourras payer après ton 2e échec.', array( 'status' => 400 ) );
					}
					$this->pay( $id, 0, (int) lp_settings()['quarantaine_prix'], 'sortie de quarantaine' );
					$this->free( $id, 'en payant' );
					return true;
				}
				$this->ask( $id, array( 'k' => 'quarantaine' ) );
				return true;
			case 'acheter':
				return $this->buy( $id, (string) ( $a['code'] ?? '' ) );
			case 'passer':
				return $this->pass( $id );
			case 'encherir':
				return $this->bid( $id, (int) ( $a['m'] ?? 0 ) );
			case 'je_reponds':
				if ( ! $p || 'proprio' !== $p['type'] || (int) $p['owner'] !== $id ) {
					return new WP_Error( 'elp_q', 'Trop tard.', array( 'status' => 409 ) );
				}
				$this->s['p']['claim'] = true;
				$this->start_rent_question();
				return true;
			case 'code':
				return $this->use_code( $id, (string) ( $a['kind'] ?? '' ), (int) ( $a['aide'] ?? 0 ) );
			case 'choisir':
				return $this->choose( $id, (array) ( $a['lettres'] ?? array() ) );
			case 'repondu':
				return $this->answered( $id );
			case 'vote':
				return $this->vote( $id, ! empty( $a['juste'] ) );
			case 'choix':
				$c = $this->s['p'];
				if ( $c && 'choix' === $c['type'] && 'battle' === ( $c['e']['k'] ?? '' ) && (int) $c['j'] === $id ) {
					$v = (int) ( $a['v'] ?? 0 );
					if ( ! in_array( $v, $c['options'], true ) ) {
						return new WP_Error( 'elp_choix', 'Choix impossible.', array( 'status' => 400 ) );
					}
					$this->s['p'] = null;
					$this->ask( $id, array( 'k' => 'duel', 'a' => $id, 'b' => $v, 'mise' => (int) $c['e']['mise'], 'battle' => true, 'carte' => 'Battle' ), array( 'duel' => array( $id, $v ) ) );
					return true;
				}
				return $this->do_choice( $id, (int) ( $a['v'] ?? 0 ), (int) ( $a['v2'] ?? 0 ) );
			case 'hypothequer':
				return $this->mortgage( $id, (int) ( $a['titre'] ?? 0 ), false );
			case 'lever':
				return $this->mortgage( $id, (int) ( $a['titre'] ?? 0 ), true );
			case 'offre':
				return $this->offer( $id, (int) ( $a['titre'] ?? 0 ), (int) ( $a['a'] ?? 0 ), (int) ( $a['prix'] ?? 0 ) );
			case 'offre_rep':
				return $this->answer_offer( $id, (int) ( $a['offre'] ?? 0 ), ! empty( $a['ok'] ) );
			case 'demande':
				return $this->ask_buy( $id, (int) ( $a['titre'] ?? 0 ), (int) ( $a['prix'] ?? 0 ) );
			case 'contre':
				return $this->counter_offer( $id, (int) ( $a['offre'] ?? 0 ), (int) ( $a['prix'] ?? 0 ) );
			case 'fin_tour':
				if ( ! $mine || 'fin' !== $this->s['phase'] || $p ) {
					return new WP_Error( 'elp_tour', 'Termine d’abord ce qui est en cours.', array( 'status' => 409 ) );
				}
				if ( $this->argent( $id ) < 0 && ! $this->solo() ) {
					return new WP_Error( 'elp_argent', 'Tu as une dette de ' . -$this->argent( $id ) . ' $ : hypothèque ou vends des titres, ou déclare faillite.', array( 'status' => 409 ) );
				}
				$this->next_turn();
				return true;
			case 'arreter':
				if ( ! $this->solo() ) {
					return new WP_Error( 'elp_op', 'Action inconnue.', array( 'status' => 400 ) );
				}
				$this->finish_solo( 'abandon' );
				return true;
			case 'faillite':
				if ( $this->solo() ) {
					return new WP_Error( 'elp_faillite', 'Pas de faillite en mission : tu peux continuer avec ta dette.', array( 'status' => 400 ) );
				}
				if ( $this->argent( $id ) >= 0 ) {
					return new WP_Error( 'elp_faillite', 'Tu n’as pas de dette.', array( 'status' => 400 ) );
				}
				$this->bankrupt( $id );
				return true;
		}
		return new WP_Error( 'elp_op', 'Action inconnue.', array( 'status' => 400 ) );
	}

	private function free( $id, $how ) {
		$pl        = &$this->pl( $id );
		$pl['qin'] = false;
		$this->s['qok'] = true;
		$this->log( $this->name( $id ) . ' sort de quarantaine ' . $how . '.' );
	}

	/** Codes à activer avant la Carte Question (fenêtre du propriétaire), ou pendant (cross-docking). */
	private function use_code( $id, $kind, $aide ) {
		$p = &$this->s['p'];
		if ( 'cross' === $kind ) {
			if ( ! $p || 'question' !== $p['type'] || (int) $p['qui'] !== $id || 'repondre' !== $p['phase'] || $p['duel'] ) {
				return new WP_Error( 'elp_code', 'Pas de question à remplacer.', array( 'status' => 409 ) );
			}
			if ( ! ELP_Cards::consume( $id, 'cross' ) ) {
				return new WP_Error( 'elp_code', 'Tu n’as pas cette carte.', array( 'status' => 400 ) );
			}
			$this->cancel_tirage( $p['tid'] );
			$this->log( $this->name( $id ) . ' utilise « Cross-docking » : autre question.' );
			$ctx = $p['ctx'];
			$this->ask( $id, $ctx, array( 'aide' => $p['aide'] ) );
			return true;
		}
		if ( ! $p || 'proprio' !== $p['type'] || (int) $p['j'] !== $id || ! empty( $p['claim'] ) ) {
			return new WP_Error( 'elp_code', 'Ce code s’active juste avant une Carte Question chez un concurrent.', array( 'status' => 409 ) );
		}
		if ( ! in_array( $kind, array( 'promo', 'heures', 'hotline' ), true ) || ! ELP_Cards::find( $id, $kind ) ) {
			return new WP_Error( 'elp_code', 'Tu n’as pas cette carte.', array( 'status' => 400 ) );
		}
		if ( 'hotline' === $kind && ! in_array( $aide, $this->others( $id ), true ) ) {
			return new WP_Error( 'elp_code', 'Choisis le joueur qui t’aide.', array( 'status' => 400 ) );
		}
		$p['codes'][ $kind ] = 'hotline' === $kind ? $aide : 1; // La carte n'est retirée qu'au départ de la question.
		$p['fin']            = max( (int) $p['fin'], time() + 3 );
		$this->log( $this->name( $id ) . ' active un code.' );
		return true;
	}

	/** Fin de la fenêtre du propriétaire : la Carte Question part. */
	private function start_rent_question() {
		$p     = $this->s['p'];
		$c     = ELP_Board::get( $p['case'] );
		$claim = ! empty( $p['claim'] );
		$qui   = $claim ? (int) $p['owner'] : (int) $p['j'];
		$codes = $claim ? array() : (array) $p['codes'];
		if ( $claim ) {
			$this->log( $this->name( $p['owner'] ) . ' répond à la place de ' . $this->name( $p['j'] ) . '.' );
		}
		foreach ( array_keys( $codes ) as $kind ) {
			if ( ! ELP_Cards::consume( (int) $p['j'], $kind ) ) {
				unset( $codes[ $kind ] );
			}
		}
		$this->ask(
			$qui,
			array(
				'k'        => 'loyer',
				'visiteur' => (int) $p['j'],
				'owner'    => (int) $p['owner'],
				'frais'    => (int) $p['frais'],
				'nom'      => $c['nom'],
				'promo'    => ! empty( $codes['promo'] ),
			),
			array(
				'heures' => ! empty( $codes['heures'] ),
				'aide'   => (int) ( $codes['hotline'] ?? 0 ),
			)
		);
	}

	/* ============================================================ Horloge */

	/**
	 * Échéances : fin des fenêtres, des chronos, des votes, des enchères, joueur inactif.
	 *
	 * @return bool l'état a changé.
	 */
	public function tick() {
		if ( 'jeu' !== $this->s['statut'] ) {
			return false;
		}
		$now = time();
		if ( ! empty( $this->s['online'] ) ) {
			if ( $now >= (int) $this->s['fin_at'] + 480 ) {
				$this->finish_online( 'Temps écoulé : fin de la partie.' );
				return true;
			}
			if ( $now >= (int) $this->s['fin_at'] && empty( $this->s['fin_tour'] ) ) {
				$this->request_end( 'Temps écoulé : fin de la partie.' );
				if ( 'jeu' !== $this->s['statut'] ) {
					return true;
				}
			}
			$this->replace_absent();
		}
		if ( ! empty( $this->s['bots'] ) && $this->bots_tick() ) {
			return true;
		}
		$p   = $this->s['p'];
		if ( $p && $now >= (int) $p['fin'] ) {
			switch ( $p['type'] ) {
				case 'proprio':
					$this->start_rent_question();
					return true;
				case 'enchere':
					$this->close_auction();
					return true;
				case 'achat':
					if ( $this->solo() ) {
						return false; // Seul : l'élève prend le temps de décider.
					}
					$this->pass( (int) $p['j'] );
					return true;
				case 'choix':
					$v  = $p['options'][ array_rand( $p['options'] ) ];
					$v2 = $p['mine'] ? $p['mine'][ array_rand( $p['mine'] ) ] : 0;
					$this->log( 'Temps écoulé : choix au hasard.' );
					if ( 'battle' === ( $p['e']['k'] ?? '' ) ) {
						$this->act( (int) $p['j'], 'choix', array( 'v' => $v ) );
					} else {
						$this->do_choice( (int) $p['j'], $v, $v2 );
					}
					return true;
				case 'question':
					if ( 'repondre' === $p['phase'] ) {
						if ( $p['qcm'] ) {
							$this->log( 'Temps écoulé.' );
							$this->verdict( false, 0 );
						} elseif ( $now >= (int) $p['fin'] + 15 ) {
							$this->to_vote();
						} else {
							return false;
						}
					} else {
						$this->close_vote();
					}
					return true;
			}
		}
		// Fin de tour automatique, 10 s après la dernière action (sauf dette à régler).
		$fa = (int) ( $this->s['fin_auto'] ?? 0 );
		if ( ! $p && 'fin' === $this->s['phase'] && $fa && $now >= $fa ) {
			$cur = $this->current();
			if ( $this->argent( $cur ) >= 0 ) {
				$this->log( $this->name( $cur ) . ' : fin du tour automatique.' );
				$this->next_turn();
				return true;
			}
			$this->s['fin_auto'] = 0;
		}
		// Joueur inactif : son tour passe.
		if ( ! $p && ! $this->solo() && $now - (int) $this->s['actif'] >= self::INACTIF_S && ! $this->is_bot( $this->current() ) ) {
			$this->log( $this->name( $this->current() ) . ' ne joue plus depuis 2 minutes : son tour passe.' );
			$this->next_turn();
			return true;
		}
		return false;
	}

	/* ===================================================== Joueurs ordinateur */

	/** Taux de bonnes réponses par niveau. */
	const NIVEAUX = array( 'facile' => 0.40, 'moyen' => 0.65, 'expert' => 0.85 );

	public function is_bot( $id ) {
		return isset( $this->s['bots'][ (string) (int) $id ] );
	}

	private function bot_level( $id ) {
		$n = $this->s['bots'][ (string) (int) $id ] ?? 'moyen';
		return self::NIVEAUX[ $n ] ?? 0.65;
	}

	private function luck( $p ) {
		return mt_rand( 0, 999 ) < $p * 1000;
	}

	/**
	 * Fait jouer les ordinateurs : une action à la fois, avec un petit délai pour que les autres voient ce qui se passe.
	 *
	 * @return bool une action a été faite.
	 */
	private function bots_tick() {
		$now = time();
		if ( $now < (int) ( $this->s['bot_at'] ?? 0 ) || $this->corr_left() ) {
			return false;
		}
		$p   = $this->s['p'];
		$did = false;
		if ( $p ) {
			switch ( $p['type'] ) {
				case 'achat':
					if ( $this->is_bot( $p['j'] ) ) {
						$c   = ELP_Board::get( $p['case'] );
						$buy = $this->argent( $p['j'] ) - $c['prix'] >= 250 && $this->luck( 0.85 );
						$code = ELP_Cards::find( $p['j'], 'liquidation' ) ? 'liquidation' : ( ELP_Cards::find( $p['j'], 'remise' ) ? 'remise' : '' );
						$r    = $buy ? $this->buy( $p['j'], $code ) : $this->pass( $p['j'] );
						if ( is_wp_error( $r ) ) {
							$this->pass( $p['j'] );
						}
						$did = true;
					}
					break;
				case 'enchere':
					$c = ELP_Board::get( $p['case'] );
					foreach ( $this->others( $p['j'] ) as $b ) {
						if ( $this->is_bot( $b ) && (int) $p['best'] !== $b ) {
							$m = (int) $p['m'] + 10 * mt_rand( 1, 5 );
							if ( $m <= (int) ( $c['prix'] * 0.9 ) && $this->argent( $b ) - $m >= 200 && $this->luck( 0.6 ) ) {
								$this->bid( $b, $m );
								$did = true;
								break;
							}
						}
					}
					break;
				case 'proprio':
					if ( $this->is_bot( $p['owner'] ) && empty( $p['claim'] ) && $this->luck( $this->bot_level( $p['owner'] ) - 0.2 ) ) {
						$this->act( (int) $p['owner'], 'je_reponds', array() );
						$did = true;
					}
					break;
				case 'question':
					$did = $this->bot_answer( $p );
					break;
				case 'choix':
					if ( $this->is_bot( $p['j'] ) ) {
						$v  = $p['options'][ array_rand( $p['options'] ) ];
						$v2 = $p['mine'] ? $p['mine'][ array_rand( $p['mine'] ) ] : 0;
						$this->act( (int) $p['j'], 'choix', array( 'v' => $v, 'v2' => $v2 ) );
						$did = true;
					}
					break;
			}
		} else {
			$cur = $this->current();
			if ( $this->is_bot( $cur ) ) {
				$did = $this->bot_turn( $cur );
			}
		}
		// Offres reçues par un ordinateur : il accepte si le prix est raisonnable.
		foreach ( $this->s['offres'] as $o ) {
			if ( $this->is_bot( $o['a'] ) ) {
				$c  = ELP_Board::get( ELP_Board::case_of_titre( $o['titre'] ) );
				// Vente proposée à l'ordinateur : il achète si ce n'est pas cher. Demande d'achat : il vend si on paie au moins 1,5 × le prix.
				$ok = 'achat' === ( $o['sens'] ?? 'vente' ) ? $o['prix'] >= (int) ceil( ( $c['prix'] ?? 0 ) * 1.5 ) : ( $o['prix'] <= (int) ( ( $c['prix'] ?? 0 ) * 0.9 ) && $this->argent( $o['a'] ) - $o['prix'] >= 200 );
				if ( ! $ok && 'achat' === ( $o['sens'] ?? 'vente' ) && empty( $o['avant'] ) ) {
					$this->counter_offer( (int) $o['a'], (int) $o['id'], (int) ceil( ( $c['prix'] ?? 0 ) * 1.5 / 10 ) * 10 );
					$did = true;
					break;
				}
				$this->answer_offer( (int) $o['a'], (int) $o['id'], $ok );
				$did = true;
				break;
			}
		}
		if ( $did ) {
			$this->s['bot_at'] = $now + 2;
		}
		return $did;
	}

	private function bot_turn( $id ) {
		// Dette : hypothéquer, sinon faillite.
		if ( $this->argent( $id ) < 0 ) {
			foreach ( $this->titles_of( $id ) as $t ) {
				if ( 'entreprise' === $t['type'] && ! $t['hypothequee'] ) {
					$this->mortgage( $id, $t['id'], false );
					return true;
				}
			}
			$this->bankrupt( $id );
			return true;
		}
		if ( 'lancer' === $this->s['phase'] ) {
			$pl = $this->s['j'][ (string) $id ];
			if ( ! empty( $pl['qin'] ) && empty( $this->s['qok'] ) ) {
				if ( ELP_Cards::find( $id, 'sortie' ) ) {
					return ! is_wp_error( $this->act( $id, 'quarantaine', array( 'how' => 'carte' ) ) );
				}
				$how = ( (int) $pl['qn'] >= 2 && $this->argent( $id ) > 700 ) ? 'payer' : 'question';
				return ! is_wp_error( $this->act( $id, 'quarantaine', array( 'how' => $how ) ) );
			}
			return ! is_wp_error( $this->act( $id, 'lancer', array() ) );
		}
		// Lever une hypothèque si l'argent le permet, puis finir le tour.
		foreach ( $this->titles_of( $id ) as $t ) {
			if ( $t['hypothequee'] && $this->argent( $id ) - ( $t['hypotheque'] + 50 ) >= 600 ) {
				$this->mortgage( $id, $t['id'], true );
				return true;
			}
		}
		return ! is_wp_error( $this->act( $id, 'fin_tour', array() ) );
	}

	/** Un ordinateur répond (QCM) après quelques secondes, juste selon son niveau. */
	private function bot_answer( $p ) {
		$now = time();
		if ( 'vote' === $p['phase'] ) {
			foreach ( (array) $p['votants'] as $v ) {
				if ( $this->is_bot( $v ) && ! isset( $p['votes'][ (string) $v ] ) ) {
					$this->vote( $v, true );
					return true;
				}
			}
			return false;
		}
		$who = $p['duel'] ? $p['duel'] : array( (int) $p['qui'] );
		foreach ( $who as $b ) {
			if ( ! $this->is_bot( $b ) || isset( $p['reps'][ (string) $b ] ) ) {
				continue;
			}
			$wait = 4 + ( (int) $b + (int) $p['tid'] ) % 6; // 4 à 9 secondes
			if ( $now - (int) $p['debut'] < $wait ) {
				continue;
			}
			$ok = $this->luck( $this->bot_level( $b ) );
			if ( $p['qcm'] ) {
				$letters = wp_list_pluck( $p['q']['choix'], 'lettre' );
				$wrong   = array_values( array_diff( $letters, $p['bonnes'] ) );
				$pick    = $ok || ! $wrong ? $p['bonnes'] : array( $wrong[ array_rand( $wrong ) ] );
				$this->choose( $b, $pick );
			} else {
				$this->verdict( $ok, $b );
			}
			return true;
		}
		return false;
	}

	/** Partie en ligne : un joueur qui ne revient plus (3 minutes) sort de la partie (1.13.0, comme alpEDIA 0.9.1). */
	private function replace_absent() {
		foreach ( $this->lp as $id => $j ) {
			if ( $this->is_bot( $id ) || ! empty( $this->s['j'][ (string) $id ]['elim'] ) ) {
				continue;
			}
			if ( $j['vu'] && strtotime( $j['vu'] . ' UTC' ) < time() - 180 ) {
				$this->to_bot( $id, $j['prenom'] . ' ne revient plus.' );
			}
		}
	}

	/**
	 * 1.13.0 (alpEDIA 0.9.1) : plus de joueur ordinateur. Un joueur qui quitte une partie en ligne, ou qui ne revient plus,
	 * sort de la partie : ses titres reviennent à la banque ; s'il ne reste qu'un joueur, la partie se termine.
	 * (Nom gardé pour les appels existants.)
	 */
	public function to_bot( $id, $msg ) {
		$id = (int) $id;
		if ( ! empty( $this->s['j'][ (string) $id ]['elim'] ) ) {
			return;
		}
		$this->log( $msg );
		$p = $this->s['p'];
		if ( $p && $id !== $this->current() && in_array( $id, array_map( 'intval', array( $p['j'] ?? 0, $p['qui'] ?? 0, $p['owner'] ?? 0, $p['best'] ?? 0 ) ), true ) ) {
			// Une décision l'attendait (question, enchère, fenêtre du propriétaire) : on l'abandonne.
			if ( 'question' === ( $p['type'] ?? '' ) && ! empty( $p['tid'] ) ) {
				$this->cancel_tirage( (int) $p['tid'] );
			}
			$this->s['p'] = null;
			$this->after_action();
		}
		$this->bankrupt( $id, 'quitte' );
	}

	/** Fin d'une partie en ligne : classement, plateau fermé dans LogiPOLY (écran de fin et PDF). */
	public function finish_online( $msg ) {
		global $wpdb;
		$this->s['statut'] = 'fin';
		$this->s['p']      = null;
		$this->log( $msg );
		$this->event( array( 'type' => 'fin' ) );
		$wpdb->update( LP_DB::t( 'parties' ), array( 'statut' => 'terminee', 'expires' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => (int) $this->p['id'] ) );
		LP_Pdf::file_url( LP_DB::partie( (int) $this->p['id'] ) );
	}

	/* ======================================================== Mode solo (1.14.0, alpEDIA 0.10.0) */

	/** Le tour solo est déjà passé pendant cette requête. */
	private $solo_turned = false;

	/** Lancers joués par l'élève (tours terminés). */
	public function solo_lancers() {
		return (int) ( $this->s['j'][ (string) $this->current() ]['tours'] ?? 0 );
	}

	/** Fin du tour en solo : lancer compté, fin de mission après le dernier lancer, question de rattrapage due. */
	private function solo_next_turn() {
		$this->solo_turned = true;
		$cur = $this->current();
		$pl  = &$this->pl( $cur );
		$pl['tours'] = (int) ( $pl['tours'] ?? 0 ) + 1;
		$max = (int) ( $this->s['solo']['max'] ?? 25 );
		if ( $pl['tours'] < $max && (int) ( $pl['skip'] ?? 0 ) > 0 ) {
			--$pl['skip'];
			++$pl['tours'];
			$this->log( $this->name( $cur ) . ' passe son tour (Stockage temporaire) : un lancer de moins.' );
		}
		unset( $pl );
		if ( $this->solo_lancers() >= $max ) {
			$this->finish_solo( 'lancers' );
			return;
		}
		$this->s['phase']    = 'lancer';
		$this->s['rejouer']  = false;
		$this->s['relance']  = 0;
		$this->s['p']        = null;
		$this->s['actif']    = time();
		$this->s['des']      = array( 0, 0 );
		$this->s['qok']      = false;
		$this->s['fin_auto'] = 0;
		if ( $this->take_effet( 'black_friday', $cur ) ) {
			$this->log( 'Fin du Black Friday de ' . $this->name( $cur ) . '.' );
		}
		$this->event( array( 'type' => 'tour', 'j' => $cur ) );
		$this->solo_rattrapage();
	}

	/** Début d'un tour : une question du carnet d'erreurs arrive à échéance (rattrapage, avant de lancer les dés). */
	private function solo_rattrapage() {
		if ( 'jeu' !== $this->s['statut'] || $this->s['p'] ) {
			return;
		}
		$n    = $this->solo_lancers();
		$best = null;
		foreach ( (array) $this->s['solo']['carnet'] as $c ) {
			if ( (int) $c['due'] <= $n && ( null === $best || (int) $c['due'] < (int) $best['due'] ) ) {
				$best = $c;
			}
		}
		if ( ! $best ) {
			return;
		}
		$this->log( 'Question de rattrapage pour ' . $this->name( $this->current() ) . ' (carnet d’erreurs).' );
		$ok = $this->ask( $this->current(), array( 'k' => 'rattrapage', 'qid' => (int) $best['id'] ), array( 'qid' => (int) $best['id'] ) );
		if ( false === $ok || ! $this->s['p'] ) {
			// Question introuvable : retirée du carnet.
			$this->s['solo']['carnet'] = array_values(
				array_filter(
					(array) $this->s['solo']['carnet'],
					function ( $c ) use ( $best ) {
						return (int) $c['id'] !== (int) $best['id'];
					}
				)
			);
			$this->s['phase'] = 'lancer';
		}
	}

	/** Verdict en solo : taux de réussite, série, statistiques par module, carnet d'erreurs. */
	private function solo_note( $q, $juste ) {
		$so  = &$this->s['solo'];
		$qid = (int) ( $q['q']['id'] ?? 0 );
		if ( ! empty( $q['ctx']['perdue'] ) ) {
			$perdue       = (int) $q['ctx']['perdue'];
			$so['carnet'] = array_values(
				array_filter(
					(array) $so['carnet'],
					function ( $c ) use ( $perdue ) {
						return (int) $c['id'] !== $perdue;
					}
				)
			);
		}
		$mod     = (string) ( $q['q']['module'] ?? '' );
		$so['n'] = (int) $so['n'] + 1;
		if ( $juste ) {
			$so['ok']    = (int) $so['ok'] + 1;
			$so['serie'] = (int) $so['serie'] + 1;
			$so['best']  = max( (int) $so['best'], (int) $so['serie'] );
		} else {
			$so['serie'] = 0;
		}
		if ( '' !== $mod ) {
			$m                 = (array) ( $so['mod'][ $mod ] ?? array( 0, 0 ) );
			$so['mod'][ $mod ] = array( (int) $m[0] + ( $juste ? 1 : 0 ), (int) $m[1] + 1 );
		}
		if ( ! $qid ) {
			return;
		}
		$k = null;
		foreach ( (array) $so['carnet'] as $i => $c ) {
			if ( (int) $c['id'] === $qid ) {
				$k = $i;
			}
		}
		$n = $this->solo_lancers();
		if ( $juste ) {
			if ( null !== $k ) {
				array_splice( $so['carnet'], $k, 1 );
				if ( 'rattrapage' === ( $q['ctx']['k'] ?? '' ) ) {
					$so['rattr'] = (int) ( $so['rattr'] ?? 0 ) + 1;
				}
			}
			return;
		}
		$due = $n + random_int( 3, 5 );
		$t   = mb_strimwidth( trim( wp_strip_all_tags( (string) ( $q['q']['texte'] ?? '' ) ) ), 0, 160, '…' );
		if ( null !== $k ) {
			$so['carnet'][ $k ]['due'] = $due;
			$so['carnet'][ $k ]['t']   = $t;
			$so['carnet'][ $k ]['m']   = $mod;
		} else {
			$so['carnet'][] = array(
				'id'  => $qid,
				'due' => $due,
				't'   => $t,
				'm'   => $mod,
			);
			if ( count( $so['carnet'] ) > ELP_Solo::CARNET_MAX ) {
				array_shift( $so['carnet'] );
			}
		}
	}

	/** Étapes de la mission : on vérifie l'étape en cours (et les suivantes, si elles sont déjà atteintes). */
	private function solo_check() {
		$id = $this->current();
		$k  = (int) $this->s['solo']['etape'];
		while ( $k < 4 && ELP_Solo::reached( $this, $k, $id ) ) {
			$this->s['solo']['faites'][ $k ] = $this->solo_lancers() + 1;
			$this->log( 'Étape ' . ( $k + 1 ) . ' réussie : ' . ELP_Solo::ETAPES[ $k ] . ' !', 'juste' );
			$this->event( array( 'type' => 'etape', 'j' => $id, 'e' => $k ) );
			++$k;
			$this->s['solo']['etape'] = $k;
		}
		if ( $k >= 4 && ! $this->s['p'] ) {
			$this->finish_solo( 'mission' );
		}
	}

	/** Fin de la mission : dernier lancer joué, mission accomplie ou arrêtée. */
	public function finish_solo( $why ) {
		global $wpdb;
		if ( 'fin' === $this->s['statut'] ) {
			return;
		}
		$this->s['statut']      = 'fin';
		$this->s['p']           = null;
		$this->s['solo']['fin'] = $why;
		$this->log( 'mission' === $why ? 'Mission accomplie : les 4 étapes sont réussies !' : ( 'abandon' === $why ? 'Mission arrêtée.' : 'Dernier lancer joué : fin de la mission.' ) );
		$this->event( array( 'type' => 'fin' ) );
		$wpdb->update( LP_DB::t( 'parties' ), array( 'statut' => 'terminee', 'expires' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => (int) $this->p['id'] ) );
	}

	/** Battle en solo : défi chrono, 3 questions en 45 secondes. La mise est payée au départ. */
	private function solo_defi( $id, $mise ) {
		$this->pay( $id, 0, $mise, 'Défi chrono : mise' );
		$this->log( 'Défi chrono : 3 questions en ' . ELP_Solo::DEFI_S . ' secondes. 3 justes : ' . ( 2 * $mise ) . ' $ ; 2 justes : mise rendue.' );
		$this->ask(
			$id,
			array(
				'k'    => 'defi',
				'n'    => 0,
				'ok'   => 0,
				'mise' => $mise,
				'dl'   => time() + ELP_Solo::DEFI_S + $this->anim_s( $id ) + 3,
			)
		);
	}

	private function solo_defi_next( $ctx, $juste ) {
		$cur       = $this->current();
		$ctx['ok'] = (int) $ctx['ok'] + ( $juste ? 1 : 0 );
		$ctx['n']  = (int) $ctx['n'] + 1;
		unset( $ctx['seconde'] );
		if ( $ctx['n'] < ELP_Solo::DEFI_N && time() < (int) $ctx['dl'] - 1 ) {
			$this->ask( $cur, $ctx );
			return;
		}
		$mise = (int) $ctx['mise'];
		$gain = $ctx['ok'] >= 3 ? 2 * $mise : ( 2 === (int) $ctx['ok'] ? $mise : 0 );
		$this->log( 'Défi chrono : ' . (int) $ctx['ok'] . ' bonne(s) réponse(s) sur 3.', $gain ? 'juste' : 'faux' );
		if ( $gain ) {
			$this->pay( 0, $cur, $gain, 'Défi chrono : ' . (int) $ctx['ok'] . ' sur 3' );
		}
		$this->event( array( 'type' => 'defi', 'j' => $cur, 'ok' => (int) $ctx['ok'], 'gain' => $gain, 'mise' => $mise ) );
	}

	/** Cartes Chance qui concernent d'autres joueurs : en solo, elles passent par la banque. */
	private function solo_card( $id, $e, $titre ) {
		switch ( $e['k'] ) {
			case 'chacun':
				$e['m'] > 0 ? $this->pay( 0, $id, (int) $e['m'], $titre ) : $this->pay( $id, 0, -(int) $e['m'], $titre );
				return true;
			case 'ristourne':
				$this->pay( 0, $id, (int) ( $e['m'] ?? 100 ), $titre );
				return true;
			case 'partenaire':
				$this->pay( 0, $id, 100, $titre );
				return true;
			case 'peu_fiable':
				$this->pay( 0, $id, 50, $titre );
				return true;
			case 'pari':
				$this->ask( $id, array( 'k' => 'solo_carte', 'm' => (int) ( $e['m'] ?? 100 ), 'perte' => 0, 'carte' => $titre ) );
				return true;
			case 'audit':
				$this->ask( $id, array( 'k' => 'solo_carte', 'm' => 100, 'perte' => 50, 'carte' => $titre ) );
				return true;
			case 'duel_riche':
				$this->ask( $id, array( 'k' => 'solo_carte', 'm' => 100, 'perte' => 100, 'carte' => $titre ) );
				return true;
			case 'greve':
			case 'chariot':
			case 'robin':
			case 'penalite':
			case 'echange':
			case 'opa':
			case 'fusion':
				$this->log( 'La carte « ' . $titre . ' » n’a pas d’effet quand tu joues seul.' );
				return true;
		}
		return false;
	}


	/* ========================================================= Langues */

	/**
	 * 1.13.0 (alpEDIA 0.11.5) · Langue des questions de chaque joueur (français, allemand, italien) :
	 * la question, ses propositions et la correction s'affichent dans sa langue, même quand un autre joueur répond.
	 * Les lettres sont les mêmes (LogiQ mélange les propositions d'après le n° du tirage).
	 */
	public function langue( $id ) {
		$l = (string) ( $this->s['j'][ (string) (int) $id ]['lang'] ?? '' );
		return '' !== $l ? LP_I18N::clean( $l ) : LP_I18N::of( $this->p );
	}

	public function set_langue( $id, $l ) {
		if ( ! isset( LP_I18N::LANGS[ $l ] ) ) {
			return new WP_Error( 'elp_langue', 'Langue inconnue.', array( 'status' => 400 ) );
		}
		$this->s['j'][ (string) (int) $id ]['lang'] = $l;
		return true;
	}

	private $q_cache = array();
	/** La même question dans une autre langue (null : pas traduite, on garde celle du joueur qui répond). */
	private function q_in( $qid, $tid, $lang, $with ) {
		$k = $qid . '|' . $tid . '|' . $lang . '|' . ( $with ? 1 : 0 );
		if ( ! array_key_exists( $k, $this->q_cache ) ) {
			$q                   = $qid ? LP_Bank::payload( (int) $qid, (bool) $with, (int) $tid, $lang ) : null;
			$this->q_cache[ $k ] = is_array( $q ) && ( $q['langue'] ?? $lang ) === $lang && ! empty( $q['texte'] ) ? $q : null;
		}
		return $this->q_cache[ $k ];
	}

	/** Langue de celui qui regarde : le joueur, ou la langue de la partie pour le beamer. */
	private function view_lang( $me ) {
		return $me ? $this->langue( $me ) : LP_I18N::of( $this->p );
	}

	/* ========================================================= État public */

	/**
	 * État envoyé aux téléphones et au beamer. $me = id du joueur (0 : beamer).
	 */
	public function view( $me = 0, $full = false ) {
		$owners = $this->owners();
		$props  = array();
		foreach ( $owners as $tid => $o ) {
			$i = ELP_Board::case_of_titre( $tid );
			if ( $i >= 0 ) {
				$props[ $i ] = array( 'o' => $o['owner'], 'h' => $o['hypo'] );
			}
		}
		$cols    = lp_couleurs();
		$players = array();
		foreach ( $this->lp as $id => $j ) {
			$st        = $this->s['j'][ (string) $id ] ?? array();
			$players[] = array(
				'id'      => $id,
				'prenom'  => $j['prenom'],
				'couleur' => $cols[ $j['couleur'] ]['hex'] ?? '#8A8F98',
				'pos'     => (int) ( $st['pos'] ?? 0 ),
				'argent'  => (int) ( $st['argent'] ?? 0 ),
				'fortune' => $this->fortune( $id ),
				'elim'    => ! empty( $st['elim'] ),
				'qin'     => ! empty( $st['qin'] ),
				'qn'      => (int) ( $st['qn'] ?? 0 ),
				'skip'    => (int) ( $st['skip'] ?? 0 ),
				'tours'   => (int) ( $st['tours'] ?? 0 ),
				'titres'  => count( array_filter( $owners, function ( $o ) use ( $id ) { return $o['owner'] === (int) $id; } ) ),
				'enligne' => $this->is_bot( $id ) || ( $j['vu'] && strtotime( $j['vu'] . ' UTC' ) > time() - 30 ),
				'bot'     => $this->is_bot( $id ),
			);
		}
		$out = array(
			'statut'  => $this->s['statut'],
			'tour'    => $this->current(),
			'phase'   => $this->s['phase'],
			'fin_auto' => 'fin' === $this->s['phase'] ? (int) ( $this->s['fin_auto'] ?? 0 ) : 0,
			'classement' => 'fin' === $this->s['statut'] ? $this->ranking() : array(),
			'qok'     => ! empty( $this->s['qok'] ),
			'des'     => $this->s['des'],
			'joueurs' => $players,
			'props'   => (object) $props,
			'effets'  => $this->s['effets'],
			'log'     => array_slice( $this->s['log'], 0, $me ? 8 : 14 ),
			'dernier' => $this->s['dernier'],
			'lance'   => $this->s['lance'] ?? null,
			'corr'    => ! empty( $this->s['corr'] ) && (int) $this->s['corr']['fin'] > time() - 60 ? $this->corr_for( $me ) : null,
			'p'       => $this->public_pending( $me ),
			'actif'   => (int) $this->s['actif'],
			'now'     => time(),
			'v'       => ELP_VERSION,
			'offres'  => array_values( $this->s['offres'] ),
			'online'  => ! empty( $this->s['online'] ),
			'fin_at'  => (int) ( $this->s['fin_at'] ?? 0 ),
			'bots'    => array_map( 'intval', array_keys( (array) ( $this->s['bots'] ?? array() ) ) ),
			'niveau'  => $this->s['niveau'] ?? '',
			'manche'  => $this->manche(),
			'fin_tour' => 'jeu' === $this->s['statut'] && $this->end_wanted(),
		);
		if ( $this->solo() ) {
			$out['solo'] = ELP_Solo::view( $this, $me ? $me : $this->current() );
		}
		if ( $full ) {
			$out['cases'] = ELP_Board::cases();
		}
		if ( $me ) {
			$out['moi'] = array(
				'id'     => (int) $me,
				'titres' => $this->titles_of( $me ),
				'cartes' => ELP_Cards::hand( $me ),
				'lang'   => $this->langue( $me ),
			);
		}
		return $out;
	}

	/** Correction dans la langue de celui qui regarde. */
	private function corr_for( $me ) {
		$c    = $this->s['corr'];
		$lang = $this->view_lang( $me );
		if ( ! empty( $c['qid'] ) && $lang !== ( $c['lang'] ?? 'fr' ) ) {
			$t = $this->q_in( (int) $c['qid'], (int) $c['tid'], $lang, true );
			if ( $t ) {
				foreach ( array( 'texte', 'contenu', 'image', 'repere', 'theme', 'explication' ) as $k ) {
					$c[ $k ] = $t[ $k ] ?? '';
				}
				$c['choix'] = $c['choix'] ? array_values( (array) ( $t['choix'] ?? array() ) ) : array();
				$c['reponse'] = array_values( (array) ( $t['reponse'] ?? array() ) );
				$c['lang']    = $lang;
			}
		}
		return $c;
	}

	private function public_pending( $me ) {
		$p = $this->s['p'];
		if ( ! $p ) {
			return null;
		}
		if ( 'question' !== $p['type'] ) {
			if ( 'choix' === $p['type'] && 'titre' === $p['kind'] ) {
				$p['options_noms'] = array();
				foreach ( array_merge( $p['options'], $p['mine'] ) as $tid ) {
					$c = ELP_Board::get( ELP_Board::case_of_titre( $tid ) );
					$o = $this->owners()[ $tid ]['owner'] ?? 0;
					$p['options_noms'][ $tid ] = $c['nom'] . ( $o && $o !== (int) $me ? ' (' . $this->name( $o ) . ')' : '' );
				}
			}
			return $p;
		}
		$q    = $p['q'];
		$lang = $this->view_lang( $me );
		if ( (int) $me !== (int) $p['qui'] && $lang !== ( $p['lang'] ?? 'fr' ) ) {
			$t = $this->q_in( (int) ( $q['id'] ?? 0 ), (int) $p['tid'], $lang, true );
			if ( $t ) {
				foreach ( array( 'texte', 'contenu', 'image', 'repere', 'theme', 'reponse', 'explication', 'choix' ) as $k ) {
					$q[ $k ] = $t[ $k ] ?? $q[ $k ] ?? '';
				}
			}
		}
		$show = 'vote' === $p['phase'] && in_array( (int) $me, (array) ( $p['votants'] ?? array() ), true ) && (int) $me !== (int) $p['qui'];
		$show = $show || ( 'vote' === $p['phase'] && array( (int) $p['qui'] ) === (array) ( $p['votants'] ?? array() ) && (int) $me === (int) $p['qui'] );
		$pub  = array(
			'texte'   => $q['texte'] ?? '',
			'contenu' => $q['contenu'] ?? '',
			'image'   => $q['image'] ?? '',
			'type'    => $q['type'] ?? '',
			'repere'  => $q['repere'] ?? '',
			'theme'   => $q['theme'] ?? '',
			'choix'   => $p['qcm'] ? $q['choix'] : array(),
			'nb_bonnes' => max( 1, count( $p['bonnes'] ) ),
		);
		if ( $show ) {
			$pub['reponse']     = $q['reponse'] ?? array();
			$pub['explication'] = $q['explication'] ?? '';
		}
		unset( $p['q'], $p['bonnes'] );
		$p['q']      = $pub;
		$p['voted']  = isset( $p['votes'][ (string) $me ] );
		$p['nvotes'] = count( (array) $p['votes'] );
		unset( $p['votes'] );
		$reps = array();
		foreach ( (array) $p['reps'] as $k => $r ) {
			$reps[ $k ] = true;
		}
		$p['reps'] = $reps;
		return $p;
	}

	/** Classement : fortune décroissante (argent + titres au prix d'achat). */
	public function ranking() {
		$r = array();
		foreach ( $this->lp as $id => $j ) {
			$r[] = array(
				'id'      => $id,
				'prenom'  => $j['prenom'],
				'couleur' => lp_couleurs()[ $j['couleur'] ]['hex'] ?? '#8A8F98',
				'argent'  => $this->argent( $id ),
				'titres'  => array_sum( wp_list_pluck( $this->titles_of( $id ), 'prix' ) ),
				'fortune' => $this->fortune( $id ),
				'elim'    => ! empty( $this->s['j'][ (string) $id ]['elim'] ),
			);
		}
		usort(
			$r,
			function ( $a, $b ) {
				return array( $a['elim'], -$a['fortune'] ) <=> array( $b['elim'], -$b['fortune'] );
			}
		);
		return $r;
	}

	/* ============================================================ Chargement */

	/**
	 * Charge le plateau sous verrou, exécute $fn( $engine ), enregistre si demandé.
	 *
	 * @return mixed|WP_Error résultat de $fn.
	 */
	/**
	 * Lecture sans verrou (téléphones qui attendent) : si le temps ne change rien à l'état, on répond sans verrou
	 * ni écriture ; sinon on repasse par with().
	 */
	public static function peek( $p, $fn ) {
		$s = ELP_DB::load( $p['id'] );
		if ( null === $s ) {
			return new WP_Error( 'elp_virtuel', 'Ce plateau n’est pas un plateau e-logiPOLY.', array( 'status' => 404 ) );
		}
		$e = new self( $p, $s );
		// Le temps ne peut rien changer (on attend l'action d'un joueur) : pas de tick, pas de verrou.
		// Sinon (question, enchère, décompte, ordinateur, en ligne…), on passe par with().
		if ( $e->needs_tick() || wp_json_encode( $e->s ) !== wp_json_encode( array_merge( self::blank(), (array) $s ) ) ) {
			return null;
		}
		return $fn( $e );
	}

	/** Le temps peut-il faire avancer le jeu (chrono, enchère, fin auto, joueur inactif, ordinateur, en ligne) ? */
	public function needs_tick() {
		if ( 'jeu' !== $this->s['statut'] ) {
			return false;
		}
		return ! empty( $this->s['online'] ) || ! empty( $this->s['bots'] ) || ! empty( $this->s['p'] ) || ! empty( $this->s['fin_auto'] )
			|| ( ! empty( $this->s['corr'] ) && (int) $this->s['corr']['fin'] >= time() - 5 )
			|| time() - (int) $this->s['actif'] >= self::INACTIF_S - 3;
	}

	public static function with( $p, $fn ) {
		if ( ! ELP_DB::lock( $p['id'] ) ) {
			return new WP_Error( 'elp_occupe', 'Le plateau est occupé : réessaie.', array( 'status' => 503 ) );
		}
		try {
			$s = ELP_DB::load( $p['id'] );
			if ( null === $s ) {
				return new WP_Error( 'elp_virtuel', 'Ce plateau n’est pas un plateau e-logiPOLY.', array( 'status' => 404 ) );
			}
			$e      = new self( $p, $s );
			$before = wp_json_encode( $s );
			$res    = $fn( $e );
			// 1.9.0 : on n'écrit l'état que s'il a changé (moins de charge quand toute une classe joue).
			if ( ! is_wp_error( $res ) && wp_json_encode( $e->s ) !== $before ) {
				ELP_DB::save( $p['id'], $e->s );
			}
			return $res;
		} finally {
			ELP_DB::unlock( $p['id'] );
		}
	}
}
