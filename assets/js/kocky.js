/* Kocky: tri hody piatimi kockami a trinásť políčok. */
'use strict';
(() => {
  const { h, num } = UI, P = Party;
  const { play, calm } = Stage;
  const CATS = ['Jednotky', 'Dvojky', 'Trojky', 'Štvorky', 'Päťky', 'Šestky', '3 rovnaké', '4 rovnaké', 'Full house', 'Malá postupka', 'Veľká postupka', '5 rovnakých', 'Šanca'];
  let keep = [], armed = null, at = '';
  P.game({
    id: 'kocky', name: 'Kocky', what: 'kocky',
    before(old, n) {
      const d = n.hand, k = d ? [d.id, d.turn, d.rolls].join() : '';
      if (k !== at) { const same = old && old.hand && d && old.hand.turn === d.turn && d.rolls > 1; at = k; armed = null; if (!same) keep = []; }
      if (d && d.turn !== n.me.seat) keep = d.keep || [];
    },
    board(box, S, old, moving) {
      const d = S.hand, L = P.mine() ? S.legal : null, who = d.turn || P.me() || +Object.keys(d.sheet)[0], sheet = d.sheet[who] || {}, fill = L ? L.fill : {};
      const rolled = moving && old && old.hand && d.rolls && (old.hand.rolls !== d.rolls || old.hand.turn !== d.turn);
      if (d.result) { P.once(box, ['r', d.id], () => P.table()); return; }
      P.once(box, [d.id, who, d.dice, d.rolls, sheet, keep, armed, !!L, d.last], () => {
        const cell = c => {
          const done = sheet[c] !== undefined, can = !done && L && fill[c] !== undefined, last = d.last && d.last.no === who && d.last.cat === c;
          const b = h('button', (done ? 'done' : '') + (can ? ' can' : '') + (can && !fill[c] ? ' zero' : '') + (armed === c ? ' armed' : '') + (last ? ' new' : ''), h('span', '', CATS[c]), h('b', '', done ? num(sheet[c]) : can ? num(fill[c]) : ''));
          b.type = 'button'; b.disabled = !can && !done; b.tabIndex = can ? 0 : -1;
          b.addEventListener('click', () => { if (!can) return; if (armed === c) { P.act('fill', { cat: c }); armed = null; } else { armed = c; P.redraw(); redraw(); } });
          return b;
        };
        const left = d.cats.filter(c => c < 6), right = d.cats.filter(c => c > 5), rows = [], top = d.top[who];
        const sum = h('div', 'sum', h('span', '', top >= 63 ? 'Bonus' : `Bonus od 63`), h('b', '', top >= 63 ? '+35' : `${top}/63`));
        const L1 = left.length ? [...left.map(cell), sum] : [];
        const R1 = right.map(cell);
        for (let i = 0; i < Math.max(L1.length, R1.length); i++) rows.push(L1[i] || h('span'), R1[i] || h('span'));
        const dice = h('div', 'dice5', ...[0, 1, 2, 3, 4].map(i => {
          const b = h('button', (d.rolls && keep.includes(i) ? 'kept' : '') + (d.rolls ? '' : ' blank'), P.die(d.dice ? d.dice[i] : i + 1));
          b.type = 'button'; b.setAttribute('aria-pressed', keep.includes(i)); b.disabled = !L || !d.rolls || d.rolls > 2;
          b.addEventListener('click', () => { keep = keep.includes(i) ? keep.filter(x => x !== i) : [...keep, i]; redraw(); P.redraw(); });
          return b;
        }));
        return [dice, h('p', 'score-who', who === P.me() ? 'Vaša listina' : `Listina: ${P.name(who)}`), h('div', 'score', ...rows)];
      });
      if (rolled && !calm.matches) box.querySelectorAll('.dice5 .ldie').forEach((x, i) => { if (!(d.keep || []).includes(i)) x.animate([{ translate: `${40 - i * 20}px -70px`, rotate: `${-300 + i * 90}deg`, opacity: .2 }, { translate: '0 6px', rotate: '10deg', opacity: 1, offset: .75 }, { translate: '0', rotate: '0deg' }], { duration: 420 + i * 45, easing: 'ease-out' }); });
    },
    message(S) {
      const d = S.hand, L = P.mine() && S.legal;
      if (!L) return `Hádže ${P.name(d.turn)}.`;
      return !d.rolls ? 'Hoďte kockami.' : d.rolls < 3 ? 'Ťuknite na kocky, ktoré si necháte.' : 'Vyberte políčko v listine.';
    },
    event(e, snd) { if (snd) play(e.a === 'roll' ? 'dice' : e.a === 'fill' ? (e.p ? 'good' : 'bad') : ''); if (e.a === 'fill' && e.cat === 11 && e.p) Stage.banner('small gold', 'Päť rovnakých!', P.name(e.seat), 2600); },
    log: e => e.a === 'fill' ? `${P.name(e.seat)}: ${CATS[e.cat]}, ${P.points(e.p)}${e.more ? ` a navyše ${e.more}` : ''}` : '',
    title: S => `Kolo ${Math.min(S.hand.round || 1, S.hand.cats.length)} z ${S.hand.cats.length}`,
    watch: () => [keep, armed],
    panel(S, L) {
      const d = S.hand;
      if (!L) return null;
      if (armed !== null) return P.row(P.button('', 'Späť', '', () => { armed = null; redraw(); P.redraw(); }), P.button('r', `Zapísať ${CATS[armed]}`, P.points(L.fill[armed]), () => { const c = armed; armed = null; P.act('fill', { cat: c }); }));
      const all = keep.length === 5;
      const b = P.button('r', !d.rolls ? 'Hodiť' : L.roll ? (keep.length ? `Hodiť ${5 - keep.length}` : 'Hodiť všetky') : 'Vyberte políčko', d.rolls ? (L.roll ? `ešte ${P.plural(3 - d.rolls, 'hod', 'hody', 'hodov')}` : 'ťuknite naň v listine') : 'tri hody', () => P.act('roll', { keep: keep.join('') }));
      b.disabled = !L.roll || (all && !!d.rolls);
      return P.row(b);
    },
    idle: S => `Hádže ${P.name(S.hand.turn)}.`,
  });
  function redraw() { P.repaint(); }
})();
