/* Písmenká: ťuknite na políčko, kam má ísť slovo, a potom na písmená. Ďalším ťuknutím na políčko sa zmení smer. */
'use strict';
(() => {
  const { h, num } = UI, P = Party;
  const { play, noise, tone, calm } = Stage;
  const N = 15;
  let put = {}, used = [], cur = null, dir = 1, out = null, at = '', order = [], orderOf = '';
  const board = () => P.S.hand.board;
  const letter = i => board()[i] !== '.' ? board()[i] : put[i] ? put[i].c : '';
  const step = (i, s = 1) => { const n = i + dir * s; return dir === 1 ? (Math.floor(n / N) === Math.floor(i / N) && n >= 0 ? n : null) : (n >= 0 && n < N * N ? n : null); };
  const reset = () => { put = {}; used = []; cur = null; out = null; };
  const next = i => { let n = step(i); while (n !== null && letter(n)) n = step(n); return n; };
  /** Priebežné body, slovník skontroluje až server. */
  function score() {
    const S = P.S.hand, cells = Object.keys(put).map(Number);
    if (!cells.length) return 0;
    const line = (i, d) => { const old = dir; dir = d; let a = i, p; while ((p = step(a, -1)) !== null && letter(p)) a = p; const o = [a]; while ((p = step(a)) !== null && letter(p)) { a = p; o.push(a); } dir = old; return o; };
    const row = cells.every(i => Math.floor(i / N) === Math.floor(cells[0] / N)), d = cells.length === 1 ? (line(cells[0], 1).length > 1 ? 1 : N) : row ? 1 : N;
    let all = 0;
    for (const l of [line(cells[0], d), ...cells.map(i => line(i, d === 1 ? N : 1))]) {
      if (l.length < 2) continue;
      let s = 0, t = 1;
      for (const i of l) { const c = letter(i); let v = c === c.toLowerCase() ? 0 : S.vals[c]; if (put[i]) { const m = S.map[i]; v *= { t: 3, d: 2 }[m] || 1; t *= { 3: 3, 2: 2 }[m] || 1; } s += v; }
      all += s * t;
    }
    return all + (cells.length === 7 ? 50 : 0);
  }
  const redraw = () => { P.repaint(); P.redraw(''); };
  function lay(k, c) {
    if (cur === null || letter(cur)) { const first = board().replace(/\./g, '') === '' ? 112 : null; if (cur === null && first !== null) { cur = 109; } else if (cur === null) { P.no(document.querySelector('.words'), 'Najprv ťuknite na políčko, kde sa má slovo začať.'); return; } }
    if (letter(cur)) cur = next(cur);
    if (cur === null) return;
    put[cur] = { c, k }; used.push(k);
    cur = next(cur);
    play('tile');
    redraw();
  }
  function undo(i) { used = used.filter(k => k !== put[i].k); delete put[i]; cur = i; redraw(); }
  const tile = (c, v, cls = '') => { const b = h('button', 'tile ' + cls, c === '?' ? '' : c, v ? h('i', '', String(v)) : null); b.type = 'button'; b.setAttribute('aria-label', c === '?' ? 'Žolík, ľubovoľné písmeno' : `Písmeno ${c}, hodnota ${v}`); return b; };
  P.game({
    id: 'scrabble', name: 'Písmenká', what: 'písmenká',
    sounds: { tile: () => { noise(0, .03, 1700, .5); tone(520, 0, .03, .06, 'triangle'); }, word: () => { for (let i = 0; i < 4; i++) noise(i * .07, .03, 1700, .5); } },
    before(old, n) {
      const d = n.hand, k = d ? `${d.id}.${d.rack}.${d.board}` : '';
      if (k !== at) { at = k; reset(); }
      if (d && [...d.rack].sort().join('') !== orderOf) { orderOf = [...d.rack].sort().join(''); order = [...d.rack].map((_, i) => i); }
    },
    board(box, S, old, moving) {
      const d = S.hand;
      const again = P.once(box, [d.id, d.board, put, cur, dir, d.last, P.mine(), !!d.result], () => {
        const g = h('div', 'words'), last = d.last ? d.last.cells : [];
        for (let i = 0; i < N * N; i++) {
          const c = letter(i), m = d.map[i];
          const e = c ? h('span', 't' + (c === c.toLowerCase() ? ' wild' : '') + (put[i] ? ' new' : last.includes(i) ? ' last' : ''), c.toUpperCase(), c === c.toLowerCase() ? null : h('i', '', String(d.vals[c])))
            : h('span', cur === i ? 'cur' : { 3: 'w3', 2: 'w2', t: 'l3', d: 'l2' }[m] || '', cur === i ? (dir === 1 ? '→' : '↓') : i === 112 ? '★' : { 3: '3× S', 2: '2× S', t: '3× P', d: '2× P' }[m] || '');
          g.append(e);
        }
        g.setAttribute('role', 'application'); g.setAttribute('aria-label', 'Hracia plocha 15 krát 15');
        g.addEventListener('click', e => {
          if (!P.mine()) return;
          const r = g.getBoundingClientRect(), x = Math.min(14, Math.max(0, Math.floor((e.clientX - r.left) / r.width * N))), y = Math.min(14, Math.max(0, Math.floor((e.clientY - r.top) / r.height * N))), i = y * N + x;
          if (put[i]) { undo(i); return; }
          if (board()[i] !== '.') return;
          if (cur === i) dir = dir === 1 ? N : 1; else cur = i;
          redraw();
        });
        return g;
      });
      if (again && moving && d.last && old && old.hand && old.hand.board !== d.board && !calm.matches) d.last.cells.forEach((i, k) => box.firstChild.children[i].animate([{ scale: 0, rotate: '-20deg' }, { scale: 1.15, rotate: '0deg', offset: .7 }, { scale: 1 }], { duration: 280, delay: k * 55, fill: 'backwards' }));
    },
    message(S) { const l = S.hand.last; return P.mine() ? (Object.keys(put).length ? '' : l ? `${P.name(l.by)}: ${l.words[0]} za ${l.pts}. Ste na ťahu.` : 'Ste na ťahu, prvé slovo ide cez hviezdičku.') : l ? `${P.name(l.by)}: ${l.words.join(', ')}, ${P.points(l.pts)}` : `Na ťahu je ${P.name(S.hand.turn)}.`; },
    event(e, snd) { if (snd) play({ word: 'word', swap: 'shuffle' }[e.a] || ''); if (e.a === 'word' && e.all) Stage.banner('small gold', 'Všetkých sedem!', `${P.name(e.seat)}: ${e.words[0]}`, 2600); },
    log: e => ({ word: () => `${P.name(e.seat)}: ${e.words.join(', ')} (${e.pts})`, swap: () => `${P.name(e.seat)} vymieňa ${P.plural(e.n, 'písmeno', 'písmená', 'písmen')}`, pass: () => `${P.name(e.seat)} vynecháva`, time: () => `${P.name(e.seat)} vynecháva` }[e.a]?.() || ''),
    fault: e => { P.no(document.querySelector('.words'), e.message); return true; },
    title: S => `Vo vrecúšku ${P.plural(S.hand.bag, 'písmeno', 'písmená', 'písmen')}`,
    watch: S => S.hand && [S.hand.rack, put, cur, out, order],
    panel(S, L, panel) {
      const d = S.hand, rack = order.map(k => [k, d.rack[k]]);
      if (panel.startsWith('wild') && L) {
        const k = +panel.slice(4);
        return [P.note('Aké písmeno má žolík zastúpiť?', true), h('div', 'abc', ...'ABCDEFGHIJKLMNOPRSTUVYZ'.split('').map(c => { const b = tile(c, 0); b.addEventListener('click', () => { P.redraw(''); lay(k, c.toLowerCase()); }); return b; })), P.row(P.button('', 'Späť', '', () => P.redraw('')))];
      }
      const line = h('div', 'rack', ...rack.map(([k, c]) => {
        const b = tile(c, d.vals[c], used.includes(k) ? 'used' : out && out.includes(k) ? 'out' : '');
        b.disabled = used.includes(k);
        b.addEventListener('click', () => {
          if (out) { out = out.includes(k) ? out.filter(x => x !== k) : [...out, k]; P.redraw(''); return; }
          if (!L) return;
          if (c === '?') P.redraw('wild' + k); else lay(k, c);
        });
        return b;
      }));
      const mix = P.button('', 'Zamiešať', '', () => { for (let i = order.length - 1; i > 0; i--) { const j = Math.floor(Math.random() * (i + 1)); [order[i], order[j]] = [order[j], order[i]]; } order = [...order]; P.redraw(''); });
      if (!L) return [line, P.row(mix)];
      if (out) { const go = P.button('r', out.length ? `Vymeniť ${out.length}` : 'Vyberte písmená', '', () => P.act('swap', { letters: out.map(k => d.rack[k]).join('') })); go.disabled = !out.length; return [P.note('Ktoré písmená chcete vymeniť? Prídete o ťah.', true), line, P.row(P.button('', 'Späť', '', () => { out = null; P.redraw(''); }), go)]; }
      const cells = Object.keys(put);
      if (cells.length) return [line, P.row(P.button('', 'Zobrať späť', '', () => { reset(); redraw(); }), P.button('r', 'Zahrať', P.points(score()), () => P.act('lay', { cells: cells.map(i => i + put[i].c).join(',') })))];
      const ex = P.button('', 'Vymeniť', '', () => { out = []; P.redraw(''); });
      ex.disabled = !L.swap;
      return [line, P.row(mix, ex, P.button('f', 'Vynechať', '', () => P.act('pass')))];
    },
  });
})();
