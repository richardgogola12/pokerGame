/* Kreslenie a hádanie: plátno, nástroje a prenos čiar po kúskoch. */
'use strict';
(() => {
  const { h, num, api, say } = UI;
  const { play, SOUND, tone, noise, sweep, calm, stage } = Stage;
  const $ = id => document.getElementById(id);
  const code = $('room').dataset.code, canvas = $('canvas'), ctx = canvas.getContext('2d'), SIZE = canvas.width;
  const COLORS = ['#1d1a22', '#ffffff', '#8b8f98', '#d8262c', '#f47b20', '#f7c51e', '#3aa655', '#1b6b3a', '#2f9be0', '#2445a8', '#8d3fb0', '#8a5a2e'];
  const NAMES = ['čierna', 'biela', 'sivá', 'červená', 'oranžová', 'žltá', 'svetlozelená', 'tmavozelená', 'svetlomodrá', 'tmavomodrá', 'fialová', 'hnedá'];
  const WIDTHS = [5, 12, 26, 60];

  Object.assign(SOUND, {
    right: () => { [659, 880, 1175].forEach((f, i) => tone(f, i * .07, .25, .1, 'triangle')); },
    paper: () => { sweep(900, 3200, 0, .28, .25, .8); noise(.2, .08, 2600, .2); },
    close: () => { tone(440, 0, .1, .1, 'triangle'); tone(554, .1, .16, .1, 'triangle'); },
  });

  let S = null, logged = 0, game = 0, field = null, draft = '', lastWord = '';
  const nameOf = no => S.seats.find(s => s.no === no)?.name || 'Hráč';
  const drawing = () => !!S && !!S.legal && S.legal.do === 'draw';

  /* ------------------------------------------------------------ čiary
     Kresba je zoznam čiar {c, w, p: [x, y, …]}, súradnice sú 0 až 999 rovnako ako na serveri. */
  let lines = [], sheet = 0, last = 0, loaded = false;
  const K = SIZE / 1000;
  function stroke(l, from = 0) {
    const p = l.p;
    ctx.strokeStyle = ctx.fillStyle = COLORS[l.c] || COLORS[0];
    ctx.lineWidth = (WIDTHS[l.w] || 5) * K;
    ctx.lineCap = ctx.lineJoin = 'round';
    if (p.length === 2) { ctx.beginPath(); ctx.arc(p[0] * K, p[1] * K, ctx.lineWidth / 2, 0, 7); ctx.fill(); return; }
    // Body sa spájajú oblúkmi cez stredy úsekov, čiara je tak hladká aj pri rýchlom ťahu.
    ctx.beginPath();
    const mid = i => [(p[i - 2] + p[i]) / 2 * K, (p[i - 1] + p[i + 1]) / 2 * K];
    for (let i = Math.max(2, from); i < p.length; i += 2) {
      const a = i === 2 ? [p[0] * K, p[1] * K] : mid(i - 2), b = mid(i);
      ctx.moveTo(...a);
      ctx.quadraticCurveTo(p[i - 2] * K, p[i - 1] * K, ...b);
    }
    ctx.stroke();
  }
  /** Koniec ťahu: posledný polúsek až po miesto, kde sa prst zdvihol. */
  function tail(l) { const p = l.p, n = p.length; if (n < 4) return; l.closed = true; ctx.beginPath(); ctx.moveTo((p[n - 4] + p[n - 2]) / 2 * K, (p[n - 3] + p[n - 1]) / 2 * K); ctx.lineTo(p[n - 2] * K, p[n - 1] * K); ctx.stroke(); }
  function repaint(goes) { ctx.clearRect(0, 0, SIZE, SIZE); lines.forEach((l, i) => { if (l.p.length) stroke(l); if (!goes || i < lines.length - 1) tail(l); }); }
  /** Jeden príkaz zo servera alebo z vlastného ťahu, body pribúdajú po jednom. */
  function begin(c, w) { const l = lines[lines.length - 1]; if (l && !l.closed) tail(l); lines.push({ c, w, p: [] }); }
  function point(x, y) { const l = lines[lines.length - 1]; if (!l) return; if (l.closed) { l.closed = false; repaint(true); } l.p.push(x, y); stroke(l, l.p.length - 2); }
  function undo() { const l = lines.pop(); if (l) repaint(); }
  function wipe() { lines = []; ctx.clearRect(0, 0, SIZE, SIZE); }

  // Prijaté čiary sa dokresľujú plynule, aby kresba neskákala po častiach.
  let queue = [], ticking = false;
  function receive(data, now) {
    for (const cmd of data ? data.split(';') : []) {
      if (cmd === 'U') queue.push(undo);
      else if (cmd === 'X') queue.push(wipe);
      else {
        const [head, list] = cmd.split(':'), v = list.split(',').map(Number);
        if (head !== 'C') { const [c, w] = head.slice(1).split(',').map(Number); queue.push(() => begin(c, w)); }
        for (let i = 0; i < v.length; i += 2) queue.push(() => point(v[i], v[i + 1]));
      }
    }
    if (now || calm.matches || document.hidden) { queue.forEach(f => f()); queue = []; repaint(); return; }
    if (!ticking && queue.length) { ticking = true; requestAnimationFrame(tick); }
  }
  let share = 1, rest = 0;
  function tick() {
    share = Math.max(share * .9, queue.length / 34);
    for (const f of queue.splice(0, Math.max(1, Math.ceil(share)))) f();
    if (queue.length) requestAnimationFrame(tick); else { ticking = false; share = 1; clearTimeout(rest); rest = setTimeout(() => { const l = lines[lines.length - 1]; if (!ticking && l && !l.closed) tail(l); }, 450); }
  }
  function newSheet(id, empty) {
    sheet = id; last = 0; loaded = empty; queue = []; out = []; open = null; wipe();
  }

  /* ------------------------------------------------------------ vlastné kreslenie */
  let color = 0, width = 1, open = null, out = [], sending = false, late = 0;
  function at(e) {
    const r = canvas.getBoundingClientRect(), b = canvas.clientLeft;
    const f = (v, a, s) => Math.max(0, Math.min(999, Math.round((v - a - b) / (s - 2 * b) * 1000)));
    return [f(e.clientX, r.left, r.width), f(e.clientY, r.top, r.height)];
  }
  function flush() {
    clearTimeout(late); late = 0;
    if (open && open.fresh.length) { out.push((open.sent ? 'C:' : `N${open.c},${open.w}:`) + open.fresh.join()); open.fresh = []; open.sent = true; }
    if (sending || !out.length || !drawing()) return;
    // Jedna správa má najviac 6000 znakov, dlhšie ťahy sa rozdelia už pri kreslení.
    let data = out.shift();
    while (out.length && data.length + out[0].length < 5000) data += ';' + out.shift();
    sending = true;
    const id = sheet;
    const post = left => api('ink', { t: code, hand: id, data }).catch(e => {
      // Výpadok siete na chvíľu nesmie z kresby vynechať kus čiary.
      if (!e.game && left && id === sheet) return new Promise(r => setTimeout(r, 700)).then(() => post(left - 1));
      if (id === sheet && drawing()) say(e);
    });
    post(4).finally(() => { sending = false; if (id === sheet && out.length) flush(); });
  }
  const soon = () => { if (!late) late = setTimeout(flush, 280); };
  canvas.addEventListener('pointerdown', e => {
    if (!drawing() || !loaded || (e.pointerType === 'mouse' && e.button)) return;
    if (open) {
      if (!e.isPrimary) return;   // druhý prst alebo dlaň
      end();                       // koniec predošlého ťahu sa stratil, napríklad pri hovore
    }
    e.preventDefault();
    try { canvas.setPointerCapture(e.pointerId); } catch { /* ťah funguje aj bez toho */ }
    const p = at(e);
    open = { id: e.pointerId, c: color, w: width, fresh: [...p], sent: false, last: p };
    begin(color, width); point(...p);
    soon();
  });
  canvas.addEventListener('pointermove', e => {
    if (!open || e.pointerId !== open.id) return;
    const all = e.getCoalescedEvents ? e.getCoalescedEvents() : [];
    for (const x of all.length ? all : [e]) {
      const p = at(x);
      if (Math.hypot(p[0] - open.last[0], p[1] - open.last[1]) < 5) continue;
      open.last = p; open.fresh.push(...p); point(...p);
      if (open.fresh.length > 900) flush();
    }
    if (open.fresh.length) soon();
  });
  function end() { const l = lines[lines.length - 1]; if (l) tail(l); flush(); open = null; }
  const lift = e => { if (open && e.pointerId === open.id) end(); };
  canvas.addEventListener('pointerup', lift);
  canvas.addEventListener('pointercancel', lift);
  canvas.addEventListener('lostpointercapture', lift);
  // Safari pri podržaní prsta ukazuje lupu, pri okraji sa vracia na predošlú stránku a dvoma prstami zväčšuje. Pri kreslení nič z toho.
  for (const t of ['touchstart', 'touchmove']) canvas.addEventListener(t, e => { if (drawing() && e.cancelable) e.preventDefault(); }, { passive: false });
  addEventListener('gesturestart', e => { if (drawing()) e.preventDefault(); }, { passive: false });
  // Na pozadí môže telefón obsah plátna zahodiť.
  document.addEventListener('visibilitychange', () => { if (document.hidden) { if (open) end(); } else repaint(); });
  function order(cmd, run) { if (open) return; run(); out.push(cmd); soon(); }

  function tools(button) {
    const pressed = (b, on) => { b.setAttribute('aria-pressed', on); return b; };
    const colors = h('div', 'colors', ...COLORS.map((c, i) => {
      const b = h('button', 'color'); b.type = 'button'; b.style.setProperty('--ink-color', c); b.setAttribute('aria-label', NAMES[i]);
      b.addEventListener('click', () => { color = i; for (const x of colors.children) pressed(x, x === b); });
      return pressed(b, i === color);
    }));
    const sizes = WIDTHS.map((w, i) => {
      const dot = h('i'), b = h('button', '', dot); b.type = 'button'; dot.style.width = dot.style.height = [5, 10, 17, 28][i] + 'px'; b.setAttribute('aria-label', ['tenká čiara', 'stredná čiara', 'hrubá čiara', 'veľmi hrubá čiara'][i]);
      b.addEventListener('click', () => { width = i; sizes.forEach((x, k) => pressed(x, k === i)); });
      return pressed(b, i === width);
    });
    let sure = 0;
    const clear = h('button', 'clear', 'Zmazať');
    clear.type = 'button';
    clear.addEventListener('click', () => {
      if (!lines.length) return;
      if (!sure) { clear.textContent = 'Naozaj?'; sure = setTimeout(() => { sure = 0; clear.textContent = 'Zmazať'; }, 2500); return; }
      clearTimeout(sure); sure = 0; clear.textContent = 'Zmazať'; order('X', wipe); play('paper');
    });
    const back = h('button', 'undo', 'Späť');
    back.type = 'button';
    back.addEventListener('click', () => { if (lines.length) order('U', undo); });
    const end = button('end', 'Hotovo', '', () => { if (end.dataset.sure) G.send('act', { action: 'done', hand: S.hand.id }); else { end.dataset.sure = 1; end.textContent = 'Ukončiť?'; setTimeout(() => { delete end.dataset.sure; end.textContent = 'Hotovo'; }, 2500); } });
    return h('div', 'tools', colors, h('div', 'brushes', ...sizes, back, clear, end));
  }

  /* ------------------------------------------------------------ slovo, správa, priebeh */
  function drawWord() {
    const hd = S.hand, box = $('word'), key = hd ? hd.id + JSON.stringify(hd.word) : '';
    if (key === lastWord) return;
    lastWord = key;
    const words = [[]];
    for (const c of hd ? hd.word : []) c === ' ' ? words.push([]) : words[words.length - 1].push(c);
    box.replaceChildren(...words.map(w => h('span', 'w', ...w.map(c => h('span', 'l' + (c ? '' : ' no'), c || '')))));
    box.style.removeProperty('--lw');
    for (let s = parseFloat(getComputedStyle(box).getPropertyValue('--lw')) || 22; s > 11 && box.offsetHeight > s * 1.2 + 12; s--) box.style.setProperty('--lw', s + 'px');
    box.setAttribute('aria-label', hd ? hd.word.map(c => c === ' ' ? ',' : c || 'chýba').join(' ') : '');
  }
  function message() {
    const hd = S.hand;
    if (!hd) return S.me.seat ? 'Pozvite ďalších, kreslí sa aspoň vo dvojici.' : 'Vyberte si voľné miesto pri stole.';
    const r = hd.result, me = S.me.seat;
    if (r) return r.cancelled ? 'Hra sa zrušila.' : `${r.win.length > 1 ? 'Vyhrávajú' : 'Vyhráva'} ${r.win.map(nameOf).join(' a ')}${hd.pot ? `, bank je ${num(hd.pot)}` : ''}.`;
    if (hd.stage === 'pick') return hd.turn === me ? 'Čo nakreslíte?' : `${nameOf(hd.turn)} vyberá slovo.`;
    if (hd.stage === 'show') return hd.shown ? (hd.shown.found ? (hd.shown.found === hd.shown.all ? 'Uhádli všetci!' : `Uhádnuté ${hd.shown.found} z ${hd.shown.all}.`) : 'Neuhádol nikto.') : '';
    if (hd.turn === me) return 'Kreslite!';
    return `Kreslí ${nameOf(hd.turn)}.`;
  }
  function drawLog() {
    const hd = S.hand;
    if (!hd) return;
    const id = Math.floor(hd.id / 1000);
    if (game !== id) { game = id; logged = 0; }
    for (const e of hd.events) {
      if (e.n <= logged) continue;
      logged = e.n;
      const who = e.name || nameOf(e.seat);
      if (e.a === 'pick') Stage.line('hd', `Kreslí ${who}`);
      else if (e.a === 'end') Stage.line('sys', [h('b', '', `Slovo: ${e.word}`)]);
      else if (e.a === 'guess') Stage.line('sys', `${who}: ${e.text}`);
      else Stage.line('sys', `${who} ${{ near: 'je tesne vedľa', good: `má správne slovo, +${e.p} b.`, leave: 'odchádza od stola' }[e.a]}`);
    }
  }
  function effects(old, n, sounds) {
    for (const e of Room.fresh(old, n)) {
      if (e.a === 'guess' && e.seat !== n.me.seat) Stage.say(nameOf(e.seat), { text: e.text, id: 'g' + e.n }, 3000);
      if (e.a === 'near') { if (e.seat === n.me.seat) sounds && play('close'); else Stage.say(nameOf(e.seat), { text: 'Tesne!', id: 'g' + e.n }, 2200); }
      if (e.a === 'good') { sounds && play(e.seat === n.me.seat ? 'win' : 'right'); if (e.seat === n.me.seat && !calm.matches) Stage.sparks([50, 70]); }
      if (e.a === 'pick') sounds && play('paper');
    }
    const r = n.hand && n.hand.result;
    if (r && !r.cancelled && old && old.hand && !old.hand.result) {
      if (r.win.includes(n.me.seat)) sounds && play('level');
      if (n.hand.pot) for (const no of r.win) Stage.fly(r.won[no], [50, 55], Stage.spot(no).p, 300, 7);
      Stage.banner('small gold', r.win.length > 1 ? 'Remíza' : nameOf(r.win[0]), `${r.pts[r.win[0]]} bodov${n.hand.pot ? ` a ${num(r.won[r.win[0]])} žetónov` : ''}`, 4000);
    }
  }

  /* ------------------------------------------------------------ hádanie */
  function guessBox() {
    const box = h('form', 'typing'), i = h('input', 'form-control'), b = h('button', 'mv r', 'Hádať');
    i.maxLength = 40; i.autocomplete = 'off'; i.setAttribute('autocorrect', 'off'); i.placeholder = 'Čo to je?'; i.setAttribute('aria-label', 'Váš tip'); i.enterKeyHint = 'send'; i.spellcheck = false; i.value = draft;
    i.addEventListener('input', () => { draft = i.value; });
    box.append(i, b);
    let busy = false;
    box.addEventListener('submit', async e => {
      e.preventDefault();
      const text = i.value.trim();
      if (!text || busy) return;
      busy = true;
      if (await G.send('act', { action: 'guess', text, hand: S.hand.id })) { draft = i.value = ''; }
      busy = false;
      note();
      if (i.isConnected) i.focus();
    });
    field = i;
    return h('div', '', h('div', 'bar'), box, h('p', 'guess-note'));
  }
  function note() {
    const el = document.querySelector('.guess-note'), hd = S.hand;
    if (!el || !hd) return;
    el.classList.toggle('hot', !!hd.near);
    el.textContent = hd.near ? `„${hd.near}“ je tesne vedľa!` : 'Na dĺžňoch a mäkčeňoch nezáleží.';
  }
  let barFor = '';
  function bar() {
    const el = document.querySelector('.controls .bar'), hd = S.hand;
    // Časomiera sa prekreslí iba pri zmene konca, napríklad keď niekto uhádne.
    const key = hd && hd.left !== null ? hd.id + hd.stage + S.seats.filter(s => s.found).length : '';
    if (!el || !key || (barFor === key && el.firstChild)) return;
    barFor = key;
    el.replaceChildren(Room.timebar(hd));
  }

  const G = {
    id: 'kreslenie', name: 'Kreslenie a hádanie', what: 'kreslenie a hádanie', botless: true, squeeze: true,
    waiting: 'Prisadnete si hneď po skončení tejto hry.',
    send: null, redraw: null,
    spot(turn, tall) {
      const n = S.table.seats, slot = turn < n / 2 ? 4 : 5;
      if (tall) { const x = (turn + .5) / n * 100; stage.style.setProperty('--sw', Math.min(96, stage.clientWidth / n - 3) + 'px'); return { slot: x < 50 ? 4 : 5, p: [x, 6, x, 20] }; }
      stage.style.removeProperty('--sw');
      const left = Math.ceil(n / 2), side = turn < left, i = side ? turn : turn - left, k = side ? left : n - left, rows = Math.max(k, 3);
      return { slot, p: [side ? 8 : 92, (i + .5) / rows * (stage.clientHeight < 400 ? 82 : 88) + 3, side ? 20 : 80, 50] };
    },
    query: () => S && S.hand && ['draw', 'show', 'done'].includes(S.hand.stage) && !(drawing() && loaded) ? { ink: last, hand: sheet, ...(loaded ? {} : { w: 0 }) } : {},
    pace: () => S.hand.stage === 'draw' ? (drawing() ? 1000 : 600) : 900,
    data(d) {
      if (!d.ink || d.ink.hand !== sheet) return;
      const first = !loaded;
      loaded = true;
      if (d.ink.last <= last) return;
      last = d.ink.last;
      receive(d.ink.data, first);
    },
    before(old, n) {
      S = n;
      Room.clock(n.hand);
      const id = n.hand ? n.hand.id : 0;
      if (id !== sheet) newSheet(id, !!n.hand && n.hand.stage === 'pick'); // pri výbere slova je papier určite prázdny
    },
    draw(old, n, { moving, sounds }) {
      $('pots').replaceChildren();
      drawWord();
      const m = $('message'), t = message();
      if (m.textContent !== t) m.textContent = t;
      canvas.classList.toggle('mine', drawing());
      document.body.classList.toggle('drawing', drawing());
      if (moving) effects(old, n, sounds);
      drawLog();
      note();
    },
    state: s => s.sitOut ? 'Pauza' : s.away ? 'Preč' : s.inHand ? `${s.pts} b.` : 'Čaká',
    last(s) {
      const hd = S.hand;
      if (!hd || !s.inHand) return null;
      if (hd.result && !hd.result.cancelled) return hd.result.won[s.no] ? ['won', '+' + num(hd.result.won[s.no])] : null;
      return hd.stage === 'show' && hd.shown && hd.shown.gain[s.no] ? ['won', `+${hd.shown.gain[s.no]}`] : null;
    },
    hole: () => null,
    dress(who, s) {
      if (!S.hand || !s.inHand) return;
      if (S.hand.turn === s.no && S.hand.stage !== 'show') who.append(h('span', 'pencil', '✏️'));
      else if (s.found) who.append(h('span', 'tick', '✓'));
    },
    key: s => [S.hand && S.hand.stage, S.hand && S.hand.shown && S.hand.shown.gain[s.no], stage.clientWidth],
    title: () => S.hand ? `Kresba ${Math.max(1, S.hand.round)} z ${S.hand.of}${S.hand.pot ? `, bank ${num(S.hand.pot)}` : ''}` : S.table.stake ? `Vklad ${num(S.table.stake)}` : 'Bez žetónov',
    tally: () => null,
    fixed: () => false,
    risk: () => !!S.hand && !S.hand.result && S.hand.pot > 0 && !!S.seats.find(s => s.no === S.me.seat)?.inHand,
    ruined: () => [],
    quips(old, n) {
      const hd = n.hand, was = old.hand, w = hd && hd.shown;
      if (!w || !was || was.id !== hd.id || was.shown) return [];
      const add = (lines, chance) => [{ lines, chance, delay: 900, seed: hd.id, no: w.by, big: true }];
      if (!w.found) return add(['Moderné umenie. Nikto mu nerozumie.', x => `${x}, bola to kresba alebo nehoda?`, 'Zavesíme to. Čelom k stene.'], 75);
      if (w.found === w.all) return add(['Toto by viselo v galérii.', x => `${x}, kde ste študovali?`], 40);
      return [];
    },
    hold() {
      if (field && field.isConnected && S.legal && S.legal.do === 'guess') { bar(); return true; }
      if (!drawing() || !document.querySelector('.controls .tools')) return false;
      bar();
      return true;
    },
    controls(inner, wait, button, me) {
      const L = S.legal, hd = S.hand;
      field = null; barFor = '';
      if (Room.paused(S, me, wait, button, G.send)) return true;
      if (!hd || !me.inHand || hd.result) {
        wait(h('span', '', !hd ? 'Treba aspoň dvoch ľudí. Pošlite kamarátom pozvánku.' : hd.result ? 'Ďalšia hra sa začne o chvíľu.' : hd.pot ? 'Pridáte sa v ďalšej hre.' : 'Pridáte sa pri ďalšej kresbe.'), !hd ? button('btn btn-primary', 'Pozvať', '', () => $('btn-invite').click()) : null);
      } else if (L && L.do === 'pick') {
        inner.append(h('div', 'bar', Room.timebar(hd)), h('div', 'picks', ...L.words.map(([w, level, plus], i) => { const b = button('mv ' + 'crf'[i], '', '', () => G.send('act', { action: 'pick', level: i, hand: hd.id })); b.replaceChildren(h('b', '', w), `${level}${plus ? `, +${plus} b.` : ''}`); return b; })));
      } else if (L && L.do === 'draw') {
        inner.append(h('div', 'bar', Room.timebar(hd)), tools(button));
      } else if (L) {
        inner.append(guessBox());
        setTimeout(() => { bar(); note(); }, 0);
      } else {
        draft = '';
        const mine = S.seats.find(s => s.no === S.me.seat);
        wait(h('span', '', hd.stage === 'pick' ? 'Pripravte sa hádať.' : hd.stage === 'show' ? 'O chvíľu kreslí ďalší.' : mine && mine.found ? 'Máte to! Neprezraďte slovo ostatným.' : ''));
      }
      return true;
    },
  };
  addEventListener('resize', () => { if (S) { lastWord = ''; drawWord(); Stage.redraw(); } });
  Stage.use(G);
})();
