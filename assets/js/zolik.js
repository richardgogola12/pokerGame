/* Žolík: ruka, vykladanie na stôl, kôpky a priebeh ťahu. Pravidlá strážia server, tu sú iba na zvýraznenie možností. */
'use strict';
(() => {
  const { h, num, card } = UI;
  const { play, SOUND, tone, noise, calm, stage } = Stage;
  const $ = id => document.getElementById(id);
  const OPEN = 42, RANKS = '23456789TJQKA', SIGN = { s: '♠', h: '♥', d: '♦', c: '♣' };

  Object.assign(SOUND, {
    lay: () => { for (let i = 0; i < 3; i++) noise(i * .06, .07, 1900 + i * 300, .3); },
    joker: () => [659, 988, 784, 1319].forEach((f, i) => tone(f, i * .07, .22, .09, 'triangle')),
    close: () => [523, 659, 784, 1047].forEach((f, i) => tone(f, i * .1, .4, .1, 'triangle')),
  });

  let S = null, logged = 0, game = 0, order = [], picked = new Set(), fresh = new Set(), handFor = 0, seen = new Set(), sending = false;
  let sort = localStorage.getItem('zolik-sort') === 'rank' ? 'rank' : 'suit';
  const nameOf = no => S.seats.find(s => s.no === no)?.name || 'Hráč';
  const text = code => code === 'X' ? 'žolík' : (code[0] === 'T' ? '10' : code[0]) + (SIGN[code[1]] || '');
  const cardsWord = n => `${n} ${n === 1 ? 'karta' : n > 1 && n < 5 ? 'karty' : 'kariet'}`;

  /** Karta aj so žolíkom, ktorý ukazuje, čo nahrádza. */
  function face([, code, as]) {
    if (code !== 'X') return card(code);
    const c = h('span', 'card-p joker' + (as ? ' as' : ''), as ? h('span', '', text(as).replace(/\D$/, x => '♠♥♦♣'.includes(x) ? '' : x)) : null, h('b', '', '★'));
    c.setAttribute('role', 'img');
    c.setAttribute('aria-label', as ? `Žolík namiesto ${text(as)}` : 'Žolík');
    return c;
  }

  /* ------------------------------------------------------------ pravidlá na zvýraznenie, rovnaké ako ZolikRules.php */
  const joker = c => c >= 104, rank = c => c % 52 % 13 + 2, suit = c => Math.floor(c % 52 / 13), value = r => r === 1 ? 1 : r === 14 ? 11 : Math.min(10, r);
  /** Body kombinácie z vybraných kariet, 0 = nie je to kombinácia. */
  function worth(list) {
    const real = list.filter(c => !joker(c)), jokers = list.length - real.length;
    if (list.length < 3 || real.length < 2) return 0;
    const ranks = new Set(real.map(rank)), suits = new Set(real.map(suit));
    if (ranks.size === 1) return suits.size === real.length && list.length <= 4 ? list.length * value(rank(real[0])) : 0;
    if (suits.size > 1 || ranks.size < real.length || list.length > 13) return 0;
    let best = 0;
    for (const ace of ranks.has(14) ? [14, 1] : [0]) {
      const at = [...ranks].map(r => r === 14 ? ace : r);
      let from = Math.min(...at), to = Math.max(...at);
      const free = jokers - (to - from + 1 - real.length), up = Math.min(free, 14 - to);
      if (free < 0) continue;
      to += up; from -= free - up;
      if (from < 1) continue;
      let sum = 0;
      for (let r = from; r <= to; r++) sum += value(r);
      best = Math.max(best, sum);
    }
    return best;
  }
  /** Dajú sa vybrané karty priložiť, alebo vymeniť za žolíka? */
  function fits(m, list) {
    if (!list.length) return false;
    const real = list.filter(c => !joker(c)), own = m.c.map(c => c[0]), reals = own.filter(c => !joker(c));
    if (m.t === 'set') {
      const suits = [...reals, ...real].map(suit), ok = real.every(c => rank(c) === rank(reals[0])) && new Set(suits).size === suits.length;
      return ok && (own.length + list.length <= 4 || (list.length === 1 && real.length === 1 && own.length > reals.length));
    }
    if (real.some(c => suit(c) !== suit(reals[0]))) return false;
    if (list.length === 1 && real.length) {
      const r = rank(real[0]);
      if (own.some((c, i) => joker(c) && (m.from + i === r || (r === 14 && m.from + i === 1)))) return true;
    }
    let from = m.from, to = m.from + own.length, jokers = list.length - real.length;
    const left = real.map(rank);
    while (left.length || jokers) {
      const i = left.findIndex(r => (r === to && to <= 14) || r === from - 1 || (r === 14 && from === 2));
      if (i >= 0) { if (left[i] === to && to <= 14) to++; else from--; left.splice(i, 1); continue; }
      if (!jokers) return false;
      if (to <= 14 && (left.some(r => r > to) || !left.length || from === 1)) to++; else if (from > 1) from--; else return false;
      jokers--;
    }
    return to - from <= 14;
  }

  /* ------------------------------------------------------------ ruka */
  function arrange(list) {
    const key = sort === 'suit' ? c => joker(c) ? 9999 : [0, 1, 3, 2][suit(c)] * 100 + rank(c) : c => joker(c) ? 9999 : rank(c) * 10 + [0, 1, 3, 2][suit(c)];
    return [...list].sort((a, b) => key(a[0]) - key(b[0]) || a[0] - b[0]);
  }
  const mine = () => !!S && !!S.legal && S.legal.do === 'play';
  function dressCard(b, must) {
    const id = +b.dataset.id, on = picked.has(id);
    b.classList.toggle('on', on); b.classList.toggle('must', must.includes(id)); b.classList.toggle('fresh', fresh.has(id));
    b.setAttribute('aria-pressed', on);
  }
  function drawHand() {
    const box = $('hand'), list = order, n = list.length;
    const W = box.clientWidth, w = parseFloat(getComputedStyle(stage).getPropertyValue('--hw')) || 52;
    const rows = n > 1 && (W - w) / (n - 1) < 27 ? 2 : 1, per = Math.ceil(n / rows), step = per > 1 ? Math.min(w + 4, (W - w) / (per - 1)) : 0;
    const must = S.legal && S.legal.must || [];
    box.classList.toggle('idle', !S.legal);
    // Pri výbere sa karty neprekresľujú, iba zmenia vzhľad, inak by blikali.
    const key = W + ':' + rows + ':' + list.map(c => c[0]).join();
    if (box.dataset.key === key) {
      for (const b of box.querySelectorAll('.zcard')) dressCard(b, must);
      return;
    }
    box.dataset.key = key;
    box.replaceChildren(...Array.from({ length: n ? rows : 0 }, (_, r) => h('div', 'zrow', ...list.slice(r * per, (r + 1) * per).map((c, i) => {
      const b = h('button', 'zcard', face(c));
      b.type = 'button'; b.dataset.id = c[0];
      dressCard(b, must);
      if (i) b.style.marginLeft = step - w + 'px';
      b.addEventListener('click', () => { if (picked.has(c[0])) picked.delete(c[0]); else picked.add(c[0]); fresh.delete(c[0]); refresh(); });
      return b;
    }))));
  }
  function refresh() { drawHand(); drawMelds(false); G.redraw && G.redraw(); }

  async function act(action, more = {}) {
    if (sending || !S.hand) return;
    sending = true;
    const ok = await G.send('act', { action, hand: S.hand.id, seq: S.hand.seq, ...more });
    sending = false;
    if (ok) { picked.clear(); refresh(); }
  }
  const chosen = () => order.map(c => c[0]).filter(id => picked.has(id));

  /* ------------------------------------------------------------ stôl */
  function meldNode(m, live, moving) {
    const list = chosen(), can = live && mine() && S.legal.open && fits(m, list), key = m.id + ':' + m.c.map(c => c[0]).join();
    const el = h(can ? 'button' : 'div', 'meld' + (can ? ' fits' : '') + (moving && !seen.has(key) ? ' new' : ''), ...m.c.map(face));
    seen.add(key);
    if (can) {
      el.type = 'button';
      el.setAttribute('aria-label', 'Priložiť sem');
      el.addEventListener('click', e => act('add', { cards: list.join(), meld: m.id, joker: e.target.closest('.joker') ? 1 : 0 }));
    }
    return el;
  }
  function drawMelds(moving) {
    const hd = S.hand, box = $('melds'), top = box.scrollTop;
    if (!hd) { box.dataset.key = ''; box.replaceChildren(); return; }
    if ((hd.stage === 'show' && hd.shown) || (hd.result && !hd.result.cancelled)) { const key = JSON.stringify([hd.id, hd.stage, S.seats.map(s => [s.pts, s.inHand])]); if (box.dataset.key !== key) { box.dataset.key = key; box.replaceChildren(score()); } return; }
    const L = S.legal, key = JSON.stringify([hd.id, hd.melds, hd.draft, mine() && L.open, hd.melds.map(m => mine() && L.open && fits(m, chosen()))]);
    if (box.dataset.key === key) return;
    box.dataset.key = key;
    box.replaceChildren(...hd.melds.map(m => meldNode(m, true, moving)),
      ...(hd.draft.length ? [h('div', 'draft', ...hd.draft.map(m => meldNode(m, false, moving)), h('b', '', L ? `${L.sum} z ${OPEN} bodov${L.pure ? '' : ', chýba čistá postupka'}` : ''))] : []));
    size();
    box.scrollTop = top;
  }
  /** Čím menej je na stole, tým väčšie karty. */
  function size() {
    const box = $('melds'), max = Math.min(64, box.clientWidth / 6.5);
    for (let w = max; w >= 24; w -= 4) { box.style.setProperty('--mw', w + 'px'); if (box.scrollHeight <= box.clientHeight + 1) break; }
  }
  /** Prehľad po rozdaní: čo komu ostalo a súčet trestných bodov. */
  function score() {
    const hd = S.hand, sh = hd.shown, end = hd.result, rows = S.seats.filter(s => s.inHand).sort((a, b) => a.pts - b.pts);
    return h('div', 'score', ...rows.map(s => {
      const cost = sh && sh.cost[s.no], won = end ? end.win.includes(s.no) : sh && sh.by === s.no;
      return h('div', won ? 'won' : '', h('span', '', s.name), h('small', '', end ? (end.won[s.no] ? `+${num(end.won[s.no])}` : '') : won ? 'zatvára' : `+${cost ?? 0}`), h('b', '', `${s.pts} b.`),
        !end && s.rest && s.rest.length ? h('div', 'rest', ...s.rest.map(c => face([0, c]))) : null);
    }));
  }
  function drawPiles() {
    const hd = S.hand, L = S.legal, draw = !!L && L.do === 'draw', live = hd && !hd.result && hd.stage !== 'show';
    $('deck').parentElement.hidden = !live;
    if (!hd) return;
    $('deck-count').textContent = hd.stock;
    $('deck').classList.toggle('can', draw);
    $('deck').disabled = !draw;
    const pile = $('pile'), throwable = mine() && picked.size === 1, key = hd.top.map(c => c[0]).join();
    if (pile.dataset.key !== key) { pile.dataset.key = key; pile.replaceChildren(...hd.top.map(face)); }
    pile.classList.toggle('can', (draw && L.take) || throwable);
    pile.disabled = !((draw && L.take) || throwable);
  }
  $('deck').addEventListener('click', () => { if (S.legal && S.legal.do === 'draw') act('draw'); });
  $('pile').addEventListener('click', () => { if (!S.legal) return; if (S.legal.do === 'draw') act('take'); else if (picked.size === 1) act('throw', { cards: chosen().join() }); });

  function message() {
    const hd = S.hand, L = S.legal;
    if (!hd) return S.me.seat ? 'Karty sa rozdajú, keď budú pri stole aspoň dvaja.' : 'Vyberte si voľné miesto pri stole.';
    const r = hd.result;
    if (r) return r.cancelled ? 'Hra sa zrušila.' : `${r.win.length > 1 ? 'Vyhrávajú' : 'Vyhráva'} ${r.win.map(nameOf).join(' a ')}.`;
    if (hd.stage === 'show') return hd.shown.by === null ? 'Karty sa minuli, rozdanie sa končí.' : `${nameOf(hd.shown.by)} zatvára${hd.shown.double ? ' z ruky, ostatným sa body zdvojnásobia' : ''}.`;
    if (!L) return hd.turn ? `Na ťahu je ${nameOf(hd.turn)}.` : '';
    if (L.do === 'draw') return L.take ? 'Potiahnite si, alebo vezmite odhodenú kartu.' : 'Potiahnite si kartu.';
    if (L.must.length) return 'Zelenú kartu musíte v tomto ťahu použiť.';
    if (hd.draft.length) return 'Pridajte ďalšiu kombináciu.';
    if (picked.size && L.open && hd.melds.some(m => fits(m, chosen()))) return 'Ťuknite na kombináciu na stole.';
    return L.open ? 'Vyložte, priložte, alebo jednu kartu odhoďte.' : `Vyložte aspoň ${OPEN} bodov, alebo jednu kartu odhoďte.`;
  }

  /* ------------------------------------------------------------ priebeh */
  const TEXT = {
    draw: () => 'ťahá z balíčka', take: e => `berie odhodenú ${text(e.card)}`, open: e => `vykladá prvýkrát, ${e.p} bodov`, lay: e => `vykladá ${e.p} bodov`, add: e => `prikladá ${cardsWord(e.x).replace('karta', 'kartu')}`,
    swap: () => 'si berie žolíka zo stola', throw: e => `odhadzuje ${text(e.card)}`, undo: () => 'berie ťah späť', time: () => 'nestíha', leave: () => 'odchádza od stola',
  };
  function drawLog() {
    const hd = S.hand;
    if (!hd) return;
    const id = Math.floor(hd.id / 1000);
    if (game !== id) { game = id; logged = 0; }
    for (const e of hd.events) {
      if (e.n <= logged) continue;
      logged = e.n;
      if (e.a === 'deal') Stage.line('hd', `${e.round}. rozdanie z ${hd.of}, začína ${nameOf(e.seat)}`);
      else if (e.a === 'mix') Stage.line('sys', 'Balíček sa minul, odhodené karty sa zamiešali.');
      else if (e.a === 'end') Stage.line('sys', [h('b', '', e.seat ? `${nameOf(e.seat)} zatvára${e.double ? ' z ruky' : ''}` : 'Rozdanie sa končí bez víťaza')]);
      else if (e.a !== 'draw') Stage.line('sys', `${e.name || nameOf(e.seat)} ${TEXT[e.a](e)}`);
    }
  }
  const center = el => { const r = el.getBoundingClientRect(), b = stage.getBoundingClientRect(); return [r.left - b.left + r.width / 2, r.top - b.top + r.height / 2]; };
  function flight(node, from, to, delay = 0) {
    if (!from || !to || calm.matches) return;
    const [x0, y0] = center(from), [x, y] = center(to), w = $('pile').offsetWidth || 46;
    node.classList.add('fly');
    node.style.setProperty('--w', w + 'px');
    node.style.opacity = 0;
    $('fx').append(node);
    const at = (a, b, more) => `translate(${a - w / 2}px,${b - w * .71}px) ${more}`;
    node.animate([{ transform: at(x0, y0, 'rotate(-12deg) scale(.7)'), opacity: 1 }, { transform: at(x, y, 'rotate(0) scale(1)'), opacity: 1 }], { duration: 340, delay, easing: 'cubic-bezier(.3,.6,.35,1)' }).onfinish = () => node.remove();
  }
  function effects(old, n, sounds) {
    const seat = no => Stage.seat(no)?.querySelector('.who'), snd = x => { if (sounds) play(x); };
    for (const e of Room.fresh(old, n)) {
      const me = e.seat === n.me.seat;
      if (e.a === 'draw') { flight(card(null), $('deck'), me ? $('hand') : seat(e.seat)); snd('card'); }
      if (e.a === 'take') { flight(face([0, e.card]), $('pile'), me ? $('hand') : seat(e.seat)); snd('card'); }
      if (e.a === 'throw') { flight(face([0, e.card]), me ? $('hand') : seat(e.seat), $('pile')); snd('card'); }
      if (e.a === 'lay' || e.a === 'open' || e.a === 'add') snd('lay');
      if (e.a === 'swap') snd('joker');
      if (e.a === 'open') Stage.say(nameOf(e.seat), { text: `Vykladám ${e.p}!`, id: 'z' + e.n }, 2400);
      if (e.a === 'end' && e.seat) { snd(me ? 'win' : 'close'); if (me && !calm.matches) Stage.sparks([50, 60]); }
      if (e.a === 'end' && e.double) Stage.banner('small gold', 'Z ruky!', `${nameOf(e.seat)} vyložil všetko naraz`.replace('vyložil všetko', 'vykladá všetko'), 2600);
    }
    const r = n.hand && n.hand.result;
    if (r && !r.cancelled && old && old.hand && !old.hand.result) {
      if (r.win.includes(n.me.seat)) snd('level');
      if (n.hand.pot) for (const no of r.win) Stage.fly(r.won[no], [50, 55], Stage.spot(no).p, 300, 7);
      Stage.banner('small gold', r.win.length > 1 ? 'Remíza' : nameOf(r.win[0]), `${r.pts[r.win[0]]} trestných bodov${n.hand.pot ? ` a výhra ${num(r.won[r.win[0]])} žetónov` : ''}`, 4000);
    }
  }

  const G = {
    id: 'zolik', name: 'Žolík', what: 'žolíka', croupier: true,
    waiting: 'Prisadnete si hneď po skončení tejto hry.',
    send: null, redraw: null,
    spot(turn, tall) {
      const n = S.table.seats;
      if (tall) { const x = (turn + .5) / n * 100; stage.style.setProperty('--sw', Math.min(96, stage.clientWidth / n - 6) + 'px'); return { slot: x < 50 ? 4 : 5, p: [x, 6, x, 20] }; }
      stage.style.removeProperty('--sw');
      const small = stage.clientHeight < 400;
      return { slot: 4, p: [small ? 7.4 : stage.clientWidth > 800 ? 7.5 : 9, (turn + .5) / 4 * (small ? 82 : 88) + 3, 24, 50] };
    },
    before(old, n) {
      S = n;
      Room.clock(n.hand);
      const id = n.hand ? n.hand.id : 0, cards = n.hand ? n.hand.cards : [], had = new Set(order.map(c => c[0]));
      if (handFor !== id) { handFor = id; picked.clear(); fresh.clear(); seen = new Set(); } else if (old && cards.length === had.size + 1) for (const c of cards) if (!had.has(c[0])) fresh.add(c[0]);
      if (!n.legal) fresh.clear();
      order = arrange(cards);
      const now = new Set(cards.map(c => c[0]));
      for (const c of [...picked]) if (!now.has(c)) picked.delete(c);
    },
    draw(old, n, { moving, sounds }) {
      $('pots').replaceChildren();
      drawPiles();
      say();
      drawHand();
      drawMelds(moving);
      if (moving) effects(old, n, sounds);
      drawLog();
    },
    state: s => s.sitOut ? 'Pauza' : s.away ? 'Preč' : s.inHand ? `${s.pts} b.` : 'Čaká',
    last: () => null,
    hole: () => null,
    dress(who, s) { if (s.inHand && S.hand && !S.hand.result) { const c = h('span', 'cnt', s.n); c.title = cardsWord(s.n); who.append(c); } },
    key: () => [stage.clientWidth, stage.clientHeight],
    title: () => S.hand ? `${S.hand.round}. rozdanie z ${S.hand.of}${S.hand.pot ? `, bank ${num(S.hand.pot)}` : ''}` : S.table.stake ? `Vklad ${num(S.table.stake)}` : 'Bez žetónov',
    tally: () => null,
    fixed: () => false,
    risk: () => !!S.hand && !S.hand.result && S.hand.pot > 0 && !!S.seats.find(s => s.no === S.me.seat)?.inHand,
    ruined: () => [],
    quips(old, n) {
      const hd = n.hand, was = old.hand, out = [];
      if (!hd || !was || was.id !== hd.id) return out;
      const add = (e, lines, chance) => out.push({ lines, chance, delay: 600, seed: hd.id + e.n * 31, no: e.seat, big: e.a === 'end' });
      for (const e of Room.fresh(old, n)) {
        if (e.a === 'throw' && e.card === 'X') add(e, ['Odhodiť žolíka? Volám záchranku.', x => `${x}, to bola karta, nie obal od cukríka.`], 100);
        if (e.a === 'open' && e.p >= 70) add(e, ['A stôl je plný. Kde si mám položiť kávu?', x => `${x} si to šetril celý život.`.replace('šetril', 'šetrí')], 70);
        if (e.a === 'swap') add(e, ['Žolík má dnes nohy.', 'Kto si nestráži žolíka, ten ho nemá.'], 45);
        if (e.a === 'end' && hd.shown) {
          const worst = Object.entries(hd.shown.cost).sort((a, b) => b[1] - a[1])[0];
          if (worst && worst[1] >= 90) add({ ...e, seat: +worst[0] }, [x => `${x}, s toľkými bodmi sa dá otvoriť obchod.`, x => `${x} zbiera karty. Doslova.`], 90);
          else if (e.double) add(e, ['Z ruky! A ostatní sa ešte len rozhliadali.'], 90);
        }
      }
      return out;
    },
    controls(inner, wait, button, me) {
      const L = S.legal, hd = S.hand;
      if (Room.paused(S, me, wait, button, G.send)) return true;
      drawPiles();
      say();
      if (!L) {
        wait(h('span', '', !hd ? 'Hra sa začne o chvíľu.' : hd.result ? 'Ďalšia hra sa začne o chvíľu.' : !me.inHand ? (hd.pot ? 'Pridáte sa v ďalšej hre.' : 'Pridáte sa pri ďalšom rozdaní.') : hd.stage === 'show' ? 'O chvíľu sa rozdáva znova.' : 'Zatiaľ si môžete usporiadať karty.'));
        return true;
      }
      if (L.do === 'draw') {
        const top = hd.top[hd.top.length - 1];
        const b = L.take && button('mv r', 'Vziať odhodenú', text(top[1]), () => act('take'));
        inner.append(Room.timebar(hd), h('div', 'zmoves two', button('mv c', 'Potiahnuť', 'z balíčka', () => act('draw')), b));
        return true;
      }
      const list = chosen(), points = worth(list);
      const undo = button('mv f', 'Späť', '', () => act('undo')), lay = button('mv r', 'Vyložiť', points ? `${points} bodov` : '', () => act('lay', { cards: list.join() })), out = button('mv c', 'Odhodiť', '', () => act('throw', { cards: list.join() }));
      undo.disabled = !L.undo; lay.disabled = !points; out.disabled = list.length !== 1;
      inner.append(Room.timebar(hd), h('div', 'zmoves', undo, lay, out));
      return true;
    },
  };
  function say() { const m = $('message'), t = message(); if (m.textContent !== t) m.textContent = t; }

  const sorter = h('button', '', '');
  sorter.type = 'button';
  const label = () => { sorter.textContent = sort === 'suit' ? 'Podľa hodnôt' : 'Podľa farieb'; };
  sorter.addEventListener('click', () => { sort = sort === 'suit' ? 'rank' : 'suit'; localStorage.setItem('zolik-sort', sort); label(); if (S && S.hand) { order = arrange(order); drawHand(); } });
  label();
  $('deck').parentElement.append(h('div', 'sorts', sorter));
  addEventListener('resize', () => { if (S) { drawHand(); size(); Stage.redraw(); } });
  Stage.use(G);
})();
