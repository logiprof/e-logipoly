<?php
/**
 * Le plateau : les 40 cases dans l'ordre du plateau logiPOLY, depuis GO, dans le sens du jeu.
 * Les entreprises et les services sont les titres de LogiPOLY (retrouvés par leur nom).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ELP_Board {

	const N          = 40;
	const GO         = 0;
	const QUARANTAINE = 10;
	const STOCKAGE   = 20;
	const EXPRESS    = 30;
	const DEPART     = 1500;
	const SALAIRE    = 200;

	/** Cases : [ type, nom (titre) ou paramètres ]. */
	private static function raw() {
		return array(
			array( 'go' ),
			array( 'titre', 'CFF Cargo' ),
			array( 'battle', 100, 'Défie le joueur qui est sur ta droite' ),
			array( 'titre', 'Planzer' ),
			array( 'taxe', 'Écotaxe', 50, '25 % de 200 $' ),
			array( 'titre', 'Port maritime' ),
			array( 'titre', 'Gétaz Miauton' ),
			array( 'chance' ),
			array( 'titre', 'Debrunner' ),
			array( 'titre', 'Hornbach' ),
			array( 'quarantaine' ),
			array( 'titre', 'Firmenich' ),
			array( 'titre', 'Dédouanement' ),
			array( 'titre', 'B. Braun Medical' ),
			array( 'titre', 'Brenntag' ),
			array( 'titre', 'Terminal conteneurs' ),
			array( 'titre', 'IKEA' ),
			array( 'battle', 150, 'Défie n’importe quel joueur' ),
			array( 'titre', 'Pfister' ),
			array( 'titre', 'Conforama' ),
			array( 'stockage' ),
			array( 'titre', 'La Poste' ),
			array( 'chance' ),
			array( 'titre', 'DHL' ),
			array( 'titre', 'TNT' ),
			array( 'titre', 'Centre courrier' ),
			array( 'titre', 'COOP' ),
			array( 'titre', 'Lidl' ),
			array( 'taxe', 'Taxe RPLP', 150, '' ),
			array( 'titre', 'Migros' ),
			array( 'express' ),
			array( 'titre', 'Amazon' ),
			array( 'titre', 'Digitec' ),
			array( 'battle', 250, 'Défie n’importe quel joueur' ),
			array( 'titre', 'Microspot' ),
			array( 'titre', 'Transbordement' ),
			array( 'chance' ),
			array( 'titre', 'Zalando' ),
			array( 'taxe', 'Taxe de transit', 50, '' ),
			array( 'titre', 'Zumwald' ),
		);
	}

	public static function norm( $s ) {
		$s = remove_accents( mb_strtolower( trim( (string) $s ) ) );
		return preg_replace( '/[^a-z0-9]+/', ' ', $s );
	}

	/**
	 * Cases du plateau, avec les titres de LogiPOLY (prix, frais, groupe, couleur, logo).
	 */
	public static function cases() {
		static $cases = null;
		if ( null !== $cases ) {
			return $cases;
		}
		$by = array();
		// Vrais noms pour retrouver les cases ; affichage selon LogiPOLY › Titres (1.13.0 : entreprises floutées ou nom neutre).
		$raw = method_exists( 'LP_DB', 'mask' );
		foreach ( ( $raw ? LP_DB::titles( true, true ) : LP_DB::titles( true ) ) as $t ) {
			$by[ self::norm( $t['nom'] ) ] = $t;
		}
		$labels = array(
			'go'          => 'GO',
			'chance'      => 'Carte Chance',
			'quarantaine' => 'Zone quarantaine',
			'stockage'    => 'Stockage temporaire',
			'express'     => 'Livraison express',
		);
		$cases = array();
		foreach ( self::raw() as $i => $r ) {
			$c = array( 'i' => $i, 'type' => $r[0] );
			if ( 'titre' === $r[0] ) {
				$t = $by[ self::norm( $r[1] ) ] ?? null;
				if ( ! $t ) {
					$c['type'] = 'vide';
					$c['nom']  = $r[1];
				} else {
					$m            = $raw ? LP_DB::mask( $t ) : $t;
					$c['titre']   = (int) $t['id'];
					$c['k']       = substr( md5( self::norm( $t['nom'] ) ), 0, 10 ); // pour les cartes qui nomment une entreprise
					$c['nom']     = $m['nom'];
					if ( ! empty( $m['neutre'] ) ) {
						$c['flou']     = ! empty( $m['flou'] );
						$c['flou_nom'] = (string) ( $m['flou_nom'] ?? '' );
						$t['logo']     = '';
					}
					$c['kind']    = $t['type'];
					$c['groupe']  = $t['groupe'];
					$c['couleur'] = $t['couleur'];
					$c['prix']    = (int) $t['prix'];
					$c['frais']   = (int) $t['frais'];
					$c['hypo']    = (int) $t['hypotheque'];
					$c['logo']    = LP_DB::logo_url( $t['logo'] ?? '' );
				}
			} elseif ( 'taxe' === $r[0] ) {
				$c['nom']     = $r[1];
				$c['montant'] = (int) $r[2];
				$c['detail']  = $r[3];
			} elseif ( 'battle' === $r[0] ) {
				$c['nom']   = 'Battle';
				$c['mise']  = (int) $r[1];
				$c['detail'] = $r[2];
			} else {
				$c['nom'] = $labels[ $r[0] ] ?? $r[0];
			}
			$cases[] = $c;
		}
		return $cases;
	}

	public static function get( $i ) {
		$c = self::cases();
		return $c[ ( (int) $i % self::N + self::N ) % self::N ];
	}

	/** Case d'un titre (id LogiPOLY), ou -1. */
	public static function case_of_titre( $titre_id ) {
		foreach ( self::cases() as $c ) {
			if ( (int) ( $c['titre'] ?? 0 ) === (int) $titre_id ) {
				return (int) $c['i'];
			}
		}
		return -1;
	}

	/** Case d'un titre par son nom (cartes « Livraison urgente »), ou -1. */
	public static function case_of_name( $nom ) {
		$n = self::norm( $nom );
		$k = substr( md5( $n ), 0, 10 );
		foreach ( self::cases() as $c ) {
			if ( ( isset( $c['k'] ) && $c['k'] === $k ) || ( isset( $c['nom'] ) && self::norm( $c['nom'] ) === $n ) ) {
				return (int) $c['i'];
			}
		}
		return -1;
	}
}
