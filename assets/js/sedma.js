/* Krížová sedma pri hernom stole: štich do kríža, skóre dvojíc a rozhodovanie vynášajúceho. */
'use strict';
(() => {
  const { h, num, chips, sevenCard, sevenName } = UI;
  const { cardsWord, RANKS, SUITS, FLIGHT, flyBacks } = Sevens;
  const { play, SOUND, tone, noise, calm, stage } = Stage;
  const $ = id => document.getElementById(id);
  // Hodnota v 7. páde („prebije sa …“) a v 1. páde.
  const WITH = { 7: 'sedmou', 8: 'osmičkou', 9: 'deviatkou', T: 'desiatkou', D: 'dolníkom', H: 'horníkom', K: 'kráľom', A: 'esom' };
  const beat = r => r === '7' ? 'iba sedmou' : `${WITH[r]} alebo sedmou`;
  const pointsWord = n => `${n} ${n === 1 ? 'bod' : n > 1 && n < 5 ? 'body' : 'bodov'}`;

  Object.assign(SOUND, {
    shuffle: () => { for (let i = 0; i < 9; i++) noise(i * .045, .05, 2600 + i * 120, .2); },
    beat: () => { noise(0, .06, 500, .6); tone(196, 0, .16, .12, 'triangle'); },
    seven: () => { tone(330, 0, .16, .13, 'square'); tone(233, .13, .3, .13, 'square'); },
    sweep: () => { for (let i = 0; i < 4; i++) noise(i * .05, .07, 1500 + i * 250, .25); },
    fat: () => { tone(784, .1, .16, .1, 'triangle'); tone(1047, .22, .3, .1, 'triangle'); },
  });

  let S = null, seen = 0, deal = 0, picked = '', from = new Map(), known = new Set(), logged = 0, before = [];
  let refresh = () => {};
  const nameOf = no => S.seats.find(s => s.no === no)?.name || 'Hráč';
  const mine = () => S.seats.find(s => s.no === S.me.seat);
  const side = no => (no - 1) % 2;
  /** Dvojica vľavo hore: vlastná, pri pozeraní prvá. */
  const ours = () => S.me.seat ? side(S.me.seat) : 0;
  const names = k => S.seats.filter(s => side(s.no) === k).map(s => s.name).join(' a ');
  const sort = list => [...list].sort((a, b) => RANKS.indexOf(a[0]) - RANKS.indexOf(b[0]) || SUITS.indexOf(a[1]) - SUITS.indexOf(b[1]));
  const can = c => !!S.legal && S.legal.cards.includes(c);

  /* ------------------------------------------------------------ ruka */
  function paint(box = document.querySelector('.my-hand')) {
    if (!box) return;
    const lead = S.hand && S.hand.lead;
    for (const b of box.querySelectorAll('.my-card')) {
      const c = b.dataset.code, on = c === picked;
      b.classList.toggle('on', on);
      b.classList.toggle('off', !!S.legal && !on && !can(c));
      // Karty, ktoré prebíjajú, sú mierne nadvihnuté, aby sa nedali prehliadnuť.
      b.classList.toggle('hit', !!S.legal && !!lead && (c[0] === lead || c[0] === '7'));
      b.setAttribute('aria-pressed', on);
    }
  }
  /** Prvé ťuknutie kartu zdvihne, druhé ju položí. */
  function tap(c) {
    if (!S.legal) return;
    if (!can(c)) { Sevens.refuse(c); return; }
    if (picked === c) { lay(); return; }
    picked = c;
    paint();
    refresh();
  }
  const send = card => G.send('act', { card, hand: S.hand.id, seq: S.hand.seq });
  const lay = () => { if (can(picked)) send(picked); };

  /* ------------------------------------------------------------ štich do kríža */
  /** Karta leží pred tým, kto ju položil. Ďalšie kolo toho istého štichu sa kladie s posunom. */
  function drawCross(trick, best = 0) {
    const box = $('cross'), rounds = Math.ceil(trick.length / 4);
    box.replaceChildren(...trick.map(([no, c], i) => {
      const el = sevenCard(c), t = (no - (S.me.seat || 1) + 4) % 4;
      el.classList.add('t' + t);
      el.style.setProperty('--k', Math.floor(i / 4) - (rounds - 1) / 2);
      el.style.rotate = (RANKS.indexOf(c[0]) * 5 + SUITS.indexOf(c[1]) * 3) % 9 - 4 + 'deg';
      if (no === best && !trick.slice(i + 1).some(([n]) => n === no)) el.classList.add('best');
      return el;
    }));
  }
  function drawPairs() {
    const hd = S.hand;
    [0, 1].forEach(i => {
      const box = $('pair-' + i), k = i ? 1 - ours() : ours();
      box.hidden = !hd;
      if (!hd) return;
      const text = `${S.me.seat ? (i ? 'Súperi' : 'My') : names(k)}|${hd.score[k]}|${hd.points[k]}|${hd.goal}`;
      if (box.dataset.key === text) return;
      const grew = box.dataset.key && box.dataset.key.split('|')[2] !== String(hd.points[k]) && hd.points[k] > 0;
      box.dataset.key = text;
      box.replaceChildren(h('b', 'who-pair', text.split('|')[0]), h('span', 'game-score', h('b', '', hd.score[k]), ` z ${hd.goal}`), h('span', 'deal-score', pointsWord(hd.points[k])));
      box.setAttribute('aria-label', `${names(k)}: ${hd.score[k]} z ${hd.goal} v hre, ${pointsWord(hd.points[k])} v rozdaní`);
      if (grew && !calm.matches) box.lastChild.animate([{ scale: 1 }, { scale: 1.35, offset: .3 }, { scale: 1 }], { duration: 520, delay: 500 });
    });
  }
  function drawCenter() {
    const hd = S.hand;
    $('pots').replaceChildren(...(hd && hd.pot && !hd.over ? [h('span', 'pot', chips(hd.pot, 3, 4), num(hd.pot))] : []));
    $('deck').classList.toggle('empty', !hd || !hd.deck);
    $('deck-count').textContent = hd ? hd.deck : '';
    drawCross(hd ? hd.trick : [], hd ? hd.best : 0);
    drawPairs();
    const msg = $('message'), text = message();
    if (msg.textContent !== text) msg.textContent = text;
  }
  const verdict = r => r.worth === 3 ? 'Všetky štichy, tri body hry' : r.worth === 2 ? 'Súperi bez bodu, dva body hry' : 'Jeden bod hry';
  function message() {
    const hd = S.hand;
    if (!hd) {
      const missing = 4 - S.seats.filter(s => !s.sitOut && !s.away).length;
      return !S.me.seat ? 'Vyberte si miesto. Oproti sedí spoluhráč.' : missing > 0 ? `Na hru treba štyroch, ${missing === 1 ? 'chýba jeden' : missing < 4 ? 'chýbajú ' + ['', '', 'dvaja', 'traja'][missing] : 'chýbajú všetci'}.` : 'Nová hra sa začne o chvíľu.';
    }
    const r = hd.result;
    if (r) {
      if (r.cancelled) return 'Hra sa zrušila a vklady sa vrátili.';
      const score = `${r.points[r.side]} : ${r.points[1 - r.side]}`;
      return r.round ? `Rozdanie berú ${names(r.side)}, ${score}. ${verdict(r)}.` : `Hru vyhrávajú ${names(r.side)}${r.amount ? `, každý berie ${num(r.amount)}` : ''}.`;
    }
    if (hd.mode === 'show') return `Štich berie ${nameOf(hd.best)}.`;
    if (S.legal) {
      if (hd.mode === 'choice') return hd.best === S.me.seat ? 'Štich je váš. Necháte ho tak?' : side(hd.best) === side(S.me.seat) ? 'Štich má spoluhráč. Necháte ho tak?' : `Štich má ${nameOf(hd.best)}. Prebijete ho?`;
      return hd.lead ? `${hd.best === S.me.seat || side(hd.best) !== side(S.me.seat) ? 'Prebijete' : 'Štich má spoluhráč, prebiť sa dá'} ${beat(hd.lead)}.` : 'Vynášate, položte ktorúkoľvek kartu.';
    }
    if (hd.mode === 'choice') return `${nameOf(hd.turn)} sa rozhoduje, či pokračuje.`;
    return hd.turn ? `Na ťahu je ${nameOf(hd.turn)}.` : '';
  }

  /* ------------------------------------------------------------ animácie a priebeh */
  function start(no, c) {
    const r = from.get(c) || Stage.seat(no)?.querySelector('.who')?.getBoundingClientRect();
    return r && { x: r.left + r.width / 2, y: r.top + r.height / 2, w: from.has(c) ? r.width : 0 };
  }
  function flyIn(el, no, c, delay) {
    const src = start(no, c);
    if (!src) return;
    const to = el.getBoundingClientRect(), dx = src.x - to.left - to.width / 2, dy = src.y - to.top - to.height / 2, k = src.w ? src.w / el.offsetWidth : .45;
    el.animate([
      { transform: `translate(${dx}px,${dy}px) scale(${k}) rotate(${src.w ? 0 : -120}deg)`, opacity: 1 },
      { transform: `translate(${dx * .2}px,${dy * .2 - 14}px) scale(1.12) rotate(-8deg)`, opacity: 1, offset: .7 },
      { transform: 'none', opacity: 1 },
    ], { duration: FLIGHT, delay, easing: 'cubic-bezier(.3,.6,.35,1)', fill: 'backwards' });
  }
  /** Dohraný štich odletí k víťazovi. Karty, ktoré ešte len dopadajú, najprv prídu na stôl. */
  function collect(trick, fresh, to, delay) {
    const box = stage.getBoundingClientRect(), seat = Stage.seat(to)?.querySelector('.who')?.getBoundingClientRect();
    const now = $('cross').children.length ? [...$('cross').children] : [];
    drawCross(trick);
    const rects = [...$('cross').children].map(el => ({ el, r: el.getBoundingClientRect(), rot: el.style.rotate }));
    $('cross').replaceChildren(...now);
    if (!seat) return 0;
    const hold = fresh.length ? delay + fresh.length * 260 + 700 : delay;
    rects.forEach(({ el, r, rot }, i) => {
      const w = $('cross').clientWidth && parseFloat(getComputedStyle($('cross')).getPropertyValue('--w'));
      const cx = r.left - box.left + r.width / 2, cy = r.top - box.top + r.height / 2, height = w * 1.612;
      el.className = 'card-p sk fly';
      el.style.setProperty('--w', w + 'px');
      el.style.rotate = '';
      $('fx').append(el);
      const at = `translate(${cx - w / 2}px,${cy - height / 2}px) rotate(${rot})`, order = i - (trick.length - fresh.length);
      const x = seat.left - box.left + seat.width / 2 - w / 2, y = seat.top - box.top + seat.height / 2 - height / 2;
      if (order >= 0) {
        const src = start(...trick[i]);
        if (src) el.animate([{ transform: `translate(${src.x - box.left - w / 2}px,${src.y - box.top - height / 2}px) scale(.45)`, opacity: 1 }, { transform: at, opacity: 1 }], { duration: FLIGHT, delay: delay + order * 260, fill: 'both', easing: 'ease-out' });
      }
      el.animate([{ transform: at, opacity: 1 }, { transform: `translate(${x}px,${y}px) rotate(${i * 25}deg) scale(.4)`, opacity: 1, offset: .9 }, { transform: `translate(${x}px,${y}px) scale(.35)`, opacity: 0 }],
        { duration: 480, delay: hold + i * 35, easing: 'cubic-bezier(.5,0,.6,1)', fill: fresh.length ? 'none' : 'backwards' }).onfinish = () => el.remove();
    });
    return hold - delay + 520;
  }
  function events(list, moving, sounds) {
    const sound = (name, d) => { if (sounds) setTimeout(() => play(name), d); };
    let at = 0, trick = [...before];
    const lastTake = list.map(e => e.a).lastIndexOf('take');
    let fresh = [];
    list.forEach((e, i) => {
      if (e.a === 'play') {
        const lead = trick.length ? trick[0][1][0] : e.card[0], hits = trick.length > 0 && (e.card[0] === lead || e.card[0] === '7');
        trick.push([e.seat, e.card]);
        const shown = i > lastTake;
        if (moving && shown) { const el = $('cross').querySelector(`[data-code="${e.card}"]`); if (el) flyIn(el, e.seat, e.card, at); }
        else if (!shown) fresh.push(e);
        sound('card', at + FLIGHT - 90);
        if (hits) sound(e.card[0] === '7' && lead !== '7' ? 'seven' : 'beat', at + FLIGHT);
        if (shown) at += 260;
      } else if (e.a === 'take') {
        const wait = moving ? collect(trick, fresh, e.seat, at) : 0;
        sound('sweep', at + wait - 420);
        if (e.points >= 20) sound('fat', at + wait - 200);
        if (moving && e.points) setTimeout(() => plus(e.seat, e.points), at + wait - 60);
        at += wait;
        trick = [];
        fresh = [];
      }
    });
    return at;
  }
  /** Body vyskočia pri tom, kto štich vzal. */
  function plus(no, n) {
    const p = Stage.spot(no).p, el = h('div', 'plus-points', '+' + n);
    el.style.left = p[0] + '%';
    el.style.top = p[1] + '%';
    $('fx').append(el);
    el.animate([{ opacity: 0, translate: '0 10px' }, { opacity: 1, translate: '0 -34px', offset: .25 }, { opacity: 1, translate: '0 -46px', offset: .75 }, { opacity: 0, translate: '0 -60px' }], { duration: 1500, easing: 'ease-out', fill: 'both' }).onfinish = () => el.remove();
  }
  const TEXT = {
    play: e => `kladie: ${sevenName(e.card)}`, take: e => `berie štich${e.points ? `, ${pointsWord(e.points)}` : ''}${e.last ? ' aj za posledný štich' : ''}`,
    leave: () => 'odchádza od stola', join: () => 'preberá karty a hrá ďalej',
  };
  function drawLog() {
    const hd = S.hand;
    if (!hd) return;
    if (deal !== hd.id) { Stage.line('hd', `Hra ${hd.no}, ${hd.round}. rozdanie`); logged = 0; }
    for (const e of hd.events) {
      if (e.n <= logged) continue;
      logged = e.n;
      Stage.line('sys', `${e.name || nameOf(e.seat)} ${TEXT[e.a](e)}`);
    }
    if (hd.result && logged < 1e6) {
      logged = 1e6;
      if (!hd.result.cancelled) Stage.line('sys', [h('b', 'plus', message())]);
    }
  }

  const G = {
    id: 'sedma', name: 'Krížová sedma', what: 'krížovú sedmu',
    waiting: 'Bota vystriedate po tomto rozdaní. Ak jeho dvojica vedie, až po skončení hry.',
    send: null,
    /** Oproti sebe sedia spoluhráči, preto sú miesta presne do kríža. */
    spot(turn, tall) {
      const p = (tall ? [[50, 86], [13, 45], [50, 9], [87, 45]] : [[50, 84], [12, 46], [50, 12], [88, 46]])[turn];
      return { slot: [0, 2, 4, 6][turn], p: [...p, ...p] };
    },
    /** Kto príde za kamarátom, sadne si najradšej oproti nemu. */
    free() {
      const at = n => S.seats.find(s => s.no === n), open = [1, 2, 3, 4].filter(n => !at(n) || at(n).bot);
      return open.find(n => { const p = at((n + 1) % 4 + 1); return p && !p.bot; }) || open[0] || 0;
    },
    before(old, n) {
      from = new Map();
      for (const b of document.querySelectorAll('.my-card')) from.set(b.dataset.code, b.getBoundingClientRect());
      known = new Set(from.keys());
      S = n;
      before = old && old.hand && n.hand && old.hand.id === n.hand.id ? old.hand.trick : [];
      if (!n.legal || !old || !old.legal || old.hand.id !== n.hand.id || old.hand.seq !== n.hand.seq) picked = '';
    },
    draw(old, n, { newHand, moving, sounds }) {
      const hd = n.hand;
      drawCenter();
      paint();
      drawLog();
      if (!hd) { deal = 0; return; }
      const first = deal !== hd.id;
      let at = 0;
      if (first && moving && hd.stage === 'play') dealAll();
      else if (old && !newHand) {
        at = events(hd.events.filter(e => e.n > seen), moving, sounds);
        if (moving && old.hand && old.hand.deck > hd.deck) {
          const news = [...document.querySelectorAll('.my-card')].filter(b => !known.has(b.dataset.code));
          news.forEach((b, i) => Stage.dealTo(b.firstChild, at + i * 130, true));
          const each = Math.round((old.hand.deck - hd.deck) / 4);
          n.seats.filter(s => s.no !== n.me.seat).forEach((s, i) => flyBacks(s.no, each, at + 60 + i * 60));
        }
      }
      if (hd.result && !hd.result.cancelled && old && old.hand && old.hand.id === hd.id && old.hand.stage !== 'done') setTimeout(() => finale(hd.result), at + 250);
      seen = hd.events.length ? hd.events[hd.events.length - 1].n : 0;
      deal = hd.id;
    },
    state: s => s.sitOut ? 'Pauza' : s.away ? 'Odpojený' : !s.inHand ? 'Čaká' : cardsWord(s.count),
    last(s) {
      const hd = S.hand;
      if (!hd || !s.inHand) return null;
      if (hd.stage === 'done') return hd.result.side === side(s.no) ? ['won', hd.result.amount ? '+' + num(hd.result.amount) : 'Výhra'] : null;
      return hd.trick.length > 1 && hd.best === s.no ? ['won', 'Má štich'] : null;
    },
    hole(s, hero) {
      if (!s.inHand || !s.count) return null;
      if (!hero) return Sevens.fan(s.count);
      const box = Sevens.hand(sort(s.cards), tap);
      paint(box);
      return box;
    },
    key: s => [S.hand && [S.hand.best, S.hand.trick.length > 1], s.no === S.me.seat && stage.clientWidth],
    title: () => `${S.table.stake ? `Vklad ${num(S.table.stake)}` : 'Bez žetónov'}${S.hand ? `, ${S.hand.round}. rozdanie` : ''}`,
    tally: s => S.me.seat && s.no !== S.me.seat && side(s.no) === side(S.me.seat) ? h('span', 'mate', 'Spoluhráč') : null,
    /** Bota, ktorý práve hrá za svoju dvojicu, odobrať nejde. */
    fixed: s => s.bot && s.inHand && !!S.hand && !S.hand.over,
    risk: () => !!S.hand && !S.hand.over && S.hand.stake > 0 && !!mine() && mine().inHand,
    /** @return {boolean} true, ak ovládanie nakreslila táto hra */
    controls(inner, wait, button, me) {
      const hd = S.hand;
      refresh = () => { inner.replaceChildren(); G.controls(inner, wait, button, me); };
      if (me.sitOut) {
        const poor = S.me.chips < S.table.stake && !me.inHand;
        wait(h('span', '', poor ? `Na vklad treba ${num(S.table.stake)} žetónov, na účte máte ${num(S.me.chips)}.` : 'Máte pauzu. V rozohranej hre za vás ťahá počítač.'),
          button('btn btn-primary', 'Vrátiť sa do hry', '', () => G.send('sitout', { out: false })));
      } else if (S.legal) {
        const choice = S.legal.mode === 'choice', row = h('div', 'moves-row ' + (choice ? 'two' : 'one'));
        const go = button('mv r', choice ? 'Pokračovať' : picked ? 'Položiť' : 'Vyberte kartu', '', () => { if (!picked && choice && S.legal.cards.length === 1) picked = S.legal.cards[0]; lay(); });
        go.disabled = go.disabled || !(picked || (choice && S.legal.cards.length === 1));
        if (choice) row.append(button('mv c', 'Nechať štich', '', () => { picked = ''; send(''); }));
        row.append(go);
        inner.append(row);
      } else if (!hd) {
        wait(h('span', '', 'Krížová sedma sa hrá vždy vo štvorici.'), S.table.owner && S.seats.length < 4 ? button('btn btn-primary', 'Pridať bota', '', () => G.send('bot')) : null);
      } else {
        wait(h('span', '', hd.over ? 'Ďalšia hra sa začne o chvíľu.' : hd.stage === 'done' ? 'Ďalšie rozdanie sa začne o chvíľu.' : !me.inHand ? 'Karty dostanete v ďalšej hre.' : 'Počkajte, kým príde rad na vás.'));
      }
      return true;
    },
  };
  function dealAll() {
    play('shuffle');
    S.seats.filter(s => s.inHand && s.no !== S.me.seat).forEach((s, i) => flyBacks(s.no, s.count, 250 + i * 70));
    [...document.querySelectorAll('.my-card')].forEach((b, i) => Stage.dealTo(b.firstChild, 250 + i * 150, true));
  }
  function finale(r) {
    const won = !!S.me.seat && side(S.me.seat) === r.side;
    if (won) play('win');
    if (calm.matches || document.hidden) return;
    const what = r.round ? 'Rozdanie' : 'Hra', title = S.me.seat ? (won ? `${what} je ${r.round ? 'vaše' : 'vaša'}` : `${what} pre súperov`) : names(r.side);
    Stage.banner(won ? 'gold small' : 'small', title, `${r.points[r.side]} : ${r.points[1 - r.side]}, ${verdict(r).toLowerCase()}`, 3200);
    if (!r.round) for (const s of S.seats) if (side(s.no) === r.side) {
      const p = Stage.spot(s.no).p;
      if (r.amount) Stage.fly(r.amount, [50, 40], p, 200, 6);
      if (s.no === S.me.seat) Stage.sparks(p);
    }
  }
  Stage.use(G);
})();
