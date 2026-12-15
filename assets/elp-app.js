/* e-logiPOLY · appli du téléphone */
(function () {
  'use strict';
  var C = window.ELP_CFG || {}, B = window.ELPBoard, esc = B.esc;
  var root = document.getElementById('elp');
  var S = {};            // session : code, jeton
  var D = null;          // dernier état
  var cases = null;      // cases du plateau
  var tab = 'plateau';
  var offset = 0;        // horloge serveur - horloge locale
  var sig = '', boardSig = '';
  var seenEvt = -1, evtShown = null, sel = {}, pollT = null, busy = false, sheet = null;
  var RU = window.ELPRules, ruleOpen = {};

  /** Encadré « Revoir la règle » (repliable ; reste ouvert d'un rafraîchissement à l'autre). */
  function ruleBox(keys, label) {
    keys = (keys || []).filter(function (k) { return RU.R[k]; });
    if (!keys.length) return '';
    var id = keys.join(',');
    return '<details class="rule" data-rk="' + id + '"' + (ruleOpen[id] ? ' open' : '') + '><summary>' + (label || 'Revoir la règle') + ' : ' + keys.map(function (k) { return esc(RU.R[k][0]); }).join(' · ') + '</summary>' +
      keys.map(function (k) { return '<p><b>' + esc(RU.R[k][0]) + '.</b> ' + esc(RU.R[k][1]) + '</p>'; }).join('') + '</details>';
  }
  document.addEventListener('toggle', function (e) { var d = e.target; if (d.matches && d.matches('details.rule')) ruleOpen[d.getAttribute('data-rk')] = d.open; }, true);

  function introKey() { return 'elp_intro_' + (S.jeton || '').slice(0, 12); }
  function introSheet(i) {
    var L = RU.INTRO, st = L[i], h = '<button type="button" class="sx" data-close data-introdone="1" aria-label="Fermer les règles">×</button><p class="muted" style="margin:0 0 4px">Les règles · étape ' + (i + 1) + ' sur ' + L.length + '</p><h2>' + esc(st.titre) + '</h2>';
    if (st.lines) h += '<ul class="intro-list">' + st.lines.map(function (l) { return '<li><b>' + esc(l[0]) + '</b> : ' + esc(l[1]) + '</li>'; }).join('') + '</ul>';
    else h += st.keys.map(function (k) { return '<p class="intro-p">' + (st.keys.length > 1 ? '<b>' + esc(RU.R[k][0]) + '.</b> ' : '') + esc(RU.R[k][1]) + '</p>'; }).join('');
    h += '<div class="dots" aria-hidden="true">' + L.map(function (x, k) { return '<i' + (k === i ? ' class="on"' : '') + '></i>'; }).join('') + '</div>';
    h += '<div class="row">' + (i > 0 ? '<button class="btn" data-intro="' + (i - 1) + '">Précédent</button>' : '<button class="btn" data-close data-introdone="1">Passer</button>') +
      (i < L.length - 1 ? '<button class="btn y" data-intro="' + (i + 1) + '">Suivant</button>' : '<button class="btn y" data-close data-introdone="1">C’est parti !</button>') + '</div>';
    openSheet(h, 'intro');
    sheet.setAttribute('data-k', 'intro');
  }

  try { S = JSON.parse(localStorage.getItem('elp_session') || '{}') || {}; } catch (e) { S = {}; }
  function save() { try { localStorage.setItem('elp_session', JSON.stringify(S)); } catch (e) {} }
  var DEV = '';
  try { DEV = localStorage.getItem('elp_dev') || ''; if (!DEV) { DEV = Array.from(crypto.getRandomValues(new Uint8Array(16))).map(function (b) { return ('0' + b.toString(16)).slice(-2); }).join(''); localStorage.setItem('elp_dev', DEV); } } catch (e) { DEV = String(Math.random()).slice(2) + String(Date.now()); }
  var NIV = { facile: 'Facile', moyen: 'Moyen', expert: 'Expert' };

  function api(path, body) {
    return fetch(C.rest + '/' + path, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body || {}), credentials: 'omit' })
      .then(function (r) { return r.json().then(function (j) { if (!r.ok) { var e = new Error(j.message || 'Erreur'); e.status = r.status; throw e; } return j; }); });
  }
  function now() { return Date.now() / 1000 + offset; }
  function me() { return D && D.moi ? D.moi.id : 0; }
  function P(id) { return (D.joueurs || []).filter(function (j) { return j.id === id; })[0] || { prenom: '?', couleur: '#8A8F98' }; }
  function nm(id) { return esc(P(id).prenom); }
  function caseOf(i) { return cases ? cases[i] : null; }
  function toast(t) {
    var el = document.createElement('div'); el.className = 'toast'; el.setAttribute('role', 'status'); el.textContent = t;
    document.body.appendChild(el); setTimeout(function () { el.remove(); }, 3200);
  }

  /* ---------------- Connexion ---------------- */

  function viewJoin(err) {
    stopPoll();
    root.innerHTML = '<div class="join"><img class="logo" src="' + esc(C.logo) + '" alt="logiPOLY"><h1 style="text-align:center;font-size:22px">e-logi<span style="font-weight:800">POLY</span></h1>' +
      '<p class="muted" style="text-align:center;margin:0">Le plateau virtuel : dés, pions, cartes et argent sur ton téléphone.</p>' +
      '<form id="f-join" class="card" style="display:flex;flex-direction:column;gap:10px"><label for="code"><b>Code du plateau</b> <span class="muted">(4 lettres, sur la fiche)</span></label>' +
      '<input id="code" maxlength="4" autocomplete="off" autocapitalize="characters" value="' + esc(S.code || C.code || '') + '" style="text-transform:uppercase;font-family:var(--disp);font-size:24px;letter-spacing:.2em;text-align:center">' +
      (err ? '<p class="err" role="alert">' + esc(err) + '</p>' : '') + '<button class="btn y w">Rejoindre</button></form>' +
      '<div class="card" style="display:flex;flex-direction:column;gap:10px"><b>Pas de code ?</b><p class="muted" style="margin:0">Joue en ligne avec des joueurs d’ailleurs. Questions de la banque, avec propositions de réponse.</p>' +
      '<button type="button" class="btn q w" data-go="salle">Jouer en ligne</button></div></div>';
  }

  /* ---------------- En ligne : salle d'attente, créer une partie ---------------- */

  var salleT = null, salleData = null;
  function viewSalle(err) {
    stopPoll();
    clearTimeout(salleT);
    api('salle', { dev: DEV }).then(function (d) {
      salleData = Object.assign({}, d, { catalogue: (salleData || {}).catalogue });
      var h = '<div class="backbar"><button class="btn sm" data-go="home0">← Accueil</button></div>' + '<div class="join"><img class="logo" src="' + esc(C.logo) + '" alt="logiPOLY"><h1 style="text-align:center;font-size:22px">Jouer en ligne</h1>' +
        '<p class="muted" style="text-align:center;margin:0">Rejoins une partie qui attend des joueurs, ou crée la tienne. Pas de messagerie : seulement le jeu.</p>';
      if (err) h += '<p class="err" role="alert">' + esc(err) + '</p>';
      if (d.moi && S.jeton) h += '<button class="btn y w" data-go="reprendre">Reprendre ma partie</button>';
      h += '<h2 style="font-size:17px;margin-top:8px">Parties en attente</h2>';
      if (!d.attente.length) h += '<p class="card">Aucune partie n’attend de joueurs pour l’instant. Crée la tienne : d’autres joueurs pourront la rejoindre.</p>';
      h += '<div class="list">' + d.attente.map(function (g) {
        var hum = g.joueurs.filter(function (j) { return !j.bot; }).length, bots = g.joueurs.length - hum;
        return '<div class="card"><div style="display:flex;justify-content:space-between;gap:8px;align-items:center"><h3 style="font-size:16px">' + esc(g.nom) + '</h3><span class="pill">' + g.joueurs.length + ' / ' + g.places + '</span></div>' +
          '<p class="muted" style="margin:6px 0">' + g.duree + ' min' + (bots ? ' · ' + bots + ' ordinateur' + (bots > 1 ? 's' : '') + ' (' + NIV[g.niveau] + ')' : '') + '<br>Modules : ' + esc(g.modules || 'Toute la banque') + '</p>' +
          '<div class="legend" style="margin:0 0 10px">' + g.joueurs.map(function (j) { return '<span class="pill" style="background:#fff;box-shadow:0 0 0 1px var(--ligne)"><span class="dot" style="background:' + j.couleur + '"></span> ' + esc(j.pseudo) + (j.bot ? ' · ordi' : '') + '</span>'; }).join('') + '</div>' +
          '<button class="btn y w" data-joincode="' + esc(g.code) + '">Rejoindre</button></div>';
      }).join('') + '</div>';
      h += '<p class="muted" style="text-align:center">' + d.en_cours + ' partie' + (d.en_cours > 1 ? 's' : '') + ' en cours · ' + (d.attente.length + d.en_cours) + ' / ' + d.max + ' parties ouvertes</p>';
      h += '<button class="btn q w" data-go="creer">Créer une partie</button><button class="btn w" data-go="join">J’ai un code de classe</button></div>';
      root.innerHTML = h;
      salleT = setTimeout(function () { if (root.querySelector('[data-joincode], [data-go="creer"]') && !root.querySelector('form')) viewSalle(); }, 4000);
    }).catch(function (e) { viewJoin(e.message); });
  }

  var lastCreer = {};
  function viewCreer(solo, err) {
    clearTimeout(salleT);
    var L = err ? lastCreer : {};
    function sel(v, def) { return (L[v] !== undefined ? L[v] : def); }
    var cols = (salleData && salleData.couleurs) || [];
    var h = '<div class="backbar"><button class="btn sm" data-go="salle">← Retour</button></div>' + '<div class="join"><img class="logo" src="' + esc(C.logo) + '" alt="logiPOLY"><h1 style="text-align:center;font-size:22px">' + (solo ? 'Contre l’ordinateur' : 'Créer une partie en ligne') + '</h1>' +
      '<form id="f-creer" class="card" style="display:flex;flex-direction:column;gap:12px" data-solo="' + (solo ? 1 : 0) + '">' +
      '<label for="pseudo"><b>Ton pseudo</b> <span class="muted">(2 à 16 caractères, pas ton nom complet)</span></label><input id="pseudo" maxlength="16" autocomplete="nickname" value="' + esc(S.pseudo || '') + '">' +
      '<fieldset style="border:0;padding:0;margin:0"><legend><b>La couleur de ton pion</b></legend><div class="colors">' + cols.map(function (c, k) { return '<label><input type="radio" name="couleur" value="' + c.key + '"' + ((L.couleur ? L.couleur === c.key : k === 0) ? ' checked' : '') + '><span class="dot" style="background:' + c.hex + '"></span>' + esc(c.label) + '</label>'; }).join('') + '</div></fieldset>' +
      '<label for="duree"><b>Durée de la partie</b></label><select id="duree">' + [20, 40, 60].map(function (n) { return '<option value="' + n + '"' + (n === +sel('duree', 40) ? ' selected' : '') + '>' + n + ' minutes</option>'; }).join('') + '</select>';
    if (!solo) h += '<label for="places"><b>Nombre de joueurs</b> <span class="muted">(toi compris)</span></label><select id="places">' + [2, 3, 4, 5, 6].map(function (n) { return '<option value="' + n + '"' + (n === +sel('places', 4) ? ' selected' : '') + '>' + n + ' joueurs</option>'; }).join('') + '</select>';
    // 1.12.0 : plus de mode « contre l'ordinateur » ni de joueurs ordinateur à la création (demande de Carlos).
    h += '<input type="hidden" id="ordis" value="0"><input type="hidden" id="niveau" value="moyen">' +
      modPicker(L.modules) +
      (solo ? '' : '<p class="muted" style="margin:0">La partie commence quand elle est complète, ou quand un joueur touche « Commencer ».</p>') +
      (err ? '<p class="err" role="alert">' + esc(err) + '</p>' : '') + '<button class="btn y w">' + (solo ? 'Commencer' : 'Créer la partie') + '</button></form><button class="btn" data-go="salle">Retour</button></div>';
    root.innerHTML = h;
    modCount();
  }

  /* Choix des modules : toute la banque, ou une sélection par année (tronc commun, orientation). */
  var YEARS = { '1': '1re année', '2': '2e année', '3': '3e année', x: 'Autres modules' };
  function oriLabel(o) { return o === 'tc' ? 'Tronc commun' : (o ? 'Orientation ' + o.replace(/-/g, ' ') : 'Autres'); }
  function modPicker(chosen) {
    var cat = (salleData && salleData.catalogue) || [], all = !chosen || !chosen.length;
    if (!cat.length) return '';
    var h = '<fieldset class="mods"><legend><b>Modules des questions</b></legend>' +
      '<label class="mradio"><input type="radio" name="mtous" value="1"' + (all ? ' checked' : '') + '> Toute la banque (' + cat.length + ' modules)</label>' +
      '<label class="mradio"><input type="radio" name="mtous" value="0"' + (all ? '' : ' checked') + '> Choisir les modules</label><div id="mpick"' + (all ? ' hidden' : '') + '>';
    ['1', '2', '3', 'x'].forEach(function (y, k) {
      var list = cat.filter(function (m) { return m.annee === y; });
      if (!list.length) return;
      var oris = list.map(function (m) { return m.ori; }).filter(function (o, i, a) { return o && a.indexOf(o) === i; });
      h += '<details class="myear"' + (k === 0 || (!all && list.some(function (m) { return chosen.indexOf(m.code) >= 0; })) ? ' open' : '') + '><summary><b>' + YEARS[y] + '</b> <span class="muted" data-ycount="' + y + '"></span></summary><div class="mquick">' +
        oris.map(function (o) { return '<button type="button" class="btn sm" data-msel="' + y + '|' + o + '">' + esc(oriLabel(o)) + '</button>'; }).join('') +
        '<button type="button" class="btn sm" data-msel="' + y + '|*">Tout</button><button type="button" class="btn sm" data-msel="' + y + '|-">Aucun</button></div><div class="mgrid">' +
        list.map(function (m) { return '<label><input type="checkbox" name="mod" value="' + esc(m.code) + '" data-y="' + y + '" data-o="' + esc(m.ori) + '"' + (!all && chosen.indexOf(m.code) >= 0 ? ' checked' : '') + '><span><b>' + esc(m.code) + '</b> ' + esc(m.titre) + '</span></label>'; }).join('') + '</div></details>';
    });
    return h + '<p class="muted" id="mcount" style="margin:6px 0 0"></p></div></fieldset>';
  }
  function modCount() {
    var el = document.getElementById('mcount'); if (!el) return;
    var n = document.querySelectorAll('input[name="mod"]:checked').length;
    el.textContent = n ? n + ' module' + (n > 1 ? 's' : '') + ' choisi' + (n > 1 ? 's' : '') + '.' : 'Aucun module choisi.';
    document.querySelectorAll('[data-ycount]').forEach(function (sp) { var y = sp.getAttribute('data-ycount'), k = document.querySelectorAll('input[name="mod"][data-y="' + y + '"]:checked').length; sp.textContent = k ? '· ' + k : ''; });
  }
  document.addEventListener('change', function (e) {
    if (e.target.name === 'mtous') { var pk = document.getElementById('mpick'); if (pk) pk.hidden = e.target.value === '1'; modCount(); }
    if (e.target.name === 'mod') modCount();
  });
  function withCatalogue(cb) {
    if (salleData && salleData.catalogue) { cb(); return; }
    api('salle', { dev: DEV, catalogue: 1 }).then(function (d) { salleData = d; cb(); }).catch(function (er) { toast(er.message); });
  }

  /** Quitter la partie, en deux temps : explication, puis confirmation. */
  function quitOnline(step) {
    var jeu = D && D.statut === 'jeu';
    var why = D && D.online ? (jeu ? 'L’ordinateur jouera à ta place jusqu’à la fin.' : 'Ta place se libère pour un autre joueur.') : (jeu ? 'Tu es retiré du plateau : tes titres retournent à la banque et tu ne pourras plus rejouer dans cette partie.' : 'Ta place se libère sur ce plateau.');
    if (!step) {
      openSheet('<h2>Quitter la partie ?</h2><p>' + why + '</p><button class="btn ko w" data-go="quitter2">Quitter</button><button class="btn w" style="margin-top:8px" data-close>Annuler</button>');
      return;
    }
    if (step === 2) {
      openSheet('<h2>Vraiment quitter ?</h2><p>Cette action ne peut pas être annulée.</p><button class="btn ko w" data-go="quitter3">Oui, je quitte la partie</button><button class="btn w" style="margin-top:8px" data-close>Non, je reste</button>');
      return;
    }
    closeSheet();
    var online = D && D.online;
    api('quitter', { jeton: S.jeton, dev: DEV }).catch(function () {}).then(function () { stopPoll(); S = {}; save(); D = null; cases = null; if (online) viewSalle(); else viewJoin(); });
  }

  function join(code) {
    code = String(code || '').toUpperCase().replace(/[^A-Z]/g, '');
    api('join', { code: code }).then(function (j) { S = { code: code }; save(); viewRegister(j); })
      .catch(function (e) { viewJoin(e.message); });
  }

  function viewRegister(j, err) {
    var taken = {}; (j.joueurs || []).forEach(function (p) { taken[p.couleur] = 1; });
    var h = '<div class="backbar"><button class="btn sm" data-go="join">← Changer de code</button></div>' + '<div class="join"><img class="logo" src="' + esc(C.logo) + '" alt="logiPOLY">' +
      '<div class="card"><h2 style="font-size:18px">' + esc(j.partie.nom) + ' · plateau ' + j.partie.plateau + '</h2>' +
      (j.commence ? '<p class="muted">La partie a déjà commencé : un nouveau joueur part de GO avec 1 500 $.</p>' : '') + '</div>';
    if ((j.joueurs || []).length) {
      h += '<div class="card"><p style="margin:0 0 8px"><b>Tu as changé de téléphone ?</b> Touche ton prénom pour reprendre ta place.</p><div class="row">' +
        j.joueurs.map(function (p) { return '<button class="btn sm" data-reclaim="' + p.id + '"' + (p.elim ? ' disabled' : '') + '>' + esc(p.prenom) + '</button>'; }).join('') + '</div></div>';
    }
    if ((j.joueurs || []).length < j.max) {
      h += '<form id="f-reg" class="card" style="display:flex;flex-direction:column;gap:12px"><label for="prenom"><b>' + (j.online ? 'Ton pseudo</b> <span class="muted">(2 à 16 caractères, pas ton nom complet)</span>' : 'Ton prénom</b>') + '</label><input id="prenom" maxlength="' + (j.online ? 16 : 30) + '" autocomplete="' + (j.online ? 'nickname' : 'given-name') + '">' +
        '<fieldset style="border:0;padding:0;margin:0"><legend><b>La couleur de ton pion</b></legend><div class="colors">' +
        j.couleurs.map(function (c, k) { return '<label class="' + (taken[c.key] ? 'taken' : '') + '"><input type="radio" name="couleur" value="' + c.key + '"' + (taken[c.key] ? ' disabled' : '') + '><span class="dot" style="background:' + c.hex + '"></span>' + esc(c.label) + '</label>'; }).join('') +
        '</div></fieldset>' + (err ? '<p class="err" role="alert">' + esc(err) + '</p>' : '') + '<button class="btn y w">Je joue</button></form>';
    } else {
      h += '<p class="err">Ce plateau a déjà 6 joueurs.</p>';
    }
    root.innerHTML = h + '<button class="btn" data-go="join">Changer de code</button></div>';
    root._join = j;
  }

  /* ---------------- Boucle ---------------- */

  function stopPoll() { if (pollT) clearTimeout(pollT); pollT = null; }
  /*
   * 1.9.0 : quand on attend seulement l'action d'un joueur, on lit le petit fichier de révision du plateau
   * (fichier statique, sans démarrer WordPress) et on ne demande l'état complet que s'il a changé.
   * Pendant une question, une enchère, une correction, un décompte, ou avec l'ordinateur : état toutes les 2 s.
   */
  var revLast = '', revFail = 0, lastFull = 0;
  function busyTimers(d) {
    return !d || d.statut !== 'jeu' || d.p || d.online || (d.bots || []).length || (d.fin_auto && d.fin_auto > now() - 5) || (d.corr && d.corr.fin > now() - 2) || (d.actif && now() - d.actif > 100);
  }
  function revWait() {
    if (!D || !D.rev || revFail > 3 || busyTimers(D) || Date.now() - lastFull > 15000) { poll(); return; }
    fetch(D.rev + '?t=' + Date.now(), { cache: 'no-store', credentials: 'omit' }).then(function (r) { if (!r.ok) throw new Error('rev'); return r.text(); })
      .then(function (t) { revFail = 0; if (t !== revLast) { revLast = t; poll(); } else pollT = setTimeout(revWait, document.hidden ? 5000 : 1500); })
      .catch(function () { revFail++; poll(); });
  }
  function poll(force) {
    stopPoll();
    if (!S.jeton) return;
    lastFull = Date.now();
    api('state', { jeton: S.jeton, full: cases ? 0 : 1 }).then(function (d) {
      handle(d, force);
      pollT = setTimeout(busyTimers(d) || !d.rev ? poll : revWait, document.hidden ? 6000 : (busyTimers(d) ? 2000 : 1500));
    }).catch(function (e) {
      if (e.status === 401 || e.status === 410 || e.status === 404) { var c = S.code; S = { code: c }; save(); viewJoin(e.message); return; }
      pollT = setTimeout(poll, 4000);
    });
  }

  // Appli plus ancienne que l'extension (page gardée en cache) : on recharge une fois, adresse neuve.
  function staleCheck(d) {
    if (!d || !d.v || !C.v || d.v === C.v) return false;
    var k = 'elp_reload_' + d.v;
    try { if (sessionStorage.getItem(k)) return false; sessionStorage.setItem(k, '1'); } catch (e) { return false; }
    var u = new URL(location.href); u.searchParams.set('v', d.v); location.replace(u.toString());
    return true;
  }
  function handle(d, force) {
    if (staleCheck(d)) return;
    if (d.cases) cases = d.cases;
    if (d.fin) { stopPoll(); viewEnd(d); return; }
    offset = d.now - Date.now() / 1000;
    var prevTour = D ? D.tour : 0;
    D = d;
    var s = JSON.stringify([d.statut, d.tour, d.phase, d.fin_auto, d.des, d.joueurs, d.props, d.p, d.dernier, d.corr ? [d.corr.n, d.corr.fin > now(), (d.corr.vus || []).length] : 0, d.offres, d.moi, d.effets, d.log && d.log[0], d.annuler, d.fin_tour, d.manche]);
    if (s !== sig || force) { sig = s; render(); }
    if (d.statut === 'jeu' && d.tour === me() && prevTour !== me() && prevTour) {
      toast('C’est à toi de jouer !');
      if (navigator.vibrate) navigator.vibrate([120, 80, 120]);
    }
    document.title = (d.statut === 'jeu' && d.tour === me() ? '● À toi · ' : '') + 'e-logiPOLY';
  }

  function act(op, a) {
    if (busy && op !== 'choisir') return;
    busy = true;
    if (op === 'lancer') { ensureFx(); B.preRoll(fxEl, 'Tu lances les dés…'); } // les dés roulent dès le toucher
    api('act', { jeton: S.jeton, op: op, a: a || {} }).then(function (d) { busy = false; d.now = d.now || D.now; handle(d, true); })
      .catch(function (e) { busy = false; if (op === 'lancer') B.stopPre(fxEl); toast(e.message); });
  }

  /* ---------------- Rendu ---------------- */

  function render() {
    if (RU.setOnline) RU.setOnline(!!(D && D.online));
    if (!D) return;
    var keep = {};
    root.querySelectorAll('[data-keep]').forEach(function (el) { keep[el.getAttribute('data-keep')] = el.value; });
    var my = P(me());
    var h = '<header class="top"><img src="' + esc(C.icone) + '" alt="" style="height:30px"><div class="who"><span class="dot" style="background:' + my.couleur + '"></span> ' + esc(my.prenom) +
      '<small>' + esc(D.partie.nom) + (D.online ? (D.statut === 'jeu' ? ' · fin dans <span data-mmss="' + D.fin_at + '"></span>' : ' · en ligne') : ' · plateau ' + D.partie.plateau + ' · ' + esc(D.partie.code)) + '</small></div><div class="cash' + (my.argent < 0 ? ' neg' : '') + '">' + my.argent + ' $</div><button class="btn sm" data-sheet="regles" aria-label="Règles du jeu" style="min-height:36px;padding:4px 10px;background:transparent;color:#fff;border-color:#fff">?</button></header><main' + (D.statut === 'attente' ? ' class="narrow"' : '') + '>';
    var W = wide() && D.statut !== 'attente';
    if (D.statut === 'attente') h += lobby();
    else if (W) h += wideView();
    else if (tab === 'plateau') h += boardView();
    else if (tab === 'titres') h += titresView();
    else if (tab === 'cartes') h += cartesView();
    else if (tab === 'joueurs') h += joueursView();
    else h += journalView();
    h += '</main>';
    if (D.statut !== 'attente' && !W) {
      var nOff = (D.offres || []).filter(function (o) { return o.a === me(); }).length;
      h += '<nav class="tabs" aria-label="Sections">' + [['plateau', 'Plateau'], ['titres', 'Mes titres'], ['cartes', 'Cartes'], ['joueurs', 'Joueurs'], ['journal', 'Journal']].map(function (t) {
        var badge = (t[0] === 'titres' || t[0] === 'joueurs') && nOff ? '<span class="badge">' + nOff + '</span>' : (t[0] === 'cartes' && D.moi.cartes.length ? '<span class="badge" style="background:var(--q)">' + D.moi.cartes.length + '</span>' : '');
        return '<button data-tab="' + t[0] + '"' + (tab === t[0] ? ' aria-current="page"' : '') + '>' + t[1] + badge + '</button>';
      }).join('') + '</nav>';
    }
    var board = root.querySelector('.elp-board');
    var keepBoard = board && (tab === 'plateau' || W) && D.statut !== 'attente';
    var bsig = String(cases && cases.length);
    if (keepBoard && bsig === boardSig) {
      // On garde le plateau (les pions glissent) : on remplace le reste.
      var wrap = board.parentNode; wrap.removeChild(board);
      root.innerHTML = h;
      var nw = root.querySelector('.boardwrap'); if (nw) { nw.innerHTML = ''; nw.appendChild(board); }
    } else {
      root.innerHTML = h;
      boardSig = bsig;
    }
    var bb = root.querySelector('.elp-board');
    if (bb) { B.placePawns(bb, D, me()); }
    if (big) updateBig();
    Object.keys(keep).forEach(function (k) { var el = root.querySelector('[data-keep="' + k + '"]'); if (el && keep[k] !== '') el.value = keep[k]; });
    var seen = false; try { seen = !!localStorage.getItem(introKey()); } catch (er) { seen = true; }
    if (!seen && !sheet && (D.statut === 'attente' || S.intro)) { S.intro = 0; introSheet(0); try { localStorage.setItem(introKey(), '1'); } catch (er) {} }
    modals();
    tickTimers();
  }

  function lobby() {
    var js = D.joueurs.filter(function (j) { return !j.elim; });
    if (D.online) {
      return '<div class="card" style="text-align:center"><img src="' + esc(C.logo) + '" alt="logiPOLY" style="width:200px"><h2 style="margin:10px 0 4px">En attente de joueurs</h2><p class="muted">Partie en ligne · ' + js.length + ' joueur' + (js.length > 1 ? 's' : '') + '. Elle commence quand elle est complète, ou quand un joueur touche « Commencer ».</p></div>' +
        '<div class="plist" style="margin:12px 0">' + js.map(function (j) { return '<div class="prow"><span class="dot" style="background:' + j.couleur + '"></span><span class="nm">' + esc(j.prenom) + (j.bot ? '<small>Ordinateur · ' + esc(NIV[D.niveau] || '') + '</small>' : (j.id === me() ? '<small>toi</small>' : '')) + '</span></div>'; }).join('') + '</div>' +
        '<button class="btn q w" data-intro="0" style="margin-bottom:10px">Les règles en 6 étapes</button>' +
        (js.length >= 2 ? '<button class="btn y w" data-act="demarrer">Commencer maintenant (' + js.length + ' joueurs)</button>' : '') +
        '<button class="btn w" style="margin-top:10px" data-go="quitter">Quitter</button>';
    }
    return '<div class="card" style="text-align:center"><img src="' + esc(C.logo) + '" alt="logiPOLY" style="width:200px"><h2 style="margin:10px 0 4px">En attente des joueurs</h2><p class="muted">Les autres joueurs scannent le QR code de la fiche ou tapent le code <b class="money">' + esc(D.partie.code) + '</b>.</p></div>' +
      '<div class="plist" style="margin:12px 0">' + js.map(function (j) { return '<div class="prow"><span class="dot" style="background:' + j.couleur + '"></span><span class="nm">' + esc(j.prenom) + '</span><span class="muted">1 500 $</span></div>'; }).join('') + '</div>' +
      '<button class="btn q w" data-intro="0" style="margin-bottom:10px">Les règles en 6 étapes</button>' +
      (js.length >= 2 ? '<button class="btn y w" data-act="demarrer">Commencer la partie (' + js.length + ' joueurs)</button><p class="muted" style="text-align:center">Tout le monde est là ? Un seul joueur touche le bouton.</p>' : '<p class="muted" style="text-align:center">Il faut au moins 2 joueurs.</p>') +
      '<button class="btn w" style="margin-top:10px" data-go="quitter">Quitter la partie</button>';
  }

  /* ---------------- Plateau en grand (zoom 1×, 1,6×, 2,5×) ---------------- */
  var big = null, bigZoom = 1;
  function openBig() {
    if (big) return;
    big = document.createElement('div');
    big.className = 'bigview'; big.setAttribute('role', 'dialog'); big.setAttribute('aria-modal', 'true'); big.setAttribute('aria-label', 'Le plateau en grand');
    big.innerHTML = '<div class="bigbar"><b>Le plateau</b><button class="btn sm" data-zoom="-1" aria-label="Zoom arrière">−</button><button class="btn sm" data-zoom="1" aria-label="Zoom avant">+</button><button class="btn sm y" data-big="0">Fermer</button></div><div class="bigscroll"><div class="bigin">' + B.render(cases || [], D, { mode: 'beamer', services: C.services, logo: C.logo }) + '</div></div>';
    document.body.appendChild(big);
    document.body.style.overflow = 'hidden';
    bigZoom = 1; sizeBig(); updateBig();
    big.querySelector('[data-big="0"]').focus();
  }
  function closeBig() { if (big) { big.remove(); big = null; document.body.style.overflow = ''; } }
  function sizeBig() {
    if (!big) return;
    var sc = big.querySelector('.bigscroll'), side = Math.min(sc.clientWidth, sc.clientHeight) - 12;
    var inn = big.querySelector('.bigin'); inn.style.width = (side * bigZoom) + 'px';
    var bd = big.querySelector('.elp-board'); B.fit(bd); B.placePawns(bd, D, me());
    sc.scrollLeft = (sc.scrollWidth - sc.clientWidth) / 2; sc.scrollTop = (sc.scrollHeight - sc.clientHeight) / 2;
  }
  function updateBig() {
    var bd = big && big.querySelector('.elp-board');
    if (bd) { B.placePawns(bd, D, me()); } diceFx();
  }
  window.addEventListener('resize', function () { if (big) sizeBig(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && big && !sheet) closeBig(); });

  /** Grands dés au milieu de l'écran du téléphone, à chaque lancer (tous les joueurs les voient). */
  var fxEl = null;
  function ensureFx() { if (!fxEl) { fxEl = document.createElement('div'); fxEl.className = 'rollfx'; fxEl.setAttribute('aria-live', 'polite'); fxEl.hidden = true; document.body.appendChild(fxEl); } }
  function diceFx() {
    if (!D || D.statut !== 'jeu') { if (fxEl) fxEl.hidden = true; return; }
    ensureFx();
    var ev = D.lance || D.dernier;
    var who = ev && ev.type === 'des' ? (ev.j === me() ? 'Tu' : nm(ev.j)) : '';
    B.rollFx(fxEl, ev, ev && ev.type === 'des' ? who + (ev.j === me() ? ' fais ' : ' fait ') + '<b>' + (ev.des[0] + ev.des[1]) + '</b>' + (ev.des[0] === 6 && ev.des[1] === 6 ? ' · double 6 !' : '') : '', who + (ev && ev.j === me() ? ' lances' : ' lance') + ' les dés…', now(), 3.4);
  }

  function rollLabel() {
    var ev = D.dernier;
    return ev && ev.type === 'des' ? nm(ev.j) + ' : ' + (ev.des[0] + ev.des[1]) : '';
  }

  function centre() {
    var ev = D.dernier, t = '';
    if (ev && ev.type === 'des') t = nm(ev.j) + ' : ' + (ev.des[0] + ev.des[1]);
    else if (ev && ev.type === 'chance') t = nm(ev.j) + ' · ' + esc(ev.titre);
    else if (ev && ev.type === 'verdict') t = nm(ev.j) + (ev.juste ? ' : juste !' : ' : faux');
    else if (ev && ev.type === 'achat') t = nm(ev.j) + ' achète ' + esc((caseOf(ev.case) || {}).nom || '');
    return '<img class="logo" src="' + esc(C.logo) + '" alt="" style="width:62%">' + B.dice(D.des) + '<div style="font-size:3.4cqw;font-weight:700;line-height:1.2">' + t + '</div>';
  }

  // 1.11.0 : tablette en paysage et ordinateur : le plateau à gauche, le tour et les onglets à droite.
  var WIDEQ = window.matchMedia ? window.matchMedia('(min-width: 900px)') : null;
  function wide() { return !!(WIDEQ && WIDEQ.matches); }
  if (WIDEQ) {
    var onW = function () { boardSig = ''; if (D) render(); };
    if (WIDEQ.addEventListener) WIDEQ.addEventListener('change', onW); else if (WIDEQ.addListener) WIDEQ.addListener(onW);
  }
  function wideView() {
    var t = tab === 'plateau' ? 'joueurs' : tab;
    var nOff = (D.offres || []).filter(function (o) { return o.a === me(); }).length;
    var nav = '<nav class="tabs inl" aria-label="Sections">' + [['titres', 'Mes titres'], ['cartes', 'Cartes'], ['joueurs', 'Joueurs'], ['journal', 'Journal']].map(function (x) {
      var badge = (x[0] === 'titres' || x[0] === 'joueurs') && nOff ? '<span class="badge">' + nOff + '</span>' : (x[0] === 'cartes' && D.moi.cartes.length ? '<span class="badge" style="background:var(--q)">' + D.moi.cartes.length + '</span>' : '');
      return '<button data-tab="' + x[0] + '"' + (t === x[0] ? ' aria-current="page"' : '') + '>' + x[1] + badge + '</button>';
    }).join('') + '</nav>';
    var body = t === 'titres' ? titresView() : t === 'cartes' ? cartesView() : t === 'joueurs' ? joueursView() : journalView();
    return '<div class="wgrid"><div class="wleft">' + boardPart() + '</div><div class="wright">' + sidePart(t === 'titres' || t === 'joueurs') + nav + '<div class="wtab">' + body + '</div></div></div>';
  }
  function boardView() { return boardPart() + sidePart(false); }
  function boardPart() {
    var h = '<div class="boardwrap">' + B.render(cases || [], D, { mode: 'phone', me: me(), services: C.services, logo: C.logo }) + '</div>';
    h += '<div class="boardtools"><button class="btn sm" data-big="1">Voir le plateau en grand</button></div>';
    h += '<div class="legend" aria-label="Les pions">' + D.joueurs.filter(function (j) { return !j.elim; }).map(function (j) {
      return '<button class="' + (j.id === D.tour ? 'cur' : '') + (j.id === me() ? ' me' : '') + '" data-pawn="' + j.pos + '" aria-label="' + esc(j.prenom) + ', case ' + esc((caseOf(j.pos) || {}).nom || '') + '"><span class="ini" style="background:' + j.couleur + '">' + esc(j.prenom.charAt(0).toUpperCase()) + '</span>' + esc(j.prenom) + (j.id === me() ? ' (toi)' : '') + ' <small>' + esc((caseOf(j.pos) || {}).nom || '') + '</small></button>';
    }).join('') + '</div>';
    return h;
  }
  function sidePart(noOffers) {
    var h = noOffers ? '' : offresBanner();
    if (D.fin_tour) h += '<p class="banner">Dernier tour de table : la partie se termine quand chacun a joué le même nombre de tours.</p>';
    if (D.annuler) h += '<button class="undo" data-undo="' + D.annuler.id + '"><span aria-hidden="true">↶</span><span>Annuler : ' + esc(D.annuler.label) + '</span></button>';
    h += '<section class="turn' + (D.tour === me() ? ' mine' : '') + '" aria-live="polite">' + panel() + ruleBox(RU.forState(D, me(), cases)) + '</section>';
    var bf = (D.effets || []).filter(function (e) { return e.type === 'black_friday'; });
    if (bf.length) h += '<p class="banner">Black Friday : les frais de ' + bf.map(function (e) { return nm(e.j); }).join(', ') + ' sont doublés.</p>';
    return h;
  }

  // 1.10.0 : offres reçues : vente proposée, ou demande d'achat ; accepter, refuser ou contre-offre.
  function offresBanner() {
    return (D.offres || []).filter(function (o) { return o.a === me(); }).map(function (o) {
      var c = cases[caseIndexOfTitre(o.titre)] || {}, achat = o.sens === 'achat';
      var txt = achat ? '<b>' + nm(o.de) + '</b> veut acheter ton titre <b>' + esc(c.nom) + '</b> pour <b>' + o.prix + ' $</b>.' : '<b>' + nm(o.de) + '</b> te propose <b>' + esc(c.nom) + '</b> pour <b>' + o.prix + ' $</b>.';
      if (o.avant) txt += ' <span class="muted">(contre-offre : avant ' + o.avant + ' $)</span>';
      return '<div class="banner offre">' + txt + '<div class="row" style="margin-top:8px"><button class="btn ok sm" data-act="offre_rep" data-a=\'{"offre":' + o.id + ',"ok":1}\'>' + (achat ? 'Vendre' : 'Acheter') + '</button><button class="btn sm" data-contre="' + o.id + '">Contre-offre</button><button class="btn sm" data-act="offre_rep" data-a=\'{"offre":' + o.id + ',"ok":0}\'>Refuser</button></div></div>';
    }).join('');
  }
  function sentLine(o) {
    var c = cases[caseIndexOfTitre(o.titre)] || {};
    return '<div class="banner">' + (o.sens === 'achat' ? 'Demande envoyée à ' + nm(o.a) + ' : tu veux acheter ' : 'Offre envoyée à ' + nm(o.a) + ' : ') + esc(c.nom) + ' pour ' + o.prix + ' $. <button class="btn sm" data-act="offre_rep" data-a=\'{"offre":' + o.id + ',"ok":0}\'>Retirer</button></div>';
  }

  function caseIndexOfTitre(tid) { for (var i = 0; i < cases.length; i++) if (cases[i].titre === tid) return i; return 0; }

  function until(ts) { return '<span class="timer" data-until="' + ts + '">' + Math.max(0, Math.ceil(ts - now())) + '</span>'; }

  /** Panneau d'action selon la situation. */
  function panel() {
    var p = D.p, id = me(), cur = D.tour, mine = cur === id, my = P(id);
    if (D.statut === 'fin') {
      return '<h2>Partie terminée sur ce plateau</h2><div class="plist rank">' + (D.classement || []).map(function (r) { return '<div class="prow' + (r.id === id ? ' cur' : '') + (r.elim ? ' out' : '') + '"><span class="nm">' + esc(r.prenom) + '<small>argent ' + r.argent + ' $ · titres ' + r.titres + ' $</small></span><span class="money">' + r.fortune + ' $</span></div>'; }).join('') + '</div><p class="muted">Le PDF des questions arrive quand l’enseignant termine la partie.</p>';
    }
    if (my.elim) return '<h2>Tu es éliminé</h2><p>Tu peux suivre la partie jusqu’au bout.</p>';
    if (p) {
      var c = caseOf(p.case) || {};
      if (p.type === 'achat') {
        var svc = c.kind === 'service', half = Math.floor(c.prix / 2);
        if (p.j !== id) return '<h2>' + nm(p.j) + ' est sur ' + esc(c.nom) + '</h2><p>' + (svc ? 'Achète-t-il pour ' + c.prix + ' $ ?' : 'L’achète-t-il ? Avec une question : juste ' + half + ' $, faux ' + c.prix + ' $.') + '</p>';
        var codes = D.moi.cartes;
        var liq = codes.some(function (k) { return k.kind === 'liquidation'; }), rem = codes.some(function (k) { return k.kind === 'remise'; });
        return '<h2>' + esc(c.nom) + ' est libre</h2><div class="tcard-buy">' + titleCard({ nom: c.nom, couleur: c.couleur, type: c.kind === 'service' ? 'service' : 'entreprise', groupe: c.groupe, prix: c.prix, frais: c.frais, frais_base: c.frais, hypotheque: c.hypo || Math.round(c.prix / 2), logo: c.logo, bareme: '50,100,150,200,250' }, true) + '</div>' +
          (svc ? '<button class="btn y w" data-act="acheter"' + (my.argent < c.prix ? ' disabled' : '') + '>Acheter pour ' + c.prix + ' $</button>' :
            '<div class="buyq"><p>Pour l’acheter, réponds à une question :</p><ul><li>juste : moitié prix, <b>' + half + ' $</b></li><li>faux : prix plein, <b>' + c.prix + ' $</b></li></ul>' + (my.argent < c.prix && my.argent >= half ? '<p class="muted">Attention : tu as ' + my.argent + ' $. Si tu te trompes, tu auras une dette.</p>' : '') + '<button class="btn y w" data-act="acheter"' + (my.argent < half ? ' disabled' : '') + '>J’achète : Carte Question</button></div>') +
          (liq ? '<button class="btn q w" data-act="acheter" data-a=\'{"code":"liquidation"}\'>Liquidation de stock : ' + Math.ceil(c.prix / 2) + ' $</button>' : '') +
          (rem ? '<button class="btn q w" data-act="acheter" data-a=\'{"code":"remise"}\'>Remise fournisseur : ' + Math.max(0, c.prix - 100) + ' $</button>' : '') +
          '<button class="btn w" data-act="passer">Ne pas acheter (enchères, sans question)</button>';
      }
      if (p.type === 'enchere') {
        var best = p.best ? nm(p.best) + ' : <b>' + p.m + ' $</b>' : 'aucune offre';
        var h = '<h2>Enchères : ' + esc(c.nom) + '</h2><p>Meilleure offre : ' + best + ' · fin dans ' + until(p.fin) + ' s</p>';
        if (p.j === id) return h + '<p class="muted">Tu as passé : les autres enchérissent.</p>';
        var min = (p.m || 0) + 10;
        return h + '<div class="row"><input type="number" inputmode="numeric" min="' + min + '" step="10" value="' + min + '" data-keep="bid" id="bid" aria-label="Ton enchère en $" style="flex:1 1 120px"><button class="btn y" data-bid="1">Enchérir</button></div>' +
          '<div class="row" style="margin-top:8px">' + [10, 50, 100].map(function (k) { return '<button class="btn sm" data-bidplus="' + k + '">+' + k + '</button>'; }).join('') + '</div>';
      }
      if (p.type === 'proprio') {
        if (p.owner === id) return '<h2>' + nm(p.j) + ' est chez toi (' + esc(c.nom) + ')</h2><p>Réponds à sa place pour encaisser ' + p.frais + ' $ ! Si tu te trompes, tu lui verses 100 $.</p><button class="btn y w" data-act="je_reponds" style="min-height:64px;font-size:18px">Je réponds à sa place · ' + until(p.fin) + '</button>';
        if (p.j === id) {
          var ks = D.moi.cartes.filter(function (k) { return ['promo', 'heures', 'hotline'].indexOf(k.kind) >= 0; });
          var used = p.codes || {};
          return '<h2>Carte Question dans ' + until(p.fin) + ' s</h2><p>Tu es chez ' + nm(p.owner) + ' (' + esc(c.nom) + ') : frais de ' + p.frais + ' $ si tu te trompes.</p>' +
            ks.map(function (k) { return used[k.kind] ? '<p class="pill">« ' + esc(k.titre) + ' » activée</p>' : (k.kind === 'hotline' ? '<button class="btn q w" data-sheet="hotline">Activer « ' + esc(k.titre) + ' »</button>' : '<button class="btn q w" data-act="code" data-a=\'{"kind":"' + k.kind + '"}\'>Activer « ' + esc(k.titre) + ' »</button>'); }).join('');
        }
        return '<h2>' + nm(p.j) + ' est chez ' + nm(p.owner) + '</h2><p>Carte Question dans ' + until(p.fin) + ' s.</p>';
      }
      if (p.type === 'question') return questionPanel(p);
      if (p.type === 'choix') {
        if (p.j !== id) return '<h2>' + nm(p.j) + ' choisit…</h2><p>' + esc(p.carte) + '</p>';
        return '<h2>' + esc(p.carte) + '</h2><button class="btn y w" data-sheet="choix">Faire mon choix · ' + until(p.fin) + ' s</button>';
      }
    }
    if (!mine) {
      var t = P(cur);
      return '<h2><span class="dot" style="background:' + t.couleur + '"></span> Au tour de ' + esc(t.prenom) + '</h2><p class="muted">' + (D.phase === 'lancer' ? 'Il va lancer les dés.' : 'Il termine son tour.') + '</p>' + (my.argent < 0 ? debt(my) : '');
    }
    if (my.argent < 0) return debt(my);
    if (D.phase === 'lancer') {
      if (my.qin && !D.qok) {
        var sortie = D.moi.cartes.some(function (k) { return k.kind === 'sortie'; });
        return '<h2>Tu es en Zone quarantaine</h2><p>Réponds juste à une question pour sortir et lancer les dés (essai ' + (my.qn + 1) + ' sur 3).</p>' +
          '<button class="btn q w" data-act="quarantaine" data-a=\'{"how":"question"}\'>Répondre à une question</button>' +
          (my.qn >= 2 ? '<button class="btn w" data-act="quarantaine" data-a=\'{"how":"payer"}\'>Payer 200 $ et sortir</button>' : '') +
          (sortie ? '<button class="btn y w" data-act="quarantaine" data-a=\'{"how":"carte"}\'>Utiliser « Sortie de quarantaine »</button>' : '');
      }
      return '<h2>À toi de jouer !</h2>' + (D.des && D.des[0] ? '<p>Double 6 : tu relances.</p>' : '') + (D.corr && D.corr.fin > now() ? '<button class="btn y w" disabled style="min-height:64px;font-size:18px">Lecture de la correction… ' + until(D.corr.fin) + ' s</button>' : '<button class="btn y w" data-act="lancer" style="min-height:64px;font-size:20px">Lancer les dés</button>') + idle();
    }
    return '<h2>' + esc((caseOf(my.pos) || {}).nom || '') + '</h2><p class="muted">Tu peux gérer tes titres (onglet Mes titres) avant de passer la main.</p><button class="btn d w" data-act="fin_tour">Fin de mon tour' + (D.fin_auto && my.argent >= 0 ? ' <span class="cnt">· <b data-until="' + D.fin_auto + '">' + Math.max(0, Math.ceil(D.fin_auto - now())) + '</b> s</span>' : '') + '</button>' + (D.fin_auto && my.argent >= 0 ? '<p class="muted" style="margin:6px 0 0;text-align:center;font-size:13px">Ton tour se termine tout seul à la fin du décompte.</p>' : '') + idle();
  }

  function idle() {
    var left = (D.actif + 120) - now();
    return left < 30 ? '<p class="banner warn">Ton tour passera dans <span data-until="' + (D.actif + 120) + '">' + Math.ceil(left) + '</span> s si tu ne joues pas.</p>' : '';
  }

  function debt(my) {
    return '<div class="banner warn"><b>Dette : ' + (-my.argent) + ' $.</b> Hypothèque des entreprises ou vends des titres (onglet Mes titres). Si tu ne peux pas, déclare faillite : tes titres reviennent à la banque.<div class="row" style="margin-top:8px"><button class="btn sm" data-tab="titres">Mes titres</button><button class="btn ko sm" data-confirm="Déclarer faillite et quitter la partie ?" data-act="faillite">Faillite</button></div></div>';
  }

  function questionPanel(p) {
    var id = me(), duel = p.duel && p.duel.length;
    var who = duel ? 'Duel : ' + p.duel.map(nm).join(' contre ') : nm(p.qui) + ' répond' + (p.ctx && p.ctx.k === 'achat' ? ' · achat de ' + esc(p.ctx.nom) + ' (juste ' + Math.floor(p.ctx.prix / 2) + ' $, faux ' + p.ctx.prix + ' $)' : '');
    if (p.phase === 'vote') {
      if ((p.votants || []).indexOf(id) >= 0 && !p.voted) return '<h2>À toi de voter</h2><p>' + nm(p.qui) + ' a répondu. Sa réponse est-elle juste ?</p><button class="btn q w" data-sheet="q">Voir la réponse et voter</button>';
      return '<h2>Vote en cours</h2><p>' + (p.nvotes || 0) + ' vote(s) · fin dans ' + until(p.fin) + ' s</p>';
    }
    var mineQ = p.qui === id || (duel && p.duel.indexOf(id) >= 0) || p.aide === id;
    return '<h2>' + who + '</h2><p>' + esc(p.q.contenu && isLabel(p.q.texte) ? String(p.q.contenu).replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 140) + '…' : p.q.texte) + '</p>' + (mineQ ? '<button class="btn q w" data-sheet="q">Ouvrir la question</button>' : '<p class="muted">Chrono : ' + until(p.fin) + ' s</p>');
  }

  /* ---------------- Onglets ---------------- */

  function titresView() {
    var ts = D.moi.titres, h = offresBanner();
    var sent = (D.offres || []).filter(function (o) { return o.de === me(); });
    h += sent.map(sentLine).join('');
    h += ruleBox(['groupe', 'hypotheque', 'offre']);
    if (!ts.length) return h + '<p class="card">Tu n’as encore aucun titre. Achète une entreprise libre quand ton pion s’y arrête.</p>';
    return h + '<div class="tcards" style="margin-top:10px">' + ts.map(titleCard).join('') + '</div>';
  }

  /** 1.9.0 : la même carte de titre que dans LogiPOLY (couleur du groupe, logo, frais, hypothèque). */
  function ink(hex) {
    var x = String(hex || '#888').replace('#', ''); if (x.length === 3) x = x.replace(/./g, '$&$&');
    var n = parseInt(x, 16), r = (n >> 16) & 255, g = (n >> 8) & 255, b = n & 255;
    var L = function (c) { c /= 255; return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4); };
    return 0.2126 * L(r) + 0.7152 * L(g) + 0.0722 * L(b) > 0.4 ? '#1B1E22' : '#fff';
  }
  var SVC_IMG = { 'port maritime': 'port-maritime', 'dedouanement': 'dedouanement', 'dédouanement': 'dedouanement', 'terminal conteneurs': 'terminal-conteneur', 'terminal pour conteneur': 'terminal-conteneur', 'centre courrier': 'centre-courrier', 'transbordement': 'transbordement' };
  function titleLogo(t) {
    if (t.logo) return t.logo;
    if (t.type === 'service' && C.services) return C.services + (SVC_IMG[String(t.nom).toLowerCase()] || 'port-maritime') + '.png';
    return '';
  }
  function titleCard(t, view) {
    var svc = t.type === 'service', col = svc ? '#5A606A' : t.couleur, rows = '<div><span>Prix d’achat</span><b>' + esc(t.prix) + ' $</b></div>';
    if (svc) {
      rows += '<div><span>Prestations à encaisser</span><b>' + esc(t.frais) + ' $</b></div>';
      String(t.bareme || '50,100,150,200,250').split(',').forEach(function (v, i) {
        if (v) rows += '<div class="' + (i + 1 === t.groupe_possedes ? 'cur' : 'sub') + '"><span>' + (i + 1) + ' service' + (i ? 's possédés' : ' possédé') + '</span><b>' + esc(v) + ' $</b></div>';
      });
    } else {
      var base = t.frais_base || t.frais;
      rows += '<div><span>Frais logistiques</span><b>' + esc(base) + ' $</b></div><div><span>Groupe complet</span><b>' + esc(base * 2) + ' $</b></div>';
      rows += '<div><span>Valeur hypothécaire</span><b>' + esc(t.hypotheque) + ' $</b></div>';
    }
    var state = t.hypothequee ? '<span class="tag">Hypothéquée : aucun frais</span>' : (t.complet ? '<span class="tag ok">Groupe complet : frais doublés</span>' : '');
    var prog = '';
    if (!svc && t.groupe_total > 1) {
      var on = ink(col) === '#fff' ? 'rgba(255,255,255,.95)' : 'rgba(27,30,34,.85)', off = ink(col) === '#fff' ? 'rgba(255,255,255,.3)' : 'rgba(27,30,34,.2)';
      prog = '<div class="progress" style="grid-template-columns:repeat(' + t.groupe_total + ',1fr)" aria-label="' + t.groupe_possedes + ' sur ' + t.groupe_total + ' du groupe">';
      for (var i = 0; i < t.groupe_total; i++) prog += '<span style="background:' + (i < t.groupe_possedes ? on : off) + '"></span>';
      prog += '</div>';
    }
    var lg = titleLogo(t);
    return '<article class="title-card"><div class="top" style="background:' + esc(col) + ';color:' + ink(col) + '"><small>' + (svc ? 'Service complémentaire' : 'Titre de propriété' + (t.groupe ? ' · ' + esc(t.groupe) : '')) + '</small><b>' + esc(t.nom) + '</b>' + prog + '</div>' +
      (lg ? '<div class="tlogo' + (svc ? ' svc' : '') + '"><img src="' + esc(lg) + '" alt=""></div>' : '') +
      '<div class="rows">' + rows + '</div>' + (state ? '<div style="padding:0 16px 10px">' + state + '</div>' : '') +
      (view ? '' : '<div class="acts">' + (!svc ? (t.hypothequee ? '<button class="btn sm" data-act="lever" data-a=\'{"titre":' + t.id + '}\'>Lever (' + (t.hypotheque + 50) + ' $)</button>' : '<button class="btn sm" data-act="hypothequer" data-a=\'{"titre":' + t.id + '}\'>Hypothéquer (+' + t.hypotheque + ' $)</button>') : '') +
      '<button class="btn sm" data-sheet="offre" data-titre="' + t.id + '">Proposer à un joueur</button></div>') + '</article>';
  }

  function cartesView() {
    var ks = D.moi.cartes;
    if (!ks.length) return ruleBox(['codes']) + '<p class="card">Aucune carte à garder. Les cartes Chance « à garder » (codes) arrivent ici.</p>';
    return ruleBox(['codes']) + '<div class="list">' + ks.map(function (k) { return '<div class="card"><h3 style="font-size:16px">' + esc(k.titre) + '</h3><p style="margin:6px 0">' + esc(k.texte) + '</p>' + (k.aide ? '<p class="pill" style="background:var(--qbg)">' + esc(k.aide) + '</p>' : '') + '</div>'; }).join('') + '</div>';
  }

  // 1.10.0 : les titres de chaque joueur ; demander à acheter le titre d'un autre joueur.
  function titresDe(jid) {
    var out = [];
    Object.keys(D.props || {}).forEach(function (i) { var pr = D.props[i]; if (pr.o === jid) out.push({ i: +i, c: cases[+i] || {}, h: pr.h }); });
    return out.sort(function (a, b) { return a.i - b.i; });
  }
  function joueursView() {
    var js = D.joueurs.slice().sort(function (a, b) { return (a.elim - b.elim) || (b.fortune - a.fortune); });
    var sent = (D.offres || []).filter(function (o) { return o.de === me(); });
    return offresBanner() + sent.map(sentLine).join('') + '<div class="plist">' + js.map(function (j) {
      var ts = titresDe(j.id), mine = j.id === me(), canAsk = !mine && !j.elim && D.statut === 'jeu' && !(P(me()) || {}).elim;
      var tl = ts.length ? '<div class="ptitres">' + ts.map(function (t) {
        var c = t.c, tag = c.kind === 'service' ? 'Service' : (c.groupe || '');
        return '<' + (canAsk ? 'button data-demande="' + c.titre + '"' : 'span') + ' class="pt' + (t.h ? ' hyp' : '') + '"><i style="background:' + (c.kind === 'service' ? '#8A8F98' : c.couleur) + '"></i><b>' + esc(c.nom) + '</b><small>' + esc(tag) + (t.h ? ' · hypothéquée' : '') + '</small>' + (canAsk ? '<em>Acheter ?</em>' : '') + '</' + (canAsk ? 'button' : 'span') + '>';
      }).join('') + '</div>' : '';
      return '<div class="pblock"><div class="prow' + (j.id === D.tour ? ' cur' : '') + (j.elim ? ' out' : '') + '"><span class="dot" style="background:' + j.couleur + '"></span><span class="nm">' + esc(j.prenom) + '<small>' + esc((caseOf(j.pos) || {}).nom || '') + (j.qin ? ' · quarantaine' : '') + (j.skip ? ' · passe son tour' : '') + (j.bot ? ' · ordinateur' : (j.enligne ? '' : ' · hors ligne')) + '</small></span><span style="text-align:right"><span class="money' + (j.argent < 0 ? ' neg' : '') + '">' + j.argent + ' $</span><br><span class="muted" style="font-size:12px">fortune ' + j.fortune + ' $ · ' + j.titres + ' titres</span></span></div>' + tl + '</div>';
    }).join('') + '</div>' + (D.statut !== 'fin' && !(P(me()) || {}).elim ? '<button class="btn w" style="margin-top:16px" data-go="quitter">Quitter la partie</button>' : '');
  }

  function journalView() {
    return '<ul class="logl card">' + (D.log || []).map(function (l) { return '<li>' + esc(l[1]) + '</li>'; }).join('') + '</ul>';
  }

  /* ---------------- Fenêtres ---------------- */

  /** Comme sur iPhone : tirer la fenêtre vers le bas (depuis le haut) la referme. */
  function swipeClose(panel, onClose) {
    if (!panel) return;
    var y0 = 0, dy = 0, t0 = 0, on = false;
    panel.addEventListener('touchstart', function (e) {
      if (e.touches.length !== 1 || (!e.target.closest('.grab') && panel.scrollTop > 0)) return;
      y0 = e.touches[0].clientY; dy = 0; t0 = Date.now(); on = true; panel.style.transition = 'none';
    }, { passive: true });
    panel.addEventListener('touchmove', function (e) {
      if (!on) return;
      dy = e.touches[0].clientY - y0;
      if (dy <= 0) { panel.style.transform = ''; return; }
      if (e.cancelable) e.preventDefault();
      panel.style.transform = 'translateY(' + dy + 'px)';
    }, { passive: false });
    function end() {
      if (!on) return; on = false;
      var v = dy / Math.max(1, Date.now() - t0);
      panel.style.transition = 'transform .22s ease';
      if (dy > 110 || (dy > 40 && v > 0.6)) { panel.style.transform = 'translateY(110%)'; setTimeout(onClose, 200); }
      else panel.style.transform = '';
    }
    panel.addEventListener('touchend', end); panel.addEventListener('touchcancel', end);
  }

  function openSheet(html, cls) {
    closeSheet();
    var m = document.createElement('div'); m.className = 'modal'; m.setAttribute('role', 'dialog'); m.setAttribute('aria-modal', 'true');
    var x = html.indexOf('class="sx"') >= 0 ? '' : (html.indexOf('data-vu=') >= 0 ? '<button type="button" class="sx" data-vu="1" aria-label="Fermer">×</button>' : '<button type="button" class="sx" data-close aria-label="Fermer">×</button>');
    m.innerHTML = '<div class="sheet ' + (cls || '') + '"><div class="grab" aria-hidden="true"></div>' + x + html + '</div>';
    document.body.appendChild(m); sheet = m;
    if (cls !== 'q') swipeClose(m.querySelector('.sheet'), function () { if (sheet !== m) return; if (/^corr/.test(m.getAttribute('data-k') || '')) seen(); else hideSheet(); });
    var f = m.querySelector('button:not(.sx), input'); if (f) f.focus({ preventScroll: true });
  }
  function closeSheet() { if (sheet) sheet.remove(); sheet = null; }

  /** Fenêtres automatiques : question à laquelle je réponds, vote, carte Chance, verdict. */
  var modalT = null;
  function modals() {
    var p = D.p, id = me();
    // Correction de la dernière question : sur tous les téléphones, avant tout le reste.
    var c = D.corr;
    var urgent = p && p.type === 'question' && p.phase === 'repondre' && (p.qui === id || (p.duel && p.duel.indexOf(id) >= 0 && !(p.reps || {})[id]));
    if (urgent && sheet && /^corr/.test(sheet.getAttribute('data-k') || '')) closeSheet();
    if (!urgent && c && c.fin > now() && (c.vus || []).indexOf(id) < 0 && corrDone !== c.n) {
      if (!(sheet && sheet.getAttribute('data-k') === 'corr' + c.n)) corrSheet(c);
      return;
    }
    if (sheet && /^corr/.test(sheet.getAttribute('data-k') || '') && !(c && c.fin > now())) closeSheet();
    var auto = p && p.type === 'question' && (
      (p.phase === 'repondre' && (p.qui === id || (p.duel && p.duel.indexOf(id) >= 0 && !(p.reps || {})[id]) || p.aide === id)) ||
      (p.phase === 'vote' && (p.votants || []).indexOf(id) >= 0 && !p.voted));
    if (auto && qHidden === qKey(p)) { if (sheet && sheet.getAttribute('data-k') === 'q') closeSheet(); return; }
    if (auto) { questionSheet(); return; }
    if (sheet && sheet.getAttribute('data-k') === 'q') closeSheet();
    // Les dés roulent encore : la carte Chance, l'achat… s'ouvrent quand ils sont posés.
    if (document.body.classList.contains('elp-rolling')) { clearTimeout(modalT); modalT = setTimeout(function () { if (D) modals(); }, 400); return; }
    var ev = D.dernier;
    if (ev && ev.n !== seenEvt) {
      var first = seenEvt === -1; seenEvt = ev.n;
      if (first) return;
      if (ev.type === 'chance') {
        openSheet('<div class="chance"><p style="margin:0;font-weight:700;letter-spacing:.1em;font-size:12px">CARTE CHANCE · ' + nm(ev.j) + '</p><h2>' + esc(ev.titre) + '</h2><p>' + esc(ev.texte) + '</p>' + (ev.garde ? '<p><b>Carte à garder : elle est dans l’onglet Cartes.</b></p>' : '') + '</div>' + ruleBox(ev.garde ? ['codes'] : ['chance']) + '<button class="btn y w" style="margin-top:12px" data-close>OK</button>');
      }
    }
  }

  var corrDone = null;
  function seen() {
    if (!D || !D.corr) { closeSheet(); return; }
    corrDone = D.corr.n; closeSheet();
    api('act', { jeton: S.jeton, op: 'vu', a: {} }).then(function (d) { d.now = d.now || D.now; handle(d, true); }).catch(function () {});
  }
  /** Correction pour tous : qui a répondu, propositions (bonnes en vert), réponse attendue, explication. */
  function corrSheet(c) {
    var id = me(), mine = c.j === id || (c.duel || []).indexOf(id) >= 0;
    var who = c.duel && c.duel.length > 1 ? 'Duel : ' + (c.juste ? nm(c.j) + ' gagne' : 'personne n’a juste') : (mine ? (c.juste ? 'Juste !' : 'Faux') : nm(c.j) + (c.juste ? ' a répondu juste' : ' s’est trompé'));
    var h = '<div class="verdict ' + (c.juste ? 'ok' : 'ko') + '"><p style="margin:0;font-size:12px;font-weight:700;letter-spacing:.1em">CORRECTION</p><h2>' + who + '</h2>' + (c.votes ? '<p style="margin:4px 0 0">Vote : ' + esc(c.votes) + '</p>' : '') + '</div>';
    if (c.repere || c.theme) h += '<p class="muted" style="margin:12px 0 0">' + esc([c.repere, c.theme].filter(Boolean).join(' · ')) + '</p>';
    h += '<div style="margin-top:8px">' + statement(c) + '</div>';
    if (c.choix && c.choix.length) {
      h += '<div class="clist">' + c.choix.map(function (x) {
        var good = (c.bonnes || []).indexOf(x.lettre) >= 0, pick = (c.choisis || []).indexOf(x.lettre) >= 0;
        return '<div class="cchoice' + (good ? ' good' : (pick ? ' bad' : '')) + '"><b>' + esc(x.lettre) + '</b><span>' + esc(x.texte) + '</span>' + (good ? '<em>Bonne réponse</em>' : (pick ? '<em>Choisie</em>' : '')) + '</div>';
      }).join('') + '</div>';
    }
    if (c.reponse && c.reponse.length) h += '<div class="answer"><b>Réponse attendue</b>' + c.reponse.map(esc).join('<br>') + '</div>';
    if (c.explication) h += '<p class="expl">' + esc(c.explication) + '</p>';
    h += '<p class="muted" style="text-align:center;margin:10px 0">Le jeu reprend dans <b data-until="' + c.fin + '">' + Math.max(0, Math.ceil(c.fin - now())) + '</b> s, ou dès que tout le monde a vu.</p>';
    openSheet(h + '<button class="btn y w" data-vu="' + c.n + '">J’ai vu</button>');
    sheet.setAttribute('data-k', 'corr' + c.n);
  }

  function verdictSheet(ev) {
    var h = '<div class="verdict ' + (ev.juste ? 'ok' : 'ko') + '"><h2>' + (ev.juste ? 'Juste !' : 'Faux') + '</h2>' + (ev.votes ? '<p>Vote : ' + esc(ev.votes) + '</p>' : '') + '</div>';
    h += '<p class="qtext" style="margin-top:12px">' + esc(ev.texte) + '</p>';
    if (ev.reponse && ev.reponse.length) h += '<div class="answer"><b>Réponse attendue</b>' + ev.reponse.map(esc).join('<br>') + '</div>';
    if (ev.explication) h += '<p>' + esc(ev.explication) + '</p>';
    openSheet(h + '<button class="btn y w" data-close>OK</button>');
  }

  var qHidden = null;
  function qKey(p) { return 'q' + p.tid + p.phase + (p.qui) + (p.voted ? 'v' : ''); }
  function hideSheet() { if (sheet && sheet.getAttribute('data-k') === 'q') qHidden = sheet.getAttribute('data-key'); closeSheet(); }
  /** 1.9.0 : l'énoncé complet (titre, texte avec les données, image). « M101 - Mathématiques - Ex4 » passe en petit. */
  function isLabel(t) { return /^\s*M\d{3}\b/.test(t || '') && (t || '').length < 70; }
  function statement(q) {
    var lbl = q.contenu && isLabel(q.texte);
    return (lbl ? '<p class="qlabel">' + esc(q.texte) + '</p>' : '<p class="qtext">' + esc(q.texte || '') + '</p>') +
      (q.contenu ? '<div class="qcontent' + (lbl ? ' main' : '') + '">' + q.contenu + '</div>' : '') +
      (q.image ? '<img class="qimg" src="' + esc(q.image) + '" alt="">' : '');
  }
  function questionSheet() {
    var p = D.p, id = me(), q = p.q, duel = p.duel && p.duel.length;
    var key = qKey(p);
    if (sheet && sheet.getAttribute('data-key') === key) return;
    var h = '<div class="qhead"><h2>' + (p.phase === 'vote' ? 'Vote · ' + nm(p.qui) : duel ? 'Duel' : p.aide === id ? 'Tu aides ' + nm(p.qui) : 'Carte Question') + '</h2>' + until(p.fin) + '</div>';
    if (q.repere || q.theme) h += '<p class="muted" style="margin:0 0 6px">' + esc([q.repere, q.theme].filter(Boolean).join(' · ')) + '</p>';
    h += statement(q);
    if (p.phase === 'vote') {
      h += '<div class="answer"><b>Réponse attendue</b>' + (q.reponse || []).map(esc).join('<br>') + '</div>' + (q.explication ? '<p>' + esc(q.explication) + '</p>' : '');
      h += '<p><b>' + (p.qui === id ? 'Ta réponse était-elle juste ?' : 'La réponse de ' + nm(p.qui) + ' était-elle juste ?') + '</b></p><div class="row"><button class="btn ok" data-act="vote" data-a=\'{"juste":1}\'>Juste</button><button class="btn ko" data-act="vote" data-a=\'{"juste":0}\'>Faux</button></div>';
    } else if (p.aide === id && p.qui !== id) {
      h += (q.choix || []).map(function (c) { return '<div class="choice"><b>' + esc(c.lettre) + '</b>' + esc(c.texte) + '</div>'; }).join('') + '<p class="banner">Aide ' + nm(p.qui) + ' à voix basse : c’est lui qui répond.</p>';
    } else if (p.qcm) {
      var multi = q.nb_bonnes > 1;
      h += '<div class="choices">' + (q.choix || []).map(function (c) { return '<button class="choice" data-choice="' + esc(c.lettre) + '"><b>' + esc(c.lettre) + '</b>' + esc(c.texte) + '</button>'; }).join('') + '</div>';
      if (multi) h += '<p class="muted">' + q.nb_bonnes + ' bonnes réponses : touche-les puis valide.</p><button class="btn q w" data-validate="1" style="margin-top:8px">Valider</button>';
      if (duel) h += '<p class="muted">Le premier qui répond juste gagne. Une seule réponse chacun.</p>';
    } else {
      h += '<p class="banner">Réponds <b>à voix haute</b>. Les autres joueurs voient ensuite la réponse attendue et votent.</p><button class="btn q w" data-act="repondu">J’ai répondu</button>';
    }
    if (p.phase === 'repondre' && p.qui === id && !duel && D.moi.cartes.some(function (k) { return k.kind === 'cross'; })) h += '<button class="btn w" style="margin-top:8px" data-act="code" data-a=\'{"kind":"cross"}\'>Cross-docking : une autre question</button>';
    h += ruleBox(RU.forState(D, id, cases));
    openSheet(h, 'q');
    sheet.setAttribute('data-k', 'q'); sheet.setAttribute('data-key', key);
    sel[p.tid] = sel[p.tid] || [];
  }

  function choixSheet() {
    var p = D.p, h = '<h2>' + esc(p.carte) + '</h2>';
    if (p.kind === 'joueur') {
      h += '<p>Choisis un joueur :</p><div class="opts">' + p.options.map(function (o) { return '<button class="btn" data-act="choix" data-a=\'{"v":' + o + '}\'><span class="dot" style="background:' + P(o).couleur + '"></span> ' + nm(o) + '</button>'; }).join('') + '</div>';
    } else if (p.kind === 'case') {
      h += '<p>Choisis ta case d’arrivée :</p><div class="opts">' + p.options.map(function (o) { return '<button class="btn sm" data-act="choix" data-a=\'{"v":' + o + '}\'>' + esc(cases[o].nom) + '</button>'; }).join('') + '</div>';
    } else {
      var names = p.options_noms || {};
      if (p.e.k === 'echange') {
        h += '<label for="v2"><b>Le titre que tu donnes</b></label><select id="v2">' + p.mine.map(function (o) { return '<option value="' + o + '">' + esc(names[o]) + '</option>'; }).join('') + '</select><p><b>Le titre que tu prends</b></p>';
      } else {
        h += '<p>' + (p.e.k === 'fusion' ? 'Le titre que tu rachètes (au prix d’achat) :' : 'Le titre que tu prends :') + '</p>';
      }
      h += '<div class="opts">' + p.options.map(function (o) { return '<button class="btn sm" data-titrechoix="' + o + '">' + esc(names[o]) + '</button>'; }).join('') + '</div>';
    }
    openSheet(h + '<button class="btn w" style="margin-top:10px" data-close>Plus tard</button>');
  }

  function offreSheet(tid) {
    var t = D.moi.titres.filter(function (x) { return x.id === tid; })[0];
    var others = D.joueurs.filter(function (j) { return j.id !== me() && !j.elim; });
    openSheet('<h2>Proposer ' + esc(t.nom) + '</h2><label for="oj"><b>À qui ?</b></label><select id="oj">' + others.map(function (j) { return '<option value="' + j.id + '">' + esc(j.prenom) + '</option>'; }).join('') + '</select>' +
      '<label for="op" style="display:block;margin-top:10px"><b>Prix ($)</b></label><input id="op" type="number" inputmode="numeric" min="0" step="10" value="' + t.prix + '"><div class="row" style="margin-top:12px"><button class="btn y" data-sendoffer="' + tid + '">Envoyer l’offre</button><button class="btn" data-close>Annuler</button></div>');
  }

  /** Demande d'achat du titre d'un autre joueur, ou contre-offre (prix). */
  function demandeSheet(tid) {
    var i = caseIndexOfTitre(tid), c = cases[i] || {}, o = (D.props || {})[i] || {};
    openSheet('<h2>Acheter ' + esc(c.nom) + '</h2><p>Titre de <b>' + nm(o.o) + '</b>' + (o.h ? ' (hypothéqué)' : '') + '. Prix d’achat à la banque : ' + c.prix + ' $. Propose un prix : ' + nm(o.o) + ' peut accepter, refuser ou faire une contre-offre.</p>' +
      '<label for="dp"><b>Ton prix ($)</b></label><input id="dp" type="number" inputmode="numeric" min="0" step="10" value="' + c.prix + '"><p class="muted">Tu as ' + (P(me()) || {}).argent + ' $.</p><div class="row" style="margin-top:12px"><button class="btn y" data-senddemande="' + tid + '">Envoyer la demande</button><button class="btn" data-close>Annuler</button></div>');
  }
  function contreSheet(oid) {
    var o = (D.offres || []).filter(function (x) { return x.id === oid; })[0]; if (!o) return;
    var c = cases[caseIndexOfTitre(o.titre)] || {};
    openSheet('<h2>Contre-offre</h2><p>' + esc(c.nom) + ' : ' + nm(o.de) + ' propose ' + o.prix + ' $. Quel prix proposes-tu ?</p><label for="cp"><b>Ton prix ($)</b></label><input id="cp" type="number" inputmode="numeric" min="0" step="10" value="' + o.prix + '"><div class="row" style="margin-top:12px"><button class="btn y" data-sendcontre="' + oid + '">Envoyer</button><button class="btn" data-close>Annuler</button></div>');
  }

  function hotlineSheet() {
    var others = D.joueurs.filter(function (j) { return j.id !== me() && !j.elim; });
    openSheet('<h2>Hotline logistique</h2><p>Qui t’aide ? Il voit la question sur son téléphone. Si ta réponse est juste, tu lui verses 50 $.</p><div class="opts">' + others.map(function (j) { return '<button class="btn" data-act="code" data-a=\'{"kind":"hotline","aide":' + j.id + '}\'>' + esc(j.prenom) + '</button>'; }).join('') + '</div>');
  }

  /** Pions sur une case : prénom, argent, état. */
  function pawnSheet(pos) {
    var c = cases[pos], js = D.joueurs.filter(function (j) { return !j.elim && j.pos === pos; });
    var h = '<h2>' + esc(c.nom) + '</h2><p class="muted" style="margin-top:0">' + (js.length > 1 ? js.length + ' pions sur cette case' : 'Pion sur cette case') + '</p><div class="plist">' + js.map(function (j) {
      return '<div class="prow' + (j.id === D.tour ? ' cur' : '') + '"><span class="ini" style="display:inline-block;width:32px;height:32px;border-radius:50%;background:' + j.couleur + ';color:#fff;font:800 15px/32px var(--disp);text-align:center">' + esc(j.prenom.charAt(0).toUpperCase()) + '</span><span class="nm">' + esc(j.prenom) + (j.id === me() ? ' (toi)' : '') + '<small>' + (j.id === D.tour ? 'C’est son tour' : '') + (j.qin ? ' · en quarantaine' : '') + (j.skip ? ' · passe son prochain tour' : '') + '</small></span><span class="money">' + j.argent + ' $</span></div>';
    }).join('') + '</div>';
    openSheet(h + '<div class="row" style="margin-top:12px"><button class="btn" data-case="' + pos + '">Voir la case</button><button class="btn y" data-close>Fermer</button></div>');
  }

  function caseSheet(i) {
    var c = cases[i], pr = (D.props || {})[i], o = pr ? P(pr.o) : null;
    var h = '<h2>' + esc(c.nom) + '</h2>';
    if (c.type === 'titre') h += '<p>' + (c.kind === 'service' ? 'Service complémentaire' : esc(c.groupe)) + ' · prix <b>' + c.prix + ' $</b> · frais ' + (c.kind === 'service' ? '50 à 250 $ selon le nombre de services' : c.frais + ' $ (×2 avec le groupe complet)') + '</p><p>' + (o ? 'À <b>' + esc(o.prenom) + '</b>' + (pr.h ? ' (hypothéquée : pas de frais)' : '') : 'Libre') + '</p>';
    else if (c.type === 'taxe') h += '<p>Paie ' + c.montant + ' $ à la banque.</p>';
    else if (c.type === 'battle') h += '<p>Duel sur une question : le premier qui répond juste reçoit ' + c.mise + ' $ de l’autre.</p>';
    else h += '<p>' + { go: 'Tu reçois 200 $ à chaque passage.', chance: 'Tu tires une carte Chance.', quarantaine: 'Une question à chaque tour pour sortir (3 tours au maximum).', stockage: 'Tu passes ton prochain tour.', express: 'Tu avances jusqu’à GO, sans les 200 $.' }[c.type] + '</p>';
    openSheet(h + ruleBox(RU.forCase(c), 'La règle') + '<button class="btn w" data-close>Fermer</button>');
  }

  function reglesSheet() {
    var now = D && D.statut ? RU.forState(D, me(), cases) : ['but'];
 var h = '<button type="button" class="sx" data-close aria-label="Fermer les règles">×</button><h2>Les règles</h2><button class="btn q w" data-intro="0" style="margin-bottom:12px">Revoir la présentation en 6 étapes</button>';
    h += '<div class="rule-now"><p class="lab">En ce moment</p>' + now.map(function (k) { return '<p><b>' + esc(RU.R[k][0]) + '.</b> ' + esc(RU.R[k][1]) + '</p>'; }).join('') + '</div>';
    h += '<p class="lab" style="margin-top:14px">Toutes les règles</p>' + Object.keys(RU.R).filter(function (k) { return now.indexOf(k) < 0; }).map(function (k) { return '<details class="rule"><summary>' + esc(RU.R[k][0]) + '</summary><p>' + esc(RU.R[k][1]) + '</p></details>'; }).join('');
    openSheet(h + '<button class="btn y w" style="margin-top:14px" data-close>Retour au jeu</button>');
  }

  function viewEnd(d) {
    var me2 = d.moi;
    root.innerHTML = '<div class="join"><img class="logo" src="' + esc(C.logo) + '" alt="logiPOLY"><div class="card" style="text-align:center"><h1 style="font-size:22px">Partie terminée</h1><p class="muted">' + esc(d.partie.nom) + ' · plateau ' + d.partie.plateau + '</p></div>' +
      '<div class="plist rank">' + d.classement.map(function (r) { return '<div class="prow' + (r.id === me2 ? ' cur' : '') + (r.elim ? ' out' : '') + '"><span class="nm">' + esc(r.prenom) + '<small>argent ' + r.argent + ' $ · titres ' + r.titres + ' $</small></span><span class="money">' + r.fortune + ' $</span></div>'; }).join('') + '</div>' +
      (d.pdf ? '<a class="btn y w" href="' + esc(d.pdf) + '" target="_blank" rel="noopener">Télécharger le PDF des questions</a><p class="muted" style="text-align:center">Toutes les questions de la partie, avec les réponses : garde-le pour réviser.</p>' : '') +
      (d.partie.online ? '<button class="btn q w" data-go="accueil">Rejouer</button>' : '') + '</div>';
  }

  /* ---------------- Minuteries ---------------- */

  setInterval(function () { diceFx(); if (big && D) updateBig(); }, 500);

  function tickTimers() {
    document.querySelectorAll('[data-until]').forEach(function (el) { el.textContent = Math.max(0, Math.ceil(+el.getAttribute('data-until') - now())); });
    document.querySelectorAll('[data-mmss]').forEach(function (el) { var s = Math.max(0, Math.round(+el.getAttribute('data-mmss') - now())); el.textContent = Math.floor(s / 60) + ' min ' + ('0' + (s % 60)).slice(-2); });
  }
  setInterval(tickTimers, 500);

  /* ---------------- Clics ---------------- */

  document.addEventListener('submit', function (e) {
    e.preventDefault();
    if (e.target.id === 'f-creer') {
      var solo = e.target.getAttribute('data-solo') === '1', col = e.target.querySelector('input[name="couleur"]:checked'), ordis = +document.getElementById('ordis').value;
      var tous = e.target.querySelector('input[name="mtous"]:checked'), mods = [];
      if (tous && tous.value === '0') {
        mods = Array.prototype.map.call(e.target.querySelectorAll('input[name="mod"]:checked'), function (x) { return x.value; });
        if (!mods.length) { toast('Choisis au moins un module, ou « Toute la banque ».'); return; }
      }
      var body = { pseudo: document.getElementById('pseudo').value, couleur: col ? col.value : '', duree: +document.getElementById('duree').value, ordis: ordis, places: solo ? 1 + ordis : +document.getElementById('places').value, niveau: document.getElementById('niveau').value, modules: mods, dev: DEV };
      S.pseudo = body.pseudo; lastCreer = body;
      api('creer', body).then(function (r) { S = { code: r.code, jeton: r.jeton, pseudo: body.pseudo }; save(); cases = null; S.intro = 1; poll(true); })
        .catch(function (er) { viewCreer(solo, er.message); });
      return;
    }
    if (e.target.id === 'f-join') join(document.getElementById('code').value);
    if (e.target.id === 'f-reg') {
      var c = e.target.querySelector('input[name="couleur"]:checked');
      api('register', { code: S.code, prenom: document.getElementById('prenom').value, couleur: c ? c.value : '', dev: DEV })
        .then(function (r) { S.jeton = r.jeton; save(); cases = null; S.intro = 1; poll(true); })
        .catch(function (er) { viewRegister(root._join, er.message); });
    }
  });

  document.addEventListener('click', function (e) {
    var t = e.target.closest('button, a, [data-case]');
    if (!t) { if (e.target.classList.contains('modal')) { if (sheet && /^corr/.test(sheet.getAttribute('data-k') || '')) seen(); else hideSheet(); } return; }
    if (t.dataset.vu) { seen(); return; }
    if (t.dataset.introdone) { try { localStorage.setItem(introKey(), '1'); } catch (er) {} }
    if (t.dataset.intro !== undefined) { introSheet(+t.dataset.intro); return; }
    if (t.hasAttribute('data-close')) { hideSheet(); return; }
    if (t.dataset.undo) {
      var u = D.annuler; if (!u) return;
      openSheet('<h2>Annuler la dernière action ?</h2><p><b>' + esc(u.label) + '</b></p><p class="muted">Le jeu revient à l’état d’avant cette action (argent, titres, pions).</p><button class="btn y w" data-undook="' + u.id + '">Oui, annuler</button><button class="btn w" style="margin-top:8px" data-close>Non</button>');
      return;
    }
    if (t.dataset.undook) {
      closeSheet();
      api('annuler', { jeton: S.jeton, id: +t.dataset.undook }).then(function (r) { toast(r.message || 'Annulé.'); poll(true); }).catch(function (e) { toast(e.message); poll(true); });
      return;
    }
    if (t.dataset.go === 'join') { S = { pseudo: S.pseudo }; save(); viewJoin(); return; }
    if (t.dataset.go === 'salle') { viewSalle(); return; }
    if (t.dataset.go === 'home0') { clearTimeout(salleT); viewJoin(); return; }
    if (t.dataset.go === 'creer') { withCatalogue(function () { viewCreer(false); }); return; }
    if (t.dataset.go === 'ordi') { withCatalogue(function () { viewCreer(false); }); return; }
    if (t.dataset.msel) {
      var ps = t.dataset.msel.split('|'), boxes = document.querySelectorAll('input[name="mod"][data-y="' + ps[0] + '"]');
      boxes.forEach(function (x) { if (ps[1] === '*') x.checked = true; else if (ps[1] === '-') x.checked = false; else if (x.getAttribute('data-o') === ps[1]) x.checked = true; });
      modCount(); return;
    }
    if (t.dataset.go === 'reprendre') { poll(true); return; }
    if (t.dataset.go === 'quitter') { quitOnline(); return; }
    if (t.dataset.go === 'quitter2') { quitOnline(2); return; }
    if (t.dataset.go === 'quitter3') { quitOnline(3); return; }
    if (t.dataset.go === 'accueil') { S = { pseudo: S.pseudo }; save(); D = null; cases = null; viewJoin(); return; }
    if (t.dataset.joincode) { S.code = t.dataset.joincode; save(); api('join', { code: t.dataset.joincode }).then(function (j) { viewRegister(j); }).catch(function (er) { viewSalle(er.message); }); return; }
    if (t.dataset.reclaim) { api('reclaim', { code: S.code, joueur: +t.dataset.reclaim }).then(function (r) { S.jeton = r.jeton; save(); cases = null; poll(true); }).catch(function (er) { toast(er.message); }); return; }
    if (t.dataset.tab) { tab = t.dataset.tab; sig = ''; boardSig = ''; render(); window.scrollTo(0, 0); return; }
    if (t.dataset.big === '1') { openBig(); return; }
    if (t.dataset.big === '0') { closeBig(); return; }
    if (t.dataset.zoom) { bigZoom = Math.max(1, Math.min(2.5, bigZoom + (+t.dataset.zoom) * 0.75)); sizeBig(); return; }
    if (t.dataset.pawn !== undefined && cases) { pawnSheet(+t.dataset.pawn); return; }
    if (t.dataset.case !== undefined && cases) { caseSheet(+t.dataset.case); return; }
    if (t.dataset.sheet === 'q') { qHidden = null; closeSheet(); questionSheet(); return; }
    if (t.dataset.sheet === 'choix') { choixSheet(); return; }
    if (t.dataset.sheet === 'offre') { offreSheet(+t.dataset.titre); return; }
    if (t.dataset.sheet === 'hotline') { hotlineSheet(); return; }
    if (t.dataset.sheet === 'regles') { reglesSheet(); return; }
    if (t.dataset.choice) {
      var p = D.p, s = sel[p.tid] = sel[p.tid] || [], l = t.dataset.choice;
      if (p.q.nb_bonnes > 1) { var k = s.indexOf(l); if (k >= 0) s.splice(k, 1); else s.push(l); t.classList.toggle('sel'); return; }
      sheet.querySelectorAll('.choice').forEach(function (b) { b.disabled = true; }); t.classList.add('sel');
      closeSheet(); act('choisir', { lettres: [l] }); return;
    }
    if (t.dataset.validate) { closeSheet(); act('choisir', { lettres: sel[D.p.tid] || [] }); return; }
    if (t.dataset.bidplus) { var bi = document.getElementById('bid'); bi.value = Math.max(+bi.value || 0, (D.p.m || 0)) + (+t.dataset.bidplus); return; }
    if (t.dataset.bid) { act('encherir', { m: +document.getElementById('bid').value }); return; }
    if (t.dataset.titrechoix) { var v2 = document.getElementById('v2'); closeSheet(); act('choix', { v: +t.dataset.titrechoix, v2: v2 ? +v2.value : 0 }); return; }
    if (t.dataset.demande) { demandeSheet(+t.dataset.demande); return; }
    if (t.dataset.contre) { contreSheet(+t.dataset.contre); return; }
    if (t.dataset.senddemande) { var dq = { titre: +t.dataset.senddemande, prix: +document.getElementById('dp').value }; closeSheet(); act('demande', dq); return; }
    if (t.dataset.sendcontre) { var cq = { offre: +t.dataset.sendcontre, prix: +document.getElementById('cp').value }; closeSheet(); act('contre', cq); return; }
    if (t.dataset.sendoffer) { var a = { titre: +t.dataset.sendoffer, a: +document.getElementById('oj').value, prix: +document.getElementById('op').value }; closeSheet(); act('offre', a); return; }
    if (t.dataset.act) {
      if (t.dataset.confirm && !window.confirm(t.dataset.confirm)) return;
      var args = t.dataset.a ? JSON.parse(t.dataset.a) : {};
      if (sheet && (t.dataset.act === 'vote' || t.dataset.act === 'repondu' || t.dataset.act === 'choix' || t.dataset.act === 'code')) closeSheet();
      act(t.dataset.act, args);
    }
  });

  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && sheet && sheet.getAttribute('data-k') !== 'q') closeSheet(); });
  document.addEventListener('visibilitychange', function () { if (!document.hidden && S.jeton) poll(); });

  /* ---------------- Démarrage ---------------- */
  /* 1.9.0 : pas de zoom (pincer) ; toucher deux fois : bloqué par « touch-action: manipulation » (elp.css). */
  ['gesturestart', 'gesturechange', 'gestureend'].forEach(function (ev) { document.addEventListener(ev, function (e) { e.preventDefault(); }, { passive: false }); });
  /* Pas de zoom, même sur iPhone (Safari ignore user-scalable=no) : pincer bloqué, zoom remis à 1 s'il arrive quand même. */
  document.addEventListener('touchmove', function (e) { if (e.touches && e.touches.length > 1) e.preventDefault(); }, { passive: false });
  (function () {
    var vv = window.visualViewport, m = document.querySelector('meta[name=viewport]');
    if (!vv || !m) return;
    var base = m.getAttribute('content'), t = null;
    vv.addEventListener('resize', function () {
      if (vv.scale <= 1.01) return;
      clearTimeout(t);
      t = setTimeout(function () { m.setAttribute('content', base + ', minimum-scale=1'); setTimeout(function () { m.setAttribute('content', base); }, 60); }, 120);
    });
  })();
  document.addEventListener('change', function (e) {
    var t = e.target; if (!t || t.name !== 'couleur') return;
    document.querySelectorAll('.colors label').forEach(function (l) { l.classList.toggle('sel', !!(l.querySelector('input') || {}).checked); });
  });

  document.addEventListener('touchmove', function (e) { if (e.touches && e.touches.length > 1) e.preventDefault(); }, { passive: false });

  if (C.code && C.code !== S.code) { S = { code: C.code }; save(); }
  if (S.jeton) poll(true);
  else if (S.code || C.code) join(S.code || C.code);
  else viewJoin();
})();
