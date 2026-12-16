=== e-logiPOLY ===
Contributors: logiprof
Requires at least: 6.5
Tested up to: 6.9
Requires PHP: 8.1
Requires Plugins: logipoly
Stable tag: 1.14.1
License: GPLv2 or later

La version entièrement virtuelle de logiPOLY : plateau, dés, pions et argent sur le téléphone, et une vue beamer pour la classe.

== Description ==

e-logiPOLY s'appuie entièrement sur LogiPOLY (1.9.2 ou plus récent) : mêmes parties, mêmes codes et fiches A4, mêmes cartes Question (LogiQ), cartes Chance, titres de propriété et PDF des questions. L'enseignant choisit « e-logiPOLY » à la création d'une partie, dans l'espace enseignant de LogiPOLY.

* Chaque élève joue sur son téléphone : dés, pion, argent, titres, cartes.
* Banque automatique : achats, enchères de 30 s, frais (groupe complet ×2, barème des services), taxes, hypothèques, cessions, faillite.
* Carte Question chez un concurrent ; le propriétaire peut répondre à la place du visiteur pendant 10 s. Réponses libres : les autres joueurs votent.
* Les 61 cartes Chance s'appliquent toutes seules ; les cartes à garder servent au bon moment.
* Battle en duel sur les téléphones.
* Tour passé après 2 minutes sans jouer.
* Vue beamer (/e-logipoly/beamer/) : tous les plateaux en miniature avec le classement, zoom sur un plateau avec la question en cours (sans la réponse), retirer un joueur, passer un tour, terminer la partie.
* Fin de partie : classement par fortune (argent + titres au prix d'achat) et PDF des questions.

== Changelog ==

= 1.14.1 =
* Même menu que LogiPOLY dans l'administration : Mes parties, Nouvelle partie, Parties en ligne, Cartes Chance, Banque de questions, Titres de propriété, Guide de l'enseignant, Réglages. Les pages Cartes, Banque, Titres et Réglages sont celles de LogiPOLY (mêmes données) ; avec LogiPOLY 1.15.1, on reste dans le menu e-logiPOLY après un enregistrement.

= 1.14.0 =
* Nouveau mode « S'entraîner seul » (Mission révision, repris d'alpEDIA 0.10.0), sur l'accueil de l'appli : modules au choix, 15, 25 ou 35 lancers, 3 niveaux (débutant, confirmé, expert : argent de départ et temps par question). Questions à propositions seulement.
* Quatre étapes dans l'ordre (Réception, Stockage, Préparation, Expédition) : acheter des entreprises, atteindre une fortune, répondre juste plusieurs fois d'affilée, compléter un groupe ou atteindre une grande fortune. Bandeau de mission sur le plateau, onglet « Mission » à la place de « Joueurs ».
* Carnet d'erreurs : une question ratée revient 3 à 5 lancers plus tard ; juste, +50 $. Le carnet reste sur le téléphone (« Rejouer avec mes erreurs », bouton pour le vider).
* En solo : le tour passe tout seul ; Battle = défi chrono (3 questions en 45 s) ; pas d'enchères ; sur ses propres titres, la banque verse les frais ; dette permise, sans faillite ; les cartes qui parlent des autres joueurs passent par la banque.
* Bilan : médaille, étapes, résultats par module du plus faible au plus fort, questions ratées avec la réponse, PDF des questions, meilleur résultat par niveau gardé sur le téléphone. Une mission peut être reprise pendant 7 jours ; elle n'apparaît ni dans les parties des enseignants ni dans la salle en ligne.

= 1.13.0 =
Nouveautés reprises d'alpEDIA (0.9.1 à 0.11.7) :
* Question vue par tous : pendant qu'un joueur répond, les autres voient la question et ses propositions et peuvent répondre pour s'entraîner (sans effet sur la partie). Ceux qui n'ont pas encore choisi voient seulement si sa réponse était juste ou fausse, puis la correction après leur choix (ou « Voir la correction sans répondre »). Score d'entraînement de la partie gardé sur le téléphone.
* Nouvelle correction : juste, la question et la bonne réponse ; faux, toutes les propositions, la bonne en vert et la réponse choisie en rouge.
* Calculatrice sur les questions avec des nombres.
* Chez un concurrent : « Tu es chez … ! » pour le visiteur (ce qu'il risque) ; le propriétaire est prévenu dès le lancer, puis a 10 s (au lieu de 5) après l'arrivée du pion pour répondre à sa place. Nouvelle règle : le propriétaire qui se trompe verse au visiteur la moitié des frais (au lieu de 100 $).
* Langue des questions de chaque joueur (français, allemand, italien) : question, propositions et correction dans sa langue, avec les mêmes lettres. Choix dans les règles (?) et la salle d'attente.
* Onglet Journal complet : toutes les opérations de la partie, avec l'heure (300 lignes à la fois).
* Un service libre s'achète aussi avec une question (juste : moitié prix).
* Plateau en grand : plus de boutons + et − ; zoom en pinçant, double-tap, double-clic ou Ctrl + molette.
* Le pion avance case par case avant que la case, la question ou la carte s'affichent ; ce temps est ajouté au chrono.
* Carte Chance qui déplace le pion : la carte s'affiche d'abord, puis le pion avance (« OK, j'avance »).
* Cartes Échange, Rachat et Prise : la carte de titre complète de chaque titre possible, et mes titres à choisir.
* Dés en 3D.
* Plus de joueur ordinateur : un joueur qui quitte une partie en ligne ou ne revient plus (3 min) sort de la partie, ses titres reviennent à la banque.
* Entreprises floutées ou en nom neutre (réglage de LogiPOLY 1.15.0 › Titres de propriété).

= 1.12.2 =
* Partie en ligne : seuls les modules qui ont des questions à propositions (QCM, vrai/faux) sont proposés aux élèves.

= 1.12.1 =
* L'appli n'est plus gardée en cache par les extensions de cache (FlyingPress, WP Rocket…) et se recharge d'elle-même si elle est plus ancienne que l'extension.
* Achat : s'il n'y a aucune question pour les modules de la partie, l'achat se fait au prix plein et le journal le signale (avant, rien ne se passait).

= 1.9.0 =
* Questions de calcul : l'énoncé complet (texte avec les données, tableau, image) partout : question, duel, correction, vue beamer. Un titre comme « M101 - Mathématiques - Ex4 » passe en petit.
* Duel / Battle : la question passe avant la correction de la question précédente ; une question ne se ferme plus en faisant défiler vers le bas (seulement avec ×) ; une réponse part même si une autre action est en cours.
* Annuler : le joueur annule sa dernière action (achat, refus, hypothèque, offre, choix d'une carte, code, fin de tour…) tant que rien d'autre ne s'est passé ; l'enseignant annule la dernière action d'un plateau depuis la vue beamer (aussi un lancer de dés ou une réponse).
* Même nombre de tours pour chacun : compteur de tours par joueur ; « Terminer la partie » (vue beamer, Mes parties, fin du temps, partie en ligne) attend la fin du tour de table. « Terminer tout de suite » reste possible.
* Cartes de titre comme dans LogiPOLY, avec le logo de l'entreprise (Mes titres et achat).
* Plus rapide quand toute la classe joue : l'état n'est plus écrit quand rien ne change, les téléphones lisent un petit fichier de révision (uploads/elogipoly-rev/) quand ils attendent ; écran de chargement immédiat.
* Plus de zoom (pincer ou toucher deux fois).
* Nécessite LogiPOLY 1.11.0.

= 1.8.2 =
* Toutes les fenêtres ont un bouton × toujours visible et une poignée ; comme sur iPhone, tirer la fenêtre vers le bas la referme. Une question refermée se rouvre avec « Ouvrir la question » ; la correction refermée compte comme « J'ai vu ».
* Quitter la partie avec double validation (« Quitter la partie ? » puis « Vraiment quitter ? »), aussi dans les parties de classe : en attente, la place se libère ; en jeu, le joueur est retiré et ses titres retournent à la banque. Bouton aussi dans la salle d'attente.
* Plateau terminé (un seul joueur restant) : classement affiché sur les téléphones au lieu de « Lancer les dés ».
* Salle d'attente en ligne, création de partie et inscription : barre « ← Retour » toujours visible en haut.

= 1.8.1 =
* Règles du début : bouton × à chaque étape de la présentation en 6 étapes (plus seulement « Passer » à la première) et sur la fenêtre « Les règles ». La présentation ne revient pas ensuite ; « Les règles en 6 étapes » permet de la revoir.
* Beamer : bouton « Fermer × » sur les règles qui défilent ; « Afficher les règles » pour les remettre (choix gardé sur cet ordinateur).

= 1.8.0 =
* Fin de tour automatique : une fois la case jouée (question répondue, entreprise achetée ou non, taxe, carte), un décompte de 10 secondes s'affiche sur « Fin de mon tour », puis le tour passe tout seul. Gérer ses titres pendant ce temps relance le décompte ; pas de fin automatique avec une dette à régler.
* Dés plus grands et animés : à chaque lancer, deux grands dés apparaissent sur tous les téléphones ; ils tremblent de gauche à droite en changeant de face (1,4 s), puis s'arrêtent sur le résultat (« Tu fais 7 »). La case d'arrivée et le pion attendent la fin de l'animation. Au beamer, dés plus grands et même animation au centre du plateau.

= 1.7.0 =
* Espace enseignant e-logiPOLY : code court [elogipoly_enseignant] à placer sur une page, et menu « e-logiPOLY » dans l'administration. Mes parties (plateaux avec code, joueurs et état ; Vue beamer, Résultats, Fiches A4, Modifier, Terminer, Supprimer), Nouvelle partie (e-logiPOLY choisi d'avance), Parties en ligne (suivi, modules, PDF, Fermer), Guide. Chaque enseignant voit ses parties ; un administrateur les voit toutes.
* Parties en ligne et contre l'ordinateur : choix des modules à la création (toute la banque, ou sélection par année avec Tronc commun / Orientation, Tout, Aucun). Les modules s'affichent dans la salle d'attente ; les questions ne viennent que de ces modules.
* Correction pour tous : après chaque question, la question, les propositions (bonne réponse en vert, réponse choisie en rouge), la réponse attendue et l'explication s'affichent sur tous les téléphones et au beamer. Le jeu attend 15 s (dés et ordinateurs en pause), ou reprend dès que tous les joueurs ont touché « J'ai vu ».
* Nouvelle règle « La correction » dans l'aide.
* Nécessite LogiPOLY 1.9.2.

= 1.6.0 =
* La banque de questions s'appelle LogiQ (anciennement LogiBanque) dans tous les textes.
* Parties en ligne et Battle : le tirage ne prend que des questions à propositions (QCM, vrai/faux), d'après le type gardé par LogiQ 1.2.0 ; plus d'essais successifs ni de questions annulées.
* Nécessite LogiPOLY 1.9.1.

= 1.5.0 =
* Jeu en ligne : sur /e-logipoly/, « Jouer en ligne » ouvre une salle d'attente avec les parties qui attendent des joueurs, où qu'ils soient. On rejoint une partie d'un toucher, ou on crée la sienne (durée 20, 40 ou 60 minutes, 2 à 6 joueurs, 0 à 5 ordinateurs).
* Contre l'ordinateur : 1 à 5 joueurs ordinateur, niveau facile (environ 40 % de bonnes réponses), moyen (65 %) ou expert (85 %). Ils achètent, misent, répondent et jouent leurs cartes seuls.
* En ligne : pseudo filtré (mots grossiers, numéros, noms complets refusés), aucune messagerie, une partie en ligne à la fois par téléphone, au plus 10 parties ouvertes. Questions à choix seulement (toute la banque LogiQ), corrigées automatiquement.
* Fin automatique au temps choisi, avec classement et PDF des questions. Un joueur absent plus de 3 minutes est remplacé par l'ordinateur ; « Quitter la partie » libère la place ou la laisse à l'ordinateur.
* Page d'administration « e-logiPOLY en ligne » (menu LogiPOLY) : liste des parties en ligne, joueurs, état, et bouton Fermer.
* Les règles s'adaptent au jeu en ligne (réponses, absence, fin, joueurs ordinateur).
* Nécessite LogiPOLY 1.8.1.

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
