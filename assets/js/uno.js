/* Posledná karta. Karta je farba (r y g b, w = divoká) a znak. */
'use strict';
(() => {
  const { h, num } = UI, P = Party;
  const { play, calm, tone, sweep, noise } = Stage;
  const COLORS = { r: 'Červená', y: 'Žltá', g: 'Zelená', b: 'Modrá' };
  const SIGN = { S: ['✕', 'stojí'], R: ['⇄', 'zmena smeru'], D: ['+2', 'berie dve'], W: ['●', 'zmena farby'], F: ['+4', 'berie štyri'] };
  const FACE = c => SIGN[c[1]] ? SIGN[c[1]][0] : c[1];
  const NAME = c => `${c[0] === 'w' ? 'Divoká' : COLORS[c[0]]} ${SIGN[c[1]] ? SIGN[c[1]][1] : c[1]}`;
  let call = false;
  function card(c, tag = 'span') {
    const f = c ? FACE(c) : '', el = h(tag, `uc ${c ? c[0] : 'back'}${f.length > 1 ? ' word' : ''}${c && /[69]/.test(c[1]) ? ' zero' : ''}`, h('span', '', c === 'wW' ? '' : f), c && c[0] !== 'w' ? h('small', '', f) : null);
    if (tag === 'button') el.type = 'button';
    if (c) el.setAttribute('aria-label', NAME(c));
    return el;
  }
  const order = c => 'rygbw'.indexOf(c[0]) * 20 + '0123456789SRDWF'.indexOf(c[1]);
  function put(c, color, el) {
    const say = call || (P.S.hand.mine.length === 2 && el && el.dataset.say);
    call = false;
    P.act('play', { card: c, ...(color ? { color } : {}), ...(say ? { say: 1 } : {}) });
    if (P.panel) P.redraw('');
  }
  P.game({
    id: 'uno', name: 'Posledná karta', what: 'karty',
    sounds: { slap: () => { noise(0, .05, 900, .5); tone(240, 0, .06, .12); }, one: () => [660, 880].forEach((f, i) => tone(f, i * .09, .16, .14, 'square')), grab: () => sweep(700, 200, 0, .25, .3, 2) },
    before(old, n) { if (!n.hand || n.hand.turn !== n.me.seat || n.hand.mine.length !== 2) call = false; },
    board(box, S, old, moving) {
      const d = S.hand, sh = d.stage === 'show' || d.result ? d.shown : null;
      const key = [d.id, d.top, d.color, d.need, d.dir, d.deckLeft, !!sh, S.legal && S.legal.can.length, d.turn];
      const fresh = old && old.hand && old.hand.top !== d.top;
      P.once(box, key, () => {
        const pile = h('div', 'uno-pile ' + d.color, ...d.under.map(c => card(c)), card(d.top));
        pile.setAttribute('role', 'img'); pile.setAttribute('aria-label', `Navrchu je ${NAME(d.top)}, platí ${COLORS[d.color].toLowerCase()}`);
        const deck = h('button', 'uno-deck', card(null), h('b', '', num(d.deckLeft)));
        deck.type = 'button'; deck.setAttribute('aria-label', 'Balíček, potiahnuť si');
        deck.addEventListener('click', () => { if (P.mine() && S.legal.turn && !d.drawn) P.act('draw'); });
        const info = h('div', 'uno-info', h('b', '', d.dir > 0 ? '↻ po smere' : '↺ proti smeru'), h('b', '', COLORS[d.color]), d.need ? h('b', 'hot', `Trest: ${d.need} kariet`) : null);
        if (sh) return [h('div', 'uno-info', h('b', '', `${P.name(sh.win)} nemá karty, ${P.points(sh.p)}`)), P.table()];
        return [h('div', 'uno-mid', deck, pile), info];
      });
      if (fresh && moving && !calm.matches) box.querySelector('.uno-pile .uc:last-child')?.animate([{ translate: '0 -90px', rotate: '-30deg', opacity: .3 }, { translate: '0', rotate: '0deg', opacity: 1 }], { duration: 240, easing: 'cubic-bezier(.2,.8,.3,1)' });
    },
    message(S) {
      const d = S.hand;
      if (d.stage === 'show') return 'Ďalšie kolo sa začne o chvíľu.';
      if (!P.mine() || !S.legal.turn) return `Na ťahu je ${P.name(d.turn)}.`;
      return d.need ? (S.legal.can.length ? `Priložte rovnakú trestnú kartu alebo berte ${d.need}.` : `Beriete ${d.need} kariet.`) : d.drawn ? 'Potiahnutú kartu môžete priložiť.' : S.legal.can.length ? 'Priložte kartu.' : 'Nemáte čo priložiť, ťahajte.';
    },
    event(e, snd) {
      if (snd) play({ play: 'slap', take: 'grab', draw: 'card', one: 'one', catch: 'grab' }[e.a] || '');
      if (e.a === 'one') Stage.say?.(e.seat, 'Posledná karta!');
      if (e.a === 'catch') Stage.banner('small', 'Nachytaný!', `${P.name(e.who)} berie dve karty za neohlásenú poslednú`, 2200);
    },
    log(e) {
      const n = P.name(e.seat);
      return { deal: () => `Kolo ${e.round}`, play: () => `${n}: ${NAME(e.c)}${e.c[0] === 'w' ? ', platí ' + COLORS[e.color].toLowerCase() : ''}`, take: () => `${n} berie ${e.x}`, draw: () => `${n} ťahá kartu`, round: () => `${n} vyhráva kolo, ${P.points(e.p)}`, catch: () => `${n} nachytáva: ${P.name(e.who)} berie dve karty`, one: () => `${n}: posledná karta!` }[e.a]?.() || '';
    },
    badge: s => P.S.hand.target ? `${num(s.pts)} b.` : P.plural(s.held, 'karta', 'karty', 'kariet'),
    key: s => [s.held, s.one, P.S.hand.open],
    dress(who, s) { if (!P.S.hand.shown) who.append(h('b', 'cardcount' + (s.held === 1 ? ' one' : ''), s.held)); },
    title: S => S.hand.target ? `Kolo ${S.hand.round}, do ${S.hand.target}` : `Hra ${S.hand.no}`,
    watch: S => [S.hand && S.hand.mine, S.hand && S.hand.drawn, call],
    panel(S, L, panel) {
      const d = S.hand;
      if (d.stage === 'show' || !L) return null;
      if (panel.startsWith('color') && L.turn) {
        const c = panel.slice(6);
        return [P.note('Ktorá farba bude platiť?', true), h('div', 'colors', ...Object.entries(COLORS).map(([k, t]) => { const b = h('button', k, t); b.type = 'button'; b.addEventListener('click', () => put(c, k)); return b; })), P.button('', 'Späť', '', () => P.redraw(''))];
      }
      const mine = [...d.mine].sort((a, b) => order(a) - order(b));
      const hand = P.fan('uno-hand' + (L.turn ? ' on' : ''), 54, mine.map(c => {
        const el = card(c, 'button'), can = L.turn && L.can.includes(c);
        if (can) el.classList.add('can');
        el.addEventListener('click', () => {
          if (!can) { P.no(el, L.turn ? (c === 'wF' && !d.need ? 'Kartu +4 môžete dať, iba keď nemáte platnú farbu.' : 'Táto karta sa teraz priložiť nedá.') : ''); return; }
          if (c[0] === 'w') P.redraw('color:' + c); else put(c);
        });
        return el;
      }));
      const keys = [];
      if (L.say) keys.push(P.button('r', 'Posledná karta!', 'ohláste ju, kým vás nenachytajú', () => P.quick('say')));
      if (L.catch) keys.push(P.button('f', 'Nachytať', `${P.name(d.open)} neohlasuje`, () => P.quick('catch')));
      if (L.turn) {
        if (mine.length === 2 && L.can.length) keys.push(P.button(call ? 'r' : '', call ? 'Ohlásené ✓' : 'Ohlásiť poslednú', call ? 'teraz priložte' : 'ťuknite pred priložením', () => { call = !call; P.redraw(); }));
        keys.push(d.drawn ? P.button('c', 'Nechať si', 'ide ďalší hráč', () => P.act('pass')) : P.button(L.can.length ? '' : 'c', d.need ? `Zobrať ${d.need}` : 'Ťahať kartu', '', () => P.act('draw')));
      }
      return [hand, keys.length ? P.row(...keys) : P.note(`Na ťahu je ${P.name(d.turn)}.`)];
    },
  });
})();
