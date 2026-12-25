/* Herný stôl. Server rozhoduje o všetkom, prehliadač iba kreslí stav a posiela ťahy. */
'use strict';
(() => {
  const { h, icon, num, short, card, chips, toast, api, say } = UI;
  const $ = id => document.getElementById(id);
  const code = $('room').dataset.code;
  const stage = $('stage');
  const calm = matchMedia('(prefers-reduced-motion: reduce)');

  let S = null;            // posledný stav zo servera
  let chatId = 0;
  let deadline = 0;        // čas konca ťahu v performance.now()
  let busy = false, raising = false, raiseTo = 0, preFold = false;
  let shownHand = 0, lastSeq = 0, drawn = {};
  const bubbles = new Map();

  /* ------------------------------------------------------------ rozloženie miest
     Sloty idú v smere hodinových ručičiek od hráča dole. [x%, y%, stávka x%, stávka y%] */
  const PORTRAIT = { 0: [50, 86, 50, 63], 1: [13, 76, 34, 67], 2: [12, 56, 34, 57], 3: [12, 26, 32, 27], 4: [31, 9, 38, 20], T: [50, 9, 50, 21], 5: [69, 9, 62, 20], 6: [88, 26, 68, 27], 7: [88, 56, 66, 57], 8: [87, 76, 66, 67] };
  const LAND = { 0: [50, 84, 50, 66], 1: [24, 84, 32, 70], 2: [8, 60, 21, 60], 3: [11, 25, 24, 33], 4: [33, 11, 37, 26], T: [50, 11, 50, 26], 5: [67, 11, 63, 26], 6: [89, 25, 76, 33], 7: [92, 60, 79, 60], 8: [76, 84, 68, 70] };
  const USE = { 2: [0, 'T'], 3: [0, 3, 6], 4: [0, 2, 'T', 7], 5: [0, 2, 4, 5, 7], 6: [0, 1, 3, 'T', 6, 8], 7: [0, 1, 3, 4, 5, 6, 8], 8: [0, 1, 2, 3, 'T', 6, 7, 8], 9: [0, 1, 2, 3, 4, 5, 6, 7, 8] };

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

  let lock = null;
  async function keepAwake() {
    const want = S && S.me.seat && !document.hidden;
    try {
      if (want && !lock && navigator.wakeLock) { lock = await navigator.wakeLock.request('screen'); lock.addEventListener('release', () => { lock = null; }); }
      else if (!want && lock) await lock.release();
    } catch { lock = null; }
  }

  /* ------------------------------------------------------------ sieť */
  let timer = 0, fails = 0;
  async function poll() {
    clearTimeout(timer);
    try {
      const d = await api('state', null, { t: code, v: S ? S.v : 0, chat: chatId });
      fails = 0;
      $('offline').hidden = true;
      if (!d.same) apply(d);
    } catch (e) {
      if (e.game && e.status < 500 && e.status !== 401) { $('offline').textContent = e.message; $('offline').hidden = false; timer = setTimeout(poll, 15000); return; }
      if (++fails > 1) $('offline').hidden = false;
    }
    const active = S && S.hand;
    timer = setTimeout(poll, fails ? Math.min(8000, 1000 * fails) : document.hidden ? 4000 : active ? 900 : 1800);
  }
  document.addEventListener('visibilitychange', () => { keepAwake(); if (!document.hidden) poll(); });
  addEventListener('online', poll);

  async function send(action, body = {}) {
    if (busy) return null;
    busy = true;
    drawControls();
    try {
      const d = await api(action, { t: code, chat: chatId, ...body });
      apply(d);
      return d;
    } catch (e) { say(e); poll(); return null; }
    finally { busy = false; drawControls(); }
  }
  const act = (action, amount = 0) => { raising = false; return send('act', { action, amount, hand: S.hand.id, seq: S.hand.seq }); };

  /* ------------------------------------------------------------ prijatie stavu */
  function apply(n) {
    if (S && n.v < S.v) return;
    const old = S;
    S = n;
    const hd = n.hand, ohd = old && old.hand;
    const newHand = hd && (!ohd || ohd.id !== hd.id);
    const wasMine = old && old.legal;
    if (hd && hd.left !== null) deadline = performance.now() + hd.left;
    if (newHand || !n.legal || !wasMine || ohd.seq !== hd.seq) raising = false;
    if (newHand) preFold = false;

    if (old && old.hand && hd && old.hand.id === hd.id && !calm.matches && !document.hidden) animate(old, n);
    $('blinds').textContent = `Blindy ${num(n.table.sb)}/${num(n.table.bb)}${hd ? `, hra ${hd.no}` : ''}`;
    drawSeats();
    drawBets();
    drawCenter(newHand);
    drawLog(old);
    drawChat(n.chat, !old);
    drawMenu();

    if (hd && old) {
      if (newHand) play('card');
      const fresh = n.actions.filter(a => a.seq > lastSeq && !newHand);
      const kinds = new Set(fresh.map(a => a.action));
      if (['call', 'bet', 'raise', 'allin'].some(k => kinds.has(k))) play('chip');
      else if (kinds.has('check')) play('check');
      else if (kinds.has('fold')) play('fold');
      if (ohd && ohd.id === hd.id && hd.board.length > ohd.board.length) play('card');
      const mine = n.seats.find(s => s.no === n.me.seat);
      if (hd.stage === 'done' && ohd && ohd.stage !== 'done' && mine && mine.won > 0) play('win');
    }
    lastSeq = hd ? hd.seq : 0;

    if (n.legal && !wasMine) {
      if (preFold) { preFold = false; const a = n.legal.check ? 'check' : 'fold'; setTimeout(() => { if (S.legal && !busy) act(a); }, 250); }
      else { play('turn'); if (navigator.vibrate && old) { try { navigator.vibrate([90, 60, 90]); } catch { /* nepodporované */ } } }
    }
    document.title = n.legal ? 'Ste na ťahu! | Poker' : `${n.table.name} | Poker s kamarátmi`;
    drawControls();
    keepAwake();
  }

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
    if (S.table.owner && !hero && !s.gone && !s.cards) {
      const k = h('button', 'kick'); k.type = 'button';
      k.setAttribute('aria-label', `Odobrať od stola: ${s.name}`);
      k.addEventListener('click', () => { if (k.dataset.sure) send('kick', { seat: s.no }); else { k.dataset.sure = '1'; toast(`Ťuknite ešte raz a ${s.name} odíde od stola.`); setTimeout(() => delete k.dataset.sure, 4000); } });
      who.append(k);
    }
    const state = s.gone ? 'Odišiel hráč' : s.leaving ? 'Odchádza' : s.sitOut ? (s.stack ? 'Pauza' : 'Bez žetónov') : s.away ? 'Odpojený' : num(s.stack);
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
      const key = JSON.stringify([s, slot, p, s && lastAction(s), S.hand && s && [S.hand.turn === no, S.hand.dealer === no, handId, S.hand.stage === 'done', no === S.me.seat && [S.hand.strength, S.hand.board.length > 0]], S.me.seat, S.me.seat ? 0 : S.me.chips >= S.table.minBuyin, s && bubbles.get(s.name)]);
      if (drawn[no] && drawn[no].key === key) continue;
      let el;
      if (s) {
        el = seatNode(s, slot);
        const before = drawn[no];
        const face = s.cards ? s.cards.join() : s.inHand ? 'x' : '';
        if (before && before.hand === handId && before.face === face) for (const c of el.querySelectorAll('.hole .card-p')) c.style.animation = 'none';
        el.dataset.face = face;
      } else {
        el = h('div', 'seat');
        const b = h('button', 'free', S.me.seat ? 'Voľné' : 'Sadnúť si');
        b.type = 'button';
        b.disabled = !!S.me.seat;
        b.addEventListener('click', () => openBuyin(no));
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
      place(b, p[2], p[3], [4, 5, 'T'].includes(spot(s.no).slot) ? '--minbet' : '');
      box.append(b);
    }
  }

  function drawCenter(newHand) {
    const hd = S.hand, board = $('board'), pots = $('pots'), msg = $('message');
    if (newHand || !hd) board.replaceChildren();
    if (hd) {
      while (board.children.length > hd.board.length) board.lastChild.remove();
      hd.board.slice(board.children.length).forEach((c, i) => {
        const el = card(c);
        el.style.animationDelay = i * 110 + 'ms';
        board.append(el);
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
    } else if (!hd) {
      text = S.me.seat ? (active.length < 2 ? 'Čaká sa na súpera. Pozvite kamaráta alebo pridajte bota.' : 'Nová hra sa začne o chvíľu.') : 'Vyberte si voľné miesto pri stole.';
    }
    if (msg.textContent !== text) msg.textContent = text;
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

  /* ------------------------------------------------------------ ovládanie */
  function button(cls, label, amount, fn) {
    const b = h('button', cls, label, amount ? h('b', '', amount) : null);
    b.type = 'button';
    b.disabled = busy;
    b.addEventListener('click', fn);
    return b;
  }

  function drawControls() {
    const box = $('controls');
    if (!S) return;
    const inner = h('div', 'inner');
    const me = S.seats.find(s => s.no === S.me.seat && !s.gone);
    const L = S.legal, hd = S.hand;
    const wait = (...k) => inner.append(h('div', 'wait', ...k));

    if (!S.me.seat || !me) {
      wait(h('span', '', S.me.chips >= S.table.minBuyin ? `Pozeráte sa. Na účte máte ${num(S.me.chips)} žetónov.` : `K stolu treba aspoň ${num(S.table.minBuyin)} žetónov, na účte máte ${num(S.me.chips)}.`),
        S.me.chips >= S.table.minBuyin && freeSeat() ? button('btn btn-primary', 'Prisadnúť', '', () => openBuyin(freeSeat())) : null);
    } else if (L) {
      if (raising && L.raise) inner.append(raisePanel(L));
      const row = h('div', 'moves-row' + (L.raise ? '' : ' two'));
      row.append(button('mv f', 'Zložiť', '', () => act('fold')));
      row.append(L.check ? button('mv c', 'Čakať', '', () => act('check'))
        : button('mv c', L.call >= me.stack ? 'All-in' : 'Dorovnať', num(L.call), () => act('call')));
      if (L.raise) {
        const verb = hd.board.length && L.check ? 'Staviť' : 'Navýšiť';
        const r = button('mv r', raising ? (raiseTo >= L.max ? 'All-in' : verb + (verb === 'Navýšiť' ? ' na' : '')) : verb, raising ? num(raiseTo) : '', () => {
          if (raising) return act('raise', raiseTo);
          raising = true; raiseTo = L.min; drawControls();
        });
        r.id = 'raise-go';
        row.append(r);
      }
      inner.append(row);
    } else if (me.sitOut) {
      wait(h('span', '', me.stack + me.pending ? 'Máte pauzu, karty nedostávate.' : 'Došli vám žetóny.'),
        me.stack + me.pending ? button('btn btn-primary', 'Vrátiť sa do hry', '', () => send('sitout', { out: false }))
          : button('btn btn-primary', 'Dokúpiť žetóny', '', () => openBuyin(0)));
    } else if (hd && hd.stage === 'done') {
      wait(h('span', '', 'Ďalšia hra sa začne o chvíľu.'), me.inHand && !me.shown ? button('btn btn-outline-light', 'Ukázať karty', '', () => send('show')) : null);
    } else if (hd && me.inHand && !me.folded && !me.allIn) {
      const c = h('input'); c.type = 'checkbox'; c.checked = preFold;
      c.addEventListener('change', () => { preFold = c.checked; });
      wait(h('label', 'pre-act', c, 'Vopred čakať, inak zložiť'));
    } else {
      wait(h('span', '', !hd ? 'Hra sa začne, keď budú pri stole aspoň dvaja.' : me.allIn ? 'Ste all-in, karty sa dohrajú samy.' : me.folded ? 'Karty ste zložili. Počkajte na ďalšiu hru.' : 'Karty dostanete v ďalšej hre.'),
        !hd && S.table.owner ? button('btn btn-primary', 'Pridať bota', '', () => send('bot')) : null);
    }
    $('room').classList.toggle('raising', raising && !!L);
    // Počas ťahania posuvníka sa panel nesmie prekresliť pod prstom.
    if (raising && box.querySelector('.raise') && !busy) return;
    box.replaceChildren(inner);
  }

  function raisePanel(L) {
    const hd = S.hand;
    const me = S.seats.find(s => s.no === S.me.seat);
    const cur = Math.max(0, ...S.seats.map(s => s.bet || 0));
    const potBet = f => clamp(Math.round(cur + (hd.pot + Math.max(0, cur - (me.bet || 0))) * f), L);
    const box = h('div', 'raise'), pre = h('div', 'presets');
    const range = h('input', 'form-range');
    const set = v => {
      raiseTo = clamp(v, L);
      range.value = raiseTo;
      const go = $('raise-go');
      if (go) {
        const verb = hd.board.length && L.check ? 'Staviť' : 'Navýšiť na';
        go.replaceChildren(raiseTo >= L.max ? 'All-in' : verb, h('b', '', num(raiseTo)));
      }
    };
    for (const [t, v] of [['Min', L.min], ['½ banku', potBet(.5)], ['Bank', potBet(1)], ['All-in', L.max]]) {
      const b = h('button', '', t); b.type = 'button'; b.addEventListener('click', () => set(v)); pre.append(b);
    }
    range.type = 'range'; range.min = L.min; range.max = L.max; range.step = 1; range.value = raiseTo;
    range.setAttribute('aria-label', 'Výška stávky');
    range.addEventListener('input', () => { const bb = S.table.bb; const v = +range.value; set(v >= L.max - bb / 2 ? L.max : v <= L.min ? L.min : Math.round(v / (bb / 2)) * (bb / 2)); });
    const step = (t, d, l) => { const b = h('button', 'step', t); b.type = 'button'; b.setAttribute('aria-label', l); b.addEventListener('click', () => set(raiseTo + d * S.table.bb)); return b; };
    const slide = h('div', 'slide', step('−', -1, 'Ubrať veľký blind'), range, step('+', 1, 'Pridať veľký blind'));
    box.append(pre, slide);
    return box;
  }
  const clamp = (v, L) => Math.max(L.min, Math.min(L.max, v));

  function freeSeat() {
    for (let i = 1; i <= S.table.seats; i++) if (!S.seats.some(s => s.no === i)) return i;
    return 0;
  }

  addEventListener('keydown', e => {
    if (e.target.closest('input,textarea,.modal') || e.ctrlKey || e.metaKey || e.altKey || !S || !S.legal || busy) return;
    const k = e.key.toLowerCase();
    if (k === 'f') act('fold');
    else if (k === 'c') act(S.legal.check ? 'check' : 'call');
    else if (k === 'r') $('raise-go')?.click();
    else if (k === 'escape' && raising) { raising = false; $('controls').replaceChildren(); drawControls(); }
  });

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

  /* ------------------------------------------------------------ vklad */
  const modal = id => bootstrap.Modal.getOrCreateInstance($(id));
  let buyinSeat = 0;
  function openBuyin(seat) {
    const T = S.table, me = S.seats.find(s => s.no === S.me.seat);
    buyinSeat = seat;
    const have = me ? me.stack + me.pending : 0;
    const max = Math.min(T.maxBuyin - (seat ? 0 : have), S.me.chips);
    const min = seat ? T.minBuyin : Math.min(T.bb, max);
    if (max < min || max <= 0) {
      toast(S.me.chips < min || S.me.chips === 0 ? 'Na účte nemáte dosť žetónov. Zadarmo ich dostanete v zozname stolov.' : 'Pri tomto stole už máte najviac, koľko sa dá.', true);
      return;
    }
    $('buyin-h').textContent = seat ? 'S koľkými žetónmi si sadnete?' : 'Dokúpiť žetóny';
    $('buyin-go').textContent = seat ? 'Sadnúť si' : 'Dokúpiť';
    $('buyin-note').textContent = `Na účte máte ${num(S.me.chips)}.` + (seat ? '' : ' Žetóny dostanete pred ďalšou hrou.');
    const r = $('buyin-range');
    r.min = min; r.max = max; r.step = 1;
    r.value = Math.max(min, Math.min(max, T.bb * 100 - have));
    drawBuyin();
    modal('buyin').show();
  }
  function buyinValue() {
    const r = $('buyin-range'), v = +r.value, bb = S.table.bb;
    return v >= r.max - bb ? +r.max : v <= +r.min + bb / 2 ? +r.min : Math.round(v / bb) * bb;
  }
  function drawBuyin() {
    $('buyin-amount').textContent = num(buyinValue());
    $('buyin-chips').replaceChildren(chips(buyinValue(), 4, 6));
  }
  $('buyin-range').addEventListener('input', drawBuyin);
  $('buyin-form').addEventListener('submit', async e => {
    e.preventDefault();
    const amount = buyinValue();
    if (await (buyinSeat ? send('sit', { seat: buyinSeat, amount }) : send('topup', { amount }))) { modal('buyin').hide(); play('chip'); }
  });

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

  function drawChat(list, first) {
    for (const m of list) {
      if (m.id <= chatId) continue;
      chatId = m.id;
      line('', [h('b', '', m.name + ': '), m.message]);
      if (first) continue;
      if (!m.mine && !$('side').classList.contains('open') && m.kind === 'text') $('unread').hidden = false;
      const b = { text: m.message.length > 60 ? m.message.slice(0, 58) + '…' : m.message, big: m.kind === 'emote', id: m.id };
      bubbles.set(m.name, b);
      setTimeout(() => { if (bubbles.get(m.name) === b) { bubbles.delete(m.name); drawSeats(); } }, 4500);
    }
    if (bubbles.size) drawSeats();
  }
  for (const x of ['👍', '👏', '😂', '😮', '😎', '😡', '🍀', '🤔']) {
    const b = h('button', '', x); b.type = 'button';
    b.addEventListener('click', () => chat('emote', x));
    $('emotes').append(b);
  }
  async function chat(kind, message) {
    try { apply(await api('chat', { t: code, chat: chatId, kind, message })); return true; } catch (e) { say(e); return false; }
  }
  $('chat-form').addEventListener('submit', async e => {
    e.preventDefault();
    const i = $('chat-input'), v = i.value.trim();
    if (v && await chat('text', v)) i.value = '';
  });
  const side = on => { $('side').classList.toggle('open', on); if (on) { $('unread').hidden = true; $('log').scrollTop = $('log').scrollHeight; } };
  $('btn-chat').addEventListener('click', () => side(true));
  $('side-close').addEventListener('click', () => side(false));
  addEventListener('keydown', e => { if (e.key === 'Escape') side(false); });

  /* ------------------------------------------------------------ ponuka stola */
  function drawMenu() {
    const me = S.seats.find(s => s.no === S.me.seat && !s.gone);
    $('m-topup').parentElement.hidden = $('m-sitout').parentElement.hidden = $('m-leave').parentElement.hidden = !me;
    $('m-bot').parentElement.hidden = !S.table.owner;
    if (me) $('m-sitout').textContent = me.sitOut ? 'Vrátiť sa do hry' : 'Dať si pauzu';
    $('m-sound').textContent = pref.sound ? 'Vypnúť zvuk' : 'Zapnúť zvuk';
    $('m-four').textContent = pref.four ? 'Dvojfarebné karty' : 'Štvorfarebné karty';
    stage.classList.toggle('four', pref.four);
  }
  $('m-topup').addEventListener('click', () => openBuyin(0));
  $('m-sitout').addEventListener('click', () => { const me = S.seats.find(s => s.no === S.me.seat); send('sitout', { out: !me.sitOut }); });
  $('m-bot').addEventListener('click', () => send('bot'));
  $('m-sound').addEventListener('click', () => { localStorage.setItem('poker-sound', pref.sound ? '0' : '1'); drawMenu(); });
  $('m-four').addEventListener('click', () => { localStorage.setItem('poker-four', pref.four ? '0' : '1'); drawMenu(); });
  $('m-leave').addEventListener('click', async () => {
    const d = await send('leave');
    if (d) toast(d.left ? 'Odišli ste od stola. Žetóny máte späť na účte.' : 'Odídete hneď po skončení tejto hry.');
  });

  /* ------------------------------------------------------------ pozvánka */
  const url = new URL('table.php?t=' + code, location.href).href;
  $('invite-url').value = url;
  $('btn-invite').addEventListener('click', () => modal('invite').show());
  if (navigator.share) {
    $('invite-share').hidden = false;
    $('invite-share').addEventListener('click', () => navigator.share({ title: 'Poker', text: 'Poď si zahrať poker, sedím pri stole:', url }).catch(() => {}));
  }

  let rz = 0;
  addEventListener('resize', () => { clearTimeout(rz); rz = setTimeout(() => { if (S) { drawSeats(true); drawBets(); } }, 120); });
  poll();
})();
