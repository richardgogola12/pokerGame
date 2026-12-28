/* Kreslenie herného stola: miesta, karty, žetóny, díler, zvuky. Používa ho živá hra aj prehrávanie. */
'use strict';
const Stage = (() => {
  const { h, icon, num, short, card, chips, toast } = UI;
  const $ = id => document.getElementById(id);
  const stage = $('stage');
  const calm = matchMedia('(prefers-reduced-motion: reduce)');
  const on = { sit: null, kick: null, person: null };   // akcie doplní živá hra
  let fun = null;          // žarty pri stole, pozri fun.js
  let game = null;         // iná hra než poker si karty a stred stola kreslí sama, pozri faraon.js a sedma.js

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
    const turn = (no - base + n) % n, tall = stage.clientHeight > stage.clientWidth;
    if (game && game.spot) return game.spot(turn, tall);
    const slot = USE[n][turn];
    const map = tall ? PORTRAIT : LAND;
    return { slot, p: map[slot] };
  }

  /* ------------------------------------------------------------ zvuk, vibrácie, displej */
  const pref = {
    get sound() { return UI.prefs.get('poker-sound') !== '0'; },
    get four() { return UI.prefs.get('poker-four') === '1'; },
  };
  let audio = null;
  // Safari na iPhone povolí zvuk až pri zdvihnutí prsta a po hovore alebo zamknutí ho preruší, preto sa budí pri každom dotyku.
  function wake() {
    try { audio = audio || new AudioContext(); if (audio.state !== 'running') audio.resume().catch(() => {}); } catch { /* bez zvuku */ }
  }
  for (const e of ['pointerdown', 'pointerup', 'touchend', 'click', 'keydown']) addEventListener(e, wake, { passive: true });
  /** Zavibruje, kde to prehliadač vie. Safari na iPhone vibrovanie z webu nemá, vtedy vráti false. */
  function buzz(pattern) {
    if (!navigator.vibrate) return false;
    try { navigator.vibrate(pattern); } catch { /* nepodporované */ }
    return true;
  }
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
    // Keramický žetón znie ako niekoľko krátkych vysokých tónov naraz.
    chip: () => { for (let i = 0; i < 4; i++) { const f = 3100 + Math.random() * 900, at = i * .055 + Math.random() * .02; tone(f, at, .05, .05, 'triangle'); tone(f * 1.52, at, .035, .03); noise(at, .02, 5200, .22); } },
    card: () => { noise(0, .1, 2100, .28); noise(.05, .04, 4200, .16); },
    shuffle: () => { for (let i = 0; i < 7; i++) for (let k = 0; k < 5; k++) noise(.09 + i * .12 + k * .016, .02, 2600 + k * 260, .1); },
    check: () => { noise(0, .05, 300, .7); noise(.11, .05, 300, .7); },
    fold: () => noise(0, .16, 1100, .2),
    turn: () => { tone(660, 0, .18); tone(880, .13, .28); },
    win: () => [523, 659, 784, 1047].forEach((f, i) => tone(f, i * .09, .3, .1, 'triangle')),
  };
  /** Tón s kĺzavou výškou cez rezonančný filter, znie ako ľudský hlas. */
  function voice(from, to, at, len, formant, vol = .2) {
    const o = audio.createOscillator(), f = audio.createBiquadFilter(), g = audio.createGain(), t = audio.currentTime + at;
    o.type = 'sawtooth'; o.frequency.setValueAtTime(from, t); o.frequency.exponentialRampToValueAtTime(to, t + len);
    f.type = 'bandpass'; f.frequency.value = formant; f.Q.value = 2.2;
    g.gain.setValueAtTime(.0001, t); g.gain.exponentialRampToValueAtTime(vol, t + Math.min(.05, len / 3)); g.gain.exponentialRampToValueAtTime(.0001, t + len);
    o.connect(f).connect(g).connect(audio.destination); o.start(t); o.stop(t + len);
  }
  Object.assign(SOUND, {
    '👍': () => { tone(784, 0, .14, .14, 'triangle'); tone(1175, .1, .3, .14, 'triangle'); },
    '👏': () => { for (let i = 0; i < 9; i++) for (let k = 0; k < 2; k++) noise(i * .12 + Math.random() * .04, .06, 1000 + Math.random() * 900, .55); },
    '😂': () => { for (let i = 0; i < 6; i++) { voice(390 - i * 18, 270 - i * 14, i * .14, .12, 950, .5); noise(i * .14, .04, 1800, .08); } },
    '😮': () => { voice(260, 520, 0, .28, 620, .45); voice(520, 300, .26, .5, 520, .4); },
    '😎': () => [[196, 0], [233, .16], [262, .32], [294, .42], [262, .56]].forEach(([f, at]) => { tone(f, at, .22, .16, 'triangle'); tone(f * 2, at, .12, .05, 'square'); }),
    '😡': () => { voice(120, 85, 0, .55, 380, .8); voice(127, 80, .05, .6, 700, .5); noise(0, .5, 240, .35); },
    '🍀': () => [1047, 1319, 1568, 2093, 2637].forEach((f, i) => { tone(f, i * .07, .5, .07); tone(f * 2, i * .07, .25, .025); }),
    '🤔': () => { voice(180, 165, 0, .3, 330, .6); voice(165, 235, .32, .45, 360, .6); },
  });
  /** Šum s kĺzavou výškou: let vzduchom, čľup, praskanie. */
  function sweep(from, to, at, len, vol, q = 1.2) {
    const n = Math.floor(audio.sampleRate * len), b = audio.createBuffer(1, n, audio.sampleRate), d = b.getChannelData(0), t = audio.currentTime + at;
    for (let i = 0; i < n; i++) d[i] = Math.random() * 2 - 1;
    const s = audio.createBufferSource(), f = audio.createBiquadFilter(), g = audio.createGain();
    s.buffer = b; f.type = 'bandpass'; f.Q.value = q; f.frequency.setValueAtTime(from, t); f.frequency.exponentialRampToValueAtTime(to, t + len);
    g.gain.setValueAtTime(.0001, t); g.gain.exponentialRampToValueAtTime(vol, t + len * .3); g.gain.exponentialRampToValueAtTime(.0001, t + len);
    s.connect(f).connect(g).connect(audio.destination); s.start(t);
  }
  Object.assign(SOUND, {
    bomb: () => { sweep(2600, 3600, 0, .45, .12, 4); voice(95, 34, .45, 1.1, 120, 1); sweep(900, 70, .45, 1.2, 1, .5); noise(.45, .5, 180, .9); },
    drum: () => { for (let i = 0; i < 22; i++) noise(i * .042, .05, 420, .12 + i * .018); noise(.98, .3, 3800, .4); },
    jackpot: () => {
      [523, 659, 784, 1047, 784, 1047, 1319, 1568].forEach((f, i) => { tone(f, i * .13, .4, .13, 'triangle'); tone(f * 1.5, i * .13, .3, .05, 'square'); });
      for (let i = 0; i < 34; i++) { const f = 2400 + Math.random() * 2200; tone(f, 1 + i * .085, .12, .05); tone(f * 1.5, 1 + i * .085, .08, .03); }
    },
    whoosh: () => sweep(500, 1900, 0, .5, .3),
    shatter: () => { noise(0, .05, 5200, .5); for (let i = 0; i < 9; i++) tone(2300 + Math.random() * 3600, .02 + Math.random() * .4, .16, .035); for (let i = 0; i < 7; i++) tone(2600 + i * 260, 1.85 + i * .08, .1, .02); tone(1568, 2.42, .3, .05); },
    'hit🍅': () => { sweep(900, 180, 0, .2, .9, .8); voice(190, 70, 0, .16, 300, .7); noise(.1, .25, 700, .25); },
    'hit🥚': () => { noise(0, .03, 3200, .9); noise(.035, .03, 2300, .7); sweep(1200, 260, .05, .28, .6, .8); },
    'hit🍺': () => { [2150, 3280, 4870].forEach((f, i) => tone(f, 0, .55 - i * .12, .09)); [2150 * 1.03, 3280 * 1.03].forEach(f => tone(f, .09, .4, .05)); sweep(5200, 2600, .15, .8, .12, .5); },
    'hit🥧': () => { sweep(700, 140, 0, .28, 1, .6); noise(.05, .2, 420, .6); },
    'hit🐔': () => { for (let i = 0; i < 4; i++) voice(520 + i * 25, 430, i * .13, .08, 1300, .5); voice(480, 860, .55, .16, 1500, .6); voice(860, 520, .7, .3, 1300, .5); },
    'hit🐟': () => { for (let i = 0; i < 3; i++) { noise(i * .16, .05, 900, .8); sweep(1500, 500, i * .16, .1, .5, .8); } },
    'hit👑': () => [523, 523, 659, 784, 1047].forEach((f, i) => { tone(f, [0, .12, .24, .36, .52][i], i > 3 ? .7 : .2, .09, 'square'); tone(f / 2, [0, .12, .24, .36, .52][i], .3, .06, 'triangle'); }),
    level: () => [392, 523, 659, 784, 1047, 1319].forEach((f, i) => { tone(f, i * .1, .5, .11, 'triangle'); tone(f * 2, i * .1, .25, .03); }),
    'hit🌹': () => [659, 831, 988, 1319].forEach((f, i) => tone(f, i * .1, .7, .08)),
  });
  function play(name) { if (pref.sound && audio && audio.state === 'running' && SOUND[name]) SOUND[name](); }

  /* ------------------------------------------------------------ díler rozdáva */
  const FLIGHT = 400, FLIP = 230;
  /** Skrytá karta čaká, kým k nej doletí tá od dílera, potom sa objaví alebo otočí. */
  function land(el, at, flip) {
    const wait = at - performance.now();
    if (wait <= 0) return;
    el.style.animation = 'none';
    el.animate([{ opacity: 0 }, { opacity: 0 }], { duration: wait });
    if (flip) el.animate([{ transform: 'perspective(600px) rotateY(-90deg) translateY(-6px)' }, { transform: 'perspective(600px) rotateY(0) translateY(0)' }], { duration: FLIP, delay: wait, easing: 'cubic-bezier(.2,.8,.3,1.2)' });
  }
  /** Karta letí od dílera v miernom oblúku a otáča sa. Vlastná a spoločná sa po dopade prevráti. */
  function dealTo(el, delay, flip) {
    el.style.animation = 'none'; // rozbehnutá animácia by skreslila rozmery
    const to = el.getBoundingClientRect(), box = stage.getBoundingClientRect(), from = $('deck').getBoundingClientRect();
    const back = card(null);
    back.classList.add('fly');
    back.style.setProperty('--w', to.width + 'px');
    back.style.opacity = 0;
    $('fx').append(back);
    const x = to.left - box.left, y = to.top - box.top;
    const x0 = from.left - box.left + from.width / 2 - to.width / 2, y0 = from.top - box.top + from.height / 2 - to.height / 2;
    const k = from.width / to.width, bend = (x - x0) * .16, turn = flip ? 360 : 372;
    back.animate([
      { transform: `translate(${x0}px,${y0}px) rotate(0) scale(${k})`, opacity: 1 },
      { transform: `translate(${x0 + (x - x0) * .55 + bend}px,${y0 + (y - y0) * .5 - 14}px) rotate(${turn * .62}deg) scale(${k + (1.1 - k) * .75})`, opacity: 1, offset: .5 },
      { transform: `translate(${x}px,${y}px) rotate(${turn}deg) scale(1)`, opacity: 1 },
    ], { duration: FLIGHT, delay, easing: 'cubic-bezier(.25,.6,.35,1)' });
    if (flip) back.animate([{ transform: `translate(${x}px,${y}px) perspective(600px) rotateY(0)`, opacity: 1 }, { transform: `translate(${x}px,${y}px) perspective(600px) rotateY(90deg)`, opacity: 1 }], { duration: 110, delay: delay + FLIGHT });
    setTimeout(() => back.remove(), delay + FLIGHT + (flip ? 110 : 0));
    setTimeout(() => play('card'), delay);
    Diler.deal(x + to.width / 2, delay);
    const at = performance.now() + delay + FLIGHT + (flip ? 100 : 0);
    land(el, at, flip);
    return at;
  }
  /** Dve kolá po jednej karte, začína hráč za dílerom, presne ako pri skutočnom stole. */
  function dealHand() {
    arrivals.clear();
    const inHand = S.seats.filter(s => s.inHand).map(s => s.no);
    const first = inHand.find(n => n > S.hand.dealer) ?? inHand[0];
    const order = [...inHand.filter(n => n >= first), ...inHand.filter(n => n < first)];
    const gap = Math.min(150, 1700 / (order.length * 2));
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
    watch(old, n);
    const same = moving && ohd && hd && ohd.id === hd.id;
    if (same && !game) animate(old, n);
    if (game) game.before(old, n);
    drawSeats(!!old && (old.table.seats !== n.table.seats || old.me.seat !== n.me.seat));
    if (game) { game.draw(old, n, { newHand, moving, sounds: sounds && !!old }); lastSeq = hd ? hd.seq : 0; if (fun) fun.update(old, n); return; }
    drawBets();
    drawCenter(newHand, moving);
    if (same) settle(old, n);
    if (moving) events(old, n, newHand);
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
    if (fun) fun.update(old, n);
  }
  /** Díler sleduje hráča na ťahu a po skončení hry premieša karty. */
  let mixing = 0;
  function watch(old, n) {
    const hd = n.hand, ohd = old && old.hand;
    if (!hd || !ohd || calm.matches) return;
    if (hd.id !== ohd.id) clearTimeout(mixing);
    if (hd.turn !== null && hd.turn !== undefined && (hd.turn !== ohd.turn || hd.id !== ohd.id) && n.seats.some(s => s.no === hd.turn)) {
      setTimeout(() => { if (S === n) Diler.look(spot(hd.turn).p[0] / 100 * stage.clientWidth); }, 260);
    }
    if (!game && hd.stage === 'done' && ohd.stage !== 'done') mixing = setTimeout(() => { if (!document.hidden && Diler.shuffle()) play('shuffle'); }, 2300);
  }
  function reset() { S = null; lastSeq = 0; drawn = {}; arrivals.clear(); $('seats').replaceChildren(); $('fx').replaceChildren(); $('board').replaceChildren(); $('board2').replaceChildren(); }

  /* ------------------------------------------------------------ miesta */
  const ACT = { ante: 'Vklad', sb: 'Malý blind', bb: 'Veľký blind', fold: 'Zložené', check: 'Čaká', call: 'Dorovnané', bet: 'Stávka', raise: 'Navýšené', allin: 'All-in' };

  function lastAction(s) {
    if (game) return game.last(s);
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
    const winCards = !game && hd && hd.result ? hd.result.pots.flatMap(p => p.winners).filter(w => w.seat === s.no).flatMap(w => w.cards) : [];
    const who = h('div', 'who', icon('a-' + s.avatar, 'avatar'), h('span', 'ring'));
    const wreck = broken.get(s.name);
    if (wreck) wear(who, wreck);
    if (hd && hd.dealer === s.no) { const d = h('span', 'dealer', 'D'); d.title = 'Díler'; who.append(d); }
    if (on.kick && S.table.owner && !hero && !s.gone && !s.cards && !(game && game.fixed && game.fixed(s)) && !(S.tour && S.tour.state !== 'wait')) {
      const k = h('button', 'kick'); k.type = 'button';
      k.setAttribute('aria-label', `Odobrať od stola: ${s.name}`);
      k.addEventListener('click', () => { if (k.dataset.sure) on.kick(s.no); else { k.dataset.sure = '1'; toast(`Ťuknite ešte raz a ${s.name} odíde od stola.`); setTimeout(() => delete k.dataset.sure, 4000); } });
      who.append(k);
    }
    const state = game ? game.state(s) : s.gone ? 'Odišiel hráč' : s.leaving ? 'Odchádza' : s.sitOut ? (s.stack || S.tour ? 'Pauza' : 'Bez žetónov') : s.away ? 'Odpojený' : S.tour && S.tour.state === 'wait' ? 'Pripravený' : num(s.stack);
    const plate = h('div', 'plate', h('span', 'nm', s.name), h('span', 'st', state), game && game.tally(s));
    if (on.person && !hero && !s.gone) {
      plate.tabIndex = 0; plate.setAttribute('role', 'button');
      plate.setAttribute('aria-label', `${s.name}, ${state}. Zobraziť hráča`);
    }
    if (game && game.dress) game.dress(who, s, hero);
    if (fun) fun.decorate(who, plate, s, hero);
    const la = lastAction(s);
    if (la && !(hero && !la[0])) plate.append(h('span', `act ${la[0]}`, la[1]));

    let hole = game ? game.hole(s, hero) : null;
    if (!game && s.inHand && (!s.folded || hero || s.shown)) {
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
    if (slot === 4 || slot === 5) el.classList.add('top-side');
    if (b) { el.append(h('div', 'bubble', b.text)); el.classList.add('talks'); }
    return el;
  }

  function place(el, x, y, min) { el.style.left = x + '%'; el.style.top = min ? `max(${y}%, var(${min}))` : y + '%'; }

  function drawSeats(force = false) {
    const box = $('seats');
    if (force) { box.replaceChildren(); drawn = {}; }
    const handId = S.hand ? S.hand.id : 0;
    for (let no = 1; no <= S.table.seats; no++) {
      const s = S.seats.find(x => x.no === no), at = spot(no);
      if (at.hidden) { drawn[no]?.el.remove(); delete drawn[no]; continue; }
      const { slot, p } = at;
      // Prekreslí sa iba miesto, ktorého sa zmena týka, inak by animácie kariet blikali.
      const key = JSON.stringify([s, slot, p, s && lastAction(s), S.hand && s && [S.hand.turn === no, S.hand.dealer === no, handId, S.hand.stage === 'done', !game && no === S.me.seat && [S.hand.strength, S.hand.board.length > 0]], S.me.seat, S.tour && S.tour.state, S.me.seat ? 0 : S.me.chips >= S.table.minBuyin, s && bubbles.get(s.name), game && s && game.key(s)]);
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
    const hd = S.hand, board = $('board'), second = $('board2'), pots = $('pots'), msg = $('message');
    const pool = S.table.jackpot;
    $('jackpot').hidden = !pool;
    if (pool) $('jackpot').textContent = `Jackpot ${num(pool)}`;
    // Stávky hráčov hore ležia v tej istej výške, vtedy im nápis uvoľní miesto.
    $('jackpot').style.visibility = S.seats.some(x => x.bet && [3, 4, 5, 6].includes(spot(x.no).slot)) ? 'hidden' : '';
    if (newHand || !hd) { board.replaceChildren(); second.replaceChildren(); }
    const twice = !!hd && hd.runAt !== null && hd.runAt !== undefined;
    stage.classList.toggle('twice', twice);
    second.hidden = !twice || !hd.board2.length;
    if (twice && hd.board2.length) {
      // Spoločné karty platia pre obe dohrania, v druhom rade ostane po nich medzera.
      while (second.children.length < hd.runAt) second.append(h('span', 'card-p gap'));
      while (second.children.length > hd.board2.length) second.lastChild.remove();
      hd.board2.slice(second.children.length).forEach((c, i) => {
        const el = card(c);
        second.append(el);
        if (moving) dealTo(el, i * 170, true);
      });
    }
    if (hd) {
      while (board.children.length > hd.board.length) board.lastChild.remove();
      hd.board.slice(board.children.length).forEach((c, i) => {
        const el = card(c);
        board.append(el);
        if (moving) dealTo(el, i * 170, true);
      });
      [board, second].forEach((row, run) => {
        const win = hd.result && hd.result.showdown ? hd.result.pots.filter(p => (p.run || 0) === run).flatMap(p => p.winners).flatMap(w => w.cards) : null;
        for (const c of row.children) { c.classList.toggle('win', !!win && win.includes(c.dataset.code)); c.classList.toggle('dim', !!win && !win.includes(c.dataset.code)); }
      });
    }
    pots.replaceChildren(...(hd ? hd.pots : []).filter(Boolean).map((a, i, all) => h('span', 'pot', chips(a, all.length > 1 ? 2 : 3, 4), num(a), all.length > 1 ? h('small', '', i ? `vedľajší ${all.length > 2 ? i : ''}` : 'hlavný') : null)));

    let text = '';
    const active = S.seats.filter(s => !s.gone && !s.sitOut && s.stack + s.pending > 0);
    if (hd && hd.result) {
      text = hd.result.pots.map(p => {
        const names = p.winners.map(w => S.seats.find(s => s.no === w.seat)?.name || 'Hráč').join(' a ');
        return `${hd.result.pots.some(x => x.run) ? (p.run ? 'Druhé dohranie: ' : 'Prvé: ') : ''}${names} ${num(p.amount)}${p.name ? ', ' + p.name : ''}`;
      }).join('. ');
    } else if (hd && hd.bomb && hd.stage === 'preflop') {
      text = 'Bomb pot! Všetci vložili a ide sa rovno na flop.';
    } else if (twice) {
      text = hd.board2.length ? 'Druhé dohranie' : 'Prvé dohranie, hrá sa o polovicu banku';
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

  /* ------------------------------------------------------------ let žetónov a kariet */
  const TRAVEL = 460;
  /** Pošle niekoľko žetónov za sebou v oblúku, posledný dopadne po TRAVEL + rozostupy. */
  function fly(amount, from, to, delay = 0, count = 4) {
    const W = stage.clientWidth, H = stage.clientHeight;
    const col = chips(amount, 1, 1);
    for (let i = 0; i < count; i++) {
      const el = h('div', 'fly', col.cloneNode(true));
      el.style.opacity = 0;
      $('fx').append(el);
      const x0 = from[0] / 100 * W - 12, y0 = from[1] / 100 * H - 10, x = to[0] / 100 * W - 12 + (i % 2 ? 5 : -5) * (i / count), y = to[1] / 100 * H - 10;
      const up = Math.min(46, Math.hypot(x - x0, y - y0) * .22);
      el.animate([
        { transform: `translate(${x0}px,${y0}px) scale(.9)`, opacity: 1 },
        { transform: `translate(${(x0 + x) / 2}px,${(y0 + y) / 2 - up}px) scale(1.15)`, opacity: 1, offset: .5, easing: 'ease-in' },
        { transform: `translate(${x}px,${y}px) scale(1)`, opacity: 1, offset: .92 },
        { transform: `translate(${x}px,${y}px) scale(1)`, opacity: 0 },
      ], { duration: TRAVEL, delay: delay + i * 55, easing: 'ease-out' }).onfinish = () => el.remove();
    }
  }
  const drop = (el, delay) => el.animate([{ opacity: 0, scale: '.8' }, { opacity: 0, scale: '.8', offset: .7 }, { opacity: 1, scale: '1.14', offset: .86 }, { opacity: 1, scale: '1' }], { duration: delay + 160 });
  /** Zložené karty skĺznu k dílerovi. */
  function muck(no) {
    const el = drawn[no] && drawn[no].el, box = stage.getBoundingClientRect(), to = $('deck').getBoundingClientRect();
    if (!el) return;
    Diler.gather(spot(no).p[0] / 100 * stage.clientWidth);
    el.querySelectorAll('.hole .card-p').forEach((c, i) => {
      const r = c.getBoundingClientRect(), b = card(null);
      b.classList.add('fly');
      b.style.setProperty('--w', c.offsetWidth + 'px');
      b.style.opacity = 0;
      $('fx').append(b);
      b.animate([
        { transform: `translate(${r.left - box.left}px,${r.top - box.top}px) rotate(0)`, opacity: 1 },
        { transform: `translate(${to.left - box.left - 34 + i * 6}px,${to.top - box.top + 4}px) rotate(${-150 - i * 40}deg) scale(${22 / c.offsetWidth})`, opacity: 1, offset: .85 },
        { transform: `translate(${to.left - box.left - 34 + i * 6}px,${to.top - box.top + 4}px) rotate(${-155 - i * 40}deg) scale(${22 / c.offsetWidth})`, opacity: 0 },
      ], { duration: 520, delay: i * 50, easing: 'cubic-bezier(.3,.6,.3,1)' }).onfinish = () => b.remove();
    });
  }
  /** Zlaté úlomky pri vlastnej výhre. */
  function sparks(p) {
    const x = p[0] / 100 * stage.clientWidth, y = p[1] / 100 * stage.clientHeight;
    for (let i = 0; i < 26; i++) {
      const el = h('i', 'spark'), a = -Math.PI * (.1 + Math.random() * .8), v = 70 + Math.random() * 130;
      el.style.opacity = 0;
      $('fx').append(el);
      const dx = Math.cos(a) * v, dy = Math.sin(a) * v, r = Math.random() * 720;
      el.animate([
        { transform: `translate(${x}px,${y}px) rotate(0)`, opacity: 1 },
        { transform: `translate(${x + dx}px,${y + dy}px) rotate(${r / 2}deg)`, opacity: 1, offset: .45, easing: 'ease-in' },
        { transform: `translate(${x + dx * 1.3}px,${y + dy + 150}px) rotate(${r}deg) scale(.6)`, opacity: 0 },
      ], { duration: 1100 + Math.random() * 500, delay: 850, easing: 'ease-out' }).onfinish = () => el.remove();
    }
  }
  const POT = [50, 34];
  function animate(old, n) {
    const cleared = n.seats.every(s => !s.bet);
    for (const o of old.seats) {
      const s = n.seats.find(x => x.no === o.no);
      const { p } = spot(o.no);
      if (s && s.bet > (o.bet || 0)) fly(s.bet - (o.bet || 0), [p[0], p[1]], [p[2], p[3]]);
      if (s && s.folded && !o.folded && o.inHand) muck(o.no);
      if (cleared && o.bet) fly(o.bet, [p[2], p[3]], POT, 0, 3);
    }
    if (n.hand.stage === 'done' && old.hand.stage !== 'done') {
      for (const pot of n.hand.result.pots) for (const w of pot.winners) {
        const { p } = spot(w.seat);
        fly(w.amount, POT, [p[0], p[1]], 450, 8);
        if (w.seat === n.me.seat) sparks(p);
      }
    }
  }
  /* ------------------------------------------------------------ mimoriadne udalosti */
  /** Veľký nápis cez stôl. */
  function banner(cls, title, sub, ms = 2600) {
    const el = h('div', 'banner ' + cls, h('b', '', title), sub ? h('span', '', sub) : null);
    $('fx').append(el);
    el.animate(calm.matches ? [{ opacity: 1 }, { opacity: 1 }] : [
      { opacity: 0, transform: 'translate(-50%,-50%) scale(.4)' }, { opacity: 1, transform: 'translate(-50%,-50%) scale(1.12)', offset: 260 / ms }, { opacity: 1, transform: 'translate(-50%,-50%) scale(1)', offset: 420 / ms },
      { opacity: 1, transform: 'translate(-50%,-50%) scale(1.03)', offset: 1 - 300 / ms }, { opacity: 0, transform: 'translate(-50%,-50%) scale(1.15)' },
    ], { duration: ms, easing: 'ease-out' }).onfinish = () => el.remove();
  }
  /** Dážď žetónov cez celý stôl. */
  function rain(count, ms) {
    if (calm.matches) return;
    const W = stage.clientWidth, H = stage.clientHeight, kinds = [5, 25, 100, 500, 1000, 5000].map(v => chips(v, 1, 1));
    for (let i = 0; i < count; i++) {
      const el = h('div', 'fly', kinds[i % kinds.length].cloneNode(true)), x = Math.random() * W - 10, drift = (Math.random() - .5) * 80, turn = (Math.random() - .5) * 1400;
      el.style.opacity = 0;
      $('fx').append(el);
      el.animate([{ transform: `translate(${x}px,-40px) rotate(0)`, opacity: 1 }, { transform: `translate(${x + drift}px,${H + 40}px) rotate(${turn}deg)`, opacity: 1 }],
        { duration: 1100 + Math.random() * 900, delay: Math.random() * ms, easing: 'cubic-bezier(.4,.1,.8,.7)' }).onfinish = () => el.remove();
    }
  }
  function events(old, n, newHand) {
    const hd = n.hand, ohd = old.hand;
    if (!hd) return;
    const name = no => n.seats.find(s => s.no === no)?.name || 'Hráč';
    if (newHand && hd.bomb && hd.stage === 'preflop') {
      play('bomb');
      setTimeout(() => {
        banner('boom', 'Bomb pot', `Každý vkladá ${num(2 * n.table.bb)}`);
        if (!calm.matches) stage.animate([{ transform: 'none' }, { transform: 'translate(-7px,4px)' }, { transform: 'translate(6px,-5px)' }, { transform: 'translate(-4px,-3px)' }, { transform: 'translate(3px,2px)' }, { transform: 'none' }], { duration: 480 });
      }, 430);
    }
    if (!newHand && hd.runAt !== null && ohd && ohd.runAt === null) { play('drum'); banner('', 'Dohráva sa dvakrát', 'Každé dohranie o polovicu banku'); }
    if (hd.stage === 'done' && hd.result && ohd && ohd.id === hd.id && ohd.stage !== 'done') {
      const { seven, jackpot } = hd.result;
      let wait = 900;
      if (jackpot) {
        setTimeout(() => {
          play('jackpot');
          rain(70, 3400);
          banner('gold', 'Jackpot', jackpot.map(j => `${name(j.seat)} ${num(j.amount)}, ${j.name}`).join(' a '), 5600);
        }, wait);
        wait += 5200;
      }
      if (seven) setTimeout(() => { play('win'); banner('', 'Výhra so 7-2', `${name(seven.seat)} dostáva od ostatných ${num(seven.amount)}`, 3000); for (const s of n.seats) if (s.inHand && s.no !== seven.seat) fly(n.table.bb, spot(s.no).p, spot(seven.seat).p, 0, 2); }, wait);
    }
  }

  /** Stávka a bank sa ukážu, až keď k nim žetóny doletia. */
  function settle(old, n) {
    for (const b of $('bets').children) {
      const no = +b.dataset.no, o = old.seats.find(s => s.no === no);
      if (n.seats.find(s => s.no === no).bet > (o && o.bet || 0) && !(o && o.bet)) drop(b, TRAVEL);
    }
    if (old.seats.some(s => s.bet) && n.seats.every(s => !s.bet)) for (const p of $('pots').children) drop(p, TRAVEL);
  }

  /** Reakcia vyskočí od hráča a zahrá svoj zvuk. */
  function react(name, emoji) {
    play(emoji);
    const s = S && S.seats.find(x => x.name === name), el = s && drawn[s.no] && drawn[s.no].el.querySelector('.who');
    const box = stage.getBoundingClientRect(), r = el ? el.getBoundingClientRect() : { left: box.left + box.width / 2 - 25, top: box.top + box.height * .6, width: 50, height: 50 };
    // Vlastná reakcia vyskočí vedľa kariet, aby ich nezakryla.
    const own = el && s.no === S.me.seat ? -r.width / 2 - 40 : 0;
    const x = Math.max(4, Math.min(box.width - 68, r.left - box.left + r.width / 2 - 32 + own)), y = r.top - box.top + r.height / 2 - 32;
    const b = h('div', 'emoji', emoji);
    $('fx').append(b);
    const lift = Math.max(6, y - 66);
    const at = (dy, rot, k) => `translate(${x}px,${dy}px) rotate(${rot}deg) scale(${k})`;
    b.animate(calm.matches ? [{ transform: at(lift, 0, 1) }, { transform: at(lift, 0, 1) }] : [
      { transform: at(y, 0, .2), opacity: 0 }, { transform: at(lift, -14, 1.35), opacity: 1, offset: .12 }, { transform: at(lift, 12, 1.1), offset: .22 },
      { transform: at(lift, -9, 1.2), offset: .34 }, { transform: at(lift, 7, 1.1), offset: .46 }, { transform: at(lift, 0, 1.1), opacity: 1, offset: .8 }, { transform: at(lift - 26, 0, .9), opacity: 0 },
    ], { duration: 2600, easing: 'ease-out' }).onfinish = () => b.remove();
  }

  /* ------------------------------------------------------------ hádzanie po hráčoch */
  const rnd = (a, b) => a + Math.random() * (b - a);
  const SVG = 'http://www.w3.org/2000/svg';
  /** Nepravidelná škvrna s výbežkami, vždy iná. */
  function blob(color, size, rough) {
    const n = 22, pts = [];
    for (let i = 0; i < n; i++) {
      const a = i / n * 2 * Math.PI, d = size * (i % 2 ? rnd(1 - rough, 1 - rough * .7) : Math.random() < .4 ? 1 : rnd(1 - rough, 1 - rough * .4));
      pts.push([50 + Math.cos(a) * d, 50 + Math.sin(a) * d]);
    }
    const mid = (a, b) => `${((a[0] + b[0]) / 2).toFixed(1)} ${((a[1] + b[1]) / 2).toFixed(1)}`;
    const el = document.createElementNS(SVG, 'path');
    el.setAttribute('d', `M${mid(pts[n - 1], pts[0])}` + pts.map((p, i) => `Q${p[0].toFixed(1)} ${p[1].toFixed(1)} ${mid(p, pts[(i + 1) % n])}`).join('') + 'Z');
    el.setAttribute('fill', color);
    return el;
  }
  const SPLAT = {
    '🍅': { drops: ['#c9281c', '#e8503a', '#ffd27a'], make: () => [blob('#a51b13', 48, .42), blob('#d93424', 41, .4), blob('#f0644c', 18, .3), blob('#ffd98a', 5, .2)] },
    '🥚': { drops: ['#fffbe9', '#ffc531', '#f3ead2'], make: () => [blob('#fffaf0', 48, .35), blob('#fff', 38, .3), blob('#f2a50c', 17, .08), blob('#ffcf4a', 12, .1)] },
    '🍺': { drops: ['#f3b02c', '#fff6da', '#e2941a'], make: () => [blob('#eda92a', 46, .38), blob('#fff4d6', 34, .3), blob('#ffffff', 20, .25)] },
    '🥧': { drops: ['#fff8e8', '#c98a3f', '#b3203a'], make: () => [blob('#c98a3f', 47, .3), blob('#fff6e2', 43, .32), blob('#ffffff', 26, .25), blob('#b3203a', 10, .25)] },
    '🐔': { drops: ['#ffffff', '#f3e3c2', '#e9b04a'], make: null },
    '🐟': { drops: ['#bfe6ff', '#7cc3ea', '#ffffff'], make: null },
    '👑': { drops: ['#fff3c0', '#f4b731', '#ffd86b'], make: null, rest: -.62, stay: 7000 },
    '🌹': { drops: ['#d1173a', '#f04a63', '#8f0f2a'], make: null },
  };
  /** Obrázok zasiahnutého hráča praskne a črepy sa rozletia. Vrátia sa nakrivo, pár ich chýba a prasklina ostane, kým sa obrázok neopraví. */
  const broken = new Map(), BREAK = 2700, REPAIR = 45000, GIFTS = ['👑', '🌹'];
  function wear(who, w) {
    who.classList.toggle('broken', w.flying);
    who.classList.toggle('wrecked', !w.flying);
    who.querySelector('.avatar').after(w.el);
  }
  function crackLines(d) {
    const svg = document.createElementNS(SVG, 'svg');
    svg.setAttribute('viewBox', '0 0 100 100'); svg.setAttribute('class', 'cracks');
    for (let i = 0; i < 2; i++) { const line = document.createElementNS(SVG, 'path'); line.setAttribute('d', d); svg.append(line); }
    return svg;
  }
  function shatter(name) {
    const seat = () => { const s = S && S.seats.find(x => x.name === name && !x.gone); return s && drawn[s.no] && drawn[s.no].el.querySelector('.who'); };
    const who = seat(), p = who && middle(+who.closest('.seat').dataset.no);
    const last = broken.get(name);
    if (!p || (last && last.flying)) return;
    const N = 8, turn = rnd(0, 6), c = [rnd(40, 60), rnd(38, 56)];
    const ray = Array.from({ length: N }, (_, i) => turn + (i + rnd(-.28, .28)) / N * 2 * Math.PI);
    const inner = ray.map(a => { const d = rnd(15, 27); return [c[0] + Math.cos(a) * d, c[1] + Math.sin(a) * d]; });
    const outer = ray.map(a => [c[0] + Math.cos(a) * 95, c[1] + Math.sin(a) * 95]);
    const parts = ray.flatMap((_, i) => { const j = (i + 1) % N; return [[c, inner[i], inner[j]], [inner[i], outer[i], outer[j], inner[j]]]; });
    const place = el => { el.style.left = p.x - p.w / 2 + 'px'; el.style.top = p.y - p.w / 2 + 'px'; el.style.width = el.style.height = p.w + 'px'; return el; };
    const lines = ray.map((_, i) => `M${c}L${inner[i]}L${outer[i]}M${inner[i]}L${inner[(i + 1) % N]}`).join('');
    const face = who.querySelector('.avatar'), wreck = { el: h('div', 'wreck'), flying: !calm.matches };
    const lost = new Set([0, 1, 2].map(k => Math.floor((k + Math.random()) * parts.length / 3)));
    if (last) { clearTimeout(last.timer); last.el.remove(); }
    broken.set(name, wreck);
    play('shatter');
    parts.forEach((poly, i) => {
      const clip = `polygon(${poly.map(q => `${q[0].toFixed(1)}% ${q[1].toFixed(1)}%`).join()})`;
      const m = [0, 1].map(k => poly.reduce((sum, q) => sum + Math.max(0, Math.min(100, q[k])), 0) / poly.length), origin = `${m[0]}% ${m[1]}%`;
      const a = Math.atan2(m[1] - c[1], m[0] - c[0]), out = rnd(.5, 3.5);
      const askew = `translate(${(Math.cos(a) * out).toFixed(1)}%,${(Math.sin(a) * out).toFixed(1)}%) rotate(${rnd(-5, 5).toFixed(1)}deg)`;
      if (!lost.has(i)) {
        const piece = h('i', '', face.cloneNode(true));
        Object.assign(piece.style, { clipPath: clip, transformOrigin: origin, transform: askew });
        wreck.el.append(piece);
      }
      if (calm.matches) return;
      const el = place(h('div', 'shard', face.cloneNode(true)));
      el.style.clipPath = clip;
      el.style.transformOrigin = origin;
      const d = p.w * rnd(.3, .75), dx = Math.cos(a) * d, dy = Math.sin(a) * d, r = rnd(-75, 75);
      const at = (k, fall, rot) => `translate(${dx * k}px,${dy * k + fall}px) rotate(${rot}deg)`;
      $('fx').append(el);
      el.animate([
        { transform: 'none', opacity: 1 }, { transform: 'none', offset: .06, easing: 'cubic-bezier(.1,.8,.3,1)' },
        { transform: at(1, 0, r), offset: .24, easing: 'ease-in-out' }, { transform: at(1.12, p.w * .14, r * 1.35), opacity: 1, offset: .68, easing: 'cubic-bezier(.6,0,.8,.4)' },
        ...(lost.has(i) ? [{ transform: at(1.3, p.w * 2.4, r * 3), opacity: 0 }] : [{ transform: askew, offset: .92 }, { transform: askew, opacity: 1 }]),
      ], { duration: BREAK, fill: 'forwards' }).onfinish = () => el.remove();
    });
    wreck.el.append(crackLines(lines));
    const cracks = place(crackLines(lines));
    if (!calm.matches) { $('fx').append(cracks); cracks.animate([{ opacity: 1 }, { opacity: 1, offset: .7 }, { opacity: 0 }], { duration: 260, fill: 'forwards' }).onfinish = () => cracks.remove(); }
    wear(who, wreck);
    setTimeout(() => { wreck.flying = false; const el = seat(); if (el && broken.get(name) === wreck) wear(el, wreck); }, wreck.flying ? BREAK - 30 : 0);
    wreck.timer = setTimeout(() => {
      broken.delete(name);
      seat()?.classList.remove('wrecked');
      wreck.el.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 700 }).onfinish = () => wreck.el.remove();
    }, REPAIR);
  }
  function middle(no) {
    const el = drawn[no] && drawn[no].el.querySelector('.who');
    if (!el) return null;
    const r = el.getBoundingClientRect(), box = stage.getBoundingClientRect();
    return { x: r.left - box.left + r.width / 2, y: r.top - box.top + r.height / 2, w: r.width };
  }
  /** Vec preletí cez stôl, dopadne na hráča a zanechá stopu. */
  function hurl(fromName, toName, item, delay = 0) {
    setTimeout(() => {
      const no = name => S && S.seats.find(s => s.name === name && !s.gone)?.no;
      const a = middle(no(fromName)), b = middle(no(toName)), fx = SPLAT[item];
      if (!a || !b || !fx || document.hidden) return;
      if (calm.matches) { play('hit' + item); splat(b, item); if (!GIFTS.includes(item)) shatter(toName); return; }
      const el = h('div', 'thrown', item), far = Math.hypot(b.x - a.x, b.y - a.y), up = Math.min(130, 45 + far * .22), time = 480 + far * .55;
      const at = (x, y, rot, k) => ({ transform: `translate(${x - 24}px,${y - 24}px) rotate(${rot}deg) scale(${k})` });
      $('fx').append(el);
      const path = [];
      for (let i = 0; i <= 10; i++) { const t = i / 10; path.push(at(a.x + (b.x - a.x) * t, a.y + (b.y - a.y) * t - up * 4 * t * (1 - t), item === '🍺' ? -25 * Math.sin(t * Math.PI) : 540 * t, .7 + 1.1 * Math.sin(t * Math.PI) + .3 * t)); }
      el.animate(path, { duration: time, easing: 'linear' }).onfinish = () => {
        el.remove();
        play('hit' + item);
        splat(b, item);
        if (fun) fun.landed(toName);
        if (!GIFTS.includes(item)) shatter(toName);
        const who = drawn[no(toName)]?.el.querySelector('.who');
        if (who) who.animate([{ transform: 'none' }, { transform: 'translate(-5px,3px) rotate(-9deg)' }, { transform: 'translate(5px,-2px) rotate(8deg)' }, { transform: 'translate(-3px,1px) rotate(-4deg)' }, { transform: 'none' }], { duration: 420 });
        if (S.me.seat === no(toName) && navigator.vibrate) { try { navigator.vibrate(70); } catch { /* nepodporované */ } }
      };
      play('whoosh');
    }, delay);
  }
  function splat(p, item) {
    const { make, drops, rest = 0, stay = 2600 } = SPLAT[item];
    if (make) {
      const svg = document.createElementNS(SVG, 'svg'), size = p.w * 1.55, x = p.x - size / 2, y = p.y - size / 2, rot = rnd(0, 360);
      svg.setAttribute('viewBox', '0 0 100 100'); svg.setAttribute('class', 'splat');
      svg.style.width = svg.style.height = size + 'px';
      svg.append(...make());
      $('fx').append(svg);
      const at = (dy, kx, ky) => `translate(${x}px,${y + dy}px) scale(${kx},${ky}) rotate(${rot}deg)`;
      svg.animate([
        { transform: at(0, .25, .25), opacity: 1 }, { transform: at(0, 1.12, 1.12), opacity: 1, offset: .05 }, { transform: at(0, 1, 1), opacity: 1, offset: .1 },
        { transform: at(3, 1, 1.02), opacity: 1, offset: .5, easing: 'ease-in' }, { transform: at(22, .92, 1.12), opacity: 0 },
      ], { duration: 3000 }).onfinish = () => svg.remove();
    } else {
      const el = h('div', 'thrown', item);
      $('fx').append(el);
      const at = (dy, k) => `translate(${p.x - 24}px,${p.y - 24 + p.w * rest + dy}px) scale(${k})`; // koruna ostane na hlave
      el.animate([{ transform: at(0, 1), opacity: 1 }, { transform: at(-6, 1.35), opacity: 1, offset: .12 }, { transform: at(0, 1.1), opacity: 1, offset: .8 }, { transform: at(-14, 1), opacity: 0 }], { duration: stay }).onfinish = () => el.remove();
    }
    if (calm.matches) return;
    for (let i = 0; i < 16; i++) {
      const el = h('i', make ? 'drop' : 'drop petal'), ang = rnd(0, 2 * Math.PI), v = rnd(24, 85), dx = Math.cos(ang) * v, dy = Math.sin(ang) * v - 22;
      el.style.background = drops[i % drops.length];
      el.style.opacity = 0;
      $('fx').append(el);
      el.animate([
        { transform: `translate(${p.x}px,${p.y}px) scale(1)`, opacity: 1 },
        { transform: `translate(${p.x + dx}px,${p.y + dy}px) rotate(${rnd(60, 220)}deg) scale(1)`, opacity: 1, offset: .4, easing: 'ease-in' },
        { transform: `translate(${p.x + dx * 1.25}px,${p.y + dy + 80}px) rotate(${rnd(200, 420)}deg) scale(.6)`, opacity: 0 },
      ], { duration: make ? rnd(500, 800) : rnd(1200, 1900), easing: 'ease-out' }).onfinish = () => el.remove();
    }
  }
  const pick = e => {
    const seat = e.target.closest('.seat');
    if (!on.person || !seat || e.target.closest('button') || seat.classList.contains('hero') || !e.target.closest('.who,.plate')) return;
    e.preventDefault();
    on.person(+seat.dataset.no);
  };
  $('seats').addEventListener('click', pick);
  $('seats').addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') pick(e); });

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
  let logged = { hand: 0, seq: 0, board: 0, second: 0, done: false };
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
    if (logged.hand !== hd.id) { logged = { hand: hd.id, seq: 0, board: 0, second: 0, done: false }; line('hd', `Hra ${hd.no}${hd.bomb ? ', bomb pot' : ''}`); }
    const street = upto => { while (logged.board < upto) { logged.board = logged.board ? logged.board + 1 : 3; const st = ['', '', '', 'flop', 'turn', 'river'][logged.board]; line('sys', `${STAGE[st]}: ${hd.board.slice(0, logged.board).map(pretty).join(' ')}`); } };
    const COUNT = { preflop: 0, flop: 3, turn: 4, river: 5 };
    for (const a of S.actions) {
      if (a.seq <= logged.seq) continue;
      street(Math.min(COUNT[a.stage] || 0, hd.board.length));
      line('sys', `${name(a.seat)}: ${ACT[a.action].toLowerCase()}${a.amount ? ' ' + num(a.amount) : ''}`);
      logged.seq = a.seq;
    }
    street(hd.board.length);
    if (hd.board2 && hd.board2.length > logged.second) { logged.second = hd.board2.length; line('sys', `Druhé dohranie: ${hd.board2.map(pretty).join(' ')}`); }
    if (hd.result && !logged.done) {
      logged.done = true;
      for (const p of hd.result.pots) for (const w of p.winners) line('sys', [h('b', 'plus', `${name(w.seat)} berie ${num(w.amount)}`), p.name ? ` (${p.name})` : '']);
      if (hd.result.seven) line('sys', [h('b', 'plus', `${name(hd.result.seven.seat)} má za výhru so 7-2 bonus ${num(hd.result.seven.amount)}`)]);
      for (const j of hd.result.jackpot || []) line('sys', [h('b', 'plus', `Jackpot! ${name(j.seat)} získava ${num(j.amount)}`), ` (${j.name})`]);
    }
  }
  const pretty = c => (c[0] === 'T' ? '10' : c[0]) + { s: '♠', h: '♥', d: '♦', c: '♣' }[c[1]];

  function say(name, b, ms) {
    bubbles.set(name, b);
    drawSeats();
    setTimeout(() => { if (bubbles.get(name) === b) { bubbles.delete(name); if (S) drawSeats(); } }, ms);
  }

  let rz = 0;
  addEventListener('resize', () => { clearTimeout(rz); rz = setTimeout(() => { if (S) { arrivals.clear(); drawSeats(true); if (!game) drawBets(); } }, 120); });

  return {
    on, apply, reset, react, hurl, banner, rain, play, buzz, pref, line, say, stage,
    // pre inú hru
    use(g) { game = g; }, fun(f) { fun = f; }, get game() { return game; }, redraw: () => { if (S) drawSeats(); }, seat: no => drawn[no] && drawn[no].el, spot, dealTo, fly, sparks, calm, SOUND, tone, noise, sweep,
  };
})();
