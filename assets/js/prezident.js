/* Prezident: vykladanie rovnakých kariet a zbavenie sa všetkých čo najskôr. */
'use strict';
(() => {
  const { h, num, card } = UI, P = Party;
  const { play, calm, tone, noise } = Stage;
  const RANKS = '3456789TJQKA2', rank = c => RANKS.indexOf(c[0]);
  const ROLE = { prezident: ['🎩', 'Prezident'], viceprezident: ['🎖️', 'Viceprezident'], viceotrok: ['🧹', 'Viceotrok'], otrok: ['⛓️', 'Otrok'] };
  const label = r => ({ T: '10', J: 'J', Q: 'Q', K: 'K', A: 'eso', 2: 'dvojka' }[r] || r);
  let picked = [], forHand = '';
  P.game({
    id: 'prezident', name: 'Prezident', what: 'karty', min: 3,
    sounds: { slap: () => { noise(0, .05, 900, .5); tone(240, 0, .06, .12); }, crown: () => [523, 659, 784, 1046].forEach((f, i) => tone(f, i * .09, .22, .1, 'triangle')) },
    before(old, n) {
      const d = n.hand, key = d ? [d.id, d.seq].join() : '';
      if (key !== forHand) { forHand = key; picked = []; }
      if (d) picked = picked.filter(c => d.mine.includes(c));
    },
    board(box, S, old, moving) {
      const d = S.hand;
      if (d.stage === 'show' || d.result) { P.once(box, ['s', d.id, d.round], () => [d.shown ? P.table(d.shown.gain) : P.table()]); return; }
      const pile = d.pile, is = P.once(box, [d.id, pile, d.stage, d.swap], () => {
        if (d.stage === 'swap' && d.swap) return h('div', 'pz-info', d.swap.got.length && d.swap.to === P.me() ? h('div', '', h('p', 'pz-info', `${P.name(d.swap.from)} vám musí dať najlepšie karty:`), h('div', 'pz-pile', ...d.swap.got.map(card))) : h('p', 'pz-info', `${P.name(d.swap.to)} si vymieňa karty s hráčom ${P.name(d.swap.from)}.`));
        return pile ? [h('div', 'pz-pile' + (pile.old ? ' old' : ''), ...pile.cards.map(card)), h('p', 'pz-info', pile.old ? `Štich berie ${P.name(pile.by)}.` : `${P.name(pile.by)}: ${pile.n}× ${label(pile.cards[0][0])}`)] : h('div', 'pz-spot', 'Vynáša sa nový štich');
      });
      if (is && moving && pile && !pile.old && !calm.matches) box.querySelectorAll('.card-p').forEach((c, i) => c.animate([{ translate: '0 80px', opacity: 0 }, { translate: '0', opacity: 1 }], { duration: 220, delay: i * 40, fill: 'backwards', easing: 'ease-out' }));
    },
    message(S) {
      const d = S.hand, L = S.legal;
      if (d.stage === 'show') return 'Kolo sa skončilo.';
      if (!P.mine()) return seatPlace(S) || `Na ťahu je ${P.name(d.turn)}.`;
      return L.do === 'swap' ? `Vyberte ${P.plural(L.n, 'kartu', 'karty', 'kariet')} na výmenu.` : L.lead ? 'Vynášate, vyložte ľubovoľné rovnaké karty.' : `Prebite: ${L.n}× niečo vyššie ako ${label(RANKS[L.over])}.`;
    },
    event(e, snd) { if (snd) play({ lay: 'slap', out: 'crown', pass: 'tap', swap: 'card' }[e.a] || ''); },
    log(e) {
      const n = P.name(e.seat);
      return { deal: () => `Kolo ${e.round}`, lay: () => `${n}: ${e.cards.length}× ${label(e.cards[0][0])}`, pass: () => `${n} pasuje`, out: () => `${n} končí na ${e.place}. mieste`, swap: () => `${n} dáva ${P.plural(e.x, 'kartu', 'karty', 'kariet')} hráčovi ${P.name(e.to)}` }[e.a]?.() || '';
    },
    key: s => [s.held, s.pass, s.place, s.role],
    badge: s => s.place ? `${s.place}. miesto` : s.pass ? 'pas' : `${num(s.pts)} b.`,
    dress(who, s) {
      if (!s.place) who.append(h('b', 'cardcount', s.held));
      const n = P.S.hand.ranked, i0 = s.role, r = i0 === null || !n ? null : ROLE[i0 === 0 ? 'prezident' : i0 === n - 1 ? 'otrok' : n > 3 && i0 === 1 ? 'viceprezident' : n > 3 && i0 === n - 2 ? 'viceotrok' : ''];
      if (r) { const i = h('span', 'role', r[0]); i.title = r[1]; i.setAttribute('role', 'img'); i.setAttribute('aria-label', r[1]); who.append(i); }
    },
    title: S => `Kolo ${S.hand.round} z ${S.hand.of}`,
    watch: S => [S.hand && S.hand.mine, picked],
    panel(S, L) {
      const d = S.hand;
      if (d.stage === 'show' || !d.mine.length) return null;
      const by = {};
      for (const c of d.mine) (by[c[0]] = by[c[0]] || []).push(c);
      const swap = L && L.do === 'swap', fits = c => !L || swap || L.lead || (rank(c) > L.over && by[c[0]].length >= L.n);
      const hand = P.fan('pz-hand', 46, d.mine.map(c => {
        const el = card(c);
        el.classList.toggle('on', picked.includes(c)); el.classList.toggle('off', !!L && !fits(c));
        el.tabIndex = 0; el.setAttribute('role', 'button');
        const go = () => {
          if (!L) return;
          if (swap) picked = picked.includes(c) ? picked.filter(x => x !== c) : [...picked, c].slice(-L.n);
          else if (!fits(c)) { P.no(el, 'Touto kartou sa prebiť nedá.'); return; }
          else if (picked.includes(c) && L.lead && picked.length > 1) picked = picked.filter(x => x !== c);
          else if (picked.includes(c)) picked = [];
          else if (picked.length && picked[0][0] === c[0] && L.lead) picked = [...picked, c];
          else picked = L.lead ? [...by[c[0]]] : [c, ...by[c[0]].filter(x => x !== c)].slice(0, L.n);
          P.redraw();
        };
        el.addEventListener('click', go);
        el.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); go(); } });
        return el;
      }));
      if (!L) return [hand, P.note(seatPlace(S) || `Na ťahu je ${P.name(d.turn)}.`)];
      const go = P.button('r', swap ? 'Odovzdať' : 'Vyložiť', picked.length ? `${picked.length}× ${swap ? 'karta' : label(picked[0][0])}` : 'vyberte karty', () => P.act(swap ? 'swap' : 'lay', { cards: picked.join(',') }));
      go.disabled = swap || !L.lead ? picked.length !== L.n : !picked.length;
      return [hand, P.row(...(swap || L.lead ? [] : [P.button('f', 'Pas', '', () => P.act('pass'))]), go)];
    },
  });
  function seatPlace(S) { const s = P.seat(P.me()); return s && s.place ? `Skončili ste na ${s.place}. mieste.` : ''; }
})();
