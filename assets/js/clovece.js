/* Človeče, nehnevaj sa: hracia plocha, chodenie figúrok po políčkach, kocka a vyhadzovanie paradajkou. */
'use strict';
(() => {
  const { h, num } = UI;
  const { play, SOUND, tone, noise, calm, stage } = Stage;
  const $ = id => document.getElementById(id);
  const TRACK = 40, STEP = 130, SVG = 'http://www.w3.org/2000/svg';
  // Desať políčok dráhy od štartu farby vľavo dole, ostatné tri štvrtiny vzniknú otočením.
  const PATH = [[4, 10], [4, 9], [4, 8], [4, 7], [4, 6], [3, 6], [2, 6], [1, 6], [0, 6], [0, 5]];
  const PIPS = { 1: [4], 2: [0, 8], 3: [0, 4, 8], 4: [0, 2, 6, 8], 5: [0, 2, 4, 6, 8], 6: [0, 2, 3, 5, 6, 8] };
  const COLOR = ['červenú', 'modrú', 'zelenú', 'žltú'];

  Object.assign(SOUND, {
    dice: () => { for (let i = 0; i < 6; i++) noise(i * .07 + Math.random() * .03, .04, 1500 + Math.random() * 1500, .5); noise(.5, .06, 700, .8); },
    step: () => { tone(520, 0, .06, .1, 'triangle'); noise(0, .02, 2400, .2); },
    goal: () => [659, 880, 1319].forEach((f, i) => tone(f, i * .08, .3, .1, 'triangle')),
  });

  let S = null, turnBy = 0, shown = {}, queue = [], busy = false, logged = 0, game = 0, plan = null, pawns = {}, die = null, built = '', dieValue = 0;
  const nameOf = no => S.seats.find(s => s.no === no)?.name || 'Hráč';
  const colorOf = no => S.table.seats === 2 ? (no - 1) * 2 : no - 1;
  const spin = ([x, y], q) => { for (let i = 0; i < q; i++) [x, y] = [10 - y, x]; return [x, y]; };
  /** Kde na ploche stojí figúrka: vlastná farba je vždy vľavo dole. */
  function xy(no, k, pos) {
    const c = colorOf(no), q = (c - turnBy + 4) % 4;
    if (pos >= TRACK) return spin([5, 9 - (pos - TRACK)], q);
    if (pos >= 0) return spin(PATH[pos % 10], (q + Math.floor(pos / 10)) % 4);
    const n = S.hand ? S.hand.size : 4, base = n === 2 ? [[.4, 9], [1.6, 9]] : n === 3 ? [[.45, 8.6], [1.55, 8.6], [1, 9.5]] : [[.45, 8.5], [1.55, 8.5], [.45, 9.6], [1.55, 9.6]];
    return spin(base[k], q);
  }
  const at = (el, [x, y]) => { el.style.setProperty('--x', x); el.style.setProperty('--y', y); return el; };
  function dieNode(v) { return h('div', 'ldie', ...Array.from({ length: 9 }, (_, i) => h('i', (PIPS[v] || []).includes(i) ? 'on' : ''))); }
  function setDie(v, c) {
    const n = at(dieNode(v), [5, 5]);
    if (c !== null) { n.classList.add('c'); n.style.setProperty('--pc', `var(--c${c})`); }
    n.setAttribute('role', 'img'); n.setAttribute('aria-label', `Kocka ukazuje ${v}`);
    if (die) die.replaceWith(n); else plan.append(n);
    die = n; dieValue = v;
  }
  function pawnNode(no) {
    const c = colorOf(no), svg = document.createElementNS(SVG, 'svg'), b = h('button', 'pawn', svg);
    b.type = 'button'; b.tabIndex = -1;
    svg.setAttribute('viewBox', '0 0 40 60');
    for (const [d, f, o] of [['M4 54C4 44 14 40 15 26H25C26 40 36 44 36 54C36 59 4 59 4 54Z', `var(--c${c})`, 1], ['M20 2a12 12 0 1 0 .1 0Z', `var(--c${c})`, 1], ['M11 27H29V31H11Z', '#000', .18], ['M9 52C10 46 16 42 17 32', 'none', 1], ['M15 7a5 4 0 1 0 .1 0Z', '#fff', .55]]) {
      const p = document.createElementNS(SVG, 'path');
      p.setAttribute('d', d); p.style.fill = f; p.setAttribute('opacity', o);
      if (f === 'none') { p.style.stroke = 'rgba(255,255,255,.5)'; p.style.strokeWidth = 3; p.style.strokeLinecap = 'round'; } else if (o === 1) { p.style.stroke = 'rgba(30,8,0,.6)'; p.style.strokeWidth = 2; }
      svg.append(p);
    }
    return b;
  }
  function build() {
    const key = [turnBy, S.table.seats, S.hand ? S.hand.size : 4, S.seats.map(s => s.no + (s.inHand ? 'x' : '')).join()].join('|');
    if (built === key) return;
    built = key;
    const size = S.hand ? S.hand.size : 4, used = Array.from({ length: S.table.seats }, (_, i) => colorOf(i + 1));
    plan = h('div', 'plan'); die = null; pawns = {};
    for (let c = 0; c < 4; c++) {
      const q = (c - turnBy + 4) % 4, pc = el => { el.style.setProperty('--pc', `var(--c${c})`); return el; };
      plan.append(pc(at(h('span', 'yard' + (used.includes(c) ? '' : ' off')), spin([1, 9], q))));
      PATH.forEach((p, i) => plan.append(pc(at(h('span', 'dot' + (i || !used.includes(c) ? '' : ' start')), spin(p, q)))));
      if (used.includes(c)) for (let i = 0; i < size; i++) plan.append(pc(at(h('span', 'dot col'), spin([5, 9 - i], q))));
    }
    for (const s of S.seats) if (s.inHand) s.pieces.forEach((_, k) => {
      const b = pawnNode(s.no);
      b.addEventListener('click', () => { if (S.legal && S.legal.do === 'move' && !busy) G.send('act', { action: 'move', piece: k, hand: S.hand.id, seq: S.hand.seq }); });
      pawns[s.no + ':' + k] = b;
      plan.append(b);
    });
    $('ludo').replaceChildren(plan);
    if (S.hand && S.hand.dice) setDie(S.hand.dice.d, colorOf(S.hand.dice.seat));
    settle();
  }
  /** Postaví figúrky tam, kde podľa servera sú. */
  function settle() {
    shown = {};
    for (const s of S.seats) if (s.inHand) s.pieces.forEach((pos, k) => { shown[s.no + ':' + k] = pos; const p = pawns[s.no + ':' + k]; if (p) at(p, xy(s.no, k, pos)); });
  }

  /* ------------------------------------------------------------ prehrávanie ťahov */
  const wait = ms => new Promise(r => setTimeout(r, ms));
  function hop(el, to, ms, up = 14) {
    const a = el.getBoundingClientRect();
    at(el, to);
    const b = el.getBoundingClientRect(), dx = a.left - b.left, dy = a.top - b.top;
    return el.animate([{ transform: `translate(${dx}px,${dy}px)` }, { transform: `translate(${dx / 2}px,${dy / 2 - up}px)`, offset: .5 }, { transform: 'none' }], { duration: ms, easing: 'ease-in-out' }).finished.catch(() => {});
  }
  function tumble(v, c) {
    play('dice');
    setDie(v, c);
    return die.animate([{ transform: 'translate(-60%,-90%) rotate(-240deg) scale(1.5)' }, { transform: 'translate(25%,10%) rotate(-60deg) scale(1.15)', offset: .55 }, { transform: 'translate(-8%,0) rotate(12deg)', offset: .8 }, { transform: 'none' }], { duration: 520, easing: 'ease-out' }).finished.catch(() => {});
  }
  async function run(sounds) {
    if (busy) return;
    busy = true;
    marks();
    while (queue.length) {
      const e = queue.shift(), key = e.seat + ':' + e.k, el = pawns[key], snd = x => { if (sounds) play(x); };
      const fast = queue.length > 5; // po návrate do okna sa zmeškané ťahy len dorovnajú
      if (e.a === 'roll') { if (fast) setDie(e.d, colorOf(e.seat)); else { await tumble(e.d, colorOf(e.seat)); if (!e.go) await wait(260); } }
      if (e.a === 'move' && el) {
        if (fast) at(el, xy(e.seat, e.k, e.to));
        else if (e.from < 0) { snd('step'); await hop(el, xy(e.seat, e.k, e.to), 300, 30); }
        else for (let p = e.from + 1; p <= e.to; p++) { snd('step'); await hop(el, xy(e.seat, e.k, p), STEP); }
        shown[key] = e.to;
        if (e.to >= TRACK && !fast) snd('goal');
        if (e.hit) {
          const [o, j] = e.hit, victim = pawns[o + ':' + j];
          if (!fast) { Stage.hurl(nameOf(e.seat), nameOf(o), '🍅'); if (o === S.me.seat && navigator.vibrate) { try { navigator.vibrate([60, 40, 60]); } catch { /* nepodporované */ } } }
          if (victim) { shown[o + ':' + j] = -1; if (fast) at(victim, xy(o, j, -1)); else await hop(victim, xy(o, j, -1), 620, 70); }
        }
      }
    }
    busy = false;
    settle();
    marks();
    G.redraw && G.redraw();
    say();
    if (after) { const f = after; after = null; f(); }
  }
  let after = null;
  function marks() {
    if (!plan) return;
    plan.querySelectorAll('.goal-mark').forEach(x => x.remove());
    const L = !busy && S.legal && S.legal.do === 'move' ? S.legal.moves : [];
    for (const [key, el] of Object.entries(pawns)) {
      const [no, k] = key.split(':').map(Number), can = no === S.me.seat && L.includes(k);
      el.classList.toggle('can', can);
      el.tabIndex = can ? 0 : -1;
      if (!can) { el.removeAttribute('aria-label'); continue; }
      const pos = shown[key], to = pos < 0 ? 0 : pos + S.hand.roll;
      el.setAttribute('aria-label', `Pohnúť figúrkou ${k + 1}`);
      plan.append(at(h('span', 'goal-mark'), xy(no, k, to)));
    }
  }
  function message() {
    const hd = S.hand, L = S.legal;
    if (!hd) return S.me.seat ? 'Hra sa začne, keď budú pri stole aspoň dvaja.' : 'Vyberte si voľné miesto pri stole.';
    const r = hd.result;
    if (r && !busy) return r.cancelled ? 'Hra sa zrušila.' : `Vyhráva ${nameOf(r.win)}!`;
    if (busy || r) return $('message').textContent;
    if (L) return L.do === 'move' ? `Máte ${hd.roll}. Vyberte figúrku.` : hd.tries > 1 ? `Hádžte, máte ešte ${hd.tries} pokusy na šestku.` : 'Ste na ťahu, hádžte.';
    return hd.turn ? `Na ťahu je ${nameOf(hd.turn)}.` : '';
  }
  function say() { const m = $('message'), t = message(); if (m.textContent !== t) m.textContent = t; }
  function drawLog() {
    const hd = S.hand;
    if (!hd) return;
    if (game !== hd.id) { game = hd.id; logged = 0; Stage.line('hd', `Hra ${hd.no}`); }
    for (const e of hd.events) {
      if (e.n <= logged) continue;
      logged = e.n;
      if (e.a === 'start') Stage.line('sys', `Začína ${nameOf(e.seat)}.`);
      if (e.a === 'move') { if (e.hit) Stage.line('sys', [h('b', '', `${nameOf(e.seat)} vyhadzuje figúrku, ktorú má ${nameOf(e.hit[0])}`)]); else if (e.to >= TRACK && e.from < TRACK) Stage.line('sys', `${nameOf(e.seat)} má figúrku v cieli.`); }
      if (e.a === 'leave') Stage.line('sys', `${e.name} odchádza od stola`);
    }
  }

  const G = {
    id: 'clovece', name: 'Človeče, nehnevaj sa', what: 'Človeče, nehnevaj sa', croupier: true,
    waiting: 'Prisadnete si hneď po skončení tejto hry.',
    send: null, redraw: null,
    spot(turn, tall) {
      const base = S.me.seat || 1, no = (turn + base - 1) % S.table.seats + 1, q = (colorOf(no) - colorOf(base) + 4) % 4, small = stage.clientHeight < 400;
      if (tall) return { slot: q < 2 ? 4 : 5, p: [[17, 93.5], [17, 6], [83, 6], [83, 93.5]][q] };
      const x = small ? 8.5 : stage.clientWidth > 800 ? 8 : 10;
      return { slot: q < 2 ? 4 : 5, p: [[x, small ? 70 : 82], [x, 16], [100 - x, 16], [100 - x, 82]][q] };
    },
    before(old, n) {
      S = n;
      Room.clock(n.hand);
      turnBy = colorOf(n.me.seat || 1);
    },
    draw(old, n, { moving, sounds }) {
      $('pots').replaceChildren();
      const fresh = moving && old.hand && n.hand && old.hand.id === n.hand.id ? Room.fresh(old, n).filter(e => e.a === 'roll' || e.a === 'move') : [];
      build();
      const r = n.hand && n.hand.result, ending = moving && r && !r.cancelled && old.hand && !old.hand.result;
      if (ending) after = () => finale(r, sounds);
      if (fresh.length) { queue.push(...fresh); run(sounds); } else if (!busy) { settle(); marks(); if (after) { after(); after = null; } }
      drawLog();
      say();
      for (const s of S.seats) { const el = Stage.seat(s.no); if (el) el.classList.toggle('low', [0, 3].includes((colorOf(s.no) - turnBy + 4) % 4)); }
    },
    state: s => s.sitOut ? 'Pauza' : s.away ? 'Preč' : s.inHand ? `${s.home} z ${S.hand.size} v cieli` : 'Čaká',
    last(s) { const r = S.hand && S.hand.result; return r && !r.cancelled && r.won[s.no] ? ['won', '+' + num(r.won[s.no])] : null; },
    hole: () => null,
    dress(who, s) { const c = h('span', 'hue'); c.style.setProperty('--pc', `var(--c${s.color})`); who.append(c); if (s.inHand && s.hits) { const x = h('span', 'home-count', `${s.hits}×`); x.title = `Vyhodené figúrky: ${s.hits}`; x.style.setProperty('--pc', `var(--c${s.color})`); who.append(x); } },
    key: () => [stage.clientWidth, stage.clientHeight],
    title: () => `${S.hand && S.hand.pot ? `Bank ${num(S.hand.pot)}` : S.table.stake ? `Vklad ${num(S.table.stake)}` : 'Bez žetónov'}${S.me.seat ? `, máte ${COLOR[colorOf(S.me.seat)]}` : ''}`,
    tally: () => null,
    fixed: () => false,
    risk: () => !!S.hand && !S.hand.result && S.hand.pot > 0 && !!S.seats.find(s => s.no === S.me.seat)?.inHand,
    ruined: () => [],
    pace: () => 700,
    quips(old, n) {
      const out = [], hd = n.hand;
      if (!hd) return out;
      for (const e of Room.fresh(old, n)) {
        const add = (lines, chance, no = e.seat) => out.push({ lines, chance, delay: 1700, seed: hd.id + e.n * 31, no });
        if (e.a === 'move' && e.hit && e.hit[2] >= 32) add([x => `${x}, mali ste to na skok. Doslova.`, 'Tesne pred cieľom. Toto bolí aj mňa.', x => `${x}, človeče, nehnevaj sa!`], 95, e.hit[0]);
        else if (e.a === 'move' && e.hit) add(['Paradajka dňa!', x => `${x} dnes nepozná priateľov.`, 'Človeče, nehnevaj sa!'], 45);
      }
      return out;
    },
    controls(inner, wait, button, me) {
      const L = S.legal, hd = S.hand;
      if (Room.paused(S, me, wait, button, G.send)) return true;
      if (L && L.do === 'roll' && !busy) {
        const b = button('mv r', '', '', () => G.send('act', { action: 'roll', hand: hd.id, seq: hd.seq }));
        b.replaceChildren(dieNode(dieValue || 6), h('span', '', 'Hodiť kockou'));
        inner.append(Room.timebar(hd), h('div', 'roll-row', b));
      } else if (L && !busy) {
        inner.append(Room.timebar(hd));
        wait(h('span', '', `Hodili ste ${hd.roll}. Ťuknite na označenú figúrku.`));
      } else wait(h('span', '', !hd ? 'Hra sa začne o chvíľu.' : hd.result && !busy ? 'Ďalšia hra sa začne o chvíľu.' : !me.inHand ? 'Pridáte sa v ďalšej hre.' : L ? '' : 'Počkajte, kým príde rad na vás.'));
      return true;
    },
  };
  function finale(r, sounds) {
    if (sounds) play(r.win === S.me.seat ? 'level' : 'win');
    if (r.win === S.me.seat) Stage.sparks([50, 60]);
    if (S.hand && S.hand.pot) Stage.fly(r.won[r.win], [50, 50], Stage.spot(r.win).p, 300, 7);
    Stage.banner('small gold', nameOf(r.win), `Všetky figúrky v cieli${S.hand && S.hand.pot ? ` a ${num(r.won[r.win])} žetónov` : ''}`, 4000);
  }
  Stage.use(G);
})();
