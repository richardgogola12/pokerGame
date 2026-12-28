/* Pexeso */
'use strict';
(() => {
  const { h, num } = UI, P = Party;
  const { play, sweep, tone } = Stage;
  let shape = '';
  const cells = [];
  P.game({
    id: 'pexeso', name: 'Pexeso', what: 'kartičky',
    sounds: { flip: () => { sweep(900, 1800, 0, .09, .2, 2); }, pair: () => [784, 988, 1319].forEach((f, i) => tone(f, i * .07, .2, .12, 'triangle')) },
    board(box, S) {
      const d = S.hand, r = box.getBoundingClientRect(), n = d.size;
      // Toľko stĺpcov, aby boli kartičky čo najväčšie.
      let cols = 4, best = 0;
      for (let c = 3; c <= n; c++) if (n % c === 0) { const s = Math.min(r.width / c, r.height / (n / c)); if (s > best) { best = s; cols = c; } }
      const key = [d.id, n, cols].join();
      if (key !== shape || !box.firstChild) {
        shape = key;
        cells.length = 0;
        const grid = h('div', 'pex');
        grid.style.setProperty('--cols', cols); grid.style.setProperty('--rows', n / cols);
        for (let i = 0; i < n; i++) {
          const b = h('button', '', h('span', 'flip', h('span', 'bk'), h('span', 'fr')));
          b.type = 'button';
          b.addEventListener('click', () => { const s = P.S; if (P.mine() && s.hand.stage === 'play' && s.hand.up[i] === undefined) P.act('flip', { i }); });
          cells.push(b); grid.append(b);
        }
        box.dataset.k = '';
        box.replaceChildren(grid);
      }
      cells.forEach((b, i) => {
        const pic = d.up[i], by = d.done[i];
        if (pic !== undefined) b.querySelector('.fr').textContent = pic;
        b.className = (pic !== undefined ? 'up' : 'live') + (by !== undefined ? ' won' + (by === P.me() ? ' me' : '') : '');
        b.setAttribute('aria-label', pic !== undefined ? `Kartička ${i + 1}: ${pic}` : `Kartička ${i + 1}, otočiť`);
      });
    },
    message: S => S.hand.stage === 'show' ? 'Zapamätajte si, čo tam bolo.' : P.mine() ? (S.hand.open.length ? 'Otočte druhú kartičku.' : 'Otočte dve kartičky.') : `Otáča ${P.name(S.hand.turn)}.`,
    event(e, snd) { if (snd) play(e.a); },
    log: e => e.a === 'pair' ? `${P.name(e.seat)} má dvojicu ${e.pic}` : '',
    badge: s => P.plural(s.pts, 'dvojica', 'dvojice', 'dvojíc'),
    panel: (S, L) => L ? P.note(S.hand.open.length ? 'Kde je druhá rovnaká?' : 'Ste na ťahu, ťukajte na kartičky.', true) : null,
    idle: S => S.hand.stage === 'show' ? 'Dvojica to nie je.' : `Otáča ${P.name(S.hand.turn)}.`,
  });
})();
