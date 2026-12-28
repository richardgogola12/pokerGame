/* Magnát: plán miest, figúrky, kocky, stavanie a ponuky. */
'use strict';
(() => {
  const { h, num } = UI, P = Party;
  const { play, calm, tone, noise } = Stage;
  const RENT = [1, 4, 9, 16, 24], ICON = { start: '🏁', card: '❓', rail: '🚂', jail: '⛓️', tax: '💸', park: '🅿️', police: '👮' };
  let info = null, pawns = {}, plan = null, shape = '', walking = 0, offer = null, pathId = '', seen = '', dice = null;
  const build = i => Math.round(P.S.hand.map[i][2] / 20) * 10;
  const grid = i => i < 7 ? [7, 7 - i] : i < 13 ? [13 - i, 1] : i < 19 ? [1, i - 11] : [i - 17, 7];
  const who = no => P.S.seats.filter(s => s.inHand).findIndex(s => s.no === no) + 1;
  const town = i => P.S.hand.map[i][1];
  function deed(i) {
    const d = P.S.hand, [kind, name, price, g] = d.map[i], by = d.own[i], n = d.homes[i] || 0, base = Math.round(price / 10);
    const li = (a, b, on) => h('li', on ? 'fw-bold' : '', h('span', '', a), h('span', '', b));
    const rows = kind === 'rail' ? [li('Cena', num(price)), li('Nájom', '35'), li('Za oba vlaky', '80')] : kind === 'town' ? [li('Cena', num(price)), li('Nájom', num(base), !n), ...[1, 2, 3, 4].map(k => li(k === 4 ? 'S hotelom' : k === 1 ? 'S domom' : `S ${k} domami`, num(base * RENT[k]), n === k)), li('Dom stojí', num(build(i)))]
      : [h('li', '', { start: 'Za prechod dostanete 200.', card: 'Ťahá sa karta šance.', jail: 'Ste tu iba na návšteve.', tax: 'Zaplatíte 100.', park: 'Tu sa nič nedeje.', police: 'Odtiaľto sa ide rovno do väzenia.' }[kind])];
    return h('div', 'deed g-' + (g || 'x'), h('b', '', name), h('ul', '', ...rows, kind === 'town' || kind === 'rail' ? li('Majiteľ', by ? P.name(by) : 'banka') : null));
  }
  const spot = (i, no) => { const [r, c] = grid(i), k = who(no) - 1; return [((c - .5) + (k % 3 - 1) * .3) / 7 * 100, ((r - .5) + (k < 3 ? .12 : .34)) / 7 * 100]; };
  const place = (no, i) => { const [x, y] = spot(i, no), p = pawns[no]; if (p) { p.style.left = x + '%'; p.style.top = y + '%'; } };
  /** Figúrka prejde políčko po políčku. */
  async function walk(no, from, n, to) {
    const run = ++walking, dirn = n < 0 ? -1 : 1;
    for (let k = 0, i = from; k !== n && run === walking; k += dirn) { i = (i + dirn + 24) % 24; place(no, i); play('step'); await new Promise(r => setTimeout(r, Math.min(170, 1500 / Math.abs(n)))); }
    if (run === walking) for (const x in P.S.hand.pos) place(+x, P.S.hand.pos[x]);
    else place(no, to);
  }
  P.game({
    id: 'monopoly', name: 'Magnát', what: 'magnáta',
    sounds: { step: () => tone(420, 0, .03, .07, 'triangle'), cash: () => { noise(0, .05, 5000, .3); [1319, 1760].forEach((f, i) => tone(f, .05 + i * .07, .2, .09)); }, pay: () => [520, 390].forEach((f, i) => tone(f, i * .1, .14, .1, 'triangle')), house: () => { for (let i = 0; i < 3; i++) noise(i * .13, .05, 700, .7); }, jail: () => { noise(0, .2, 500, 1); tone(110, 0, .5, .2, 'square'); } },
    before(old, n) { const d = n.hand, k = d ? `${d.id}.${d.seq}` : ''; if (k !== seen) { seen = k; offer = null; info = null; } },
    board(box, S, old, moving) {
      const d = S.hand, people = S.seats.filter(s => s.inHand), key = `${d.id}|${people.map(s => s.no)}`;
      if (d.result) { shape = ''; P.once(box, ['r', d.id], () => P.table()); return; }
      if (shape !== key || !box.firstChild || box.firstChild !== plan) {
        shape = key; walking++; pawns = {};
        plan = h('div', 'estate', ...d.map.map(([kind, name, price, g], i) => {
          const b = h('button', `plot ${kind === 'town' ? 'g-' + g : kind === 'rail' ? 'rail' : 'plain'}`, h('span', '', ICON[kind] ? h('i', 'emo fst-normal', ICON[kind]) : name), h('small', '', price && kind !== 'tax' ? num(price) : ''), h('i', 'homes fst-normal'));
          const [r, c] = grid(i); b.style.gridArea = `${r}/${c}`; b.type = 'button'; b.setAttribute('aria-label', name);
          b.addEventListener('click', () => { info = info === i ? null : i; P.repaint(); });
          return b;
        }), h('div', 'midfield'));
        for (const s of people) { if (d.pos[s.no] === undefined || s.bust) continue; pawns[s.no] = h('i', `pawn o${who(s.no)}`, UI.icon('a-' + s.avatar, 'avatar')); plan.append(pawns[s.no]); }
        box.dataset.k = ''; box.replaceChildren(plan);
        for (const no in pawns) place(+no, d.pos[no]);
        pathId = d.path ? `${d.path.no}.${d.path.id}` : '';
      }
      const plots = plan.querySelectorAll('.plot');
      d.map.forEach(([kind], i) => {
        const p = plots[i], by = d.own[i], n = d.homes[i] || 0;
        p.className = p.className.replace(/ (mine2|o\d|here)/g, '') + (by ? ` mine2 o${who(by)}` : '') + (d.pos[d.turn] === i || info === i ? ' here' : '');
        p.querySelector('.homes').textContent = n === 4 ? '🏨' : '🏠'.repeat(n);
        if (kind === 'town' || kind === 'rail') p.querySelector('small').textContent = by ? num(d.rent[i]) : num(d.map[i][2]);
      });
      for (const s of people) if (s.bust && pawns[s.no]) { pawns[s.no].remove(); delete pawns[s.no]; }
      const id = d.path ? `${d.path.no}.${d.path.id}` : '';
      if (id !== pathId) { pathId = id; if (d.path && moving && !calm.matches) { place(d.path.no, d.path.from); walk(d.path.no, d.path.from, d.path.n, d.pos[d.path.no]); } else for (const no in pawns) place(+no, d.pos[no]); }
      else if (!moving) for (const no in pawns) place(+no, d.pos[no]);
      const mid = plan.querySelector('.midfield'), L = P.mine() ? S.legal : null, show = info !== null ? info : L && (L.do === 'buy' || L.do === 'offer') ? L.i : null;
      const rolled = JSON.stringify([id, d.dice]) !== dice;
      dice = JSON.stringify([id, d.dice]);
      P.once(mid, [d.dice, d.card, show, d.offer, d.own, d.homes, d.turn, id], () => show !== null ? deed(show) : [d.dice ? h('div', 'dices', P.die(d.dice[0]), P.die(d.dice[1])) : null, d.card ? h('p', 'chance', d.card) : h('p', '', 'Ťuknite na políčko a uvidíte jeho cenu a nájom.')]);
      if (rolled && moving && !calm.matches) mid.querySelectorAll('.ldie').forEach((x, i) => x.animate([{ translate: `${i ? 40 : -40}px -60px`, rotate: '-300deg' }, { translate: '0', rotate: '0deg' }], { duration: 420, easing: 'ease-out' }));
    },
    message(S) {
      const d = S.hand, t = P.name(d.turn);
      if (d.offer) return `${P.name(d.offer.from)} ponúka ${num(d.offer.sum)} za ${town(d.offer.i)}.`;
      return P.mine() && S.legal ? (S.legal.do === 'buy' ? `Chcete kúpiť ${town(S.legal.i)}?` : S.legal.jail ? 'Ste vo väzení.' : 'Ste na ťahu.') : d.stage === 'buy' ? `${t} zvažuje kúpu.` : `Na ťahu je ${t}.`;
    },
    event(e, snd) {
      if (snd) play({ roll: 'dice', buy: 'cash', rent: 'pay', tax: 'pay', pass: 'cash', home: 'house', jail: 'jail', deal: 'cash', bust: 'bad' }[e.a] || '');
      if (e.a === 'rent' && (e.seat === P.me() || e.to === P.me())) Stage.banner('small' + (e.to === P.me() ? ' gold' : ''), `${e.to === P.me() ? '+' : '−'}${num(e.sum)}`, `Nájom za ${town(e.i)}`, 1800);
      if (e.a === 'bust') Stage.banner('small', 'Bankrot', P.name(e.seat), 2400);
      if (e.a === 'jail') Stage.banner('small', 'Do väzenia!', P.name(e.seat), 1600);
    },
    log(e) {
      const n = P.name(e.seat), s = e.sum ? num(e.sum) : '';
      return { buy: () => `${n} kupuje ${town(e.i)} za ${s}`, rent: () => `${n} platí ${s} hráčovi ${P.name(e.to)} (${town(e.i)})`, tax: () => `${n} platí daň ${s}`, card: () => `${n}: ${e.text}`, jail: () => `${n} ide do väzenia`, free: () => `${n} je na slobode`, home: () => `${n} stavia: ${town(e.i)}`, sell: () => `${n} predáva banke ${town(e.i)} za ${s}`, sellhome: () => `${n} predáva dom: ${town(e.i)}, ${s}`, bust: () => `${n} je na mizine`, offer: () => `${n} ponúka ${s} za ${town(e.i)}`, deal: () => `${n} predáva ${town(e.i)} za ${s}`, refuse: () => `${n} ponuku odmieta`, pass: () => `${n} prechádza Štartom, dostáva ${s}` }[e.a]?.() || '';
    },
    badge: s => s.bust ? 'na mizine' : num(s.cash),
    key: s => [s.cash, s.jailed, s.bust],
    dress(w, s) { w.append(h('i', `owner-dot o${who(s.no)}`)); if (s.jailed) w.append(h('span', 'badge-emo', '⛓️')); if (s.bust) w.closest('.seat')?.classList.add('gone'); },
    title: S => S.hand.of > 50 ? `Kolo ${S.hand.round}` : `Kolo ${S.hand.round} z ${S.hand.of}`,
    watch: () => offer,
    panel(S, L, panel) {
      const d = S.hand;
      if (!L) return null;
      if (L.do === 'offer') return [P.note(`${P.name(d.offer.from)} vám dáva ${num(d.offer.sum)} za ${town(d.offer.i)}. Cena v banke je ${num(d.map[d.offer.i][2])}.`, true), P.row(P.button('f', 'Odmietnuť', '', () => P.act('no')), P.button('c', 'Predať', `+${num(d.offer.sum)}`, () => P.act('yes')))];
      if (L.do === 'buy') return [P.note(`Máte ${num(L.cash)}.`), P.row(P.button('', 'Nekúpiť', '', () => P.act('leave')), P.button('r', 'Kúpiť', num(d.map[L.i][2]), () => P.act('buy')))];
      const sites = Object.keys(L.sites).map(Number), lot = (i, sub, fn) => { const b = P.button('g-' + (d.map[i][3] || 'x'), town(i), sub, fn); return b; };
      const back = P.button('', 'Späť', '', () => { offer = null; P.redraw(''); });
      if (panel === 'build' && sites.length) return [P.note('Kde postavíte dom?', true), h('div', 'lots', ...sites.map(i => lot(i, `za ${num(L.sites[i])}`, () => P.act('home', { i })))), P.row(back)];
      if (panel === 'trade' && L.wares.length) {
        if (!offer) return [P.note('O ktoré mesto máte záujem?', true), h('div', 'lots', ...L.wares.map(i => lot(i, P.name(d.own[i]), () => { offer = { i, sum: Math.min(L.cash, Math.round(d.map[i][2] * .15) * 10) }; P.redraw(); }))), P.row(back)];
        const step = v => P.button('', v < 0 ? '−' : '+', '', () => { offer = { ...offer, sum: Math.max(10, Math.min(L.cash, offer.sum + v)) }; P.redraw(); });
        return [P.note(`${town(offer.i)}, majiteľ ${P.name(d.own[offer.i])}, cena v banke ${num(d.map[offer.i][2])}`), h('div', 'sum-row', step(-20), h('span', '', num(offer.sum)), step(20)), P.row(back, P.button('r', 'Ponúknuť', '', () => P.act('offer', offer)))];
      }
      const extra = [sites.length ? P.button('c', 'Stavať', '', () => P.redraw('build')) : null, L.wares.length && L.cash > 9 ? P.button('', 'Odkúpiť mesto', '', () => P.redraw('trade')) : null, L.jail && L.cash >= 50 ? P.button('', 'Zaplatiť 50', 'a ísť von', () => P.act('bail')) : null].filter(Boolean);
      return [P.row(P.button('r', L.jail ? 'Hodiť dvojicu' : 'Hodiť kockami', L.jail ? `von sa ide aj po ${P.plural(L.jail, 'pokuse', 'pokusoch', 'pokusoch')}` : '', () => P.act('roll'))), extra.length ? P.row(...extra) : null];
    },
  });
})();
