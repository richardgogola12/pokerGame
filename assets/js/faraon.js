/* Faraón pri hernom stole. Kreslí karty v ruke, kôpku a balíček, zvyšok stola je spoločný s pokrom. */
'use strict';
(() => {
  const { h, num, chips, art, sevenCard, sevenName, suitName, loadSevens } = UI;
  const deckArt = loadSevens(); // odkaz drží obrázky v pamäti
  const { play, SOUND, tone, sweep, noise, calm, stage } = Stage;
  const $ = id => document.getElementById(id);
  const RANKS = '789TDHKA', SUITS = 'czlg';
  const cardsWord = n => `${n} ${n === 1 ? 'karta' : n > 1 && n < 5 ? 'karty' : 'kariet'}`;
  const cardsAcc = n => `${n} ${n === 1 ? 'kartu' : n > 1 && n < 5 ? 'karty' : 'kariet'}`;

  Object.assign(SOUND, {
    shuffle: () => { for (let i = 0; i < 9; i++) noise(i * .045, .05, 2600 + i * 120, .2); },
    pharaoh: () => { [294, 311, 370, 392, 370, 311, 294].forEach((f, i) => { tone(f, i * .11, .32, .12, 'triangle'); tone(f / 2, i * .11, .3, .07); }); sweep(3200, 5200, .1, .9, .07, 3); },
    seven: () => { tone(330, 0, .16, .13, 'square'); tone(233, .13, .3, .13, 'square'); },
    burn: () => { sweep(500, 2600, 0, .7, .4, .7); for (let i = 0; i < 7; i++) noise(.1 + Math.random() * .7, .03, 1800 + Math.random() * 1800, .4); },
    last: () => { tone(988, 0, .12, .1); tone(1319, .1, .22, .1); },
  });

  let S = null, seen = 0, round = 0, picked = [], choosing = false, from = new Map(), known = new Set(), logged = 0;
  const nameOf = no => S.seats.find(s => s.no === no)?.name || 'Hráč';
  const mine = () => S.seats.find(s => s.no === S.me.seat);
  const sort = list => [...list].sort((a, b) => SUITS.indexOf(a[1]) - SUITS.indexOf(b[1]) || RANKS.indexOf(a[0]) - RANKS.indexOf(b[0]));
  const usable = c => !!S.legal && (S.legal.leads.includes(c) || (picked.length > 0 && c[0] === picked[0][0]));
  const ready = () => picked.some(c => S.legal && S.legal.leads.includes(c));

  /* ------------------------------------------------------------ ruka */
  function layout(box, n) {
    const W = Math.min(stage.clientWidth - 14, 760), w = parseFloat(getComputedStyle(box).getPropertyValue('--w')) || 64;
    const rows = n > 1 && (W - w) / (n - 1) < 31 ? 2 : 1, per = Math.ceil(n / rows);
    const step = per > 1 ? Math.min(w + 5, (W - w) / (per - 1)) : 0;
    return { rows, per, step, w };
  }
  function myHand(cards) {
    const box = h('div', 'my-hand'), list = sort(cards);
    // Rozmery sa čítajú zo stola, lebo ruka ešte nie je v stránke.
    const { rows, per, step, w } = layout(stage.querySelector('.hand-size') || stage.appendChild(h('div', 'hand-size')), list.length);
    for (let r = 0; r < rows; r++) {
      const row = h('div', 'my-row');
      list.slice(r * per, (r + 1) * per).forEach((c, i) => {
        const b = h('button', 'my-card', sevenCard(c));
        b.type = 'button';
        b.dataset.code = c;
        b.setAttribute('aria-label', sevenName(c));
        if (i) b.style.marginLeft = step - w + 'px';
        b.addEventListener('click', () => tap(c));
        row.append(b);
      });
      box.append(row);
    }
    paint(box);
    return box;
  }
  function paint(box = document.querySelector('.my-hand')) {
    if (!box) return;
    for (const b of box.querySelectorAll('.my-card')) {
      const c = b.dataset.code, on = picked.includes(c);
      b.classList.toggle('on', on);
      b.classList.toggle('off', !!S.legal && !on && !usable(c));
      b.setAttribute('aria-pressed', on);
    }
  }
  /** Prvé ťuknutie kartu zdvihne, druhé ju vyloží. Rovnaké hodnoty sa dajú pridať. */
  function tap(c) {
    if (!S.legal) return;
    if (picked.includes(c)) {
      if (picked.length === 1 && ready()) { lay(); return; }
      picked = picked.filter(x => x !== c);
      if (!ready()) picked = [];
    } else if (picked.length && picked[0][0] === c[0]) picked.push(c);
    else if (S.legal.leads.includes(c)) picked = [c];
    else { Stage.seat(S.me.seat)?.querySelector(`[data-code="${c}"]`)?.animate([{ translate: 0 }, { translate: '-5px' }, { translate: '5px' }, { translate: 0 }], { duration: 180 }); return; }
    choosing = false;
    paint();
    refresh();
  }
  function lay(suit = '') {
    if (!ready()) return;
    // Štyri horníky sú spálená, farba sa vtedy nevyberá.
    if (picked[0][0] === 'H' && picked.length < 4 && !suit) { choosing = true; refresh(); return; }
    const cards = picked.join(',');
    choosing = false;
    G.send('act', { cards, suit, hand: S.hand.id, seq: S.hand.seq });
  }
  const pass = () => { picked = []; choosing = false; G.send('act', { cards: '', hand: S.hand.id, seq: S.hand.seq }); };
  let refresh = () => {};
  /** Čo čaká toho, kto kolo prehral. */
  const after = r => { const me = r.loser === S.me.seat; return r.left ? `V ďalšom kole ${me ? 'dostanete' : 'dostane'} ${cardsAcc(r.left)}.` : me ? 'Vypadli ste z hry.' : 'Z hry vypadáva.'; };

  /* ------------------------------------------------------------ stred stola */
  const tilt = c => (RANKS.indexOf(c[0]) * 7 + SUITS.indexOf(c[1]) * 11) % 17 - 8;
  function drawCenter() {
    const hd = S.hand, box = $('faraon');
    $('pots').replaceChildren(...(hd && hd.pot && !hd.over ? [h('span', 'pot', chips(hd.pot, 3, 4), num(hd.pot))] : []));
    box.hidden = !hd;
    $('deck').hidden = !hd;
    if (hd) {
      const pile = $('pile');
      const key = hd.id + hd.pile.join();
      if (pile.dataset.key !== key) {
        pile.dataset.key = key;
        pile.replaceChildren(...hd.pile.map(c => { const el = sevenCard(c); el.style.rotate = tilt(c) + 'deg'; return el; }));
      }
      const top = hd.pile[hd.pile.length - 1], badge = $('suit');
      badge.hidden = hd.stage === 'done' || !(hd.take || hd.any || hd.green || hd.suit !== top[1] || top[0] === 'H');
      badge.className = 'suit-badge' + (hd.take ? ' take' : '');
      badge.replaceChildren(...(hd.take ? [h('b', '', '+' + hd.take)] : hd.any ? [h('span', '', 'hocičo')] : [art(hd.suit), h('span', '', suitName(hd.suit))]));
      const can = !!S.legal && !hd.skip;
      $('deck').classList.toggle('can', can);
      $('deck-count').textContent = hd.deck;
    }
    const msg = $('message'), text = message();
    if (msg.textContent !== text) msg.textContent = text;
  }
  function message() {
    const hd = S.hand, me = mine();
    if (!hd) {
      const active = S.seats.filter(s => !s.sitOut);
      return !S.me.seat ? 'Vyberte si voľné miesto pri stole.' : active.length < 2 ? 'Čaká sa na súpera. Pozvite kamaráta alebo pridajte bota.' : 'Nová hra sa začne o chvíľu.';
    }
    if (hd.result) return hd.result.cancelled ? 'Hra sa zrušila a vklady sa vrátili.' : hd.result.round ? `${hd.result.loser === S.me.seat ? 'Kolo ste prehrali.' : `Kolo prehráva ${nameOf(hd.result.loser)}.`} ${after(hd.result)}` : `${nameOf(hd.result.seat)} vyhráva hru${hd.result.amount ? ' a berie ' + num(hd.result.amount) : ''}.`;
    if (S.legal) {
      if (hd.take) return S.legal.leads.length ? `Dajte sedmu, inak potiahnete ${cardsAcc(hd.take)}.` : `Musíte potiahnuť ${cardsAcc(hd.take)}.`;
      if (hd.skip) return S.legal.leads.length ? 'Odpovedzte esom, inak stojíte.' : 'Stojíte.';
      if (hd.rescue && S.table.redSeven) return `${S.seats.filter(s => s.out && !s.place).map(s => s.name).join(' a ')} už nemá karty. Vráti ho iba červená sedma.`;
      return S.legal.leads.length ? (hd.any ? 'Môžete položiť čokoľvek.' : hd.green ? 'Ide iba dolník alebo zelená.' : '') : 'Nemáte čo vyložiť, potiahnite si.';
    }
    if (me && me.place) return me.place === 1 ? 'Kolo ste vyhrali! Ostatní ešte dohrávajú.' : 'Kolo ste dohrali. Ostatní ešte hrajú.';
    if (me && me.out) return S.table.redSeven ? 'Karty ste minuli! Vrátiť vás môže iba červená sedma.' : '';
    return hd.turn ? `Na ťahu je ${nameOf(hd.turn)}.` : '';
  }

  /* ------------------------------------------------------------ animácie a priebeh */
  const FLIGHT = 380;
  function flyToPile(cards, no, delay) {
    const pile = $('pile');
    cards.forEach((c, i) => {
      const el = pile.querySelector(`[data-code="${c}"]`);
      if (!el) return;
      const to = el.getBoundingClientRect(), seat = Stage.seat(no);
      const src = from.get(c) || seat?.querySelector('.who')?.getBoundingClientRect();
      if (!src) return;
      const dx = src.left + src.width / 2 - to.left - to.width / 2, dy = src.top + src.height / 2 - to.top - to.height / 2, k = from.has(c) ? src.width / el.offsetWidth : .45;
      const at = delay + i * 110;
      el.animate([
        { transform: `translate(${dx}px,${dy}px) scale(${k}) rotate(${no === S.me.seat ? 0 : -120}deg)`, opacity: 1 },
        { transform: `translate(${dx * .25}px,${dy * .25 - 16}px) scale(1.14) rotate(-14deg)`, opacity: 1, offset: .7 },
        { transform: 'none', opacity: 1 },
      ], { duration: FLIGHT, delay: at, easing: 'cubic-bezier(.3,.6,.35,1)', fill: 'backwards' });
      setTimeout(() => play('card'), at + FLIGHT - 90);
    });
  }
  function flyBacks(no, n, delay) {
    const seat = Stage.seat(no)?.querySelector('.who');
    if (!seat) return;
    const box = stage.getBoundingClientRect(), a = $('deck').getBoundingClientRect(), b = seat.getBoundingClientRect();
    for (let i = 0; i < Math.min(n, 6); i++) {
      const el = sevenCard(null);
      el.classList.add('fly');
      el.style.setProperty('--w', a.width + 'px');
      el.style.opacity = 0;
      $('fx').append(el);
      const x0 = a.left - box.left, y0 = a.top - box.top, x = b.left - box.left + b.width / 2 - a.width / 2, y = b.top - box.top;
      el.animate([
        { transform: `translate(${x0}px,${y0}px)`, opacity: 1 },
        { transform: `translate(${x}px,${y}px) rotate(200deg) scale(.45)`, opacity: 1, offset: .92 },
        { transform: `translate(${x}px,${y}px) rotate(200deg) scale(.4)`, opacity: 0 },
      ], { duration: FLIGHT, delay: delay + i * 90, easing: 'cubic-bezier(.3,.6,.35,1)' }).onfinish = () => el.remove();
      setTimeout(() => play('card'), delay + i * 90);
    }
  }
  function event(e, delay, moving, sounds) {
    const sound = (name, d = 0) => { if (sounds) setTimeout(() => play(name), delay + d); };
    if (e.a === 'play' || e.a === 'burn') {
      if (moving) flyToPile(e.cards, e.seat, delay); else sound('card');
      const after = FLIGHT + e.cards.length * 110;
      if (e.a === 'burn') { sound('burn', after); if (moving) setTimeout(() => Stage.banner('boom', 'Spálená', `${nameOf(e.seat)} ide ešte raz`, 1900), delay + after); }
      else if (e.cards.includes('Dz')) { sound('pharaoh', after - 100); if (moving) setTimeout(() => Stage.banner('gold small', 'Faraón', S.table.greenJack ? 'Ide naň iba dolník alebo zelená' : 'Ďalší môže položiť čokoľvek', 1700), delay + after); }
      else if (e.cards[0][0] === '7') sound('seven', after);
      return FLIGHT + e.cards.length * 110;
    }
    if (e.a === 'draw' || e.a === 'take' || e.a === 'back') {
      if (moving && e.seat !== S.me.seat) flyBacks(e.seat, e.count, delay); else if (!moving) sound('card');
      if (e.a === 'back' && moving) { sound('drum'); setTimeout(() => Stage.banner('boom', 'Späť do hry', `Červená sedma: ${nameOf(e.seat)} ťahá ${cardsAcc(e.count)}`, 2400), delay); }
      return 200 + Math.min(e.count, 6) * 90;
    }
    if (e.a === 'shuffle') { sound('shuffle'); return 300; }
    if (e.a === 'stand') { sound('check'); return 200; }
    if (e.a === 'out') { sound('last', 200); return 100; }
    if (e.a === 'safe' && e.place === 1 && !S.hand.result) {
      const me = e.seat === S.me.seat;
      sound(me ? 'win' : 'last');
      if (moving) setTimeout(() => Stage.banner(me ? 'gold small' : 'small', me ? 'Kolo je vaše' : `Kolo vyhráva ${nameOf(e.seat)}`, 'Ostatní ešte dohrávajú', 1900), delay);
    }
    return 0;
  }
  const TEXT = {
    play: e => `vykladá: ${e.cards.map(sevenName).join(', ')}${e.suit ? `, platí ${suitName(e.suit)}` : ''}`,
    burn: e => `má spálenú: ${e.cards.map(sevenName).join(', ')}`,
    draw: () => 'ťahá kartu', take: e => `ťahá ${cardsAcc(e.count)} za sedmu`, stand: () => 'stojí', out: () => 'už nemá karty',
    back: e => `sa vracia do hry a ťahá ${cardsAcc(e.count)}`, leave: () => 'odchádza od stola', safe: e => e.place === 1 ? 'vyhráva kolo' : `dohráva kolo ako ${e.place}.`,
  };
  function drawLog() {
    const hd = S.hand;
    if (!hd) return;
    if (round !== hd.id) { Stage.line('hd', `Hra ${hd.no}, ${hd.round}. kolo`); logged = 0; }
    for (const e of hd.events) {
      if (e.n <= logged) continue;
      logged = e.n;
      if (e.a === 'shuffle') Stage.line('sys', 'Balíček sa minul, kôpka sa zamiešala.');
      else Stage.line('sys', `${e.name || nameOf(e.seat)} ${TEXT[e.a](e)}`);
    }
    if (hd.result && logged < 1e6) {
      logged = 1e6;
      if (hd.result.round) Stage.line('sys', hd.result.left ? `${nameOf(hd.result.loser)} prehráva kolo a v ďalšom dostane ${cardsAcc(hd.result.left)}` : `${nameOf(hd.result.loser)} prehráva kolo a vypadáva z hry`);
      else if (!hd.result.cancelled) Stage.line('sys', [h('b', 'plus', `${nameOf(hd.result.seat)} vyhráva hru${hd.result.amount ? ' a ' + num(hd.result.amount) : ''}`)]);
    }
  }

  const G = {
    send: null,
    before(old, n) {
      // Odkiaľ vlastné karty odlietajú, treba zistiť skôr, než sa ruka prekreslí.
      from = new Map();
      for (const b of document.querySelectorAll('.my-card')) from.set(b.dataset.code, b.getBoundingClientRect());
      known = new Set(from.keys());
      S = n;
      if (!n.legal || !old || !old.legal || old.hand.id !== n.hand.id || old.hand.seq !== n.hand.seq) { picked = []; choosing = false; }
    },
    draw(old, n, { newHand, moving, sounds }) {
      const hd = n.hand;
      drawCenter();
      paint();
      drawLog();
      if (!hd) { round = 0; return; }
      const fresh = newHand ? [] : hd.events.filter(e => e.n > seen);
      const first = round !== hd.id;
      let at = 0;
      if (first && moving && hd.stage === 'play') deal();
      else {
        for (const e of fresh) at += old ? event(e, at, moving, sounds) : 0;
        if (moving) {
          const news = [...document.querySelectorAll('.my-card')].filter(b => !known.has(b.dataset.code) && !first);
          news.forEach((b, i) => Stage.dealTo(b.firstChild, Math.max(0, at - 200 - news.length * 90) + i * 110, true));
        }
      }
      if (hd.result && !hd.result.cancelled && old && old.hand && old.hand.id === hd.id && old.hand.stage !== 'done') win(hd.result, at);
      seen = hd.events.length ? hd.events[hd.events.length - 1].n : 0;
      round = hd.id;
    },
    state: s => s.sitOut ? 'Pauza' : s.away ? 'Odpojený' : !s.inHand ? (s.lost && S.hand && !S.hand.over ? 'Mimo hry' : 'Čaká') : s.out ? 'Bez kariet' : cardsWord(s.count),
    last(s) {
      const hd = S.hand;
      if (!hd || !s.inHand) return null;
      if (s.won) return ['won', hd.result.amount ? '+' + num(hd.result.amount) : 'Výhra'];
      if (s.place) return s.place === 1 ? ['won', 'Víťaz kola'] : ['', `Dohrané ako ${s.place}.`];
      if (hd.stage === 'done') return hd.result.round ? ['fold', s.size ? 'Prehra v kole' : 'Vypadáva'] : null;
      if (s.count === 1) return ['allin', 'Posledná karta'];
      const e = hd.events.filter(x => x.seat === s.no && x.a !== 'shuffle').pop();
      if (!e || hd.turn === s.no || e.n < hd.events[hd.events.length - 1].n - S.seats.length) return null;
      return e.a === 'stand' ? ['fold', 'Stojí'] : e.a === 'draw' || e.a === 'take' || e.a === 'back' ? ['', '+' + cardsWord(e.count)] : null;
    },
    hole(s, hero) {
      if (!s.inHand || !s.count) return null;
      if (hero) return myHand(s.cards);
      if (s.cards) return h('div', 'hole fan open', ...sort(s.cards).slice(0, 9).map(sevenCard));
      const n = Math.min(s.count, 6), box = h('div', 'hole fan', ...Array.from({ length: n }, () => sevenCard(null)));
      [...box.children].forEach((c, i) => { c.style.rotate = (i - (n - 1) / 2) * 9 + 'deg'; });
      return box;
    },
    key: s => [S.hand && S.hand.events.length && S.hand.events[S.hand.events.length - 1].n, s.no === S.me.seat && stage.clientWidth],
    title: () => `${S.table.stake ? `Vklad ${num(S.table.stake)}` : 'Bez žetónov'}${S.hand ? `, ${S.hand.round}. kolo` : ''}`,
    /** Koľko kariet hráčovi patrí v kole. Komu neostane žiadna, vypadol. */
    tally(s) {
      if (!s.inHand) return null;
      const box = h('span', 'tally', ...Array.from({ length: 5 }, (_, i) => h('i', i < s.size ? '' : 'gone')));
      box.title = s.size ? `V kole dostáva ${cardsAcc(s.size)}` : 'Mimo hry';
      box.setAttribute('role', 'img');
      box.setAttribute('aria-label', box.title);
      return box;
    },
    risk: () => !!S.hand && !S.hand.over && S.hand.stake > 0 && !!mine() && mine().inHand,
    /** @return {boolean} true, ak ovládanie nakreslila táto hra */
    controls(inner, wait, button, me) {
      const hd = S.hand;
      refresh = () => { inner.replaceChildren(); G.controls(inner, wait, button, me); };
      if (me.sitOut) {
        const poor = S.me.chips < S.table.stake;
        wait(h('span', '', poor ? `Na vklad treba ${num(S.table.stake)} žetónov, na účte máte ${num(S.me.chips)}.` : 'Máte pauzu. V rozohranej hre za vás ťahá počítač.'),
          button('btn btn-primary', 'Vrátiť sa do hry', '', () => G.send('sitout', { out: false })));
      } else if (S.legal && choosing) {
        const row = h('div', 'suits');
        for (const s of SUITS) {
          const b = button('suit-pick', '', '', () => lay(s));
          b.replaceChildren(art(s), h('span', '', suitName(s)));
          b.setAttribute('aria-label', `Zmeniť na ${suitName(s)}`);
          row.append(b);
        }
        inner.append(h('p', 'suits-title', 'Na akú farbu meníte?'), row);
      } else if (S.legal) {
        const none = !S.legal.leads.length, row = h('div', 'moves-row two');
        const b = button('mv ' + (none ? 'r' : 'c'), hd.skip ? 'Stáť' : hd.take ? 'Ťahať' : 'Potiahnuť si', hd.skip ? '' : hd.take ? cardsAcc(hd.take) : '', pass);
        const go = button('mv ' + (none ? 'c' : 'r'), none ? 'Nemáte čo vyložiť' : picked.length ? 'Vyložiť' : 'Vyberte kartu', picked.length > 1 ? cardsAcc(picked.length) : '', () => lay());
        go.disabled = go.disabled || !ready();
        row.append(b, go);
        inner.append(row);
      } else if (!hd) {
        wait(h('span', '', 'Hra sa začne, keď budú pri stole aspoň dvaja.'), S.table.owner ? button('btn btn-primary', 'Pridať bota', '', () => G.send('bot')) : null);
      } else {
        wait(h('span', '', hd.over ? 'Ďalšia hra sa začne o chvíľu.' : hd.stage === 'done' ? 'Ďalšie kolo sa začne o chvíľu.' : me.lost ? 'Vypadli ste. Karty dostanete v ďalšej hre.' : !me.inHand ? (S.seats.some(s => s.lost || (s.inHand && s.size < 3)) ? 'Karty dostanete v ďalšej hre.' : 'Karty dostanete v ďalšom kole.') : me.place ? 'Ostatní dohrávajú kolo.' : me.out ? 'Ste bez kariet. Keď sa rad vráti k vám, máte kolo za sebou.' : 'Počkajte, kým príde rad na vás.'));
      }
      return true;
    },
  };
  function deal() {
    const order = S.seats.filter(s => s.inHand && s.no !== S.me.seat);
    if (SOUND.shuffle) play('shuffle');
    order.forEach((s, i) => flyBacks(s.no, s.count, 250 + i * 70));
    [...document.querySelectorAll('.my-card')].forEach((b, i) => Stage.dealTo(b.firstChild, 250 + i * 130, true));
    const top = $('pile').lastChild;
    if (top) Stage.dealTo(top, 1050, true);
  }
  function roundEnd(r) {
    const me = r.loser === S.me.seat;
    if (calm.matches || document.hidden) return;
    Stage.banner('small', me ? 'Prehrali ste kolo' : `${nameOf(r.loser)} prehráva kolo`, after(r), 2600);
  }
  function win(r, at) {
    const me = r.seat === S.me.seat, p = Stage.spot(r.seat).p;
    setTimeout(() => {
      if (r.round) { roundEnd(r); return; }
      if (me) play('win');
      if (calm.matches || document.hidden) return;
      Stage.banner(me ? 'gold small' : 'small', me ? 'Vyhrali ste hru' : nameOf(r.seat), r.amount ? `${me ? 'Beriete' : 'berie'} ${num(r.amount)}` : (me ? 'Všetci ostatní vypadli' : 'vyhráva hru'), 2600);
      if (r.amount) Stage.fly(r.amount, [50, 30], [p[0], p[1]], 200, 8);
      if (me) Stage.sparks(p);
    }, at + 250);
  }
  $('deck').addEventListener('click', () => { if (S && S.legal && !S.hand.skip) pass(); });
  Stage.use(G);
})();
