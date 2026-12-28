/* Lodičky: rozmiestnenie ťukaním a streľba na vybraného súpera. */
'use strict';
(() => {
  const { h } = UI, P = Party;
  const { play, sweep, noise, tone, calm, buzz } = Stage;
  const N = 10;
  let fleet = null, picked = null, view = 0, chosen = 0, forHand = 0;
  const down = s => s.length > 1 && s[1] - s[0] > 1;
  const ship = (at, len, v) => { const x = at % N, y = Math.floor(at / N); return at < 0 || at > 99 || (v ? y : x) + len > N ? null : Array.from({ length: len }, (_, k) => at + k * (v ? N : 1)); };
  const near = s => { const o = new Set(); for (const c of s) for (let dy = -1; dy < 2; dy++) for (let dx = -1; dx < 2; dx++) { const x = c % N + dx, y = Math.floor(c / N) + dy; if (x >= 0 && y >= 0 && x < N && y < N) o.add(y * N + x); } return o; };
  const free = (s, i) => s && !fleet.some((f, k) => k !== i && f.some(c => near(s).has(c)));
  /** Presunie loď čo najbližšie k želanému miestu. */
  function move(i, at, v) {
    const len = fleet[i].length, x0 = at % N, y0 = Math.floor(at / N), all = [];
    for (let c = 0; c < 100; c++) { const s = ship(c, len, v); if (free(s, i)) all.push([Math.hypot(c % N - x0, Math.floor(c / N) - y0), s]); }
    all.sort((a, b) => a[0] - b[0]);
    if (!all.length || all[0][0] > 2.3) { P.no(document.querySelector('.sea'), 'Lode sa nesmú dotýkať ani rohom.'); return; }
    fleet[i] = all[0][1];
    P.repaint(); P.redraw();
  }
  const boat = (s, cls) => { const b = h('span', 'boat ' + cls), x = s[0] % N + 1, y = Math.floor(s[0] / N) + 1; b.style.gridArea = down(s) ? `${y}/${x}/${y + s.length}/${x + 1}` : `${y}/${x}/${y + 1}/${x + s.length}`; return b; };
  function sea(own, shots, sunk, on, last, tap) {
    const el = h('div', 'sea' + (tap ? ' aim' : ''));
    for (let i = 0; i < 100; i++) {
      const v = shots[i], b = h('button', (v === 1 ? 'shot hit' : v === 0 ? 'shot miss' : '') + (last === i ? ' last' : ''));
      b.type = 'button'; b.style.gridArea = `${Math.floor(i / N) + 1}/${i % N + 1}`; b.dataset.i = i;
      b.setAttribute('aria-label', `${'ABCDEFGHIJ'[i % N]}${Math.floor(i / N) + 1}${v === 1 ? ', zásah' : v === 0 ? ', voda' : ''}`);
      if (tap) b.addEventListener('click', () => tap(i, b)); else b.tabIndex = -1;
      el.append(b);
    }
    (own || sunk).forEach((s, i) => el.append(boat(s, s.every(c => shots[c] === 1) ? 'sunk' : on === i ? 'on' : '')));
    return el;
  }
  const ready = S => S.hand.stage === 'place' && !(S.legal && S.legal.do === 'place');
  P.game({
    id: 'lodicky', name: 'Lodičky', what: 'lode',
    sounds: { shot: () => sweep(1600, 300, 0, .25, .25, 2), splash: () => { sweep(500, 1500, .2, .3, .5); noise(.25, .3, 1200, .35); }, hit: () => { noise(.2, .35, 220, 1.4); tone(70, .2, .4, .3, 'sawtooth'); }, sunk: () => { noise(.2, .5, 160, 1.6); sweep(700, 70, .3, .9, .9); } },
    before(old, n) {
      const d = n.hand, L = n.legal;
      if (!d) { fleet = null; return; }
      if (d.id !== forHand) { forHand = d.id; fleet = null; picked = null; chosen = 0; }
      if (L && L.do === 'place') {
        const was = old && old.legal && old.legal.fleet;
        if (!fleet || (was && JSON.stringify(was) !== JSON.stringify(L.fleet))) { fleet = L.fleet.map(s => [...s]); picked = null; }
      }
      const alive = no => { const s = P.seat(no); return s && s.inHand && s.ships > 0; };
      if (L && L.do === 'fire') { const t = L.to; if (!t.includes(chosen)) chosen = d.last && t.includes(d.last.to) ? d.last.to : t[0]; if (!old || !old.legal || old.hand.seq !== d.seq) view = chosen; }
      else if (d.last && (!old || !old.hand || JSON.stringify(old.hand.last) !== JSON.stringify(d.last))) view = d.last.to;
      if (!d.sea[view]) view = P.me() && d.sea[P.me()] ? P.me() : +Object.keys(d.sea)[0];
      if (chosen && !alive(chosen)) chosen = 0;
      document.body.classList.toggle('placing', d.stage === 'place');
    },
    board(box, S, old, moving) {
      const d = S.hand, L = S.legal, placing = d.stage === 'place';
      const made = P.once(box, [d.id, d.stage, d.sea, d.last, view, picked, placing && fleet, L && L.do], () => {
        if (placing) {
          const own = fleet || (d.sea[P.me()] && d.sea[P.me()].fleet);
          const el = own ? sea(own, {}, [], picked, null, L ? i => {
            const k = fleet.findIndex(s => s.includes(i));
            if (k >= 0 && k !== picked) { picked = k; P.repaint(); P.redraw(); }
            else if (k >= 0) move(k, fleet[k][0], !down(fleet[k]));
            else if (picked !== null) move(picked, i, down(fleet[picked]));
          } : null) : P.table();
          el.classList.add('alone');
          return el;
        }
        const list = S.seats.filter(s => s.inHand), t = d.sea[view], me = P.me(), fire = L && L.do === 'fire' && view !== me && L.to.includes(view);
        const tabs = h('div', 'sea-tabs', ...list.map(s => {
          const b = h('button', s.ships ? '' : 'out', s.no === me ? 'Moje lode' : s.name);
          b.type = 'button'; b.setAttribute('aria-pressed', s.no === view);
          b.addEventListener('click', () => { view = s.no; if (s.no !== me) chosen = s.no; P.repaint(); });
          return b;
        }));
        return [tabs, sea(t.fleet, t.shots, t.sunk, null, d.last && d.last.to === view ? d.last.i : null, fire ? (i, b) => { if (P.S.hand.sea[view].shots[i] === undefined) P.act('fire', { to: view, i }); else P.no(b); } : null)];
      });
      if (made && moving && d.last && d.last.to === view && !calm.matches) box.querySelector(`.sea [data-i="${d.last.i}"]`)?.animate([{ scale: 2.6, opacity: 0 }, { scale: .8, opacity: 1, offset: .6 }, { scale: 1 }], { duration: 380 });
    },
    message(S) {
      const d = S.hand;
      if (d.stage === 'place') return ready(S) ? 'Čaká sa na ostatných kapitánov.' : 'Rozmiestnite svoje lode.';
      return P.mine() ? (view === P.me() ? 'Vyberte súpera a strieľajte.' : `Strieľate na hráča ${P.name(view)}.`) : `Strieľa ${P.name(d.turn)}.`;
    },
    event(e, snd) {
      if (e.a !== 'fire') return;
      if (snd) { play('shot'); play(e.sunk ? 'sunk' : e.hit ? 'hit' : 'splash'); }
      if (e.hit && e.to === P.me()) buzz(e.sunk ? [120, 60, 120] : 90);
      if (e.sunk) Stage.banner('small', 'Potopená!', `${P.name(e.to)} prichádza o loď s dĺžkou ${e.sunk}`, 1800);
    },
    log: e => e.a === 'fire' ? `${P.name(e.seat)} na ${'ABCDEFGHIJ'[e.i % N]}${Math.floor(e.i / N) + 1} (${P.name(e.to)}): ${e.sunk ? 'potopená' : e.hit ? 'zásah' : 'voda'}` : e.a === 'lost' ? `${P.name(e.seat)} už nemá lode` : e.a === 'start' ? 'Lode sú na mieste, strieľa sa' : '',
    badge: s => P.S.hand.stage === 'place' ? (s.ready ? 'hotovo' : 'kladie lode') : s.ships ? P.plural(s.ships, 'loď', 'lode', 'lodí') : 'bez lodí',
    key: s => [s.ships, s.ready],
    dress(who, s) { if (P.S.hand.stage !== 'place' && !s.ships) who.closest('.seat')?.classList.add('gone'); },
    watch: () => [fleet, picked],
    panel(S, L) {
      if (!L) return null;
      if (L.do === 'fire') return P.note(S.hand.again ? 'Po zásahu strieľate znova.' : 'Ťuknite na políčko.', true);
      const turn = P.button('', 'Otočiť', 'vybranú loď', () => move(picked, fleet[picked][0], !down(fleet[picked])));
      turn.disabled = picked === null || fleet[picked].length < 2;
      return [P.note('Ťuknite na loď a potom na miesto, kam ju chcete dať.'), P.row(P.button('', 'Zamiešať', '', () => P.act('mix')), turn, P.button('r', 'Hotovo', '', () => P.act('ready', { fleet: fleet.map(s => s[0] + (down(s) ? 'v' : '')).join(',') })))];
    },
    idle: S => S.hand.stage === 'place' ? 'Lode máte na mieste, čaká sa na ostatných.' : `Strieľa ${P.name(S.hand.turn)}.`,
  });
})();
