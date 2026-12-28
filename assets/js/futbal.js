/* Slovný futbal s bombou: bomba lieta medzi hráčmi, tiká a každý vidí, koľko sekúnd ešte ostáva. */
'use strict';
(() => {
  const { h, num } = UI;
  const { play, buzz, SOUND, tone, noise, sweep, calm, stage } = Stage;
  const $ = id => document.getElementById(id);
  const flat = matchMedia('(orientation:landscape) and (min-width:500px)');
  const NS = 'http://www.w3.org/2000/svg';

  Object.assign(SOUND, {
    tick: () => { noise(0, .015, 3200, .22); tone(1900, 0, .02, .03, 'square'); },
    toss: () => { sweep(300, 900, 0, .16, .3, 3); },
    boom: () => { noise(0, .5, 160, 1.6); noise(0, .16, 900, 1.2); sweep(900, 60, .02, .8, 1, 1); tone(55, 0, .7, .35, 'sawtooth'); },
    // Bručanie namiesto vibrovania na telefónoch, ktoré ho webu nedovolia.
    buzz: () => { for (let i = 0; i < 3; i++) tone(165, i * .11, .09, .28, 'square'); },
    heal: () => [523, 784, 1046].forEach((f, i) => tone(f, i * .07, .25, .1, 'triangle')),
  });

  let S = null, bomb = null, held = 0, endAt = 0, second = -1, clock = 0, logged = 0, game = 0, field = null, draft = '', lastWord = '', ticking = 0;
  const nameOf = no => S.seats.find(s => s.no === no)?.name || 'Hráč';
  const mine = () => !!S.legal;
  const alive = () => S.hand && !S.hand.result && (S.seats.find(s => s.no === S.me.seat)?.lives || 0) > 0;

  /* ------------------------------------------------------------ bomba */
  function bombNode() {
    const svg = document.createElementNS(NS, 'svg'), el = h('div', 'bomb', svg, h('b'), h('i', 'spark-end'));
    svg.setAttribute('viewBox', '0 0 100 120');
    for (const [tag, a] of [['path', { d: 'M52 30C52 12 66 6 82 12', class: 'fuse', pathLength: 1 }], ['rect', { x: 40, y: 24, width: 24, height: 16, rx: 4, class: 'cap' }], ['circle', { cx: 50, cy: 76, r: 42, class: 'ball' }], ['path', { d: 'M22 64C26 50 36 44 46 43', class: 'shine' }]]) {
      const p = document.createElementNS(NS, tag);
      for (const k in a) p.setAttribute(k, a[k]);
      svg.append(p);
    }
    return el;
  }
  /** Bomba visí pod obrázkom hráča, ktorý ju drží. */
  function place(no, fly) {
    const seat = Stage.seat(no), hd = S.hand;
    if (!seat || !hd) return;
    const isNew = !bomb;
    if (!bomb) { bomb = bombNode(); stage.append(bomb); }
    const a = isNew ? null : bomb.getBoundingClientRect(), box = stage.getBoundingClientRect(), r = seat.getBoundingClientRect(), wide = flat.matches;
    const right = r.left + r.width / 2 > box.left + box.width / 2;
    bomb.style.left = (wide ? (right ? r.left - 34 : r.right + 34) : Math.max(box.left + 38, Math.min(box.right - 38, r.left + r.width / 2))) - box.left + 'px';
    bomb.style.top = (wide ? r.top + r.height / 2 : r.bottom + (S.me.seat === no ? 42 : 34)) - box.top + 'px';
    bomb.classList.toggle('mine', no === S.me.seat);
    bomb.querySelector('b').textContent = hd.letter.split(' ')[0];
    held = no;
    if (calm.matches) return;
    if (isNew) { bomb.animate([{ scale: 0, opacity: 0 }, { scale: 1.2, opacity: 1, offset: .7 }, { scale: 1 }], { duration: 420 }); return; }
    if (!fly || !a.width) return;
    const b = bomb.getBoundingClientRect(), dx = a.left + a.width / 2 - b.left - b.width / 2, dy = a.top + a.height / 2 - b.top - b.height / 2, up = 26 + Math.abs(dx) * .16;
    bomb.animate([{ translate: `${dx}px ${dy}px`, rotate: '0deg' }, { translate: `${dx / 2}px ${dy / 2 + up}px`, rotate: `${dx < 0 ? 180 : -180}deg`, scale: 1.25, offset: .5 }, { translate: '0 0', rotate: `${dx < 0 ? 360 : -360}deg` }], { duration: 420, easing: 'ease-in-out' });
  }
  function drop() { if (bomb) bomb.remove(); bomb = null; held = 0; }
  const rest = () => Math.max(0, endAt - performance.now());
  /** Zavibruje, a kde to prehliadač nedovolí, zatrasie ovládaním a zabručí. */
  function shake(pattern, loud) {
    if (buzz(pattern) || !matchMedia('(pointer:coarse)').matches) return;
    if (loud) play('buzz');
    if (!calm.matches) document.querySelector('.controls').animate([{ translate: '0' }, { translate: '-6px' }, { translate: '6px' }, { translate: '-5px' }, { translate: '5px' }, { translate: '0' }], { duration: 130, iterations: loud ? 3 : 1 });
  }
  /** Sekundy do výbuchu a zápalná šnúra, ktorá zhorí presne vtedy, keď bomba vybuchne. */
  function burn() {
    const hd = S && S.hand, on = !!hd && hd.stage === 'play', box = $('burn');
    box.hidden = !on;
    if (!on) { clearInterval(clock); clock = 0; second = -1; return; }
    if (!clock) clock = setInterval(burn, 100);
    const ms = rest(), s = Math.ceil(ms / 1000), left = Math.min(1, ms / hd.span);
    if (bomb) {
      const fuse = bomb.querySelector('.fuse'), p = fuse.getPointAtLength(fuse.getTotalLength() * left), end = bomb.querySelector('.spark-end');
      fuse.style.strokeDasharray = `${left} 2`;
      end.style.left = p.x + '%'; end.style.top = p.y / 1.2 + '%';
    }
    if (s === second) return;
    const falling = s === second - 1;
    second = s;
    box.firstChild.textContent = s;
    box.lastChild.textContent = s === 1 ? 'sekunda' : s > 1 && s < 5 ? 'sekundy' : 'sekúnd';
    box.classList.toggle('last', s <= 5);
    // Posledné sekundy cíti v ruke ten, kto bombu drží.
    if (falling && s && s <= 5 && mine() && !document.hidden) shake(s < 3 ? [90, 60, 90] : 90, false);
    if (falling && s && s <= 5 && !calm.matches) box.animate([{ scale: 1.35 }, { scale: 1 }], { duration: 260, easing: 'ease-out' });
  }
  /** Tikanie sa ku koncu zrýchľuje. */
  function tick() {
    ticking = 0;
    const hd = S && S.hand;
    if (!hd || hd.stage !== 'play' || !bomb) return;
    const gap = Math.max(200, Math.min(1000, 120 + rest() / 14));
    if (rest() && !document.hidden) { play('tick'); if (!calm.matches) bomb.firstChild.animate([{ scale: 1 }, { scale: 1.07 + (1000 - gap) / 9000 }, { scale: 1 }], { duration: Math.min(260, gap) }); }
    ticking = setTimeout(tick, gap);
  }
  function explode(e, sounds) {
    const seat = Stage.seat(e.seat), box = stage.getBoundingClientRect(), b = bomb && held === e.seat ? bomb.getBoundingClientRect() : seat ? seat.getBoundingClientRect() : null;
    if (sounds) play('boom');
    drop();
    if (e.seat === S.me.seat) shake([350, 80, 250, 80, 450], true); else buzz(120);
    if (!b || calm.matches) return;
    const el = h('div', 'blast', h('i'), h('i'), h('span', '', '💥'));
    el.style.left = b.left + b.width / 2 - box.left + 'px'; el.style.top = b.top + b.height / 2 - box.top + 'px';
    $('fx').append(el);
    setTimeout(() => el.remove(), 1300);
    stage.animate([{ translate: '0 0' }, { translate: '-7px 5px' }, { translate: '6px -5px' }, { translate: '-4px -3px' }, { translate: '3px 2px' }, { translate: '0 0' }], { duration: 420 });
    const who = seat && seat.querySelector('.who');
    if (who) who.animate([{ filter: 'brightness(4)' }, { filter: 'brightness(.12) grayscale(1)', offset: .15 }, { filter: 'brightness(.25) grayscale(1)', offset: .8 }, { filter: 'none' }], { duration: 2600 });
  }

  /* ------------------------------------------------------------ slová */
  function drawWord(moving) {
    const hd = S.hand, box = $('word'), key = hd ? hd.id + hd.word : '';
    if (key === lastWord) return;
    lastWord = key;
    $('chain').textContent = '';
    if (!hd) { box.replaceChildren(); return; }
    const plain = hd.word.normalize('NFD').replace(/[\u0300-\u036f]/g, ''), cut = /ch$/i.test(plain) ? 2 : 1, was = hd.events.filter(e => (e.a === 'word' || e.a === 'lit') && e.w !== hd.word).slice(-3).map(e => e.w);
    $('chain').append(...was.map(w => h('span', '', w)));
    const el = h('span', 'cur', hd.word.slice(0, -cut), h('b', '', hd.word.slice(-cut)));
    box.replaceChildren(el);
    box.style.setProperty('--len', Math.max(7, hd.word.length));
    if (moving && !calm.matches) el.animate([{ transform: 'translateY(14px) scale(.8)', opacity: 0 }, { transform: 'none', opacity: 1 }], { duration: 240, easing: 'cubic-bezier(.2,.8,.3,1.4)' });
  }
  function message() {
    const hd = S.hand;
    if (!hd) return S.me.seat ? 'Hra sa začne, keď budú pri stole aspoň dvaja.' : 'Vyberte si voľné miesto pri stole.';
    if (hd.result) return hd.result.cancelled ? 'Hra sa zrušila.' : `Vyhráva ${nameOf(hd.result.win)}!`;
    if (hd.stage === 'boom') return 'O chvíľu sa zapáli nová bomba.';
    return mine() ? `Máte bombu! Slovo na ${hd.letter}.` : `Bombu má ${nameOf(hd.turn)}, slovo na ${hd.letter}.`;
  }
  function drawLog() {
    const hd = S.hand;
    if (!hd) return;
    if (game !== hd.id) { game = hd.id; logged = 0; Stage.line('hd', `Hra ${hd.no}`); }
    for (const e of hd.events) {
      if (e.n <= logged) continue;
      logged = e.n;
      if (e.a === 'lit') Stage.line('sys', `Nová bomba, začína sa slovom ${e.w}.`);
      if (e.a === 'word') Stage.line('sys', `${nameOf(e.seat)}: ${e.w}${e.heal ? ', život späť' : ''}`);
      if (e.a === 'boom') Stage.line('sys', [h('b', '', `${nameOf(e.seat)}: bomba vybuchla, ${e.left ? `životy: ${e.left}` : 'koniec hry'}`)]);
      if (e.a === 'leave') Stage.line('sys', `${e.name} odchádza od stola`);
    }
  }
  function effects(old, n, sounds) {
    for (const e of Room.fresh(old, n)) {
      if (e.a === 'word') {
        if (sounds) play(e.heal ? 'heal' : 'toss');
        if (e.seat !== n.me.seat) Stage.say(nameOf(e.seat), { text: e.w, id: 'f' + e.n }, 1800);
        if (e.heal) heart(e.seat);
      }
      if (e.a === 'boom') explode(e, sounds);
    }
    const r = n.hand && n.hand.result;
    if (r && !r.cancelled && old && old.hand && !old.hand.result) setTimeout(() => {
      if (sounds) play(r.win === n.me.seat ? 'level' : 'win');
      if (r.win === n.me.seat && !calm.matches) Stage.sparks([50, 60]);
      if (n.hand.pot) Stage.fly(r.won[r.win], [50, 50], Stage.spot(r.win).p, 300, 7);
      Stage.banner('small gold', nameOf(r.win), `Posledný živý${n.hand.pot ? ` a ${num(r.won[r.win])} žetónov` : ''}`, 4000);
    }, 1100);
  }
  function heart(no) {
    const who = Stage.seat(no)?.querySelector('.who');
    if (!who || calm.matches) return;
    const r = who.getBoundingClientRect(), box = stage.getBoundingClientRect(), el = h('div', 'heart-up', '❤️');
    el.style.left = r.left - box.left + r.width / 2 + 'px'; el.style.top = r.top - box.top + r.height / 2 + 'px';
    $('fx').append(el);
    el.animate([{ opacity: 0, translate: '0 20px', scale: .5 }, { opacity: 1, translate: '0 0', scale: 1.4, offset: .3 }, { opacity: 0, translate: '0 -30px' }], { duration: 1400 }).onfinish = () => el.remove();
  }

  /* ------------------------------------------------------------ písanie */
  /** Políčko ostáva otvorené aj mimo ťahu, aby sa klávesnica telefónu medzi ťahmi nezatvárala. */
  function wordBox() {
    const box = h('form', 'typing'), i = h('input', 'form-control'), b = h('button', 'mv r', 'Hodiť'), first = h('b', 'first');
    i.maxLength = 20; i.autocomplete = 'off'; i.setAttribute('autocapitalize', 'none'); i.setAttribute('autocorrect', 'off'); i.setAttribute('aria-label', 'Vaše slovo'); i.enterKeyHint = 'send'; i.spellcheck = false; i.value = draft;
    i.addEventListener('input', () => { draft = i.value; });
    box.append(first, i, b);
    let busy = false;
    box.addEventListener('submit', async e => {
      e.preventDefault();
      const text = i.value.trim();
      if (busy || !text || !mine()) { i.focus(); return; }
      busy = true;
      if (await G.send('act', { action: 'word', text, hand: S.hand.id, seq: S.hand.seq })) draft = i.value = '';
      else if (!calm.matches) box.animate([{ translate: '0' }, { translate: '-8px' }, { translate: '7px' }, { translate: '-4px' }, { translate: '0' }], { duration: 260 });
      busy = false;
      if (i.isConnected) i.focus();
    });
    field = i;
    return box;
  }
  let fault = '', faultOn = '';
  function refresh() {
    if (!field || !S.hand) return;
    const box = field.closest('.typing'), hint = box.nextElementSibling, hd = S.hand, on = mine();
    box.classList.toggle('hot', on);
    box.querySelector('.first').textContent = hd.stage === 'play' ? hd.letter.split(' ')[0] : '';
    field.placeholder = on ? `Slovo na ${hd.letter}` : hd.stage === 'boom' ? 'Pripravte sa' : 'Bombu má niekto iný';
    box.querySelector('button').disabled = !on;
    const bad = on && faultOn === hd.id + '|' + hd.seq ? fault : '';
    hint.classList.toggle('hot', !!bad);
    hint.textContent = bad || 'Základný tvar, dĺžne a mäkčene netreba.';
  }

  let turned = 0;
  const G = {
    id: 'futbal', name: 'Slovný futbal s bombou', what: 'slovný futbal s bombou', squeeze: true, croupier: true,
    waiting: 'Prisadnete si hneď po skončení tejto hry.',
    send: null, redraw: null,
    spot(turn) {
      const n = S.table.seats, slot = turn < n / 2 ? 4 : 5;
      if (!flat.matches) { const x = (turn + .5) / n * 100; stage.style.setProperty('--sw', Math.min(96, stage.clientWidth / n - 3) + 'px'); return { slot: x < 50 ? 4 : 5, p: [x, 6, x, 30] }; }
      stage.style.removeProperty('--sw');
      // Poradie ide okolo stola: vľavo zdola hore, vpravo zhora dole.
      const left = Math.ceil(n / 2), side = turn < left, i = side ? left - 1 - turn : turn - left, k = side ? left : n - left, rows = Math.max(k, 2);
      return { slot, p: [side ? 8 : 92, (i + .5) / rows * (stage.clientHeight < 400 ? 82 : 86) + 3, side ? 22 : 78, 50] };
    },
    pace: () => S.hand && S.hand.stage === 'play' ? 550 : 800,
    before(old, n) {
      S = n;
      if (n.hand && n.hand.left !== null) endAt = performance.now() + n.hand.left;
    },
    draw(old, n, { moving, sounds }) {
      const hd = n.hand;
      $('pots').replaceChildren();
      drawWord(moving);
      if (moving) effects(old, n, sounds);
      const m = $('message'), t = message();
      if (m.textContent !== t) m.textContent = t;
      stage.classList.toggle('hot', !!n.legal);
      for (const s of n.seats) { const el = Stage.seat(s.no); if (el) { el.classList.toggle('dead', s.inHand && !s.lives); el.classList.toggle('holds', !!hd && hd.turn === s.no); } }
      if (hd && hd.stage === 'play' && hd.turn) place(hd.turn, moving && held !== hd.turn); else drop();
      burn();
      if (bomb && !ticking) ticking = setTimeout(tick, 200);
      if (n.legal && turned !== hd.id + '|' + hd.seq) { turned = hd.id + '|' + hd.seq; if (moving) setTimeout(() => shake([90, 60, 90], true), 0); }
      drawLog();
      refresh();
    },
    state: s => s.sitOut ? 'Pauza' : s.away ? 'Preč' : !s.inHand ? 'Čaká' : s.lives ? `${s.lives} ❤️` : 'Koniec',
    last(s) { const r = S.hand && S.hand.result; return r && !r.cancelled && r.won[s.no] ? ['won', '+' + num(r.won[s.no])] : null; },
    hole: () => null,
    dress() {},
    key: s => [s.lives, stage.clientWidth, stage.clientHeight],
    title: () => S.hand ? `Slová: ${S.hand.count}${S.hand.pot ? `, bank ${num(S.hand.pot)}` : ''}` : S.table.stake ? `Vklad ${num(S.table.stake)}` : 'Bez žetónov',
    tally: () => null,
    fixed: () => false,
    risk: () => !!S.hand && !S.hand.result && S.hand.pot > 0 && !!alive(),
    ruined: () => [],
    quips(old, n) {
      const out = [], hd = n.hand;
      if (!hd) return out;
      for (const e of Room.fresh(old, n)) {
        const add = (lines, chance) => out.push({ lines, chance, delay: 1500, seed: hd.id + e.n * 31, no: e.seat });
        if (e.a === 'boom' && !e.left) add([x => `${x} odchádza s dymom.`, x => `${x}, slovník požičiavajú v knižnici.`, 'Upratovačka na sedmičku, prosím.'], 80);
        else if (e.a === 'boom') add([x => `${x}, také ľahké písmeno!`, 'Obočie dorastie.', 'To bolo počuť až v kuchyni.'], 45);
        if (e.a === 'word' && e.heal) add([x => `${x} asi raňajkuje slovník.`, 'Dlhé slovo, dlhý život.'], 60);
      }
      return out;
    },
    /** Zlé slovo hlási riadok pod políčkom, správa cez stôl by zakryla hráčov. */
    fault(e) { if (!S.hand || !field) return false; fault = e.message; faultOn = S.hand.id + '|' + S.hand.seq; refresh(); return true; },
    hold() {
      if (field && field.isConnected && alive() && !S.seats.find(s => s.no === S.me.seat).sitOut) { refresh(); return true; }
      return false;
    },
    controls(inner, wait, button, me) {
      const hd = S.hand;
      field = null;
      if (Room.paused(S, me, wait, button, G.send)) return true;
      if (alive()) {
        const note = h('p', 'guess-note');
        note.setAttribute('role', 'status');
        inner.append(wordBox(), note);
        refresh();
        if (mine()) { const i = field; setTimeout(() => { if (i.isConnected && !document.querySelector('dialog[open],.modal.show,.offcanvas.show')) i.focus(); }, 30); }
      } else {
        draft = '';
        wait(h('span', '', !hd ? 'Hra sa začne o chvíľu.' : hd.result ? 'Ďalšia hra sa začne o chvíľu.' : me.inHand ? 'Vypadli ste, dívajte sa, komu to vybuchne.' : 'Pridáte sa v ďalšej hre.'));
      }
      return true;
    },
  };
  addEventListener('resize', () => { if (S) setTimeout(() => { if (bomb && held) place(held, false); }, 60); });
  Stage.use(G);
})();
