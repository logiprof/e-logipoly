# e-logiPOLY

La version entièrement virtuelle de **logiPOLY** pour les logisticiens et logisticiennes CFC : le plateau, les dés, les pions et l'argent passent sur le téléphone des élèves, et l'enseignant projette les plateaux au beamer.

Extension WordPress **totalement dépendante de [LogiPOLY](https://github.com/logiprof/LogiPoly)** (1.9.2 ou plus récent) : parties, codes et fiches A4, cartes Question (LogiQ), cartes Chance, titres et PDF des questions viennent de LogiPOLY. e-logiPOLY ajoute le plateau, la banque automatique, les règles appliquées par l'appli et la vue beamer.

- Appli des élèves : `/e-logipoly/` (les QR codes des fiches y mènent tout seuls).
- Jeu en ligne : sur `/e-logipoly/`, « Jouer en ligne » (salle d'attente, parties ouvertes à tous avec un pseudo) ou « Jouer contre l'ordinateur » (3 niveaux). Questions à choix seulement, fin au temps choisi. Suivi et fermeture : menu LogiPOLY › e-logiPOLY en ligne.
- Espace enseignant : code court `[elogipoly_enseignant]` ou menu e-logiPOLY (parties de classe, parties en ligne, guide).
- Correction de chaque question sur tous les téléphones et au beamer (pause de 15 s ou « J'ai vu »).
- Vue beamer de l'enseignant : bouton « Vue beamer e-logiPOLY » dans la partie (espace enseignant de LogiPOLY).

Chaque envoi sur `main` avec une nouvelle version dans `e-logipoly.php` publie une release (`e-logipoly.zip`) ; les sites se mettent à jour tout seuls.
