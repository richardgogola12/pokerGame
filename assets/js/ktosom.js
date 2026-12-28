/* Kto som: otázky na áno a nie o vlastnej postave. */
'use strict';
(() => {
  const { h } = UI, P = Party;
  const { play } = Stage;
  const SAY = { y: 'Áno', n: 'Nie', x: 'Neviem' };
  P.game({
    id: 'ktosom', name: 'Kto som', what: 'hru Kto som', botless: true, squeeze: true,
    board(box, S) {
      const d = S.hand, on = d.who || d.turn;
      box.classList.add('scroll');
      const top = box.querySelector('.heroes') && box.scrollTop;
      P.once(box, [d.id, d.round, d.stage, d.hero, d.ask, d.notes, on, S.seats.map(s => s.found), !!d.result], () => {
        const list = S.seats.filter(s => s.inHand);
        return [d.ask ? h('div', 'sheet-card asking', h('b', 'big', d.ask), h('p', '', `Pýta sa ${P.name(d.who)}`)) : null,
          h('ul', 'heroes', ...list.map(s => h('li', (on === s.no ? 'on' : '') + (s.found ? ' found' : ''), UI.icon('a-' + s.avatar, 'avatar'), h('div', '', h('small', '', s.no === P.me() ? 'Vy' : s.name), h('b', '', d.hero[s.no] || '???'))))),
          d.stage === 'show' || d.result ? P.table(d.shown && d.shown.gain) : d.notes.length ? h('ul', 'notes', ...[...d.notes].reverse().map(([q, a]) => h('li', '', h('span', '', q), h('b', a, SAY[a])))) : null];
      });
      if (top) box.scrollTop = top;
    },
    message(S) {
      const d = S.hand;
      return d.stage === 'show' ? 'Takto to bolo.' : d.stage === 'answer' ? (d.who === P.me() ? 'Ostatní odpovedajú.' : 'Odpovedzte na otázku.') : P.mine() ? 'Ste na rade.' : `Na rade je ${P.name(d.turn)}.`;
    },
    event(e, snd) { if (snd) play({ told: e.how === 'y' ? 'good' : 'bad', hit: 'win', miss: 'bad' }[e.a] || ''); if (e.a === 'hit') Stage.banner('small gold', e.hero.split('/')[0], `${P.name(e.seat)} už vie, kto je`, 2400); },
    log: e => ({ told: () => `${P.name(e.seat)}: ${e.ask} ${SAY[e.how]}.`, hit: () => `${P.name(e.seat)} už vie, kto je: ${e.hero.split('/')[0]}`, miss: () => `${P.name(e.seat)} tipuje: ${e.text}. Nie.`, time: () => `${P.name(e.seat)} vynecháva ťah` }[e.a]?.() || ''),
    key: s => [s.found, s.told],
    dress: (who, s) => { if (s.found || s.told) who.append(h('span', 'badge-emo', s.found ? '🏆' : '✅')); },
    title: S => S.hand.of > 1 ? `Kolo ${S.hand.round} z ${S.hand.of}` : `Hra ${S.hand.no}`,
    watch: S => S.hand && S.hand.say,
    panel(S, L, panel) {
      const d = S.hand;
      if (!L) return d.stage === 'answer' || d.stage === 'show' ? P.note(d.stage === 'show' ? 'Kolo sa skončilo.' : 'Čaká sa na odpovede.') : P.note(`Na rade je ${P.name(d.turn)}.${d.aloud ? ' Odpovedajte nahlas.' : ''}`);
      if (L.do === 'answer') return [P.note(`${P.name(d.who)}: ${d.ask}`, true), P.row(...['y', 'x', 'n'].map(k => { const b = P.button({ y: 'c', n: 'f', x: '' }[k], SAY[k], '', () => P.act('answer', { say: k })); if (d.say === k) b.classList.add('r'); return b; }))];
      if (panel === 'guess') return [P.writer('g', 'Som…', 'Hádam', 60, async text => { const ok = await P.act('guess', { text }); if (ok) P.redraw(''); return ok; }), P.row(P.button('', 'Späť k otázke', '', () => P.redraw('')))];
      const guess = P.button('', 'Viem, kto som!', 'zlý tip stojí ťah', () => P.redraw('guess'));
      if (d.aloud) return [P.note('Opýtajte sa nahlas a zapíšte odpoveď.', true), P.row(P.button('c', 'Bolo to áno', 'pýtam sa ďalej', () => P.act('told', { say: 'y' })), P.button('f', 'Bolo to nie', 'ide ďalší', () => P.act('told', { say: 'n' }))), P.row(guess)];
      return [P.writer('q', 'Som človek?', 'Opýtať', 100, text => P.act('ask', { text })), P.row(guess, P.button('', 'Vynechať', '', () => P.act('pass')))];
    },
  });
})();
