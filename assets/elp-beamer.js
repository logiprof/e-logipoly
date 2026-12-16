/* e-logiPOLY · vue beamer de l'enseignant : mosaïque de tous les plateaux, zoom sur un plateau. */
(function () {
  'use strict';
  var C = window.ELP_CFG || {}, B = window.ELPBoard, esc = B.esc;
  var root = document.getElementById('elp');
  var D = null, cases = null, view = 'mosaic', offset = 0, sig = '';
  var boards = {}, boardSigs = {}, RU = window.ELPRules;

  /** Présentation des règles en 6 étapes, qui défile toute seule (avant le début). */
  function rulesOff() { try { return localStorage.getItem('elp_beamer_regles') === 'off'; } catch (e) { return false; } }
  function introBox() {
    if (rulesOff()) return '<button class="bshow" data-rules="on">Afficher les règles</button>';
    var L = RU.INTRO, i = Math.floor(Date.now() / 12000) % L.length, st = L[i];
    var body = st.lines ? '<ul>' + st.lines.map(function (l) { return '<li><b>' + esc(l[0]) + '</b> : ' + esc(l[1]) + '</li>'; }).join('') + '</ul>'
      : st.keys.map(function (k) { return '<p>' + (st.keys.length > 1 ? '<b>' + esc(RU.R[k][0]) + '.</b> ' : '') + esc(RU.R[k][1]) + '</p>'; }).join('');
    return '<div class="brules"><button class="bx" data-rules="off" aria-label="Fermer les règles">Fermer ×</button><h3>Les règles · ' + (i + 1) + ' / ' + L.length + '</h3><h2>' + esc(st.titre) + '</h2>' + body +
      '<div class="dots" aria-hidden="true">' + L.map(function (x, k) { return '<i' + (k === i ? ' class="on"' : '') + '></i>'; }).join('') + '</div></div>';
  }
  /** Règle en lien avec ce qui se passe sur ce plateau. */
  function ruleNow(pl) {
    var keys = RU.forState(pl, 0, cases).filter(function (k) { return k !== 'inactif'; }).slice(0, 2);
    return keys.length ? '<div class="brule">' + keys.map(function (k) { return '<p><b>' + esc(RU.R[k][0]) + '.</b> ' + esc(RU.R[k][1]) + '</p>'; }).join('') + '</div>' : '';
  }
  // Tant qu'un plateau attend ses joueurs, la présentation des règles défile.
  setInterval(function () { if (D && D.plateaux.some(function (p) { return p.statut === 'attente' && !p.fin; })) { sig = ''; render(); } }, 12000);

  function api(path, body) {
    body = body || {}; body.groupe = C.groupe;
    return fetch(C.rest + '/' + path, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': C.nonce }, body: JSON.stringify(body) })
      .then(function (r) { return r.json().then(function (j) { if (!r.ok) { var e = new Error(j.message || 'Erreur'); e.status = r.status; throw e; } return j; }); });
  }
  function now() { return Date.now() / 1000 + offset; }
  function plateau(id) { return (D.plateaux || []).filter(function (p) { return p.id === id; })[0]; }
  function P(pl, id) { return (pl.joueurs || []).filter(function (j) { return j.id === id; })[0] || { prenom: '?', couleur: '#8A8F98' }; }

  function poll() {
    api('beamer', { full: cases ? 0 : 1 }).then(function (d) {
      if (d.cases) cases = d.cases;
      offset = d.now - Date.now() / 1000;
      D = d;
      var s = JSON.stringify(d.plateaux.map(function (p) { var c = Object.assign({}, p); delete c.now; delete c.actif; return c; })) + view + JSON.stringify(d.plateaux.map(function (p) { return !!(p.corr && p.corr.fin > now()); }));
      if (s !== sig) { sig = s; render(); }
      setTimeout(poll, 2000);
    }).catch(function (e) {
      root.innerHTML = '<div class="bbar"><h1>e-logiPOLY</h1></div><p style="padding:20px">' + esc(e.message) + ' — rechargez la page.</p>';
      setTimeout(poll, 5000);
    });
  }

  function rollingText(pl) { var ev = pl.lance || pl.dernier; return ev && ev.type === 'des' ? esc(P(pl, ev.j).prenom) + ' lance les dés…' : ''; }

  function rollText(pl) { var ev = pl.lance; return ev && ev.type === 'des' ? esc(P(pl, ev.j).prenom) + ' fait ' + (ev.des[0] + ev.des[1]) : evText(pl); }
  function evText(pl) {
    var ev = pl.dernier, c = pl.corr;
    if (c && c.fin > now()) return 'Correction : ' + esc(((c.reponse || []).join(' / ')) || ((c.choix || []).filter(function (x) { return (c.bonnes || []).indexOf(x.lettre) >= 0; }).map(function (x) { return x.texte; }).join(' / ')));
    if (!ev) return pl.statut === 'attente' ? 'En attente des joueurs' : '';
    var n = function (id) { return esc(P(pl, id).prenom); };
    switch (ev.type) {
      case 'des': return n(ev.j) + ' fait ' + (ev.des[0] + ev.des[1]);
      case 'chance': return n(ev.j) + ' : « ' + esc(ev.titre) + ' »';
      case 'verdict': return n(ev.j) + (ev.juste ? ' répond juste' : ' se trompe');
      case 'achat': return n(ev.j) + ' achète ' + esc((cases[ev.case] || {}).nom || '');
      case 'faillite': return n(ev.j) + ' fait faillite';
      case 'tour': return 'Au tour de ' + n(ev.j);
      case 'debut': return 'La partie commence !';
      case 'fin': return 'Partie terminée';
    }
    return '';
  }

  function ranking(pl, big) {
    var js = pl.classement || [];
    return js.map(function (r, k) {
      var j = P(pl, r.id); if (r.couleur) j = { couleur: r.couleur };
      return '<div class="brow' + (r.id === pl.tour && pl.statut === 'jeu' ? ' cur' : '') + (r.elim ? ' out' : '') + '"><span class="dot" style="background:' + j.couleur + '"></span><span class="nm">' + (pl.fin ? (k + 1) + '. ' : '') + esc(r.prenom) + '</span>' +
        '<span class="money">' + (big ? r.argent + ' $' : r.fortune + ' $') + '</span>' + (big ? '<span class="muted" style="width:150px;text-align:right">fortune ' + r.fortune + ' $</span>' : '') + '</div>';
    }).join('') || '<p class="muted">Aucun joueur pour l’instant.</p>';
  }

  function boardFor(pl, mode) {
    var key = pl.id + mode, bsig = String((cases || []).length);
    var el = boards[key];
    if (!el || boardSigs[key] !== bsig) {
      var tmp = document.createElement('div');
      tmp.innerHTML = B.render(cases || [], pl, { mode: mode, services: C.services, logo: C.logo });
      el = tmp.firstChild; boards[key] = el; boardSigs[key] = bsig;
    }
    B.placePawns(el, pl, 0);
    B.showRoll(el, pl, rollText(pl), now(), rollingText(pl));
    return el;
  }

  function render() {
    if (!D) return;
    var zoom = view.indexOf('zoom:') === 0 ? plateau(+view.slice(5)) : null;
    var h = '<div class="bbar"><img src="' + esc(C.logo_sombre) + '" alt="logiPOLY"><h1>' + esc(D.nom || '') + (zoom ? ' · plateau ' + zoom.partie.plateau : '') + '</h1>';
    if (zoom) {
      h += '<button class="btn sm" data-view="mosaic">Tous les plateaux</button>';
      if (zoom.statut === 'attente' && (zoom.joueurs || []).length >= 2) h += '<button class="btn y sm" data-op="demarrer" data-p="' + zoom.id + '">Démarrer ce plateau</button>';
      if (zoom.statut === 'jeu') h += '<button class="btn sm" data-op="passer" data-p="' + zoom.id + '">Passer le tour</button>';
      if (zoom.annuler) h += '<button class="btn sm" data-undo="' + zoom.annuler.id + '" data-p="' + zoom.id + '" title="Annuler la dernière action de ce plateau">↶ Annuler : ' + esc(zoom.annuler.label) + '</button>';
      if ((zoom.joueurs || []).some(function (j) { return !j.elim; })) h += '<select id="retirer" aria-label="Retirer un joueur" style="width:auto;min-height:40px"><option value="">Retirer un joueur…</option>' + zoom.joueurs.filter(function (j) { return !j.elim; }).map(function (j) { return '<option value="' + j.id + '">' + esc(j.prenom) + '</option>'; }).join('') + '</select>';
    }
    if (D.plateaux.some(function (p) { return !p.fin; })) h += D.plateaux.some(function (p) { return p.fin_tour; }) ? '<span class="btn sm" style="cursor:default">Dernier tour de table…</span><button class="btn sm ko" data-end="now">Terminer tout de suite</button>' : '<button class="btn sm ko" data-end="tour">Terminer la partie</button>';
    h += '<a class="btn sm" href="' + esc(C.retour) + '">Résultats</a></div>';
    if (zoom) h += zoomView(zoom); else h += mosaic();
    root.innerHTML = h;
    root.querySelectorAll('[data-board]').forEach(function (ph) {
      var pl = plateau(+ph.getAttribute('data-board'));
      if (pl && !pl.fin) { var el = boardFor(pl, ph.getAttribute('data-mode')); ph.appendChild(el); B.placePawns(el, pl, 0); }
    });
    tickTimers();
  }

  function mosaic() {
    var waiting = D.plateaux.some(function (p) { return p.statut === 'attente' && !p.fin; });
    return '<div class="mosaic">' + (waiting ? introBox() : '') + D.plateaux.map(function (pl) {
      if (pl.fin) { var w = (pl.classement || [])[0]; return '<div class="tile"><div><h2>Plateau ' + pl.partie.plateau + '</h2><p class="muted">Partie terminée</p>' + (w ? '<p style="font-family:var(--disp);font-weight:800;font-size:26px;color:var(--jaune);margin:8px 0 0">' + esc(w.prenom) + ' gagne !</p><p class="muted">Fortune : ' + w.fortune + ' $</p>' : '') + '</div><div class="side"><h2>Classement final</h2>' + ranking(pl) + '</div></div>'; }
      var cur = pl.statut === 'jeu' ? P(pl, pl.tour) : null;
      return '<div class="tile" data-view="zoom:' + pl.id + '"><div data-board="' + pl.id + '" data-mode="mini"></div><div class="side"><h2>Plateau ' + pl.partie.plateau + ' <button class="btn sm y" data-view="zoom:' + pl.id + '" style="float:right">Agrandir</button></h2><p style="margin:0"><span class="code">' + esc(pl.partie.code) + '</span> ' +
        (pl.statut === 'attente' ? '<span class="muted">en attente · ' + (pl.joueurs || []).length + ' joueur(s)</span>' : '') + '</p>' +
        (cur ? '<p style="margin:0"><span class="dot" style="background:' + cur.couleur + '"></span> Au tour de <b>' + esc(cur.prenom) + '</b></p>' : '') + ranking(pl) + '<p class="muted" style="margin:0">' + evText(pl) + '</p></div></div>';
    }).join('') + '</div>';
  }

  function zoomView(pl) {
    if (pl.fin) return '<div class="zoom"><div class="zpanel"><div class="box"><h3>Classement final</h3>' + ranking(pl, true) + '</div></div></div>';
    var h = '<div class="zoom"><div class="bw" data-board="' + pl.id + '" data-mode="beamer"></div><div class="zpanel">';
    var p = pl.p, ev = pl.dernier && pl.dernier.avant && pl.dernier.avant.type === 'chance' ? pl.dernier.avant : pl.dernier, n = function (id) { return esc(P(pl, id).prenom); }; // 1.13.0 : carte Chance gardée dans « avant »
    if (pl.statut === 'attente') {
      h += introBox();
      h += '<div class="box"><h3>Rejoindre ce plateau</h3><p style="font-size:20px;margin:0">Code <span class="code" style="font-size:28px;font-family:var(--disp);font-weight:800;background:var(--jaune);color:var(--ink);padding:2px 12px;border-radius:8px">' + esc(pl.partie.code) + '</span></p><p class="muted">Scannez le QR code de la fiche, ou ouvrez ' + esc(C.app) + '</p></div>';
    }
    var c = pl.corr;
    if (c && c.fin > now()) {
      var who = c.duel && c.duel.length > 1 ? 'Duel : ' + (c.juste ? n(c.j) + ' gagne' : 'personne n’a juste') : n(c.j) + (c.juste ? ' a répondu juste' : ' s’est trompé');
      h += '<div class="bcorr' + (c.juste ? '' : ' ko') + '"><p style="margin:0;display:flex;justify-content:space-between;font-weight:800;font-size:20px"><span>Correction · ' + who + '</span><span class="timer" data-until="' + c.fin + '"></span></p>' +
        (c.repere ? '<p class="muted" style="margin:4px 0 0">' + esc(c.repere) + (c.theme ? ' · ' + esc(c.theme) : '') + '</p>' : '') +
        '<p class="qtext">' + esc(c.texte) + '</p>' + (c.contenu ? '<div class="qcontent">' + c.contenu + '</div>' : '') +
        ((c.choix || []).length ? '<div class="clist">' + c.choix.map(function (x) { var g = (c.bonnes || []).indexOf(x.lettre) >= 0, k = (c.choisis || []).indexOf(x.lettre) >= 0; return '<div class="cchoice' + (g ? ' good' : (k ? ' bad' : '')) + '"><b>' + esc(x.lettre) + '</b><span>' + esc(x.texte) + '</span>' + (g ? '<em>Bonne réponse</em>' : (k ? '<em>Choisie</em>' : '')) + '</div>'; }).join('') + '</div>' : '') +
        ((c.reponse || []).length ? '<div class="answer"><b>Réponse attendue</b>' + c.reponse.map(esc).join('<br>') + '</div>' : '') +
        (c.explication ? '<p class="expl" style="font-size:17px">' + esc(c.explication) + '</p>' : '') + '</div>';
    } else if (p && p.type === 'question') {
      var q = p.q, who = p.duel && p.duel.length ? 'Duel : ' + p.duel.map(n).join(' contre ') : n(p.qui) + ' répond';
      h += '<div class="bq"><p style="margin:0 0 6px;display:flex;justify-content:space-between;font-weight:700"><span>' + who + (p.phase === 'vote' ? ' · vote des joueurs' : '') + '</span><span class="timer" data-until="' + p.fin + '"></span></p>' +
        (q.repere ? '<p class="muted" style="margin:0 0 6px;color:#CDEAEC">' + esc(q.repere) + (q.theme ? ' · ' + esc(q.theme) : '') + '</p>' : '') +
        '<p class="qtext">' + esc(q.texte) + '</p>' + (q.contenu ? '<div class="qcontent">' + q.contenu + '</div>' : '') + (q.image ? '<img class="qimg" src="' + esc(q.image) + '" alt="" style="max-height:220px">' : '') +
        '<div class="choices">' + (q.choix || []).map(function (c) { return '<div class="choice"><b>' + esc(c.lettre) + '</b>' + esc(c.texte) + '</div>'; }).join('') + '</div></div>';
    } else if (ev && ev.type === 'verdict' && now() - ev.t < 25) {
      h += '<div class="bq"><p style="margin:0 0 6px;font-weight:700">' + n(ev.j) + (ev.juste ? ' : juste !' : ' : faux') + (ev.votes ? ' (' + esc(ev.votes) + ')' : '') + '</p><p class="qtext">' + esc(ev.texte) + '</p>' +
        '<div class="answer" style="color:var(--ink)"><b>Réponse attendue</b>' + (ev.reponse || []).map(esc).join('<br>') + '</div>' + (ev.explication ? '<p>' + esc(ev.explication) + '</p>' : '') + '</div>';
    } else if (ev && ev.type === 'chance' && now() - ev.t < 25) {
      h += '<div class="bchance"><p style="margin:0;font-weight:700;letter-spacing:.1em;font-size:13px">CARTE CHANCE · ' + n(ev.j) + '</p><h2 style="color:#fff;font-size:26px;margin:6px 0">' + esc(ev.titre) + '</h2><p style="font-size:18px;margin:0">' + esc(ev.texte) + '</p></div>';
    } else if (p && p.type === 'enchere') {
      h += '<div class="box"><h3>Enchères · <span class="timer" data-until="' + p.fin + '"></span> s</h3><p style="font-size:22px;margin:0">' + esc((cases[p.case] || {}).nom) + ' : ' + (p.best ? n(p.best) + ' propose <b class="money">' + p.m + ' $</b>' : 'pas encore d’offre') + '</p></div>';
    }
    if (pl.statut === 'jeu') h += ruleNow(pl);
    h += '<div class="box"><h3>Joueurs</h3>' + ranking(pl, true) + '</div>';
    h += '<div class="box"><h3>Journal</h3><ul class="blog">' + (pl.log || []).slice(0, 10).map(function (l) { return '<li>' + esc(l[1]) + '</li>'; }).join('') + '</ul></div>';
    return h + '</div></div>';
  }

  function tickTimers() {
    document.querySelectorAll('[data-until]').forEach(function (el) { el.textContent = Math.max(0, Math.ceil(+el.getAttribute('data-until') - now())); });
  }
  setInterval(tickTimers, 500);
  setInterval(function () { if (!D) return; document.querySelectorAll('[data-board]').forEach(function (ph) { var pl = plateau(+ph.getAttribute('data-board')), b = ph.querySelector('.elp-board'); if (pl && b) B.showRoll(b, pl, rollText(pl), now(), rollingText(pl)); }); }, 500);

  document.addEventListener('click', function (e) {
    var r = e.target.closest('[data-rules]');
    if (r) { try { localStorage.setItem('elp_beamer_regles', r.dataset.rules); } catch (er) {} sig = ''; render(); return; }
    var t = e.target.closest('[data-view],[data-op],[data-end],[data-undo]');
    if (!t) return;
    if (t.dataset.view) { view = t.dataset.view; sig = ''; render(); return; }
    if (t.dataset.op) { api('beamer_act', { op: t.dataset.op, plateau: +t.dataset.p }).then(function () { sig = ''; }).catch(function (er) { alert(er.message); }); return; }
    if (t.dataset.undo) {
      if (!confirm('Annuler la dernière action de ce plateau ? Le jeu revient à l’état d’avant (argent, titres, pions).')) return;
      api('beamer_act', { op: 'annuler', plateau: +t.dataset.p, id: +t.dataset.undo }).then(function () { sig = ''; }).catch(function (er) { alert(er.message); });
      return;
    }
    if (t.dataset.end === 'tour') {
      if (!confirm('Terminer la partie ? Chaque plateau finit son tour de table (tout le monde joue le même nombre de tours), puis le classement final s’affiche.')) return;
      api('beamer_act', { op: 'terminer', mode: 'tour', confirmation: 'TERMINER' }).then(function () { sig = ''; }).catch(function (er) { alert(er.message); });
    } else if (t.dataset.end) {
      if (!confirm('Terminer tout de suite, sur tous les plateaux ? Les joueurs n’auront peut-être pas joué le même nombre de tours.')) return;
      if (!confirm('Vraiment terminer ? Cette action ne peut pas être annulée.')) return;
      api('beamer_act', { op: 'terminer', confirmation: 'TERMINER' }).then(function () { sig = ''; }).catch(function (er) { alert(er.message); });
    }
  });
  document.addEventListener('change', function (e) {
    if (e.target.id === 'retirer' && e.target.value) {
      var zoom = plateau(+view.slice(5)), j = P(zoom, +e.target.value);
      if (confirm('Retirer ' + j.prenom + ' de la partie ? Ses titres reviennent à la banque.')) api('beamer_act', { op: 'retirer', plateau: zoom.id, joueur: j.id }).then(function () { sig = ''; }).catch(function (er) { alert(er.message); });
      e.target.value = '';
    }
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && view !== 'mosaic') { view = 'mosaic'; sig = ''; render(); } });

  poll();
})();
