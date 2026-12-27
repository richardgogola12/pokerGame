/* Meno, mesto, zviera, vec: losovanie písmena, spoločné písanie a kontrola odpovedí. */
'use strict';
(() => {
  const { h, icon, num } = UI;
  const { play, SOUND, tone, noise, calm, stage } = Stage;
  const $ = id => document.getElementById(id);
  const flat = matchMedia('(orientation:landscape) and (min-width:500px)');
  const ALPHABET = 'ABCDEFGHIJKLMNOPRSTUVZ', DRAW = 1500;

  Object.assign(SOUND, {
    flip: () => noise(0, .025, 2600, .35),
    letter: () => { tone(523, 0, .12, .12, 'triangle'); tone(784, .1, .3, .14, 'triangle'); },
    bell: () => [0, .16, .32].forEach(t => tone(1320, t, .3, .13, 'sine')),
    scratch: () => { noise(0, .08, 3000, .3); noise(.1, .06, 2600, .3); },
  });

  let S = null, game = 0, logged = 0, form = null, formFor = '', sent = '', saver = 0, last = 0, letterFor = '', sheetKey = '', drawnKey = '', rolling = false;
  const seatOf = no => S.seats.find(s => s.no === no), nameOf = no => seatOf(no)?.name || 'Hráč';
  const plain = s => s.trim().toUpperCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

  /* ------------------------------------------------------------ písmeno */
  function letter(moving, sounds) {
    const hd = S.hand, box = $('letter'), key = hd ? hd.id + hd.letter : '';
    box.hidden = !hd || !hd.letter || !!hd.result;
    box.classList.toggle('small', !!hd && hd.stage !== 'write');
    if (key === letterFor) return;
    letterFor = key;
    if (!hd) return;
    if (!moving || calm.matches) { box.textContent = hd.letter; return; }
    // Písmeno sa chvíľu točí ako na tabuli odletov, server s časom počká.
    rolling = true;
    const end = performance.now() + DRAW;
    const step = () => {
      if (letterFor !== key) return;
      const left = end - performance.now();
      if (left <= 0) { rolling = false; box.textContent = hd.letter; if (sounds) play('letter'); box.animate([{ scale: 1.7 }, { scale: 1 }], { duration: 320, easing: 'cubic-bezier(.2,.8,.3,1.4)' }); redraw(); return; }
      box.textContent = ALPHABET[Math.floor(Math.random() * ALPHABET.length)];
      if (sounds) play('flip');
      setTimeout(step, 60 + (1 - left / DRAW) * 170);
    };
    step();
  }
  const redraw = () => { const m = $('message'); m.textContent = message(); drawnKey = ''; if (G.redraw) G.redraw(); };

  /* ------------------------------------------------------------ papier */
  const text = () => form ? [...form.querySelectorAll('input')].map(i => i.value.trim()).join('\n') : '';
  /** Rozpísané odpovede sa ukladajú priebežne, aby o ne nikto neprišiel, keď čas vyprší. */
  async function save() {
    clearTimeout(saver); saver = 0;
    const t = text();
    if (!form || t === sent || !S.legal || S.legal.do !== 'write' || S.legal.ready) return;
    last = performance.now();
    if (await G.send('act', { action: 'save', text: t, hand: S.hand.id })) sent = t; else later(500);
  }
  function later(ms) { if (!saver) saver = setTimeout(save, ms); }
  let endTimer = 0;
  function guard() {
    clearTimeout(endTimer);
    if (S.hand && S.hand.left !== null && S.hand.stage === 'write') endTimer = setTimeout(save, Math.max(0, S.hand.left - 900));
  }
  async function finish() {
    clearTimeout(saver); saver = 0;
    const t = text();
    for (let i = 0; i < 12; i++) { // kým dobehne práve prebiehajúce ukladanie
      if (!S.legal || S.legal.do !== 'write' || S.legal.ready) return;
      fault = '';
      if (await G.send('act', { action: 'finish', text: t, hand: S.hand.id })) return;
      if (fault) return;
      await new Promise(r => setTimeout(r, 150));
    }
  }
  let fault = '';
  function paper() {
    const hd = S.hand, box = h('form', 'typing paper n' + hd.cats.length), b = h('button', 'mv r', 'Hotovo');
    hd.cats.forEach((c, k) => {
      const i = h('input', 'form-control'), l = h('label', 'slot', h('span', '', c), i);
      i.maxLength = 30; i.autocomplete = 'off'; i.setAttribute('autocorrect', 'off'); i.spellcheck = false; i.enterKeyHint = k === hd.cats.length - 1 ? 'done' : 'next'; i.value = (hd.mine || [])[k] || '';
      const look = () => { l.classList.toggle('good', !!i.value.trim() && plain(i.value).startsWith(hd.letter)); l.classList.toggle('wrong', !!i.value.trim() && !plain(i.value).startsWith(hd.letter)); };
      look();
      i.addEventListener('input', () => { look(); hint(); later(Math.max(300, 2500 - (performance.now() - last))); });
      i.addEventListener('focus', () => l.scrollIntoView({ block: 'nearest' }));
      box.append(l);
    });
    box.append(b);
    box.addEventListener('submit', e => {
      e.preventDefault();
      const all = [...box.querySelectorAll('input')], at = all.indexOf(document.activeElement), empty = all.find((x, k) => k > at && !x.value.trim()) || all.find(x => !x.value.trim());
      if (empty && document.activeElement !== b) { empty.focus(); return; }
      finish();
    });
    form = box;
    sent = text();
    return box;
  }
  function hint() {
    const el = document.querySelector('.paper-note');
    if (!el || !S.hand) return;
    const hd = S.hand, rush = hd.first && hd.first !== S.me.seat;
    el.textContent = fault || (rush ? `${nameOf(hd.first)} má všetko, dopíšte rýchlo!` : 'Kto má všetko prvý, popoháňa ostatných.');
    el.classList.toggle('hot', !!fault || !!rush);
  }

  /* ------------------------------------------------------------ kontrola odpovedí */
  const none = nos => nos.length ? h('p', 'none', `Bez odpovede: ${nos.map(nameOf).join(', ')}`) : '';
  function sheet(moving) {
    const hd = S.hand, box = $('sheet'), open = hd && hd.sheet && !hd.result, key = open ? JSON.stringify([hd.id, hd.stage, hd.sheet, hd.against, hd.bad, hd.shown, S.legal]) : '';
    box.hidden = !open;
    if (key === sheetKey) return;
    const fresh = !sheetKey, top = box.scrollTop;
    sheetKey = key;
    if (!open) { box.replaceChildren(); return; }
    const nos = Object.keys(hd.sheet).map(Number).filter(seatOf), can = S.legal && S.legal.do === 'check';
    nos.sort((a, b) => (a === S.me.seat ? -1 : b === S.me.seat ? 1 : a - b));
    box.replaceChildren(...hd.cats.map((c, k) => h('section', '', h('h3', '', c), h('div', 'answers', ...nos.filter(no => hd.sheet[no][k]).map(no => {
      const t = hd.sheet[no][k], id = `${no}:${k}`, against = (hd.against || {})[id] || [], bad = hd.bad.includes(id), p = hd.shown ? hd.shown.points[no]?.[k] : null, votable = can && no !== S.me.seat && t && (against.length || !bad), who = seatOf(no);
      const b = h(votable ? 'button' : 'div', 'answer' + (bad ? ' bad' : '') + (against.includes(S.me.seat) ? ' mine' : '') + (no === S.me.seat ? ' own' : ''), icon('a-' + who.avatar, 'avatar'), h('span', '', h('small', '', who.name), h('b', '', t)),
        p !== null && p !== undefined ? h('i', 'p p' + p, p ? `+${p}` : '0') : against.length ? h('i', 'down', `👎 ${against.length}`) : votable ? h('i', 'down faint', '👎') : '');
      if (votable) {
        b.type = 'button';
        b.setAttribute('aria-pressed', against.includes(S.me.seat));
        b.setAttribute('aria-label', `${who.name}, ${c}: ${t}. Namietnuť, námietok: ${against.length}`);
        b.addEventListener('click', () => { play('scratch'); G.send('act', { action: 'object', seat: no, cat: k, hand: S.hand.id }); });
      }
      return b;
    })), none(nos.filter(no => !hd.sheet[no][k])))));
    box.scrollTop = fresh ? 0 : top;
    if (fresh && moving && !calm.matches) [...box.querySelectorAll('.answer')].forEach((el, i) => el.animate([{ opacity: 0, translate: '0 12px' }, { opacity: 1, translate: '0 0' }], { duration: 220, delay: Math.min(900, i * 45), fill: 'backwards' }));
  }

  function message() {
    const hd = S.hand;
    if (!hd) return S.me.seat ? 'Treba aspoň dvoch ľudí.' : 'Vyberte si voľné miesto pri stole.';
    const r = hd.result;
    if (r) return r.cancelled ? 'Hra sa zrušila.' : `${r.win.length > 1 ? 'Vyhrávajú' : 'Vyhráva'} ${r.win.map(nameOf).join(' a ')}.`;
    if (hd.stage === 'write') return rolling ? 'Losuje sa písmeno.' : S.legal ? '' : 'Ostatní práve píšu.';
    if (hd.stage === 'check') return 'Čo neplatí? Ťuknite na odpoveď.';
    const best = hd.shown && Math.max(...Object.values(hd.shown.gain));
    return best ? `Najviac za písmeno: ${Object.keys(hd.shown.gain).filter(no => hd.shown.gain[no] === best).map(no => nameOf(+no)).join(', ')}, ${best} b.` : '';
  }
  function drawLog() {
    const hd = S.hand;
    if (!hd) return;
    if (game !== Math.floor(hd.id / 1000)) { game = Math.floor(hd.id / 1000); logged = 0; }
    for (const e of hd.events) {
      if (e.n <= logged) continue;
      logged = e.n;
      if (e.a === 'letter') Stage.line('hd', `Písmeno ${e.c}`);
      if (e.a === 'finish') Stage.line('sys', `${nameOf(e.seat)} má vyplnené všetko.`);
      if (e.a === 'end' && e.p) Stage.line('sys', `Najviac bodov za písmeno: ${nameOf(e.seat)}, ${e.p}.`);
      if (e.a === 'leave') Stage.line('sys', `${e.name} odchádza od stola`);
    }
  }
  function effects(old, n, sounds) {
    for (const e of Room.fresh(old, n)) {
      if (e.a === 'finish') { sounds && play('bell'); Stage.say(nameOf(e.seat), { text: 'Hotovo!', id: 'm' + e.n }, 2500); if (e.seat !== n.me.seat && navigator.vibrate) { try { navigator.vibrate([60, 40, 60]); } catch { /* nepodporované */ } } }
      if (e.a === 'end' && n.hand.shown && e.p && n.hand.shown.gain[n.me.seat] === e.p) { sounds && play('win'); if (!calm.matches) Stage.sparks([50, 50]); }
    }
    const r = n.hand && n.hand.result;
    if (r && !r.cancelled && old && old.hand && !old.hand.result) {
      if (r.win.includes(n.me.seat)) sounds && play('level');
      if (n.hand.pot) for (const no of r.win) Stage.fly(r.won[no], [50, 55], Stage.spot(no).p, 300, 7);
      Stage.banner('small gold', r.win.length > 1 ? 'Remíza' : nameOf(r.win[0]), `Body: ${r.pts[r.win[0]]}${n.hand.pot ? `, žetóny: ${num(r.won[r.win[0]])}` : ''}`, 4000);
    }
  }

  let barFor = '';
  function bar() {
    const el = document.querySelector('.controls .bar'), hd = S.hand;
    if (!el || !hd || hd.left === null) return;
    const key = hd.id + hd.stage + (hd.first || '');
    if (barFor === key && el.firstChild) return;
    barFor = key;
    el.replaceChildren(Room.timebar(hd));
  }

  const G = {
    id: 'mesto', name: 'Meno, mesto, zviera, vec', what: 'Meno, mesto, zviera, vec', botless: true, squeeze: true,
    waiting: 'Prisadnete si hneď po skončení tejto hry.',
    send: null, redraw: null,
    spot(turn) {
      const n = S.table.seats, slot = turn < n / 2 ? 4 : 5;
      if (!flat.matches) { const x = (turn + .5) / n * 100; stage.style.setProperty('--sw', Math.min(96, stage.clientWidth / n - 3) + 'px'); return { slot: x < 50 ? 4 : 5, p: [x, 6, x, 30] }; }
      stage.style.removeProperty('--sw');
      const left = Math.ceil(n / 2), side = turn < left, i = side ? left - 1 - turn : turn - left, k = side ? left : n - left, rows = Math.max(k, 2);
      return { slot, p: [side ? 8 : 92, (i + .5) / rows * (stage.clientHeight < 400 ? 82 : 86) + 3, side ? 22 : 78, 50] };
    },
    pace: () => S.hand && S.hand.stage === 'check' ? 800 : 1000,
    before(old, n) { S = n; Room.clock(n.hand); guard(); },
    draw(old, n, { moving, sounds }) {
      $('pots').replaceChildren();
      letter(moving && !!old && !!old.hand, sounds);
      sheet(moving);
      const m = $('message'), t = message();
      if (m.textContent !== t) m.textContent = t;
      if (moving) effects(old, n, sounds);
      drawLog();
    },
    state: s => s.sitOut ? 'Pauza' : s.away ? 'Preč' : s.inHand ? `${s.pts} b.` : 'Čaká',
    last(s) {
      const hd = S.hand;
      if (!hd || !s.inHand) return null;
      if (hd.result) return !hd.result.cancelled && hd.result.won[s.no] ? ['won', '+' + num(hd.result.won[s.no])] : null;
      return hd.shown && hd.shown.gain[s.no] ? ['won', `+${hd.shown.gain[s.no]}`] : null;
    },
    hole: () => null,
    dress(who, s) {
      const hd = S.hand;
      if (!hd || !s.inHand || hd.shown) return;
      if (s.ready) who.append(h('span', 'tick', '✓'));
      else if (hd.stage === 'write' && s.filled) who.append(h('span', 'filled', `${s.filled}/${hd.cats.length}`));
    },
    key: s => [S.hand && S.hand.stage, s.ready, s.filled, s.pts, stage.clientWidth],
    title: () => S.hand ? `Písmeno ${Math.max(1, S.hand.round)} z ${S.hand.of}${S.hand.pot ? `, bank ${num(S.hand.pot)}` : ''}` : S.table.stake ? `Vklad ${num(S.table.stake)}` : 'Bez žetónov',
    tally: () => null,
    fixed: () => false,
    risk: () => !!S.hand && !S.hand.result && S.hand.pot > 0 && !!seatOf(S.me.seat)?.inHand,
    ruined: () => [],
    quips(old, n) {
      const w = n.hand && n.hand.shown;
      if (!w || !old.hand || old.hand.id !== n.hand.id || old.hand.shown) return [];
      const zero = Object.keys(w.gain).filter(no => !w.gain[no]);
      return zero.length === 1 ? [{ lines: [x => `${x}, abeceda má viac písmen, nebojte sa.`, 'Prázdny papier je tiež umenie.'], chance: 60, delay: 1000, seed: n.hand.id, no: +zero[0], big: true }] : [];
    },
    fault(e) { if (!form || !S.hand || S.hand.stage !== 'write') return false; fault = e.message; hint(); return true; },
    hold() {
      const me = seatOf(S.me.seat), hd = S.hand;
      if (!hd || !me) { drawnKey = ''; return false; }
      const key = JSON.stringify([hd.id, hd.stage, S.legal, rolling, me.sitOut, me.inHand, !!hd.result]);
      if (key === drawnKey && document.querySelector('.controls .bar')) { bar(); hint(); return true; }
      drawnKey = key;
      return false;
    },
    controls(inner, wait, make, me) {
      const L = S.legal, hd = S.hand, button = (...a) => { const b = make(...a); b.disabled = false; return b; };
      barFor = '';
      if (Room.paused(S, me, wait, button, G.send)) { form = null; return true; }
      if (!hd || !L || rolling || L.ready) {
        if (!rolling) form = null;
        if (hd && L && L.ready) { inner.append(h('div', 'bar')); setTimeout(bar, 0); }
        wait(h('span', '', !hd ? 'Treba aspoň dvoch ľudí. Pošlite kamarátom pozvánku.' : rolling ? 'Pripravte si prsty.' : hd.result ? 'Ďalšia hra sa začne o chvíľu.' : hd.shown ? hd.round < hd.of ? 'O chvíľu padne ďalšie písmeno.' : 'O chvíľu bude známy víťaz.' : L ? hd.stage === 'write' ? 'Odovzdané. Ostatní ešte dopisujú.' : 'Čaká sa, kým skontrolujú aj ostatní.' : hd.pot ? 'Pridáte sa v ďalšej hre.' : 'Pridáte sa pri ďalšom písmene.'), !hd ? button('btn btn-primary', 'Pozvať', '', () => $('btn-invite').click()) : null);
      } else if (L.do === 'write') {
        const same = formFor === hd.id + hd.letter && form;
        const p = same || paper();
        if (!same) fault = '';
        formFor = hd.id + hd.letter;
        const note = h('p', 'guess-note paper-note');
        note.setAttribute('role', 'status');
        inner.append(h('div', 'bar'), p, note);
        setTimeout(() => { bar(); hint(); if (!same && flat.matches && document.activeElement === document.body) p.querySelector('input').focus({ preventScroll: true }); }, 0);
      } else {
        form = null;
        inner.append(h('div', 'bar'), h('div', 'spy-row', button('mv r', 'Súhlasím so zvyškom', '', () => G.send('act', { action: 'done', hand: hd.id }))));
        setTimeout(bar, 0);
      }
      return true;
    },
  };
  Stage.use(G);
})();
