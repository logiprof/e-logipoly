=== e-logiPOLY ===
Contributors: logiprof
Requires at least: 6.5
Tested up to: 6.9
Requires PHP: 8.1
Requires Plugins: logipoly
Stable tag: 1.4.0
License: GPLv2 or later

La version entièrement virtuelle de logiPOLY : plateau, dés, pions et argent sur le téléphone, et une vue beamer pour la classe.

== Description ==

e-logiPOLY s'appuie entièrement sur LogiPOLY (1.8.0 ou plus récent) : mêmes parties, mêmes codes et fiches A4, mêmes cartes Question (LogiBanque), cartes Chance, titres de propriété et PDF des questions. L'enseignant choisit « e-logiPOLY » à la création d'une partie, dans l'espace enseignant de LogiPOLY.

* Chaque élève joue sur son téléphone : dés, pion, argent, titres, cartes.
* Banque automatique : achats, enchères de 30 s, frais (groupe complet ×2, barème des services), taxes, hypothèques, cessions, faillite.
* Carte Question chez un concurrent ; le propriétaire peut répondre à la place du visiteur pendant 5 s. Réponses libres : les autres joueurs votent.
* Les 61 cartes Chance s'appliquent toutes seules ; les cartes à garder servent au bon moment.
* Battle en duel sur les téléphones.
* Tour passé après 2 minutes sans jouer.
* Vue beamer (/e-logipoly/beamer/) : tous les plateaux en miniature avec le classement, zoom sur un plateau avec la question en cours (sans la réponse), retirer un joueur, passer un tour, terminer la partie.
* Fin de partie : classement par fortune (argent + titres au prix d'achat) et PDF des questions.

== Changelog ==

= 1.4.0 =
* Animation du pion : il avance case par case (petit saut à chaque case) jusqu'à sa case, et recule de la même façon (cartes Marche arrière, Erreur d'aiguillage, Chariot fou). Les sauts directs (Va à…, quarantaine, Livraison express) glissent. Sur les téléphones et au beamer ; désactivée si le téléphone demande moins d'animations.
* « Voir le plateau en grand » : le plateau en plein écran, avec zoom + / − et défilement ; les pions bougent aussi en direct, et on peut toucher les cases et les pions.

= 1.3.0 =
* Le plateau à l'écran (téléphones et beamer) reprend le dessin du plateau imprimé : mêmes cases (bandeau de couleur et symbole du groupe, nom, logo, prix), mêmes coins, centre « entrepôt vu de dessus » avec le logo, « Apprends en t'amusant » et « Un jeu de Carlos Fontes ».
* Propriétaire : bande à sa couleur au bord extérieur de la case ; hypothèque : hachures. Les dés s'affichent au centre du plateau pendant quelques secondes après un lancer.

= 1.2.0 =
* Pions plus visibles sur le téléphone, avec l'initiale du prénom ; ton pion a un contour jaune, celui du joueur qui joue clignote. Plusieurs pions sur une case se placent côte à côte.
* Toucher un pion montre qui est sur la case : prénom, argent, quarantaine, tour passé.
* Sous le plateau, la liste des pions : prénom et case de chaque joueur (à toucher aussi).

= 1.1.0 =
* Les règles en 6 étapes au départ : affichées sur le téléphone après l'inscription (Précédent / Suivant / Passer), revoir à tout moment ; au beamer, elles défilent toutes seules tant qu'un plateau attend ses joueurs.
* Règles en lien avec le jeu : sous chaque action (« Revoir la règle : Acheter · Les enchères », « Chez un concurrent · Le propriétaire répond »…), dans la question, sur une carte Chance, en touchant une case, dans les onglets Mes titres et Cartes ; le bouton « ? » montre d'abord la règle utile « En ce moment », puis toutes les règles. Au beamer, la règle de la situation s'affiche à côté du plateau agrandi.

= 1.0.0 =
* Première version.
