/* e-logiPOLY : les règles, en phrases simples. Présentation de départ (6 étapes) et règles selon la situation du jeu. */
(function () {
  'use strict';
  var R = {
    but: ['Le but', 'Achète des entreprises logistiques, encaisse des frais chez tes concurrents et réponds juste aux questions. À la fin, la plus grande fortune gagne : ton argent plus tes titres, comptés à leur prix d’achat.'],
    depart: ['Le départ', 'Chaque joueur commence sur GO avec 1 500 $. On joue dans l’ordre d’inscription. Ton téléphone t’avertit quand c’est ton tour.'],
    tour: ['Ton tour', 'Touche « Lancer les dés » : ton pion avance tout seul du total des deux dés. Fais ce que demande la case, puis touche « Fin de mon tour ». Un double 6 te fait rejouer une fois.'],
    go: ['La case GO', 'Chaque fois que ton pion passe sur GO ou s’y arrête, la banque te verse 200 $.'],
    achat: ['Acheter', 'Une entreprise ou un service sans propriétaire : pour l’acheter, tu réponds à une question. Juste : tu paies la moitié du prix ; faux : le prix plein. Si tu n’achètes pas, le titre est mis aux enchères (sans question).'],
    enchere: ['Les enchères', 'Elles durent 30 secondes. Chaque offre doit être plus haute que la précédente, sans dépasser ton argent. Le meilleur enchérisseur paie son offre à la banque et reçoit le titre. Sans offre, le titre reste à la banque.'],
    loyer: ['Chez un concurrent', 'Sur l’entreprise d’un concurrent, tu tires une Carte Question. Réponse juste : tu ne paies rien. Réponse fausse : tu paies au propriétaire les frais logistiques de son titre.'],
    proprio: ['Le propriétaire répond', 'Quand ton pion arrive chez lui, le propriétaire est prévenu. Pendant 10 secondes avant la question, il peut toucher « Je réponds à sa place ». S’il répond juste, le visiteur lui paie ses frais. S’il se trompe, il verse au visiteur la moitié de ces frais.'],
    reponse: ['Répondre', 'Propositions affichées : touche ta réponse, l’appli corrige tout de suite. Sans propositions : réponds à voix haute, puis touche « J’ai répondu » ; les autres joueurs votent. Chrono écoulé sans réponse : faux.'],
    correction: ['La correction', 'Après chaque question, la correction s’affiche sur tous les téléphones et au beamer. Juste : la question et la bonne réponse. Faux : toutes les propositions, la bonne en vert et la réponse choisie en rouge. Le jeu reprend après 15 s, ou dès que tout le monde a touché « J’ai vu ».'],
    entrainement: ['T’entraîner', 'Quand un autre joueur répond, tu vois aussi la question et ses propositions : choisis ta réponse pour t’entraîner. Ça ne compte pas dans la partie. Tu vois ensuite si tu avais juste, et ton score d’entraînement de la partie.'],
    vote: ['Le vote', 'Regarde la réponse attendue et dis si la réponse donnée à voix haute était juste. La majorité décide. En cas d’égalité ou sans vote, la réponse compte comme juste.'],
    service: ['Les services', 'Port maritime, Dédouanement, Terminal conteneurs, Centre courrier et Transbordement : libres, ils s’achètent avec une question, comme une entreprise. Chez un concurrent, ils se paient sans question : 50 $ si le propriétaire en a 1, puis 100, 150, 200 et 250 $ s’il en a 2, 3, 4 ou 5.'],
    groupe: ['Le groupe complet', 'Un joueur qui possède toutes les entreprises d’une même couleur encaisse le double des frais sur chacune d’elles.'],
    chance: ['Les cartes Chance', 'Sur une case Chance, une carte est tirée. Son effet s’applique tout seul : argent, déplacement, question ou choix d’un joueur. Une carte « à garder » va dans l’onglet Cartes.'],
    choix: ['Faire un choix', 'Certaines cartes te demandent de choisir un joueur, une case ou un titre. Tu as 60 secondes ; ensuite, l’appli choisit au hasard.'],
    codes: ['Les cartes à garder', 'Elles servent plus tard. Certaines s’activent avec un bouton au bon moment : à l’achat, avant ou pendant une question, en quarantaine. D’autres s’utilisent toutes seules quand la situation arrive : assurance, exonération, contrat longue durée, expert reconnu, seconde chance.'],
    battle: ['La Battle', 'Un duel : les deux joueurs reçoivent la même question, le premier qui répond juste reçoit la mise de l’autre. Si personne ne trouve, chacun verse 100 $ à la banque. Sur la Battle de 100 $, tu défies le joueur avant toi ; sur les autres, tu choisis ton adversaire.'],
    quarantaine: ['La Zone quarantaine', 'À ton tour, réponds à une question. Juste : tu sors et tu lances les dés. Faux : tu restes. Après le 2e échec, tu peux payer 200 $ pour sortir. Au bout de 3 tours, tu sors de toute façon.'],
    stockage: ['Le Stockage temporaire', 'Tu passes ton prochain tour.'],
    express: ['La Livraison express', 'Ton pion avance jusqu’à GO, sans toucher les 200 $.'],
    taxe: ['Les taxes', 'Tu paies à la banque le montant de la case : Écotaxe 50 $, Taxe RPLP 150 $, Taxe de transit 50 $.'],
    hypotheque: ['L’hypothèque', 'Hypothèque une entreprise : la banque te verse sa valeur hypothécaire, mais elle ne rapporte plus de frais. Pour lever l’hypothèque, tu paies sa valeur plus 50 $. Les services ne s’hypothèquent pas.'],
    offre: ['Vendre ou acheter un titre', 'Tu peux proposer un de tes titres à un autre joueur, ou demander à acheter le titre d’un autre joueur (onglet Joueurs), au prix que tu choisis. Celui qui reçoit l’offre accepte, refuse ou fait une contre-offre.'],
    dette: ['Les dettes', 'Si ton argent passe sous 0, tu dois rembourser avant de jouer : hypothèque des entreprises ou vends des titres. Si c’est impossible, déclare faillite : tes titres reviennent à la banque et tu quittes la partie.'],
    inactif: ['Joueur absent', 'Après 2 minutes sans action, le tour passe au joueur suivant.'],
    fin: ['La fin de la partie', 'L’enseignant termine la partie. Le classement compte la fortune : argent plus titres au prix d’achat. Chacun peut télécharger le PDF des questions de la partie.']
  };

  /** Présentation de départ : 6 étapes. */
  var INTRO = [
    { titre: 'Le but du jeu', ic: 'go', keys: ['but', 'depart'] },
    { titre: 'Ton tour', ic: 'des', keys: ['tour', 'go'] },
    { titre: 'Acheter', ic: 'titre', keys: ['achat', 'enchere'] },
    { titre: 'Chez un concurrent', ic: 'question', keys: ['loyer', 'proprio', 'reponse'] },
    { titre: 'Les cases spéciales', ic: 'chance', lines: [['Chance', 'Une carte s’applique toute seule ; certaines sont à garder.'], ['Battle', 'Un duel sur la même question.'], ['Zone quarantaine', 'Une question à chaque tour pour sortir.'], ['Stockage temporaire', 'Tu passes ton prochain tour.'], ['Livraison express', 'Retour à GO, sans les 200 $.'], ['Taxes', 'Tu paies le montant de la case.']] },
    { titre: 'L’argent et la fin', ic: 'argent', keys: ['groupe', 'hypotheque', 'dette', 'fin'] }
  ];

  /**
   * Règles utiles maintenant, d'après l'état du plateau. me = id du joueur (0 : beamer).
   */
  function forState(st, me, cases) {
    var p = st.p, pl = null, k = [];
    (st.joueurs || []).forEach(function (j) { if (j.id === me) pl = j; });
    if (st.statut === 'attente') return st.online ? ['but', 'fin', 'inactif'] : ['but', 'depart', 'tour'];
    if (st.solo && !p && st.phase === 'lancer') return ['mission', 'carnet'];
    if (p) {
      if (p.type === 'achat') return ['achat', 'enchere'];
      if (p.type === 'enchere') return ['enchere'];
      if (p.type === 'proprio') return ['proprio', 'loyer'];
      if (p.type === 'choix') return p.e && p.e.k === 'battle' ? ['battle'] : ['choix', 'chance'];
      if (p.type === 'question') {
        var c = (p.ctx || {}).k;
        if (c === 'loyer') k = ['loyer', 'proprio'];
        else if (c === 'quarantaine') k = ['quarantaine'];
        else if (c === 'duel') k = ['battle'];
        else if (c === 'achat') k = ['achat'];
        else k = ['chance'];
        k.push(p.phase === 'vote' ? 'vote' : 'reponse');
        if (p.phase !== 'vote' && p.qui !== me && !(p.duel || []).length && p.qcm) k.push('entrainement');
        return k;
      }
    }
    if (pl && pl.argent < 0) return ['dette', 'hypotheque'];
    var cur = null;
    (st.joueurs || []).forEach(function (j) { if (j.id === st.tour) cur = j; });
    if (pl && pl.qin && st.tour === me && st.phase === 'lancer') return ['quarantaine'];
    if (st.phase === 'lancer') return ['tour', 'go'];
    var cs = cur && cases ? cases[cur.pos] : null;
    if (cs) {
      if (cs.type === 'titre') k = [cs.kind === 'service' ? 'service' : 'groupe', 'hypotheque'];
      else if (R[cs.type]) k = [cs.type];
    }
    k.push('inactif');
    return k;
  }

  /** Règle d'une case du plateau. */
  function forCase(c) {
    if (!c) return [];
    if (c.type === 'titre') return c.kind === 'service' ? ['achat', 'service'] : ['achat', 'loyer', 'groupe'];
    return R[c.type] ? [c.type] : [];
  }

  /** Partie en ligne : quelques règles changent. */
  var BASE = {}, ONLINE = {
    reponse: ['Répondre', 'En ligne, chaque question a des propositions : touche ta réponse, l’appli corrige tout de suite. Chrono écoulé sans réponse : faux.'],
    inactif: ['Joueur absent', 'Après 2 minutes sans action, le tour passe au joueur suivant. Après 3 minutes sans connexion, tu sors de la partie : tes titres reviennent à la banque.'],
    fin: ['La fin de la partie', 'La partie s’arrête toute seule à la fin du temps choisi (20, 40 ou 60 minutes). Le classement compte la fortune : argent plus titres au prix d’achat. Chacun peut télécharger le PDF des questions.'],
    ordi: ['Joueur qui part', 'Si un joueur quitte la partie ou n’est plus connecté depuis 3 minutes, il sort de la partie : ses titres reviennent à la banque. S’il ne reste qu’un joueur, la partie se termine.']
  };
  /** 1.14.0 (alpEDIA 0.10.0) · Mission « S'entraîner seul » : les règles qui changent quand on joue seul. */
  var SBASE = {}, SOLO = {
    mission: ['La mission', 'Tu joues seul : 4 étapes à réussir dans l’ordre (Réception, Stockage, Préparation, Expédition) avant le dernier lancer. Ton tour passe tout seul après chaque case.'],
    carnet: ['Le carnet d’erreurs', 'Une question ratée revient 3 à 5 lancers plus tard, avant de lancer les dés. Juste : +50 $ et elle quitte le carnet. Le carnet reste sur ton téléphone pour la prochaine mission.'],
    achat: ['Acheter', 'Une entreprise ou un service libre : réponds à une question pour l’acheter. Juste : moitié prix ; faux : prix plein. Sans achat, le titre reste libre (pas d’enchères).'],
    battle: ['Le défi chrono', 'Sur une case Battle, tu paies la mise, puis 3 questions en 45 secondes : 3 justes, tu gagnes le double de la mise ; 2 justes, la mise t’est rendue.'],
    dette: ['La dette', 'Tu peux continuer à jouer avec une dette, sans faillite. Hypothèque des entreprises pour te renflouer : pas de médaille d’or avec une dette à la fin.'],
    loyer: ['Tes titres', 'Sur une entreprise ou un service à toi, la banque te verse les frais, comme un client qui passe. Les cartes qui parlent des autres joueurs passent par la banque.']
  };
  function setSolo(on) {
    Object.keys(SOLO).forEach(function (k) {
      if (!(k in SBASE)) SBASE[k] = R[k] || null;
      if (on) R[k] = SOLO[k];
      else if (SBASE[k]) R[k] = SBASE[k];
      else delete R[k];
    });
  }
  function setOnline(on) {
    Object.keys(ONLINE).forEach(function (k) {
      if (!(k in BASE)) BASE[k] = R[k] || null;
      if (on) R[k] = ONLINE[k];
      else if (BASE[k]) R[k] = BASE[k];
      else delete R[k];
    });
  }

  window.ELPRules = { R: R, INTRO: INTRO, forState: forState, forCase: forCase, setOnline: setOnline, setSolo: setSolo };
})();
