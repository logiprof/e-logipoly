/* e-logiPOLY : dessin du plateau (téléphone, beamer, miniatures). Grille de 13 unités : coins 2×2, cases 1×2. */
(function () {
  'use strict';

  var TYPE_BG = { chance: '#C4561B', battle: '#0E7C86', taxe: '#F4F2EC', go: '#FFE500', quarantaine: '#B3261E', stockage: '#F4F2EC', express: '#23272D', vide: '#F4F2EC' };

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
  }

  /** Position d'une case dans la grille : x, y, w, h (unités) et côté (bas, gauche, haut, droite, coin). */
  function geo(i) {
    if (i === 0) return { x: 11, y: 11, w: 2, h: 2, side: 'coin', rot: -45 };
    if (i < 10) return { x: 11 - i, y: 11, w: 1, h: 2, side: 'bas', rot: 0 };
    if (i === 10) return { x: 0, y: 11, w: 2, h: 2, side: 'coin', rot: 45 };
    if (i < 20) return { x: 0, y: 21 - i, w: 2, h: 1, side: 'gauche', rot: 90 };
    if (i === 20) return { x: 0, y: 0, w: 2, h: 2, side: 'coin', rot: 135 };
    if (i < 30) return { x: i - 19, y: 0, w: 1, h: 2, side: 'haut', rot: 0 };
    if (i === 30) return { x: 11, y: 0, w: 2, h: 2, side: 'coin', rot: -135 };
    return { x: 11, y: i - 29, w: 2, h: 1, side: 'droite', rot: -90 };
  }

  /** Centre d'une case (unités), pour les pions. */
  function center(i) {
    var g = geo(i);
    return { x: g.x + g.w / 2, y: g.y + g.h / 2 };
  }

  var ICONS = {
    chance: '<path d="M13 2L4 14h7l-1 8 9-12h-7z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>',
    battle: '<path d="M4 4l10 10M4 4v4M4 4h4M20 4L10 14M20 4v4M20 4h-4M7 15l2 2-3 3-2-2zM17 15l-2 2 3 3 2-2z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>',
    taxe: '<path d="M6 3h12v18l-2-1.5L14 21l-2-1.5L10 21l-2-1.5L6 21zM9 8h6M9 12h6M9 16h3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>',
    quarantaine: '<path d="M6 11h12v9H6zM8.5 11V8a3.5 3.5 0 0 1 7 0v3M12 15v2" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>',
    stockage: '<path d="M4 3v18M20 3v18M4 9h16M4 15h16M7 6h4v3H7zM13 12h4v3h-4zM7 18h5v3H7z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>',
    express: '<path d="M2 6h11v10H2zM13 9h4l3 3v4h-7M6 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM17 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>',
    go: '<path d="M22 12H3M10 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/>'
  };
  function icon(name, size) {
    return '<svg class="elp-ic" width="' + size + '" height="' + size + '" viewBox="0 0 24 24" aria-hidden="true">' + (ICONS[name] || '') + '</svg>';
  }

  function dieFace(n) {
    var P = { 1: [5], 2: [1, 9], 3: [1, 5, 9], 4: [1, 3, 7, 9], 5: [1, 3, 5, 7, 9], 6: [1, 3, 4, 6, 7, 9] }[n] || [];
    var h = '<span class="elp-die">';
    for (var k = 1; k <= 9; k++) h += '<i' + (P.indexOf(k) >= 0 ? ' class="on"' : '') + '></i>';
    return h + '</span>';
  }

  /**
   * HTML du plateau.
   * opts : mode ('phone' | 'beamer' | 'mini'), me (id), services (url des icônes), logo, centre (HTML au centre).
   */
  function render(cases, st, opts) {
    opts = opts || {};
    var mode = opts.mode || 'phone';
    var players = {};
    (st.joueurs || []).forEach(function (j) { players[j.id] = j; });
    var props = st.props || {};
    var h = '<div class="elp-board elp-' + mode + '">';
    cases.forEach(function (c) {
      var g = geo(c.i), cls = 'elp-case elp-' + g.side + ' t-' + c.type;
      var style = 'left:' + (g.x / 13 * 100) + '%;top:' + (g.y / 13 * 100) + '%;width:' + (g.w / 13 * 100) + '%;height:' + (g.h / 13 * 100) + '%;';
      var pr = props[c.i], owner = pr ? players[pr.o] : null;
      if (c.type === 'titre' && c.kind === 'service') cls += ' k-service';
      if (pr && pr.h) cls += ' hypo';
      var inner = '';
      if (g.side === 'coin') {
        var big = { go: 'GO', quarantaine: 'Zone quarantaine', stockage: 'Stockage temporaire', express: 'Livraison express' }[c.type] || c.nom;
        inner = '<div class="elp-corner" style="transform:rotate(' + g.rot + 'deg)">' + (c.type === 'go' ? '<b class="elp-go">GO</b>' + icon('go', 0) : icon(c.type, 0) + '<b>' + esc(big) + '</b>') + '</div>';
        style += 'background:' + TYPE_BG[c.type] + ';';
      } else {
        var band = '', body = '';
        if (c.type === 'titre') {
          band = c.kind === 'service' ? '#8A8F98' : (c.couleur || '#8A8F98');
          var logo = c.kind === 'service' ? (opts.services ? '<img src="' + esc(opts.services) + ({ 'Port maritime': 'port-maritime', 'Dédouanement': 'dedouanement', 'Terminal conteneurs': 'terminal-conteneur', 'Centre courrier': 'centre-courrier', 'Transbordement': 'transbordement' }[c.nom] || 'port-maritime') + '.png" alt="">' : '') : (c.logo ? '<img src="' + esc(c.logo) + '" alt="">' : '');
          body = '<span class="n">' + esc(c.nom) + '</span>' + (mode !== 'mini' ? '<span class="lg">' + logo + '</span>' : '') + '<span class="pr">' + c.prix + ' $</span>';
        } else if (c.type === 'chance') {
          body = icon('chance', 0) + '<span class="n">Chance</span>';
        } else if (c.type === 'battle') {
          body = '<span class="n">Battle</span>' + icon('battle', 0) + '<span class="pr">' + c.mise + ' $</span>';
        } else if (c.type === 'taxe') {
          body = '<span class="n">' + esc(c.nom) + '</span>' + icon('taxe', 0) + '<span class="pr">' + c.montant + ' $</span>';
        } else {
          body = '<span class="n">' + esc(c.nom || '') + '</span>';
        }
        if (c.type !== 'titre') style += 'background:' + TYPE_BG[c.type] + ';';
        inner = '<div class="elp-in" style="transform:rotate(' + g.rot + 'deg)">' +
          (band ? '<i class="band" style="background:' + band + '"></i>' : '') + body +
          (owner ? '<i class="own" style="background:' + owner.couleur + '"></i>' : '') + '</div>';
      }
      h += '<button type="button" class="' + cls + '" data-case="' + c.i + '" style="' + style + '" aria-label="' + esc(c.nom || c.type) + (owner ? ', à ' + esc(owner.prenom) : '') + '">' + inner + '</button>';
    });
    // Centre
    h += '<div class="elp-center">' + (opts.centre || '') + '</div>';
    return h + '</div>';
  }

  /** Place les pions (les éléments existants glissent jusqu'à leur nouvelle case). */
  function placePawns(board, st, me) {
    if (!board) return;
    var byCase = {}, seen = {};
    (st.joueurs || []).forEach(function (j) { if (!j.elim) (byCase[j.pos] = byCase[j.pos] || []).push(j); });
    Object.keys(byCase).forEach(function (pos) {
      var list = byCase[pos], c = center(+pos);
      list.forEach(function (j, k) {
        // Plusieurs pions : répartis le long de la case (3 rangs, 2 colonnes au-delà de 3 pions).
        var g = geo(+pos), n = list.length, along = n === 1 ? 0 : ((k % 3) - (Math.min(n, 3) - 1) / 2) * 0.6, across = n > 3 ? (k < 3 ? -0.24 : 0.24) : 0;
        var vertical = g.h > g.w || g.side === 'coin';
        var dx = vertical ? across : along, dy = vertical ? along : across;
        var el = board.querySelector('.elp-pawn[data-j="' + j.id + '"]');
        if (!el) {
          el = document.createElement('button');
          el.type = 'button';
          el.className = 'elp-pawn';
          el.setAttribute('data-j', j.id);
          board.appendChild(el);
        }
        el.setAttribute('data-pawn', pos);
        el.textContent = String(j.prenom || '?').charAt(0).toUpperCase();
        el.setAttribute('aria-label', 'Pion de ' + j.prenom + (j.id === me ? ' (toi)' : ''));
        el.style.left = ((c.x + dx) / 13 * 100) + '%';
        el.style.top = ((c.y + dy) / 13 * 100) + '%';
        el.style.background = j.couleur;
        el.title = j.prenom;
        el.classList.toggle('cur', j.id === st.tour);
        el.classList.toggle('me', j.id === me);
        seen[j.id] = 1;
      });
    });
    board.querySelectorAll('.elp-pawn').forEach(function (el) { if (!seen[el.getAttribute('data-j')]) el.remove(); });
  }

  function dice(d) {
    if (!d || !d[0]) return '';
    return '<div class="elp-dice">' + dieFace(d[0]) + dieFace(d[1]) + '</div>';
  }

  window.ELPBoard = { render: render, placePawns: placePawns, geo: geo, dice: dice, die: dieFace, icon: icon, esc: esc };
})();
