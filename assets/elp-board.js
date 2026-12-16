/* e-logiPOLY : le plateau à l'écran, dessiné comme le plateau imprimé (charte logiPOLY, centre « entrepôt vu de dessus »).
   Le plateau est construit à 2000 × 2000 px (1 px = 0,25 mm du plateau imprimé), puis mis à l'échelle de l'écran. */
(function () {
  'use strict';

  var S = 2000, F = 14, C = 270, GAP = 6, L = S - 2 * F - 2 * C - 2 * GAP, CW = (L - 8 * GAP) / 9, X0 = F + C + GAP;
  var AX = "font-family:'Archivo Expanded','Arial Black',sans-serif";

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
  }

  /* Ordre des cases dans chaque rangée (de gauche à droite avant rotation) : bas 0°, gauche 90°, haut 180°, droite −90°. */
  var ROWS = [
    { idx: [9, 8, 7, 6, 5, 4, 3, 2, 1], rot: 0, cx: S / 2, cy: S - F - C / 2 },
    { idx: [19, 18, 17, 16, 15, 14, 13, 12, 11], rot: 90, cx: F + C / 2, cy: S / 2 },
    { idx: [29, 28, 27, 26, 25, 24, 23, 22, 21], rot: 180, cx: S / 2, cy: F + C / 2 },
    { idx: [39, 38, 37, 36, 35, 34, 33, 32, 31], rot: -90, cx: S - F - C / 2, cy: S / 2 }
  ];

  /** Centre d'une case, en px du plateau (pour les pions) et sens de la rangée. */
  function center(i) {
    i = ((i % 40) + 40) % 40;
    var corners = { 0: [S - F - C / 2, S - F - C / 2], 10: [F + C / 2, S - F - C / 2], 20: [F + C / 2, F + C / 2], 30: [S - F - C / 2, F + C / 2] };
    if (corners[i]) return { x: corners[i][0], y: corners[i][1], vertical: true };
    for (var r = 0; r < 4; r++) {
      var p = ROWS[r].idx.indexOf(i);
      if (p < 0) continue;
      var off = -L / 2 + p * (CW + GAP) + CW / 2; // position le long de la rangée, avant rotation
      var a = ROWS[r].rot * Math.PI / 180;
      return { x: ROWS[r].cx + off * Math.cos(a), y: ROWS[r].cy + off * Math.sin(a), vertical: r === 0 || r === 2 };
    }
    return { x: S / 2, y: S / 2, vertical: true };
  }

  var SYM = {
    violet: '<path d="M12 2.5l2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17.4l-5.9 3.1 1.2-6.5-4.8-4.6 6.6-.9z" fill="C"/>',
    bleu: '<path d="M15.5 3.5A9 9 0 1 0 20.5 16 7.2 7.2 0 0 1 15.5 3.5z" fill="C"/>',
    rose: '<path d="M6 3.5l14 8.5-14 8.5z" fill="C"/>',
    orange: '<circle cx="12" cy="12" r="8.5" fill="C"/>',
    rouge: '<rect x="4" y="4" width="16" height="16" rx="2" fill="C"/>',
    jaune: '<path d="M3 18a9 9 0 0 1 18 0h-4.5a4.5 4.5 0 0 0-9 0z" fill="C"/>',
    vert: '<path d="M12 2l9 10-9 10-9-10z" fill="C"/>'
  };
  var DARK_TEXT = { bleu: 1, orange: 1, jaune: 1, vert: 1 };
  var ICON = {
    bolt: '<path d="M13 2L4 14h7l-1 8 9-12h-7z" fill="none" stroke="C" stroke-width="2" stroke-linejoin="round"/>',
    swords: '<path d="M4 4l10 10M4 4v4M4 4h4M20 4L10 14M20 4v4M20 4h-4M12.5 17.5l-3-3M11.5 14.5l3-3M7 15l2 2-3 3-2-2zM17 15l-2 2 3 3 2-2z" fill="none" stroke="C" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>',
    leaf: '<path d="M5 19c0-9 6-14 15-14 0 9-5 15-14 15M5 19l8-8" fill="none" stroke="C" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>',
    receipt: '<path d="M6 3h12v18l-2-1.5L14 21l-2-1.5L10 21l-2-1.5L6 21zM9 8h6M9 12h6M9 16h3" fill="none" stroke="C" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>',
    road: '<path d="M8 3L4 21M16 3l4 18M12 4v3M12 10.5v3M12 17v3" fill="none" stroke="C" stroke-width="1.8" stroke-linecap="round"/>',
    lock: '<path d="M6 11h12v9H6zM8.5 11V8a3.5 3.5 0 0 1 7 0v3M12 15v2" fill="none" stroke="C" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>',
    rack: '<path d="M4 3v18M20 3v18M4 9h16M4 15h16M7 6h4v3H7zM13 12h4v3h-4zM7 18h5v3H7z" fill="none" stroke="C" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>',
    truck: '<path d="M2 6h11v10H2zM13 9h4l3 3v4h-7M6 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM17 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4M3 3h4" fill="none" stroke="C" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>',
    arrow: '<path d="M22 12H3M10 5l-7 7 7 7" fill="none" stroke="C" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>'
  };
  function ic(name, col, size) { return '<svg width="' + size + '" height="' + size + '" viewBox="0 0 24 24" aria-hidden="true">' + ICON[name].replace(/"C"/g, '"' + col + '"') + '</svg>'; }
  function grp(c) {
    var g = (c.groupe || '').toLowerCase();
    for (var k in SYM) if (g.indexOf(k) >= 0) return k;
    return '';
  }
  var SERVICE_IMG = { 'port maritime': 'port-maritime', 'dedouanement': 'dedouanement', 'dédouanement': 'dedouanement', 'terminal conteneurs': 'terminal-conteneur', 'centre courrier': 'centre-courrier', 'transbordement': 'transbordement' };
  var CELL = 'flex:1 1 0;min-width:0;border-radius:6px;display:flex;flex-direction:column;align-items:center;overflow:hidden;text-align:center;position:relative;padding:0;border:0;margin:0;font:inherit';

  function priceBlock(prix, light) {
    return '<p style="margin:0 0 14px;font-size:19px;font-weight:700;color:' + (light ? '#FFFFFF' : '#1B1E22') + '"><span style="display:block;font-size:9.5px;font-weight:700;letter-spacing:.12em;color:' + (light ? '#C9CDD3' : '#5A606A') + '">PRIX</span>' + prix + ' $</p>';
  }

  function cell(c, opts) {
    var h, g, k = 'elp-case t-' + c.type;
    if (c.type === 'titre' && c.kind !== 'service') {
      g = grp(c);
      h = '<button type="button" class="' + k + '" data-case="' + c.i + '" data-nom="' + esc(c.nom) + '" style="' + CELL + ';background:#FFFFFF">' +
        '<span style="width:100%;height:44px;flex:none;background:' + esc(c.couleur) + ';display:flex;align-items:center;justify-content:center">' + (g ? '<svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true">' + SYM[g].replace('"C"', '"' + (DARK_TEXT[g] ? '#1B1E22' : '#FFFFFF') + '"') + '</svg>' : '') + '</span>' +
        '<span style="padding:10px 6px 0;min-height:52px;display:flex;align-items:center;justify-content:center;' + AX + ';font-weight:800;font-size:13.5px;line-height:1.12;color:#1B1E22">' + esc(c.nom) + '</span>' +
        '<span style="flex:1;width:100%;display:flex;align-items:center;justify-content:center;padding:4px 10px">' + (c.flou ? '<b aria-hidden="true" style="filter:blur(4px);font-weight:900;font-size:17px;color:#1B1E22">' + esc(c.flou_nom || '') + '</b>' : c.logo ? '<img src="' + esc(c.logo) + '" alt="" style="max-width:124px;max-height:64px;object-fit:contain">' : '') + '</span>' + priceBlock(c.prix, false);
    } else if (c.type === 'titre') {
      var img = SERVICE_IMG[String(c.nom).toLowerCase()] || 'port-maritime';
      h = '<button type="button" class="' + k + ' k-service" data-case="' + c.i + '" data-nom="' + esc(c.nom) + '" style="' + CELL + ';background:#23272D">' +
        '<span style="width:100%;height:44px;flex:none;background:#8A8F98;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:800;letter-spacing:.14em;color:#1B1E22">SERVICE</span>' +
        '<span style="padding:10px 6px 0;min-height:52px;display:flex;align-items:center;justify-content:center;' + AX + ';font-weight:800;font-size:13px;line-height:1.12;color:#FFFFFF">' + esc(c.nom) + '</span>' +
        '<span style="flex:1;display:flex;align-items:center;justify-content:center">' + (opts.services ? '<img src="' + esc(opts.services + img) + '.png" alt="" style="width:78px;height:78px">' : '') + '</span>' + priceBlock(c.prix, true);
    } else if (c.type === 'chance') {
      h = '<button type="button" class="' + k + '" data-case="' + c.i + '" data-nom="' + esc(c.nom) + '" style="' + CELL + ';background:#C4561B;justify-content:center;gap:10px;padding:14px 8px">' +
        '<span style="font-size:10.5px;font-weight:800;letter-spacing:.14em;color:#FFFFFF">CARTE</span>' + ic('bolt', '#FFFFFF', 78) +
        '<span style="' + AX + ';font-weight:800;font-size:19px;color:#FFFFFF">Chance</span><span style="font-size:11.5px;line-height:1.3;color:#FFFFFF">sur ton<br>téléphone</span>';
    } else if (c.type === 'battle') {
      h = '<button type="button" class="' + k + '" data-case="' + c.i + '" data-nom="' + esc(c.nom) + '" style="' + CELL + ';background:#0E7C86;justify-content:center;gap:8px;padding:14px 8px">' +
        '<span style="' + AX + ';font-weight:800;font-size:17px;color:#FFFFFF">Battle</span>' + ic('swords', '#FFFFFF', 66) +
        '<span style="' + AX + ';font-weight:800;font-size:24px;color:#FFE500">' + c.mise + ' $</span><span style="font-size:11.5px;line-height:1.3;color:#FFFFFF">' + esc(c.detail || '') + '</span>';
    } else if (c.type === 'taxe') {
      var tic = /eco/i.test(c.nom.normalize ? c.nom.normalize('NFD').replace(/[̀-ͯ]/g, '') : c.nom) ? 'leaf' : (/transit/i.test(c.nom) ? 'road' : 'receipt');
      var l1 = c.detail ? 'Paie 25 %<br>de' : 'Paie', l2 = c.detail ? '200 $' : c.montant + ' $';
      h = '<button type="button" class="' + k + '" data-case="' + c.i + '" data-nom="' + esc(c.nom) + '" style="' + CELL + ';background:#F4F2EC;justify-content:center;gap:10px;padding:14px 8px;box-shadow:inset 0 0 0 2px #D7D4CC">' +
        '<span style="' + AX + ';font-weight:800;font-size:15px;line-height:1.12;color:#1B1E22">' + esc(c.nom) + '</span>' + ic(tic, '#1B1E22', 60) +
        '<span style="font-size:12px;line-height:1.25;color:#4A4F57">' + l1 + '</span><span style="' + AX + ';font-weight:800;font-size:22px;color:#1B1E22">' + l2 + '</span>';
    } else {
      h = '<button type="button" class="' + k + '" data-case="' + c.i + '" data-nom="' + esc(c.nom) + '" style="' + CELL + ';background:#F4F2EC"><span style="margin:auto;' + AX + ';font-weight:800;font-size:14px">' + esc(c.nom || '') + '</span>';
    }
    return h + '<i class="own"></i><i class="hyp"></i></button>';
  }

  function corner(c) {
    var pos = { 0: [S - F - C, S - F - C, -45, '#FFE500'], 10: [F, S - F - C, 45, '#B3261E'], 20: [F, F, 135, '#F4F2EC'], 30: [S - F - C, F, -135, '#23272D;box-shadow:inset 0 0 0 3px #FFE500'] }[c.i];
    var inner;
    if (c.type === 'go') inner = '<span style="' + AX + ';font-weight:800;font-size:96px;line-height:.9;letter-spacing:-.02em;color:#1B1E22">GO</span><span style="font-size:15px;font-weight:600;line-height:1.3;color:#1B1E22">Départ</span>' + ic('arrow', '#1B1E22', 64);
    else if (c.type === 'quarantaine') inner = ic('lock', '#FFFFFF', 70) + '<span style="' + AX + ';font-weight:800;font-size:23px;line-height:1.05;color:#FFFFFF">Zone<br>quarantaine</span>';
    else if (c.type === 'stockage') inner = ic('rack', '#1B1E22', 70) + '<span style="' + AX + ';font-weight:800;font-size:24px;line-height:1.05;color:#1B1E22">Stockage<br>temporaire</span><span style="font-size:13px;line-height:1.3;color:#1B1E22">Laisse passer ton<br>prochain tour</span>';
    else inner = ic('truck', '#FFE500', 74) + '<span style="' + AX + ';font-weight:800;font-size:24px;line-height:1.05;color:#FFE500">Livraison<br>express</span><span style="font-size:13px;line-height:1.3;color:#FFFFFF">Avance jusqu’à<br>la case GO</span>';
    return '<button type="button" class="elp-case t-' + c.type + '" data-case="' + c.i + '" data-nom="' + esc(c.nom) + '" style="position:absolute;left:' + pos[0] + 'px;top:' + pos[1] + 'px;width:' + C + 'px;height:' + C + 'px;border-radius:10px;background:' + pos[3] + ';display:flex;align-items:center;justify-content:center;overflow:hidden;padding:0;border:0"><span style="transform:rotate(' + pos[2] + 'deg);display:flex;flex-direction:column;align-items:center;gap:8px;text-align:center;width:300px">' + inner + '</span></button>';
  }

  var CENTRE = "<div style=\"position: absolute; left: 290px; top: 290px; width: 1420px; height: 1420px; border-radius: 14px; background: #E8E5DE; overflow: hidden\"></div><svg aria-hidden=\"true\" style=\"position: absolute; left: 290px; top: 290px\" width=\"1420\" height=\"1420\" viewBox=\"0 0 1420 1420\"><defs><pattern id=\"hz\" width=\"28\" height=\"28\" patternUnits=\"userSpaceOnUse\" patternTransform=\"rotate(45)\"><rect width=\"28\" height=\"28\" fill=\"#23272D\"/><rect width=\"14\" height=\"28\" fill=\"#FFE500\"/></pattern></defs><rect width=\"1420\" height=\"300\" rx=\"14\" fill=\"#3A3F46\"/><path d=\"M60 40V290\" stroke=\"#F4F2EC\" stroke-width=\"4\" stroke-dasharray=\"22 16\"/><path d=\"M230 40V290\" stroke=\"#F4F2EC\" stroke-width=\"4\" stroke-dasharray=\"22 16\"/><path d=\"M400 40V290\" stroke=\"#F4F2EC\" stroke-width=\"4\" stroke-dasharray=\"22 16\"/><path d=\"M570 40V290\" stroke=\"#F4F2EC\" stroke-width=\"4\" stroke-dasharray=\"22 16\"/><path d=\"M740 40V290\" stroke=\"#F4F2EC\" stroke-width=\"4\" stroke-dasharray=\"22 16\"/><path d=\"M910 40V290\" stroke=\"#F4F2EC\" stroke-width=\"4\" stroke-dasharray=\"22 16\"/><path d=\"M1080 40V290\" stroke=\"#F4F2EC\" stroke-width=\"4\" stroke-dasharray=\"22 16\"/><path d=\"M1250 40V290\" stroke=\"#F4F2EC\" stroke-width=\"4\" stroke-dasharray=\"22 16\"/><g transform=\"translate(155 0)\"><rect x=\"0\" y=\"22\" width=\"140\" height=\"72\" rx=\"14\" fill=\"#F4F2EC\"/><rect x=\"14\" y=\"30\" width=\"112\" height=\"22\" rx=\"6\" fill=\"#23272D\"/><rect x=\"-4\" y=\"100\" width=\"148\" height=\"196\" rx=\"6\" fill=\"#24BAED\"/><path d=\"M8 118H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 136H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 154H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 172H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 190H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 208H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 226H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 244H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 262H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 280H136\" stroke=\"#00000022\" stroke-width=\"3\"/></g><g transform=\"translate(495 0)\"><rect x=\"0\" y=\"22\" width=\"140\" height=\"72\" rx=\"14\" fill=\"#F4F2EC\"/><rect x=\"14\" y=\"30\" width=\"112\" height=\"22\" rx=\"6\" fill=\"#23272D\"/><rect x=\"-4\" y=\"100\" width=\"148\" height=\"196\" rx=\"6\" fill=\"#E73C2A\"/><path d=\"M8 118H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 136H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 154H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 172H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 190H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 208H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 226H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 244H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 262H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 280H136\" stroke=\"#00000022\" stroke-width=\"3\"/></g><g transform=\"translate(1005 0)\"><rect x=\"0\" y=\"22\" width=\"140\" height=\"72\" rx=\"14\" fill=\"#F4F2EC\"/><rect x=\"14\" y=\"30\" width=\"112\" height=\"22\" rx=\"6\" fill=\"#23272D\"/><rect x=\"-4\" y=\"100\" width=\"148\" height=\"196\" rx=\"6\" fill=\"#08A45A\"/><path d=\"M8 118H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 136H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 154H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 172H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 190H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 208H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 226H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 244H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 262H136\" stroke=\"#00000022\" stroke-width=\"3\"/><path d=\"M8 280H136\" stroke=\"#00000022\" stroke-width=\"3\"/></g><rect y=\"296\" width=\"1420\" height=\"34\" fill=\"#23272D\"/><rect x=\"110\" y=\"296\" width=\"160\" height=\"34\" fill=\"url(#hz)\"/><rect x=\"110\" y=\"330\" width=\"160\" height=\"46\" fill=\"#C9C5BC\"/><text x=\"190\" y=\"420\" text-anchor=\"middle\" font-family=\"Archivo Expanded\" font-weight=\"800\" font-size=\"24\" letter-spacing=\"3\" fill=\"#8A8F98\">QUAI 1</text><rect x=\"370\" y=\"296\" width=\"160\" height=\"34\" fill=\"url(#hz)\"/><rect x=\"370\" y=\"330\" width=\"160\" height=\"46\" fill=\"#C9C5BC\"/><text x=\"450\" y=\"420\" text-anchor=\"middle\" font-family=\"Archivo Expanded\" font-weight=\"800\" font-size=\"24\" letter-spacing=\"3\" fill=\"#8A8F98\">QUAI 2</text><rect x=\"630\" y=\"296\" width=\"160\" height=\"34\" fill=\"url(#hz)\"/><rect x=\"630\" y=\"330\" width=\"160\" height=\"46\" fill=\"#C9C5BC\"/><text x=\"710\" y=\"420\" text-anchor=\"middle\" font-family=\"Archivo Expanded\" font-weight=\"800\" font-size=\"24\" letter-spacing=\"3\" fill=\"#8A8F98\">QUAI 3</text><rect x=\"890\" y=\"296\" width=\"160\" height=\"34\" fill=\"url(#hz)\"/><rect x=\"890\" y=\"330\" width=\"160\" height=\"46\" fill=\"#C9C5BC\"/><text x=\"970\" y=\"420\" text-anchor=\"middle\" font-family=\"Archivo Expanded\" font-weight=\"800\" font-size=\"24\" letter-spacing=\"3\" fill=\"#8A8F98\">QUAI 4</text><rect x=\"1150\" y=\"296\" width=\"160\" height=\"34\" fill=\"url(#hz)\"/><rect x=\"1150\" y=\"330\" width=\"160\" height=\"46\" fill=\"#C9C5BC\"/><text x=\"1230\" y=\"420\" text-anchor=\"middle\" font-family=\"Archivo Expanded\" font-weight=\"800\" font-size=\"24\" letter-spacing=\"3\" fill=\"#8A8F98\">QUAI 5</text><path d=\"M0 450H1420 M0 1000H1420\" stroke=\"#FFE500\" stroke-width=\"10\"/><rect x=\"275\" y=\"480\" width=\"870\" height=\"490\" rx=\"40\" fill=\"none\" stroke=\"#23272D\" stroke-width=\"4\" stroke-dasharray=\"18 14\"/><path transform=\"translate(710 480) rotate(0)\" d=\"M-10 -14L10 0-10 14\" fill=\"none\" stroke=\"#23272D\" stroke-width=\"6\" stroke-linecap=\"round\" stroke-linejoin=\"round\"/><path transform=\"translate(1145 725) rotate(90)\" d=\"M-10 -14L10 0-10 14\" fill=\"none\" stroke=\"#23272D\" stroke-width=\"6\" stroke-linecap=\"round\" stroke-linejoin=\"round\"/><path transform=\"translate(710 970) rotate(180)\" d=\"M-10 -14L10 0-10 14\" fill=\"none\" stroke=\"#23272D\" stroke-width=\"6\" stroke-linecap=\"round\" stroke-linejoin=\"round\"/><path transform=\"translate(275 725) rotate(270)\" d=\"M-10 -14L10 0-10 14\" fill=\"none\" stroke=\"#23272D\" stroke-width=\"6\" stroke-linecap=\"round\" stroke-linejoin=\"round\"/><g transform=\"translate(70 520)\"><rect width=\"150\" height=\"120\" rx=\"4\" fill=\"#C8A06A\"/><rect x=\"8\" y=\"8\" width=\"66\" height=\"50\" rx=\"3\" fill=\"#D9B47E\" stroke=\"#8C6A3E\" stroke-width=\"3\"/><rect x=\"80\" y=\"8\" width=\"66\" height=\"50\" rx=\"3\" fill=\"#E3C391\" stroke=\"#8C6A3E\" stroke-width=\"3\"/><rect x=\"8\" y=\"64\" width=\"66\" height=\"50\" rx=\"3\" fill=\"#D9B47E\" stroke=\"#8C6A3E\" stroke-width=\"3\"/><rect x=\"80\" y=\"64\" width=\"66\" height=\"50\" rx=\"3\" fill=\"#E3C391\" stroke=\"#8C6A3E\" stroke-width=\"3\"/></g><g transform=\"translate(70 690)\"><rect width=\"150\" height=\"120\" rx=\"4\" fill=\"#C8A06A\"/><rect x=\"8\" y=\"8\" width=\"66\" height=\"50\" rx=\"3\" fill=\"#E3C391\" stroke=\"#8C6A3E\" stroke-width=\"3\"/><rect x=\"80\" y=\"8\" width=\"66\" height=\"50\" rx=\"3\" fill=\"#D9B47E\" stroke=\"#8C6A3E\" stroke-width=\"3\"/><rect x=\"8\" y=\"64\" width=\"66\" height=\"50\" rx=\"3\" fill=\"#E3C391\" stroke=\"#8C6A3E\" stroke-width=\"3\"/><rect x=\"80\" y=\"64\" width=\"66\" height=\"50\" rx=\"3\" fill=\"#D9B47E\" stroke=\"#8C6A3E\" stroke-width=\"3\"/></g><g transform=\"translate(70 860)\"><rect width=\"150\" height=\"120\" rx=\"4\" fill=\"#C8A06A\"/><rect x=\"8\" y=\"8\" width=\"66\" height=\"50\" rx=\"3\" fill=\"#D9B47E\" stroke=\"#8C6A3E\" stroke-width=\"3\"/><rect x=\"80\" y=\"8\" width=\"66\" height=\"50\" rx=\"3\" fill=\"#E3C391\" stroke=\"#8C6A3E\" stroke-width=\"3\"/><rect x=\"8\" y=\"64\" width=\"66\" height=\"50\" rx=\"3\" fill=\"#D9B47E\" stroke=\"#8C6A3E\" stroke-width=\"3\"/><rect x=\"80\" y=\"64\" width=\"66\" height=\"50\" rx=\"3\" fill=\"#E3C391\" stroke=\"#8C6A3E\" stroke-width=\"3\"/></g><g transform=\"translate(1190 640)\"><rect x=\"40\" y=\"10\" width=\"110\" height=\"150\" rx=\"22\" fill=\"#F17F27\"/><rect x=\"62\" y=\"40\" width=\"66\" height=\"70\" rx=\"10\" fill=\"#23272D\"/><rect x=\"30\" y=\"0\" width=\"14\" height=\"170\" fill=\"#5A606A\"/><rect x=\"-60\" y=\"35\" width=\"92\" height=\"12\" fill=\"#8A8F98\"/><rect x=\"-60\" y=\"123\" width=\"92\" height=\"12\" fill=\"#8A8F98\"/><rect x=\"34\" y=\"-8\" width=\"24\" height=\"26\" rx=\"4\" fill=\"#1B1E22\"/><rect x=\"34\" y=\"152\" width=\"24\" height=\"26\" rx=\"4\" fill=\"#1B1E22\"/><rect x=\"132\" y=\"-6\" width=\"22\" height=\"22\" rx=\"4\" fill=\"#1B1E22\"/><rect x=\"132\" y=\"154\" width=\"22\" height=\"22\" rx=\"4\" fill=\"#1B1E22\"/></g><text x=\"710\" y=\"1052\" text-anchor=\"middle\" font-family=\"Archivo Expanded\" font-weight=\"800\" font-size=\"26\" letter-spacing=\"8\" fill=\"#8A8F98\">ZONE DE STOCKAGE</text><rect x=\"150\" y=\"1080\" width=\"100\" height=\"300\" rx=\"4\" fill=\"#23272D\"/><rect x=\"158\" y=\"1088\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"174\" y=\"1096\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#F4F2EC\"/><rect x=\"158\" y=\"1146\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"174\" y=\"1154\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#24BAED\"/><rect x=\"158\" y=\"1204\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"174\" y=\"1212\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#E93B7A\"/><rect x=\"158\" y=\"1262\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"174\" y=\"1270\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#F4F2EC\"/><rect x=\"158\" y=\"1320\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"174\" y=\"1328\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#E73C2A\"/><text x=\"200\" y=\"1408\" text-anchor=\"middle\" font-family=\"Archivo Expanded\" font-weight=\"800\" font-size=\"20\" fill=\"#5A606A\">A1</text><rect x=\"310\" y=\"1080\" width=\"100\" height=\"300\" rx=\"4\" fill=\"#23272D\"/><rect x=\"318\" y=\"1088\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"334\" y=\"1096\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#24BAED\"/><rect x=\"318\" y=\"1146\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"334\" y=\"1154\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#E93B7A\"/><rect x=\"318\" y=\"1204\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"334\" y=\"1212\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#F4F2EC\"/><rect x=\"318\" y=\"1262\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"334\" y=\"1270\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#E73C2A\"/><rect x=\"318\" y=\"1320\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"334\" y=\"1328\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#FEE906\"/><text x=\"360\" y=\"1408\" text-anchor=\"middle\" font-family=\"Archivo Expanded\" font-weight=\"800\" font-size=\"20\" fill=\"#5A606A\">B1</text><rect x=\"470\" y=\"1080\" width=\"100\" height=\"300\" rx=\"4\" fill=\"#23272D\"/><rect x=\"478\" y=\"1088\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"494\" y=\"1096\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#E93B7A\"/><rect x=\"478\" y=\"1146\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"494\" y=\"1154\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#F4F2EC\"/><rect x=\"478\" y=\"1204\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"494\" y=\"1212\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#E73C2A\"/><rect x=\"478\" y=\"1262\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"494\" y=\"1270\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#FEE906\"/><rect x=\"478\" y=\"1320\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"494\" y=\"1328\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#F4F2EC\"/><text x=\"520\" y=\"1408\" text-anchor=\"middle\" font-family=\"Archivo Expanded\" font-weight=\"800\" font-size=\"20\" fill=\"#5A606A\">C1</text><rect x=\"630\" y=\"1080\" width=\"100\" height=\"300\" rx=\"4\" fill=\"#23272D\"/><rect x=\"638\" y=\"1088\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"654\" y=\"1096\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#F4F2EC\"/><rect x=\"638\" y=\"1146\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"654\" y=\"1154\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#E73C2A\"/><rect x=\"638\" y=\"1204\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"654\" y=\"1212\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#FEE906\"/><rect x=\"638\" y=\"1262\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"654\" y=\"1270\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#F4F2EC\"/><rect x=\"638\" y=\"1320\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"654\" y=\"1328\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#591139\"/><text x=\"680\" y=\"1408\" text-anchor=\"middle\" font-family=\"Archivo Expanded\" font-weight=\"800\" font-size=\"20\" fill=\"#5A606A\">D1</text><rect x=\"790\" y=\"1080\" width=\"100\" height=\"300\" rx=\"4\" fill=\"#23272D\"/><rect x=\"798\" y=\"1088\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"814\" y=\"1096\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#E73C2A\"/><rect x=\"798\" y=\"1146\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"814\" y=\"1154\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#FEE906\"/><rect x=\"798\" y=\"1204\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"814\" y=\"1212\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#F4F2EC\"/><rect x=\"798\" y=\"1262\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"814\" y=\"1270\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#591139\"/><rect x=\"798\" y=\"1320\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"814\" y=\"1328\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#24BAED\"/><text x=\"840\" y=\"1408\" text-anchor=\"middle\" font-family=\"Archivo Expanded\" font-weight=\"800\" font-size=\"20\" fill=\"#5A606A\">E1</text><rect x=\"950\" y=\"1080\" width=\"100\" height=\"300\" rx=\"4\" fill=\"#23272D\"/><rect x=\"958\" y=\"1088\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"974\" y=\"1096\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#FEE906\"/><rect x=\"958\" y=\"1146\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"974\" y=\"1154\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#F4F2EC\"/><rect x=\"958\" y=\"1204\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"974\" y=\"1212\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#591139\"/><rect x=\"958\" y=\"1262\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"974\" y=\"1270\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#24BAED\"/><rect x=\"958\" y=\"1320\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"974\" y=\"1328\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#F4F2EC\"/><text x=\"1000\" y=\"1408\" text-anchor=\"middle\" font-family=\"Archivo Expanded\" font-weight=\"800\" font-size=\"20\" fill=\"#5A606A\">F1</text><rect x=\"1110\" y=\"1080\" width=\"100\" height=\"300\" rx=\"4\" fill=\"#23272D\"/><rect x=\"1118\" y=\"1088\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"1134\" y=\"1096\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#F4F2EC\"/><rect x=\"1118\" y=\"1146\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"1134\" y=\"1154\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#591139\"/><rect x=\"1118\" y=\"1204\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"1134\" y=\"1212\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#24BAED\"/><rect x=\"1118\" y=\"1262\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"1134\" y=\"1270\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#F4F2EC\"/><rect x=\"1118\" y=\"1320\" width=\"84\" height=\"50\" rx=\"3\" fill=\"#C8A06A\"/><rect x=\"1134\" y=\"1328\" width=\"52\" height=\"34\" rx=\"3\" fill=\"#F17F27\"/><text x=\"1160\" y=\"1408\" text-anchor=\"middle\" font-family=\"Archivo Expanded\" font-weight=\"800\" font-size=\"20\" fill=\"#5A606A\">G1</text></svg><div style=\"position: absolute; left: 615px; top: 835px; width: 770px; height: 360px; box-sizing: border-box; padding: 16px; border-radius: 18px; background: repeating-linear-gradient(45deg, #FFE500 0 20px, #23272D 20px 40px)\"><div style=\"width: 100%; height: 100%; box-sizing: border-box; border-radius: 10px; background: #FFFFFF; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 20px; text-align: center\"><img src=\"{{LOGO}}\" alt=\"logiPOLY\" style=\"width: 600px; height: auto\"><p style=\"margin: 0; font-family: 'Archivo Expanded', 'Arial Black', sans-serif; font-size: 34px; letter-spacing: -.01em; color: #1B1E22\"><span style=\"font-weight: 300\">Apprends en </span><span style=\"font-weight: 800\">t’amusant</span></p><div style=\"display: flex; gap: 6px; width: 420px\"><div style=\"flex: 1; height: 12px; border-radius: 3px; background: #591139\"></div><div style=\"flex: 1; height: 12px; border-radius: 3px; background: #24BAED\"></div><div style=\"flex: 1; height: 12px; border-radius: 3px; background: #E93B7A\"></div><div style=\"flex: 1; height: 12px; border-radius: 3px; background: #F17F27\"></div><div style=\"flex: 1; height: 12px; border-radius: 3px; background: #E73C2A\"></div><div style=\"flex: 1; height: 12px; border-radius: 3px; background: #FEE906\"></div><div style=\"flex: 1; height: 12px; border-radius: 3px; background: #08A45A\"></div></div><p style=\"margin: 0; font-size: 18px; letter-spacing: .04em; color: #5A606A\">Un jeu de <span style=\"font-weight: 700; color: #1B1E22\">Carlos Fontes</span></p></div></div>";

  var uid = 0;

  /**
   * HTML du plateau. opts : mode ('phone' | 'beamer' | 'mini'), services (url des icônes), logo (logo clair).
   * Les propriétaires et les pions sont posés ensuite (paint, placePawns).
   */
  function render(cases, st, opts) {
    opts = opts || {};
    var byI = {};
    cases.forEach(function (c) { byI[c.i] = c; });
    var id = 'hz' + (++uid);
    var h = '<div class="elp-board elp-' + (opts.mode || 'phone') + '"><div class="elp-scale" style="position:absolute;left:0;top:0;width:' + S + 'px;height:' + S + 'px;transform-origin:0 0;background:#23272D;border-radius:24px;font-family:Inter,system-ui,sans-serif;overflow:hidden">';
    h += CENTRE.replace(/\{\{LOGO\}\}/g, esc(opts.logo || '')).replace(/id="hz"/g, 'id="' + id + '"').replace(/url\(#hz\)/g, 'url(#' + id + ')');
    ROWS.forEach(function (r) {
      h += '<div style="position:absolute;left:' + (r.cx - L / 2) + 'px;top:' + (r.cy - C / 2) + 'px;width:' + L + 'px;height:' + C + 'px;transform:rotate(' + r.rot + 'deg);display:flex;gap:' + GAP + 'px">' +
        r.idx.map(function (i) { return byI[i] ? cell(byI[i], opts) : '<span style="flex:1"></span>'; }).join('') + '</div>';
    });
    [0, 10, 20, 30].forEach(function (i) { if (byI[i]) h += corner(byI[i]); });
    h += '<div class="elp-roll" hidden></div></div></div>';
    return h;
  }

  /** Met le plateau à l'échelle de son cadre. */
  function fit(board) {
    if (!board) return;
    var sc = board.querySelector('.elp-scale');
    if (sc) sc.style.transform = 'scale(' + (board.clientWidth / S) + ')';
  }
  if (window.ResizeObserver) {
    var ro = new ResizeObserver(function (es) { es.forEach(function (e) { fit(e.target); }); });
    var obs = new MutationObserver(function () { document.querySelectorAll('.elp-board:not([data-fit])').forEach(function (b) { b.setAttribute('data-fit', '1'); ro.observe(b); fit(b); }); });
    document.addEventListener('DOMContentLoaded', function () { obs.observe(document.body, { childList: true, subtree: true }); });
  }

  /** Propriétaires (bande à leur couleur, côté extérieur) et hypothèques (hachures). */
  function paint(board, st) {
    if (!board) return;
    fit(board);
    var cols = {};
    (st.joueurs || []).forEach(function (j) { cols[j.id] = j; });
    board.querySelectorAll('.elp-case[data-case]').forEach(function (el) {
      var pr = (st.props || {})[el.getAttribute('data-case')], o = pr ? cols[pr.o] : null;
      var own = el.querySelector('.own'), hyp = el.querySelector('.hyp');
      if (own) { own.style.background = o ? o.couleur : 'transparent'; own.title = o ? o.prenom : ''; }
      if (hyp) hyp.style.display = pr && pr.h ? 'block' : 'none';
      el.setAttribute('aria-label', (el.getAttribute('data-nom') || '') + (o ? ' (à ' + o.prenom + (pr.h ? ', hypothéquée' : '') + ')' : ''));
    });
  }

  /**
   * Déplacement d'un pion : case par case quand il avance (jusqu'à 12 cases) ou recule (jusqu'à 4 cases),
   * sinon il glisse directement (carte « Va à… », quarantaine, livraison express).
   */
  var STEP_MS = 230;
  function move(el, to, x, y) {
    var from = el.getAttribute('data-at');
    if (el._target === x + ',' + y) return;          // déjà en route vers cette place
    el._target = x + ',' + y;
    if (el._timer) { clearTimeout(el._timer); el._timer = null; }
    el.setAttribute('data-at', to);
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (from === null || from === '' || reduce) { el.style.left = x + 'px'; el.style.top = y + 'px'; return; }
    from = +from;
    var fwd = (to - from + 40) % 40, back = (from - to + 40) % 40, path = [];
    if (fwd >= 1 && fwd <= 12) for (var k = 1; k < fwd; k++) path.push((from + k) % 40);
    else if (back >= 1 && back <= 4) for (var b = 1; b < back; b++) path.push((from - b + 40) % 40);
    el.classList.add('walk');
    document.body.classList.add('elp-walking'); // 1.13.0 : la case, l'achat, la question attendent que le pion soit arrivé
    var wait = hold - Date.now();
    (function step(i) {
      if (i === 0 && wait > 0) { var w = wait; wait = 0; el._timer = setTimeout(function () { step(0); }, w); return; }
      if (i < path.length) {
        var c = center(path[i]);
        el.style.left = c.x + 'px'; el.style.top = c.y + 'px';
        el.classList.remove('hop'); void el.offsetWidth; el.classList.add('hop');
        el._timer = setTimeout(function () { step(i + 1); }, STEP_MS);
      } else {
        el.style.left = x + 'px'; el.style.top = y + 'px';
        el.classList.remove('hop'); void el.offsetWidth; el.classList.add('hop');
        el._timer = setTimeout(function () { el.classList.remove('walk', 'hop'); el._timer = null; walkDone(); }, STEP_MS + 100);
      }
    })(0);
  }

  /** Plus aucun pion en marche : l'appli peut ouvrir la case, l'achat, la question. */
  function walkDone() {
    if (document.querySelector('.elp-pawn.walk')) return;
    document.body.classList.remove('elp-walking');
    try { window.dispatchEvent(new Event('elp-idle')); } catch (e) {}
  }
  /** Dés qui roulent ou pion en marche (1.13.0, comme alpEDIA 0.10.2). */
  function busy() {
    if (document.querySelector('.elp-pawn.walk')) return true;
    document.body.classList.remove('elp-walking');
    return document.body.classList.contains('elp-rolling');
  }

  /** Pions : ils avancent jusqu'à leur nouvelle case. */
  function placePawns(board, st, me) {
    if (!board) return;
    paint(board, st);
    var layer = board.querySelector('.elp-scale');
    var byCase = {}, seen = {};
    (st.joueurs || []).forEach(function (j) { if (!j.elim) (byCase[j.pos] = byCase[j.pos] || []).push(j); });
    Object.keys(byCase).forEach(function (pos) {
      var list = byCase[pos], c = center(+pos);
      list.forEach(function (j, k) {
        var n = list.length, along = n === 1 ? 0 : ((k % 3) - (Math.min(n, 3) - 1) / 2) * 78, across = n > 3 ? (k < 3 ? -38 : 38) : 0;
        var dx = c.vertical ? across : along, dy = c.vertical ? along : across;
        var el = layer.querySelector('.elp-pawn[data-j="' + j.id + '"]');
        if (!el) {
          el = document.createElement('button');
          el.type = 'button';
          el.className = 'elp-pawn';
          el.setAttribute('data-j', j.id);
          layer.appendChild(el);
        }
        el.setAttribute('data-pawn', pos);
        el.textContent = String(j.prenom || '?').charAt(0).toUpperCase();
        el.setAttribute('aria-label', 'Pion de ' + j.prenom + (j.id === me ? ' (toi)' : ''));
        move(el, +pos, c.x + dx, c.y + dy);
        el.style.background = j.couleur;
        el.title = j.prenom;
        el.classList.toggle('cur', j.id === st.tour);
        el.classList.toggle('me', j.id === me);
        seen[j.id] = 1;
      });
    });
    layer.querySelectorAll('.elp-pawn').forEach(function (el) { if (!seen[el.getAttribute('data-j')]) el.remove(); });
    if (!document.querySelector('.elp-pawn.walk')) document.body.classList.remove('elp-walking');
  }

  function dieFace(n) {
    var P = { 1: [5], 2: [1, 9], 3: [1, 5, 9], 4: [1, 3, 7, 9], 5: [1, 3, 5, 7, 9], 6: [1, 3, 4, 6, 7, 9] }[n] || [];
    var h = '<span class="elp-die">';
    for (var k = 1; k <= 9; k++) h += '<i' + (P.indexOf(k) >= 0 ? ' class="on"' : '') + '></i>';
    return h + '</span>';
  }
  function dice(d) {
    if (!d || !d[0]) return '';
    return '<div class="elp-dice">' + dieFace(d[0]) + dieFace(d[1]) + '</div>';
  }

  /*
   * 1.13.0 (alpEDIA 0.9.1) · Dés en 3D : un cube par dé, faces 1 à 6 (faces opposées : 1-6, 2-5, 3-4).
   * Lancer : le cube tourne sur lui-même en sautillant, puis s'arrête sur le résultat.
   * spin : le résultat n'est pas encore connu (le serveur répond) : les cubes tournent sans fin.
   */
  var FACE = { 1: [0, 0], 6: [0, 180], 3: [0, -90], 4: [0, 90], 5: [-90, 0], 2: [90, 0] };
  function cube(n, k, mode, ms) {
    var f = FACE[n] || [0, 0], h = '<span class="elp-die3' + (mode === 'roll' ? ' roll' : mode === 'spin' ? ' spin' : '') + '"><span class="cube" style="';
    if (mode === 'roll') {
      var sx = k ? -1 : 1, x1 = f[0] - 12, y1 = f[1] + (k ? 14 : -14);
      var x0 = x1 - sx * (720 + Math.floor(Math.random() * 180)), y0 = y1 + sx * (540 + Math.floor(Math.random() * 180)), z0 = sx * (90 + Math.floor(Math.random() * 180));
      h += '--x0:' + x0 + 'deg;--y0:' + y0 + 'deg;--z0:' + z0 + 'deg;--x1:' + x1 + 'deg;--y1:' + y1 + 'deg;animation-duration:' + (ms + (k ? 120 : 0)) + 'ms';
    } else if (mode !== 'spin') {
      h += 'transform:rotateX(' + (f[0] - 12) + 'deg) rotateY(' + (f[1] + (k ? 14 : -14)) + 'deg)';
    }
    h += '">';
    ['f1', 'f6', 'f3', 'f4', 'f5', 'f2'].forEach(function (c, i) { h += '<span class="side ' + c + '">' + dieFace([1, 6, 3, 4, 5, 2][i]) + '</span>'; });
    return h + '</span><span class="shadow"></span></span>';
  }
  function dice3(d, mode, ms) {
    d = d && d[0] ? d : [1, 1];
    return '<div class="elp-dice elp-dice3' + (mode === 'land' ? ' landed' : '') + '">' + cube(d[0], 0, mode, ms || SHAKE_MS) + cube(d[1], 1, mode, ms || SHAKE_MS) + '</div>';
  }

  /* Lancer de dés animé : les dés tremblent de gauche à droite en changeant de face (SHAKE_MS),
     puis s'arrêtent sur le résultat. Les pions attendent la fin de l'animation pour avancer. */
  var SHAKE_MS = 1400, hold = 0, started = {};
  function rnd() { return 1 + Math.floor(Math.random() * 6); }
  /* 1.12.0 : les dés roulent dès qu'on touche « Lancer les dés », avant la réponse du serveur. */
  var preT0 = 0;
  function preRoll(el, rolling) {
    if (!el || (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)) return;
    preT0 = Date.now();
    el.setAttribute('data-k', 'pre'); el.hidden = false; el.classList.add('shaking');
    document.body.classList.add('elp-rolling');
    el.innerHTML = dice3([rnd(), rnd()], 'spin') + '<span>' + (rolling || '') + '</span>';
    setTimeout(function () { if (el.getAttribute('data-k') === 'pre') stopPre(el); }, 6000);
  }
  function stopPre(el) {
    if (!el || el.getAttribute('data-k') !== 'pre') return;
    el.hidden = true; el.removeAttribute('data-k'); el.classList.remove('shaking'); document.body.classList.remove('elp-rolling');
  }
  function rollFx(el, ev, label, rolling, nowSec, keepS) {
    if (!el) return;
    var pre = el.getAttribute('data-k') === 'pre';
    if (!ev || ev.type !== 'des' || nowSec - ev.t > (keepS || 6)) { if (pre) return; el.hidden = true; el.removeAttribute('data-k'); el.classList.remove('shaking'); return; }
    var key = ev.t + '|' + ev.j + '|' + ev.des.join('');
    if (el.getAttribute('data-k') === key) return;
    if (pre && started[key]) return; // ancien lancer : on attend le nouveau
    el.setAttribute('data-k', key);
    el.hidden = false;
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (pre && !started[key]) started[key] = preT0;
    if (!started[key]) started[key] = (reduce || nowSec - ev.t > 4) ? -1 : Date.now();
    var t0 = started[key];
    function final(anim) { document.body.classList.remove('elp-rolling'); el.classList.remove('shaking'); el.innerHTML = dice3(ev.des, anim ? 'land' : '') + '<span>' + label + '</span>'; }
    if (t0 < 0 || Date.now() - t0 >= SHAKE_MS) { final(false); return; }
    hold = Math.max(hold, t0 + SHAKE_MS);
    el.classList.add('shaking');
    document.body.classList.add('elp-rolling'); // Le résultat (case d'arrivée, achat…) reste caché pendant l'animation.
    // Les cubes roulent jusqu'au résultat (au moins 0,9 s, même si l'appui a fait tourner les dés avant la réponse du serveur).
    var left = Math.max(900, t0 + SHAKE_MS - Date.now());
    hold = Math.max(hold, Date.now() + left);
    el.innerHTML = dice3(ev.des, 'roll', left) + '<span>' + (rolling || '') + '</span>';
    setTimeout(function () { if (el.getAttribute('data-k') === key) final(true); }, left + 140);
  }

  /** Dés au centre du plateau, quelques secondes après un lancer (beamer). */
  function showRoll(board, st, label, nowSec, rolling) {
    rollFx(board && board.querySelector('.elp-roll'), st.lance || st.dernier, label, rolling, nowSec, 6);
  }

  function icon(name, size) { return '<svg width="' + size + '" height="' + size + '" viewBox="0 0 24 24" aria-hidden="true">' + (ICON[name] || '').replace(/"C"/g, '"currentColor"') + '</svg>'; }

  window.ELPBoard = { busy: busy, dice3: dice3, render: render, placePawns: placePawns, paint: paint, fit: fit, dice: dice, die: dieFace, showRoll: showRoll, rollFx: rollFx, preRoll: preRoll, stopPre: stopPre, icon: icon, esc: esc, center: center };
})();
