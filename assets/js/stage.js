/* Kreslenie herného stola: miesta, karty, žetóny, díler, zvuky. Používa ho živá hra aj prehrávanie. */
'use strict';
const Stage = (() => {
  const { h, icon, num, short, card, chips, toast } = UI;
  const $ = id => document.getElementById(id);
  const stage = $('stage');
  const calm = matchMedia('(prefers-reduced-motion: reduce)');
  const on = { sit: null, kick: null };   // akcie doplní živá hra

  let S = null;            // posledný vykreslený stav
  let deadline = 0;        // čas konca ťahu v performance.now()
  let lastSeq = 0, drawn = {};
  const bubbles = new Map();
  const arrivals = new Map(); // "miesto:karta" → kedy k hráčovi doletí

  /* ------------------------------------------------------------ rozloženie miest
     Sloty idú v smere hodinových ručičiek od hráča dole. [x%, y%, stávka x%, stávka y%] */
  const PORTRAIT = { 0: [50, 86, 50, 63], 1: [13, 76, 34, 67], 2: [12, 56, 34, 57], 3: [12, 28, 33, 29], 4: [22, 9, 35, 22], 5: [78, 9, 65, 22], 6: [88, 28, 67, 29], 7: [88, 56, 66, 57], 8: [87, 76, 66, 67] };
  const LAND = { 0: [50, 84, 50, 66], 1: [24, 84, 32, 70], 2: [8, 60, 21, 60], 3: [11, 27, 24, 34], 4: [29, 11, 35, 26], 5: [71, 11, 65, 26], 6: [89, 27, 76, 34], 7: [92, 60, 79, 60], 8: [76, 84, 68, 70] };
  // Hore v strede stojí díler, hráči sedia okolo neho.
  const USE = { 2: [0, 4], 3: [0, 3, 6], 4: [0, 2, 4, 6], 5: [0, 2, 4, 5, 7], 6: [0, 1, 3, 4, 6, 8], 7: [0, 1, 3, 4, 5, 6, 8], 8: [0, 1, 2, 3, 4, 6, 7, 8], 9: [0, 1, 2, 3, 4, 5, 6, 7, 8] };

  function spot(no) {
    const n = S.table.seats, base = S.me.seat || 1;
    const slot = USE[n][(no - base + n) % n];
    const map = stage.clientHeight > stage.clientWidth ? PORTRAIT : LAND;
    return { slot, p: map[slot] };
  }

  /* ------------------------------------------------------------ zvuk, vibrácie, displej */
  const pref = {
    get sound() { return localStorage.getItem('poker-sound') !== '0'; },
    get four() { return localStorage.getItem('poker-four') === '1'; },
  };
  let audio = null;
  addEventListener('pointerdown', () => {
    try { audio = audio || new AudioContext(); if (audio.state === 'suspended') audio.resume(); } catch { /* bez zvuku */ }
  });
  function tone(freq, at, len, vol = .12, type = 'sine') {
    const o = audio.createOscillator(), g = audio.createGain(), t = audio.currentTime + at;
    o.type = type; o.frequency.value = freq;
    g.gain.setValueAtTime(vol, t); g.gain.exponentialRampToValueAtTime(.0001, t + len);
    o.connect(g).connect(audio.destination); o.start(t); o.stop(t + len);
  }
  function noise(at, len, freq, vol = .2) {
    const n = Math.floor(audio.sampleRate * len), b = audio.createBuffer(1, n, audio.sampleRate), d = b.getChannelData(0);
    for (let i = 0; i < n; i++) d[i] = (Math.random() * 2 - 1) * (1 - i / n) ** 2;
    const s = audio.createBufferSource(), f = audio.createBiquadFilter(), g = audio.createGain();
    s.buffer = b; f.type = 'bandpass'; f.frequency.value = freq; g.gain.value = vol;
    s.connect(f).connect(g).connect(audio.destination); s.start(audio.currentTime + at);
  }
  const SOUND = {
    chip: () => { for (let i = 0; i < 3; i++) tone(2600 + Math.random() * 1400, i * .05, .06, .05, 'triangle'); },
    card: () => noise(0, .09, 2400, .3),
    check: () => { noise(0, .05, 300, .7); noise(.11, .05, 300, .7); },
    fold: () => noise(0, .16, 1100, .2),
    turn: () => { tone(660, 0, .18); tone(880, .13, .28); },
    win: () => [523, 659, 784, 1047].forEach((f, i) => tone(f, i * .09, .3, .1, 'triangle')),
  };
  function play(name) { if (pref.sound && audio && audio.state === 'running') SOUND[name](); }

  /* ------------------------------------------------------------ díler rozdáva */
  const dealer = $('dealer');
  let rest = 0;
  function hands(ms) {
    dealer.classList.add('dealing');
    clearTimeout(rest);
    rest = setTimeout(() => dealer.classList.remove('dealing'), ms);
  }
  /** Skrytá karta čaká, kým k nej doletí tá od dílera, potom sa objaví alebo otočí. */
  function land(el, at, flip) {
    const wait = at - performance.now();
    if (wait <= 0) return;
    el.style.animation = 'none';
    el.animate([{ opacity: 0 }, { opacity: 0 }], { duration: wait });
    if (flip) el.animate([{ scale: '0 1' }, { scale: '1 1' }], { duration: 190, delay: wait, easing: 'ease-out' });
  }
  function dealTo(el, delay, flip) {
    const FLIGHT = 340;
    const to = el.getBoundingClientRect(), box = stage.getBoundingClientRect(), from = $('deck').getBoundingClientRect();
    const back = card(null);
    back.classList.add('fly');
    back.style.setProperty('--w', to.width + 'px');
    $('fx').append(back);
    const x = to.left - box.left, y = to.top - box.top;
    const x0 = from.left - box.left + from.width / 2 - to.width / 2, y0 = from.top - box.top + from.height / 2 - to.height / 2;
    const k = from.width / to.width;
    back.animate([
      { transform: `translate(${x0}px,${y0}px) rotate(0) scale(${k})`, opacity: 1 },
      { transform: `translate(${x}px,${y}px) rotate(${flip ? 360 : 372}deg) scale(1)`, opacity: 1 },
    ], { duration: FLIGHT, delay, easing: 'cubic-bezier(.2,.7,.3,1)' }).onfinish = () => back.remove();
    back.style.opacity = 0;
    setTimeout(() => play('card'), delay);
    hands(delay + FLIGHT);
    const at = performance.now() + delay + FLIGHT;
    land(el, at, flip);
    return at;
  }
  /** Dve kolá po jednej karte, začína hráč za dílerom, presne ako pri skutočnom stole. */
  function dealHand() {
    arrivals.clear();
    const inHand = S.seats.filter(s => s.inHand).map(s => s.no);
    const first = inHand.find(n => n > S.hand.dealer) ?? inHand[0];
    const order = [...inHand.filter(n => n >= first), ...inHand.filter(n => n < first)];
    const gap = Math.min(110, 1300 / (order.length * 2));
    let i = 0;
    for (const round of [0, 1]) for (const no of order) {
      const el = drawn[no] && drawn[no].el.querySelectorAll('.hole .card-p')[round];
      if (el) arrivals.set(`${no}:${round}`, dealTo(el, i++ * gap, no === S.me.seat));
    }
  }

  /* ------------------------------------------------------------ prijatie stavu */
  function apply(n, { sounds = true, deal = true } = {}) {
    const old = S;
    S = n;
    const hd = n.hand, ohd = old && old.hand;
    const newHand = !!hd && (!ohd || ohd.id !== hd.id);
    const moving = !!old && !calm.matches && !document.hidden && deal;
    if (hd && hd.left !== null) deadline = performance.now() + hd.left;
    if (newHand) arrivals.clear();
    if (moving && ohd && hd && ohd.id === hd.id) animate(old, n);
    drawSeats(!!old && (old.table.seats !== n.table.seats || old.me.seat !== n.me.seat));
    drawBets();
    drawCenter(newHand, moving);
    if (newHand && moving && hd.stage === 'preflop') dealHand();
    drawLog();
    if (hd && old && sounds) {
      const fresh = n.actions.filter(a => a.seq > lastSeq && !newHand);
      const kinds = new Set(fresh.map(a => a.action));
      if (['call', 'bet', 'raise', 'allin'].some(k => kinds.has(k))) play('chip');
      else if (kinds.has('check')) play('check');
      else if (kinds.has('fold')) play('fold');
      const mine = n.seats.find(s => s.no === n.me.seat);
      if (hd.stage === 'done' && ohd && ohd.stage !== 'done' && mine && mine.won > 0) play('win');
    }
    lastSeq = hd ? hd.seq : 0;
  }
  function reset() { S = null; lastSeq = 0; drawn = {}; arrivals.clear(); $('seats').replaceChildren(); $('fx').replaceChildren(); $('board').replaceChildren(); }

  /* ------------------------------------------------------------ miesta */
  const ACT = { sb: 'Malý blind', bb: 'Veľký blind', fold: 'Zložené', check: 'Čaká', call: 'Dorovnané', bet: 'Stávka', raise: 'Navýšené', allin: 'All-in' };

  function lastAction(s) {
    const hd = S.hand;
    if (!hd || !s.inHand) return null;
    if (s.won > 0 && hd.stage === 'done') return ['won', '+' + num(s.won)];
    if (s.folded) return ['fold', ACT.fold];
    if (hd.stage === 'done') return s.handName ? ['', s.handName] : null;
    if (s.allIn) return ['allin', ACT.allin];
    if (hd.turn === s.no) return null;
    const a = S.actions.filter(x => x.seat === s.no && x.stage === hd.stage).pop();
    return a ? [a.action, ACT[a.action]] : null;
  }

  function seatNode(s, slot) {
    const hero = s.no === S.me.seat;
    const hd = S.hand;
    const winCards = hd && hd.result ? hd.result.pots.flatMap(p => p.winners).filter(w => w.seat === s.no).flatMap(w => w.cards) : [];
    const who = h('div', 'who', icon('a-' + s.avatar, 'avatar'), h('span', 'ring'));
    if (hd && hd.dealer === s.no) { const d = h('span', 'dealer', 'D'); d.title = 'Díler'; who.append(d); }
    if (on.kick && S.table.owner && !hero && !s.gone && !s.cards && !(S.tour && S.tour.state !== 'wait')) {
      const k = h('button', 'kick'); k.type = 'button';
      k.setAttribute('aria-label', `Odobrať od stola: ${s.name}`);
      k.addEventListener('click', () => { if (k.dataset.sure) on.kick(s.no); else { k.dataset.sure = '1'; toast(`Ťuknite ešte raz a ${s.name} odíde od stola.`); setTimeout(() => delete k.dataset.sure, 4000); } });
      who.append(k);
    }
    const state = s.gone ? 'Odišiel hráč' : s.leaving ? 'Odchádza' : s.sitOut ? (s.stack || S.tour ? 'Pauza' : 'Bez žetónov') : s.away ? 'Odpojený' : S.tour && S.tour.state === 'wait' ? 'Pripravený' : num(s.stack);
    const plate = h('div', 'plate', h('span', 'nm', s.name), h('span', 'st', state));
    const la = lastAction(s);
    if (la && !(hero && !la[0])) plate.append(h('span', `act ${la[0]}`, la[1]));

    let hole = null;
    if (s.inHand && (!s.folded || hero || s.shown)) {
      const list = s.cards || [null, null];
      hole = h('div', 'hole' + (s.cards && !hero ? ' open' : ''), ...list.map(card));
      if (s.cards && winCards.length) for (const c of hole.children) c.classList.add(winCards.includes(c.dataset.code) ? 'win' : 'dim');
    }
    const el = h('div', 'seat');
    if (hero) {
      el.classList.add('hero');
      const str = hd && hd.strength && hd.board.length ? h('div', 'strength', hd.strength) : null;
      el.append(...[str, hole, h('div', 'hero-row', who, plate)].filter(Boolean));
    } else {
      el.append(...[hole, who, plate].filter(Boolean));
    }
    if (hd && hd.turn === s.no) el.classList.add('turn');
    if (s.folded || s.sitOut || s.gone) el.classList.add('out');
    if (s.folded) el.classList.add('folded');
    el.classList.add([5, 6, 7, 8].includes(slot) ? 'right-side' : 'left-side');
    const b = bubbles.get(s.name);
    if (b) el.append(h('div', 'bubble' + (b.big ? ' big' : ''), b.text));
    return el;
  }

  function place(el, x, y, min) { el.style.left = x + '%'; el.style.top = min ? `max(${y}%, var(${min}))` : y + '%'; }

  function drawSeats(force = false) {
    const box = $('seats');
    if (force) { box.replaceChildren(); drawn = {}; }
    const handId = S.hand ? S.hand.id : 0;
    for (let no = 1; no <= S.table.seats; no++) {
      const s = S.seats.find(x => x.no === no);
      const { slot, p } = spot(no);
      // Prekreslí sa iba miesto, ktorého sa zmena týka, inak by animácie kariet blikali.
      const key = JSON.stringify([s, slot, p, s && lastAction(s), S.hand && s && [S.hand.turn === no, S.hand.dealer === no, handId, S.hand.stage === 'done', no === S.me.seat && [S.hand.strength, S.hand.board.length > 0]], S.me.seat, S.tour && S.tour.state, S.me.seat ? 0 : S.me.chips >= S.table.minBuyin, s && bubbles.get(s.name)]);
      if (drawn[no] && drawn[no].key === key) continue;
      let el;
      if (s) {
        el = seatNode(s, slot);
        const before = drawn[no];
        const face = s.cards ? s.cards.join() : s.inHand ? 'x' : '';
        const hole = [...el.querySelectorAll('.hole .card-p')];
        if (before && before.hand === handId && before.face === face) for (const c of hole) c.style.animation = 'none';
        hole.forEach((c, i) => { const t = arrivals.get(`${no}:${i}`); if (t) land(c, t, no === S.me.seat); });
        el.dataset.face = face;
      } else {
        el = h('div', 'seat');
        if (!on.sit || (S.tour && S.tour.state !== 'wait')) { drawn[no]?.el.remove(); delete drawn[no]; continue; }
        const b = h('button', 'free', S.me.seat ? 'Voľné' : 'Sadnúť si');
        b.type = 'button';
        b.disabled = !!S.me.seat || !on.sit;
        b.addEventListener('click', () => on.sit(no));
        el.append(b);
      }
      el.dataset.no = no;
      place(el, p[0], p[1], '--miny');
      if (drawn[no]) drawn[no].el.replaceWith(el); else box.append(el);
      drawn[no] = { key, el, hand: handId, face: el.dataset.face };
    }
  }

  function drawBets() {
    const box = $('bets');
    box.replaceChildren();
    for (const s of S.seats) {
      if (!s.bet) continue;
      const { p } = spot(s.no);
      const b = h('div', 'bet', chips(s.bet, 2, 4), short(s.bet));
      b.dataset.no = s.no;
      place(b, p[2], p[3], [4, 5].includes(spot(s.no).slot) ? '--minbet' : '');
      box.append(b);
    }
  }

  function drawCenter(newHand, moving) {
    const hd = S.hand, board = $('board'), pots = $('pots'), msg = $('message');
    if (newHand || !hd) board.replaceChildren();
    if (hd) {
      while (board.children.length > hd.board.length) board.lastChild.remove();
      hd.board.slice(board.children.length).forEach((c, i) => {
        const el = card(c);
        board.append(el);
        if (moving) dealTo(el, i * 170, true);
      });
      const win = hd.result && hd.result.showdown ? hd.result.pots.flatMap(p => p.winners).flatMap(w => w.cards) : null;
      for (const c of board.children) { c.classList.toggle('win', !!win && win.includes(c.dataset.code)); c.classList.toggle('dim', !!win && !win.includes(c.dataset.code)); }
    }
    pots.replaceChildren(...(hd ? hd.pots : []).filter(Boolean).map((a, i, all) => h('span', 'pot', chips(a, all.length > 1 ? 2 : 3, 4), num(a), all.length > 1 ? h('small', '', i ? `vedľajší ${all.length > 2 ? i : ''}` : 'hlavný') : null)));

    let text = '';
    const active = S.seats.filter(s => !s.gone && !s.sitOut && s.stack + s.pending > 0);
    if (hd && hd.result) {
      text = hd.result.pots.map(p => {
        const names = p.winners.map(w => S.seats.find(s => s.no === w.seat)?.name || 'Hráč').join(' a ');
        return `${names}: ${num(p.amount)}${p.name ? ', ' + p.name : ''}`;
      }).join('. ');
    } else if (!hd && S.tour) {
      const T = S.tour;
      if (T.state === 'wait') text = `Turnaj ${T.entry ? `so vstupom ${num(T.entry)}` : 'zadarmo'}. Prihlásení ${T.players} z ${S.table.seats}.${T.pool ? ` Hrá sa o ${T.prizes.map(num).join(' a ')}.` : ''}`;
    } else if (!hd) {
      text = S.me.seat ? (active.length < 2 ? 'Čaká sa na súpera. Pozvite kamaráta alebo pridajte bota.' : 'Nová hra sa začne o chvíľu.') : 'Vyberte si voľné miesto pri stole.';
    }
    if (msg.textContent !== text) msg.textContent = text;
    const done = S.tour && S.tour.state === 'done' && !hd ? S.tour.results : [];
    $('podium').replaceChildren(...done.map(r => h('li', r.place === 1 ? 'first' : '', h('b', '', r.place + '.'), h('span', '', r.name), r.prize ? h('em', '', '+' + num(r.prize)) : null)));
  }

  /* ------------------------------------------------------------ let žetónov */
  function fly(amount, from, to, delay = 0) {
    const el = h('div', 'fly', chips(amount, 2, 4));
    $('fx').append(el);
    const W = stage.clientWidth, H = stage.clientHeight;
    const at = p => `translate(${p[0] / 100 * W - 14}px,${p[1] / 100 * H - 14}px)`;
    el.animate([{ transform: at(from), opacity: 1 }, { transform: at(to), opacity: 1, offset: .85 }, { transform: at(to), opacity: 0 }], { duration: 520, delay, easing: 'cubic-bezier(.3,.7,.3,1)', fill: 'both' }).onfinish = () => el.remove();
  }
  function animate(old, n) {
    const POT = [50, 34];
    const cleared = n.seats.every(s => !s.bet);
    for (const o of old.seats) {
      const s = n.seats.find(x => x.no === o.no);
      const { p } = spot(o.no);
      if (s && s.bet > (o.bet || 0)) fly(s.bet - (o.bet || 0), [p[0], p[1]], [p[2], p[3]]);
      if (cleared && o.bet) fly(o.bet, [p[2], p[3]], POT);
    }
    if (n.hand.stage === 'done' && old.hand.stage !== 'done') {
      for (const pot of n.hand.result.pots) for (const w of pot.winners) { const { p } = spot(w.seat); fly(w.amount, POT, [p[0], p[1]], 500); }
    }
  }

  // Časomiera okolo postavičky
  (function clock() {
    if (S && S.hand && S.hand.turn !== null && S.hand.left !== null) {
      const ring = document.querySelector('.turn .ring');
      if (ring) {
        const f = Math.max(0, Math.min(1, (deadline - performance.now()) / (S.table.turnTime * 1000)));
        ring.style.setProperty('--p', (f * 100).toFixed(1) + '%');
        ring.classList.toggle('late', f < .25);
      }
    }
    setTimeout(() => requestAnimationFrame(clock), 100);
  })();

  /* ------------------------------------------------------------ priebeh hry a chat */
  const STAGE = { flop: 'Flop', turn: 'Turn', river: 'River' };
  let logged = { hand: 0, seq: 0, board: 0, done: false };
  function line(cls, text) {
    const log = $('log'), stick = log.scrollHeight - log.scrollTop - log.clientHeight < 60;
    const p = typeof text === 'string' ? h('p', cls, text) : h('p', cls, ...text);
    log.append(p);
    while (log.children.length > 300) log.firstChild.remove();
    if (stick) log.scrollTop = log.scrollHeight;
  }
  function drawLog() {
    const hd = S.hand;
    if (!hd) return;
    const name = no => S.seats.find(s => s.no === no)?.name || 'Hráč';
    if (logged.hand !== hd.id) { logged = { hand: hd.id, seq: 0, board: 0, done: false }; line('hd', `Hra ${hd.no}`); }
    const street = upto => { while (logged.board < upto) { logged.board = logged.board ? logged.board + 1 : 3; const st = ['', '', '', 'flop', 'turn', 'river'][logged.board]; line('sys', `${STAGE[st]}: ${hd.board.slice(0, logged.board).map(pretty).join(' ')}`); } };
    const COUNT = { preflop: 0, flop: 3, turn: 4, river: 5 };
    for (const a of S.actions) {
      if (a.seq <= logged.seq) continue;
      street(Math.min(COUNT[a.stage] || 0, hd.board.length));
      line('sys', `${name(a.seat)}: ${ACT[a.action].toLowerCase()}${a.amount ? ' ' + num(a.amount) : ''}`);
      logged.seq = a.seq;
    }
    street(hd.board.length);
    if (hd.result && !logged.done) {
      logged.done = true;
      for (const p of hd.result.pots) for (const w of p.winners) line('sys', [h('b', 'plus', `${name(w.seat)} berie ${num(w.amount)}`), p.name ? ` (${p.name})` : '']);
    }
  }
  const pretty = c => (c[0] === 'T' ? '10' : c[0]) + { s: '♠', h: '♥', d: '♦', c: '♣' }[c[1]];

  function say(name, b, ms) {
    bubbles.set(name, b);
    drawSeats();
    setTimeout(() => { if (bubbles.get(name) === b) { bubbles.delete(name); if (S) drawSeats(); } }, ms);
  }

  let rz = 0;
  addEventListener('resize', () => { clearTimeout(rz); rz = setTimeout(() => { if (S) { arrivals.clear(); drawSeats(true); drawBets(); } }, 120); });

  return { on, apply, reset, play, pref, line, say, stage };
})();
