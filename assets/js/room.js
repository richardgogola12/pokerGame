/* Spoločné pomôcky novších hier (blackjack, obesenec a ďalšie). */
'use strict';
const Room = (() => {
  const { h, num } = UI;
  let deadline = 0;
  /** Koľko času ostáva na rozhodnutie, server ho posiela pri každej zmene. */
  function clock(hd) { if (hd && hd.left !== null) deadline = performance.now() + hd.left; }
  function timebar(hd) {
    const left = Math.max(0, deadline - performance.now()), bar = h('i');
    bar.animate([{ transform: `scaleX(${Math.min(1, left / hd.span)})` }, { transform: 'scaleX(0)' }], { duration: Math.max(1, left), fill: 'forwards' });
    return h('div', 'timebar', bar);
  }
  /** Súperi v rade nad stolom, hráč dole. */
  const ROW = { 1: [50], 2: [31, 69], 3: [19, 50, 81], 4: [13.5, 38, 62, 86.5], 5: [10.5, 30, 50, 70, 89.5], 6: [9, 25.4, 41.8, 58.2, 74.6, 91], 7: [8, 22, 36, 50, 64, 78, 92] };
  function row(turn, seats, y) {
    if (!turn) return { slot: 0, p: [50, 86, 50, 60] };
    const x = ROW[seats - 1][turn - 1];
    return { slot: x < 50 ? 4 : 5, p: [x, y, x, y + 16] };
  }
  /** Pauza: vráti true, keď ovládanie už nakreslila. */
  function paused(S, me, wait, button, send) {
    if (!me.sitOut) return false;
    const poor = S.me.chips < S.table.stake && !me.inHand;
    wait(h('span', '', poor ? `Vklad je ${num(S.table.stake)}, na účte máte ${num(S.me.chips)}.` : 'Máte pauzu.'), button('btn btn-primary', 'Vrátiť sa do hry', '', () => send('sitout', { out: false })));
    return true;
  }
  /** Udalosti, ktoré pribudli od posledného stavu. */
  const fresh = (old, n) => {
    const last = old && old.hand && n.hand && Math.floor(old.hand.id / 1000) === Math.floor(n.hand.id / 1000) ? Math.max(0, ...old.hand.events.map(e => e.n)) : Infinity;
    return n.hand ? n.hand.events.filter(e => e.n > last) : [];
  };
  return { clock, timebar, row, paused, fresh };
})();
