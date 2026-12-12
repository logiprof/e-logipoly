<?php
/**
 * Cartes Chance : le paquet est celui de LogiPOLY (modifiable par l'enseignant).
 * e-logiPOLY reconnaît chaque carte par son titre (et son texte pour les cartes en plusieurs versions)
 * et lui donne un effet appliqué automatiquement par l'appli.
 * Une carte inconnue (ajoutée par l'enseignant) s'affiche seulement : son texte est lu à la table.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ELP_Cards {

	/**
	 * Effet d'une carte : [ 'k' => clé, paramètres… ].
	 */
	public static function effect( $card ) {
		$t    = ELP_Board::norm( $card['titre'] ?? '' );
		$text = (string) ( $card['texte'] ?? '' );
		$map  = array(
			'tournee bouclee'               => array( 'k' => 'aller', 'case' => 0, 'salaire' => true ),
			'feu vert au quai'              => array( 'k' => 'avancer', 'n' => 2 ),
			'autoroute degagee'             => array( 'k' => 'avancer', 'n' => 4 ),
			'retour au depot'               => array( 'k' => 'aller', 'case' => 0, 'salaire' => false ),
			'joyeux anniversaire'           => array( 'k' => 'banque', 'm' => 150 ),
			'echange de palettes'           => array( 'k' => 'echange' ),
			'audit qualite rate'            => array( 'k' => 'banque', 'm' => -100 ),
			'note de credit'                => array( 'k' => 'banque', 'm' => 150 ),
			'impot sur les benefices'       => array( 'k' => 'banque', 'm' => -250 ),
			'apero de fin d inventaire'     => array( 'k' => 'chacun', 'm' => -50 ),
			'partenaire fiable'             => array( 'k' => 'partenaire' ),
			'partenaire peu fiable'         => array( 'k' => 'peu_fiable' ),
			'penalite de retard'            => array( 'k' => 'penalite' ),
			'marche arriere'                => array( 'k' => 'avancer', 'n' => -2 ),
			'erreur d aiguillage'           => array( 'k' => 'avancer', 'n' => -4 ),
			'controle des connaissances'    => array( 'k' => 'quarantaine' ),
			'client exigeant'               => array( 'k' => 'serie', 'gain' => 100, 'perte' => 100 ),
			'gros client gros enjeu'        => array( 'k' => 'serie', 'gain' => 300, 'perte' => 200 ),
			'pari entre collegues'          => array( 'k' => 'pari', 'm' => 100 ),
			'petit pari'                    => array( 'k' => 'pari', 'm' => 50 ),
			'frais d exploitation'          => array( 'k' => 'par_entreprise', 'm' => -50 ),
			'zero reclamation'              => array( 'k' => 'banque', 'm' => 100 ),
			'livraisons en retard'          => array( 'k' => 'chacun', 'm' => -100 ),
			'opa hostile'                   => array( 'k' => 'opa' ),
			'logisticien de l annee'        => array( 'k' => 'banque', 'm' => 250 ),
			'greve des transporteurs'       => array( 'k' => 'greve' ),
			'audit surprise'                => array( 'k' => 'audit' ),
			'inventaire tournant'           => array( 'k' => 'inventaire' ),
			'chariot fou'                   => array( 'k' => 'chariot' ),
			'fusion acquisition'            => array( 'k' => 'fusion' ),
			'duel express'                  => array( 'k' => 'duel_riche' ),
			'robin des quais'               => array( 'k' => 'robin' ),
			'flux tendu'                    => array( 'k' => 'flux_tendu' ),
			'black friday'                  => array( 'k' => 'black_friday' ),
			'palette renversee'             => array( 'k' => 'palette' ),
			'prime de rendement'            => array( 'k' => 'par_entreprise', 'm' => 50 ),
			'fret retour'                   => array( 'k' => 'rejouer' ),
			'livraison sur mesure'          => array( 'k' => 'sur_mesure' ),
			'cadeau client'                 => array( 'k' => 'chacun', 'm' => 50 ),
		);
		if ( isset( $map[ $t ] ) ) {
			return $map[ $t ];
		}
		if ( 'livraison urgente' === $t && preg_match( '/direction\s+([^!.]+?)\s*!/u', $text, $m ) ) {
			return array( 'k' => 'urgente', 'nom' => trim( $m[1] ) );
		}
		if ( 'ristourne de fin d annee' === $t ) {
			return array( 'k' => 'ristourne', 'cote' => false !== mb_stripos( $text, 'droite' ) ? 'droite' : 'gauche', 'm' => 100 );
		}
		if ( self::code_kind( $card ) ) {
			return array( 'k' => 'code' );
		}
		return array( 'k' => 'texte' );
	}

	/**
	 * Carte à garder : sorte de code (ou '' si ce n'est pas un code connu).
	 */
	public static function code_kind( $card ) {
		$t   = ELP_Board::norm( $card['titre'] ?? '' );
		$map = array(
			'liquidation de stock'   => 'liquidation',
			'sortie de quarantaine'  => 'sortie',
			'cross docking'          => 'cross',
			'hotline logistique'     => 'hotline',
			'code promo'             => 'promo',
			'assurance marchandise'  => 'assurance',
			'seconde chance'         => 'seconde',
			'exoneration fiscale'    => 'exoneration',
			'contrat longue duree'   => 'contrat',
			'expert reconnu'         => 'expert',
			'remise fournisseur'     => 'remise',
			'heures supplementaires' => 'heures',
		);
		return $map[ $t ] ?? '';
	}

	/** Quand le code s'utilise, en clair (affiché sur le téléphone). */
	public static function code_help( $kind ) {
		$h = array(
			'liquidation' => 'Proposé à l’achat d’une entreprise libre : moitié prix.',
			'remise'      => 'Proposé à l’achat d’une entreprise : 100 $ de moins.',
			'sortie'      => 'Proposé en Zone quarantaine : tu sors sans répondre.',
			'cross'       => 'Pendant une question : tu en tires une autre.',
			'hotline'     => 'Avant une Carte Question : un joueur t’aide (50 $ si c’est juste).',
			'promo'       => 'Avant une Carte Question chez un concurrent : double frais pour toi si c’est juste.',
			'heures'      => 'Avant une Carte Question : chrono doublé.',
			'assurance'   => 'Utilisée toute seule quand tu dois payer des frais logistiques.',
			'seconde'     => 'Utilisée toute seule après une mauvaise réponse : nouvelle question.',
			'exoneration' => 'Utilisée toute seule sur une case Taxe.',
			'contrat'     => 'Utilisé tout seul à ton prochain passage par GO : 400 $.',
			'expert'      => 'Utilisé tout seul si tu réponds faux à la place d’un visiteur.',
		);
		return $h[ $kind ] ?? '';
	}

	/**
	 * Cartes à garder d'un joueur (main de LogiPOLY), avec leur sorte.
	 */
	public static function hand( $joueur_id ) {
		$out = array();
		foreach ( LP_Game::main( $joueur_id ) as $c ) {
			$c['kind'] = self::code_kind( $c );
			$c['aide'] = self::code_help( $c['kind'] );
			$out[]     = $c;
		}
		return $out;
	}

	/** Première carte de cette sorte dans la main du joueur (statut « main »), ou null. */
	public static function find( $joueur_id, $kind ) {
		foreach ( self::hand( $joueur_id ) as $c ) {
			if ( $c['kind'] === $kind && empty( $c['active'] ) ) {
				return $c;
			}
		}
		return null;
	}

	/** Utilise (retire de la main) une carte de cette sorte. Vrai si le joueur l'avait. */
	public static function consume( $joueur_id, $kind ) {
		$c = self::find( $joueur_id, $kind );
		if ( ! $c ) {
			return false;
		}
		LP_Game::use_card( $c['main_id'] );
		return $c;
	}
}
