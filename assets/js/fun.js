/* Žarty pri stole: tresty, fľaky, opitosť, krupiérove poznámky, sliepka a pohreb. Spoločné pre všetky hry. */
'use strict';
const Fun = (() => {
  const { h, num, icon, toast, say } = UI;
  const { stage, play, SOUND, tone, noise, sweep, calm } = Stage;
  const $ = id => document.getElementById(id);
  const NS = 'http://www.w3.org/2000/svg';
  let S = null, request = null; // požiadavku na server pošle table.js
  const byNo = no => S.seats.find(s => s.no === no);
  const nameOf = no => byNo(no)?.name || 'Hráč';
  const call = async (what, body = {}) => { try { await request(what, body); return true; } catch (e) { say(e); return false; } };

  Object.assign(SOUND, {
    cluck: () => { for (let i = 0; i < 5; i++) { tone(760 + (i % 2) * 180, i * .13, .07, .1, 'square'); noise(i * .13, .03, 1800, .1); } tone(1150, .68, .22, .11, 'square'); },
    squawk: () => { sweep(1700, 700, 0, .32, .5, 4); tone(980, 0, .1, .12, 'square'); tone(1320, .09, .2, .12, 'square'); },
    gulp: () => { [0, .22, .44].forEach(at => { tone(210, at, .1, .2); tone(330, at + .06, .07, .12); }); },
    squeak: () => { sweep(1500, 2600, 0, .16, .3, 9); },
    honk: () => { tone(233, 0, .16, .14, 'sawtooth'); tone(233, .22, .3, .14, 'sawtooth'); },
    // Chopinov smútočný pochod, dve prvé frázy.
    march: () => {
      const T = .46, B = 233.1, D = 277.2, C = 261.6, A = 220;
      let at = 0;
      for (const [f, n] of [[B, 2], [B, 1.5], [B, .5], [B, 2], [D, 1.5], [C, .5], [C, 1.5], [B, .5], [B, 1.5], [A, .5], [B, 3]]) {
        tone(f, at, n * T * .95, .15, 'triangle'); tone(f / 2, at, n * T * .95, .13); tone(f * 1.003, at, n * T * .8, .035, 'sawtooth');
        at += n * T;
      }
      for (let i = 0; i < 8; i++) { tone(i % 2 ? 87.3 : 58.3, i * 2 * T, 1.5 * T, .2); noise(i * 2 * T, .2, 90, .8); }
    },
  });

  /* ------------------------------------------------------------ kresby na obrázku hráča */
  function svg(cls, inner, box = '0 0 100 100') {
    const el = document.createElementNS(NS, 'svg');
    el.setAttribute('viewBox', box);
    el.setAttribute('class', cls);
    for (const [tag, at] of inner) {
      const n = document.createElementNS(NS, tag);
      for (const k in at) n.setAttribute(k, at[k]);
      el.append(n);
    }
    return el;
  }
  const WEAR = {
    nos: { name: 'Klaunský nos', art: [['circle', { cx: 50, cy: 60, r: 15, fill: '#b5130f' }], ['circle', { cx: 50, cy: 59, r: 13.5, fill: '#e8281f' }], ['ellipse', { cx: 45, cy: 53, rx: 4.5, ry: 3, fill: '#ffb7a8', transform: 'rotate(-28 45 53)' }]] },
    usi: { name: 'Somárske uši', art: [-1, 1].flatMap(k => [
      ['path', { d: 'M0 0C-13-14-12-40-1-52C11-42 14-15 9 1Z', fill: '#8b8078', stroke: '#554b45', 'stroke-width': 2, transform: `translate(${50 + k * 24} 20) rotate(${k * 24})` }],
      ['path', { d: 'M1-4C-6-15-5-33 0-42C6-33 8-15 6-4Z', fill: '#e7aaa0', transform: `translate(${50 + k * 24} 20) rotate(${k * 24})` }]]) },
    kral: { name: 'Kráľ smoly', art: [['path', { d: 'M22 18L17-14L34 0L50-20L66 0L83-14L78 18Z', fill: '#f2b22e', stroke: '#8a5a0c', 'stroke-width': 2.5, 'stroke-linejoin': 'round', transform: 'rotate(-13 50 10)' }],
      ['path', { d: 'M44 6l5 5-4 4 7 6', fill: 'none', stroke: '#6b1d13', 'stroke-width': 3, transform: 'rotate(-13 50 10)' }], ['circle', { cx: 17, cy: -3, r: 5, fill: '#c62c20' }], ['circle', { cx: 80, cy: -20, r: 5, fill: '#3f8fd0' }]] },
    cumlik: { name: 'Cumlík', art: [['ellipse', { cx: 50, cy: 74, rx: 23, ry: 12, fill: '#63b7e6', stroke: '#2f7fae', 'stroke-width': 2 }], ['circle', { cx: 50, cy: 74, r: 7, fill: '#ffe07a', stroke: '#c79a1e', 'stroke-width': 1.5 }], ['circle', { cx: 50, cy: 87, r: 9, fill: 'none', stroke: '#ffe07a', 'stroke-width': 4 }]] },
  };
  /** Fľaky majú pevný tvar, aby sa pri prekreslení miesta nemenili. */
  const DIRT = {
    '🍅': [['path', { d: 'M22 20C38 4 66 8 76 26C96 34 92 60 78 64C76 84 50 90 40 76C16 80 6 56 18 46C8 38 12 24 22 20Z', fill: '#b3190f', 'fill-opacity': .86 }], ['path', { d: 'M34 30C46 20 62 26 64 38C74 46 62 60 52 56C40 64 28 54 32 44Z', fill: '#ec4a33', 'fill-opacity': .9 }],
      ['path', { d: 'M30 70c-1 10-3 16 1 22c5-3 3-12 4-21zM66 66c0 12-2 20 3 27c5-6 1-16 3-28z', fill: '#b3190f', 'fill-opacity': .86 }], ...[[42, 38], [54, 34], [56, 48], [40, 50]].map(([cx, cy]) => ['ellipse', { cx, cy, rx: 2.6, ry: 1.6, fill: '#ffe09a' }])],
    '🥧': [['path', { d: 'M18 26C30 6 70 4 82 24C100 36 94 66 80 72C70 92 34 94 24 76C4 68 2 40 18 26Z', fill: '#fff7e6' }], ['path', { d: 'M30 36c10-12 30-12 40 0M28 54c12-10 32-10 44 0M34 70c10-8 24-8 32 0', fill: 'none', stroke: '#ead9b8', 'stroke-width': 4, 'stroke-linecap': 'round' }], ['circle', { cx: 50, cy: 30, r: 7, fill: '#b3203a' }], ['circle', { cx: 36, cy: 46, r: 4, fill: '#241118' }], ['circle', { cx: 64, cy: 46, r: 4, fill: '#241118' }]],
    '🥚': [['path', { d: 'M20 14C36-2 70 0 82 18C96 30 84 48 74 46C72 58 56 50 50 46C40 56 26 50 26 42C10 42 8 24 20 14Z', fill: '#fffdf4', 'fill-opacity': .93 }], ['path', { class: 'yolk', d: 'M36 20C44 8 64 12 66 26C68 38 62 38 62 50C62 60 55 60 55 50C55 44 51 44 50 52C50 76 41 76 42 54C42 40 30 34 36 20Z', fill: '#f8b21a' }], ['ellipse', { cx: 46, cy: 20, rx: 5, ry: 3, fill: '#fff0b0', transform: 'rotate(-20 46 20)' }]],
  };
  const spots = new Map(); // "meno|čas" → { el, seen }
  function decorate(who, plate, s, hero) {
    const f = s.fun;
    if (!f) return;
    if (f.wear && WEAR[f.wear]) {
      who.append(svg('wear wear-' + f.wear, WEAR[f.wear].art));
      if (f.wear === 'kral') plate.querySelector('.nm').after(h('span', 'nick', 'Kráľ smoly'));
    }
    if (f.dirt && DIRT[f.dirt]) {
      const key = s.name + '|' + f.dirtAt;
      let spot = spots.get(key);
      if (!spot) {
        spot = { el: svg('dirt', DIRT[f.dirt]), left: 1 };
        // Fľak sa ukáže, až keď vec doletí.
        if (S && hasSeen) { spot.el.classList.add('coming'); setTimeout(() => spot.el.classList.remove('coming'), 4500); }
        for (const k of spots.keys()) if (k.startsWith(s.name + '|')) spots.delete(k);
        spots.set(key, spot);
      }
      who.append(spot.el);
      if (hero && f.dirt === '🥚') wipeable(who, spot);
    }
    if (f.drunk) { const d = h('span', 'dizzy', '💫'); d.title = 'Točí sa hlava'; who.append(d); }
  }
  let hasSeen = false;
  function landed(name) { for (const [k, spot] of spots) if (k.startsWith(name + '|')) spot.el.classList.remove('coming'); }
  /** Žĺtok sa zotiera ťahaním prsta po obrázku, prípadne ťukaním. */
  function wipeable(who, spot) {
    who.classList.add('wipe');
    who.tabIndex = 0;
    who.setAttribute('role', 'button');
    who.setAttribute('aria-label', 'Zotrieť vajce z tváre');
    const rub = n => {
      if (spot.left <= 0) return;
      const before = Math.ceil(spot.left * 5);
      spot.left -= n;
      spot.el.style.opacity = Math.max(0, .25 + spot.left * .75);
      if (Math.ceil(spot.left * 5) < before) play('squeak');
      if (spot.left <= 0) { spot.el.remove(); call('wipe'); }
    };
    let last = null;
    who.addEventListener('pointerdown', e => { last = [e.clientX, e.clientY]; try { who.setPointerCapture(e.pointerId); } catch { /* nevadí */ } rub(.12); });
    who.addEventListener('pointermove', e => { if (!last) return; const d = Math.hypot(e.clientX - last[0], e.clientY - last[1]); last = [e.clientX, e.clientY]; rub(d / (who.offsetWidth * 5)); });
    for (const x of ['pointerup', 'pointercancel']) who.addEventListener(x, () => { last = null; });
    who.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); rub(.34); } });
  }

  /* ------------------------------------------------------------ výber trestu */
  const panel = $('prank');
  let asked = '', closed = '', timer = 0;
  function askPenalty() {
    const s = S.seats.find(x => x.fun && x.fun.pick), key = s ? `${s.no}|${s.name}` : '';
    if (!s || key === closed || S.legal) { if (!s) closed = ''; panel.hidden = true; asked = ''; return; }
    if (asked === key) return;
    asked = key;
    const x = h('button', 'btn-close'); x.type = 'button'; x.setAttribute('aria-label', 'Nechať tak');
    const close = () => { closed = key; asked = ''; panel.hidden = true; };
    x.addEventListener('click', close);
    panel.replaceChildren(h('div', 'person-head', h('div', '', h('b', '', 'Vyberte trest'), h('span', '', `Čo bude nosiť ${s.name} do ďalšej výhry?`)), x),
      h('div', 'throws', ...Object.entries(WEAR).map(([id, w]) => {
        const face = h('span', 'try-on', icon('a-' + s.avatar, 'avatar'), svg('wear wear-' + id, w.art)), b = h('button', '', face, h('small', '', w.name));
        b.type = 'button';
        b.addEventListener('click', async () => { close(); if (await call('punish', { seat: s.no, wear: id })) play('honk'); });
        return b;
      })));
    panel.hidden = false;
    clearTimeout(timer);
    timer = setTimeout(close, 26000);
  }

  /* ------------------------------------------------------------ opitý stôl */
  let offered = false;
  function drunk() {
    const me = S.me.seat && byNo(S.me.seat), on = !!(me && me.fun && me.fun.drunk);
    stage.classList.toggle('tipsy', on);
    const box = $('barman');
    box.hidden = !on;
    if (on && !offered) {
      const b = h('button', 'btn btn-primary btn-sm', '💧 Krčmár vám podáva vodu'); b.type = 'button';
      b.addEventListener('click', async () => { play('gulp'); if (await call('water')) toast('Osviežilo. Stôl už stojí na mieste.'); });
      b.title = 'Vypiť vodu, aby sa karty prestali kývať';
      box.replaceChildren(b);
    }
    offered = on;
  }

  /* ------------------------------------------------------------ krupiér */
  /** Z čísla hry vyjde všetkým pri stole tá istá poznámka. */
  const dice = (seed, n) => { let x = (seed ^ 0x9e3779b9) >>> 0; x = Math.imul(x ^ x >>> 16, 0x45d9f3b) >>> 0; x = Math.imul(x ^ x >>> 16, 0x45d9f3b) >>> 0; return ((x ^ x >>> 16) >>> 0) % n; };
  const LINES = {
    weak: ['S týmto ísť all-in? Odvážne.', n => `${n} verí na zázraky. Dnes sa nekonal.`, 'Toto nebola stávka, to bol dar.', n => `${n}, blahoželám. Aspoň k odvahe.`],
    cooler: ['Pekné karty. Škoda, že druhé najlepšie.', n => `${n}, toto bolelo aj mňa.`, 'Karty sú kruté. Ja ich iba rozdávam.'],
    steal: ['Karty nikto nevidel a bank je preč. Klasika.', 'Blaf? Ja mlčím, za to ma platia.', 'Všetci ste múdro utiekli. Teda utiekli.'],
    big: [n => `${n} si berie bank. Vrecká máte pevné?`, 'Tak za toto by som si aj ja sadol k stolu.', 'Niekto dnes platí večeru.'],
    small: ['Za toto sa ani neoplatilo miešať.', 'Dramatické. Skoro som zaspal.', 'Môžem rozdať niečo zaujímavejšie?'],
    take: [n => `${n}, chcete aj tašku na tie karty?`, 'Ešte trochu a máte celý balíček.', n => `${n} si zbiera karty do albumu.`],
    lost: [n => `${n}, nabudúce skúste karty aj vykladať.`, n => `${n} sa s kartami nevie rozlúčiť.`, 'O kartu menej, aspoň sa ľahšie drží.'],
    burn: ['Horí! Hasiaci prístroj je pri dverách.', 'Štyri naraz. A to som miešal.'],
    fat: ['Tento štich by nakŕmil celú dedinu.', 'Tomu hovorím masť.', n => `${n} si odnáša tučný kúsok.`],
    zero: ['Nula bodov. To treba vedieť.', 'Súperi vám ďakujú za návštevu.', 'Aj nula je číslo.'],
    deal: ['Dvojica snov. Tá druhá.', 'Spoluhráča si človek nevyberá. Alebo áno?', 'Obviňovať spoluhráča je povolené.'],
  };
  const mouth = $('croupier');
  let hush = 0;
  function speak(kind, seed, no, delay = 0) {
    const list = Array.isArray(kind) ? kind : LINES[kind], pick = list[dice(seed, list.length)], text = typeof pick === 'function' ? pick(nameOf(no)) : pick;
    setTimeout(() => {
      if (document.hidden) return;
      mouth.textContent = text;
      mouth.hidden = false;
      Stage.line('', [h('b', '', 'Krupiér: '), text]);
      clearTimeout(hush);
      hush = setTimeout(() => { mouth.hidden = true; }, 4800);
    }, delay);
  }
  function comment(old, n) {
    const hd = n.hand, was = old.hand;
    if (!hd || !was || was.id !== hd.id) return;
    const often = k => dice(hd.id * 7 + k, 100);
    if (Stage.game && Stage.game.quips) {
      // Novšie hry si hlášky nosia so sebou. Povie sa iba jedna, koniec hry má prednosť.
      const list = Stage.game.quips(old, n).filter(q => dice(q.seed * 13 + 5, 100) < q.chance), q = list.find(x => x.big) || list[list.length - 1];
      if (q) speak(q.lines, q.seed, q.no, q.delay);
      return;
    }
    if (n.game === 'faraon' || n.game === 'sedma') {
      const last = Math.max(0, ...was.events.map(e => e.n));
      for (const e of hd.events) {
        if (e.n <= last) continue;
        if (e.a === 'take' && e.count >= 6) { speak('take', hd.id + e.n, e.seat, 900); return; }
        if (e.a === 'burn') { speak('burn', hd.id + e.n, e.seat, 1900); return; }
        if (e.a === 'take' && e.points >= 40) { speak('fat', hd.id + e.n, e.seat, 1200); return; }
      }
      if (!hd.result || was.stage === 'done' || hd.result.cancelled) return;
      if (n.game === 'faraon') { const loser = hd.result.round ? hd.result.loser : 0; if (loser && often(1) < 60) speak('lost', hd.id, loser, 3000); }
      else if (hd.result.points[1 - hd.result.side] === 0) speak('zero', hd.id, 0, 3400);
      else if (often(1) < 45) speak('deal', hd.id, 0, 3400);
      return;
    }
    if (!hd.result || was.stage === 'done') return;
    const pots = hd.result.pots, win = pots[0] && pots[0].winners[0];
    if (!win) return;
    const losers = n.seats.filter(s => s.inHand && !s.won && s.shown && s.allIn);
    const wait = hd.result.jackpot || hd.result.seven ? 6000 : 1600;
    if (losers.length) speak(/^(Pár|Vysok|Najvyš)/i.test(losers[0].handName) ? 'weak' : 'cooler', hd.id, losers[0].no, wait);
    else if (pots.reduce((a, p) => a + p.amount, 0) >= 30 * n.table.bb) speak('big', hd.id, win.seat, wait);
    else if (!hd.result.showdown && hd.board.length >= 3 && often(2) < 40) speak('steal', hd.id, win.seat, 900);
    else if (hd.board.length < 3 && often(3) < 14) speak('small', hd.id, win.seat, 900);
  }

  /* ------------------------------------------------------------ sliepka */
  let hen = null;
  function runHen() {
    const x = S.table.hen;
    if (hen && (!x || hen.id !== x.id)) { hen.el.remove(); hen = null; }
    if (!x) return;
    if (hen && x.by && !hen.caught) {
      hen.caught = true;
      const p = hen.el.getBoundingClientRect(), box = stage.getBoundingClientRect();
      feathers(p.left - box.left + p.width / 2, p.top - box.top + p.height / 2);
      play('squawk');
      hen.el.remove();
      Stage.banner('small', x.by === $('room').dataset.me ? 'Máte sliepku!' : `${x.by} má sliepku`, `+${num(x.prize)} žetónov`, 2000);
    }
    if (hen || x.by || document.hidden) return;
    const RUN = 7500, W = stage.clientWidth, H = stage.clientHeight, right = x.id % 2 === 0, late = Math.max(0, -x.in);
    if (late > RUN - 800) return;
    const el = h('button', 'hen', h('span', '', '🐔')); el.type = 'button';
    el.setAttribute('aria-label', 'Chytiť sliepku');
    const at = i => { const t = i / 8, px = right ? -60 + (W + 120) * t : W + 60 - (W + 120) * t; return { transform: `translate(${px}px,${H * (.3 + .22 * ((x.id >> i) % 3) / 2)}px)` }; };
    if (calm.matches) el.style.transform = `translate(${W * .45}px,${H * .4}px)`;
    if (right) el.classList.add('right');
    stage.append(el);
    hen = { id: x.id, el, caught: false };
    el.style.visibility = 'hidden';
    const mine = hen;
    setTimeout(() => {
      if (mine.caught || !el.isConnected) return;
      el.style.visibility = '';
      play('cluck');
      if (calm.matches) { setTimeout(() => el.remove(), RUN - late); return; }
      const a = el.animate(Array.from({ length: 9 }, (_, i) => at(i)), { duration: RUN, easing: 'linear', fill: 'both' });
      a.currentTime = late;
      a.onfinish = () => el.remove();
    }, Math.max(0, x.in));
    el.addEventListener('pointerdown', e => {
      e.preventDefault();
      if (!S.me.seat) { toast('Sliepku môže chytiť iba ten, kto sedí pri stole.'); return; }
      el.disabled = true;
      call('hen', { hen: x.id });
    });
    el.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); el.disabled = true; call('hen', { hen: x.id }); } });
  }
  function feathers(x, y) {
    if (calm.matches) return;
    for (let i = 0; i < 14; i++) {
      const el = h('i', 'feather'), dx = (Math.random() - .5) * 170, up = 30 + Math.random() * 70;
      $('fx').append(el);
      el.animate([{ transform: `translate(${x}px,${y}px) rotate(0)`, opacity: 1 }, { transform: `translate(${x + dx * .8}px,${y - up}px) rotate(${dx * 2}deg)`, opacity: 1, offset: .3, easing: 'ease-in-out' }, { transform: `translate(${x + dx}px,${y + 90}px) rotate(${dx * 5}deg)`, opacity: 0 }],
        { duration: 1500 + Math.random() * 900, easing: 'ease-out' }).onfinish = () => el.remove();
    }
  }

  /* ------------------------------------------------------------ smútočný pochod */
  /** Kto práve prišiel o všetko: žetóny, karty alebo celú hru bez jediného bodu. */
  function ruined(old, n) {
    const hd = n.hand, was = old.hand;
    if (Stage.game && Stage.game.ruined) return Stage.game.ruined(old, n);
    if (!hd || !was || was.id !== hd.id || !hd.result || was.stage === 'done' || hd.result.cancelled) return [];
    if (n.game === 'faraon') return n.seats.filter(s => s.inHand && s.size === 0 && old.seats.some(o => o.no === s.no && o.size > 0));
    if (n.game === 'sedma') return hd.over ? n.seats.filter(s => s.inHand && hd.score[(s.no - 1) % 2] === 0) : [];
    return n.seats.filter(s => s.inHand && !s.gone && !s.won && s.stack + s.pending === 0);
  }
  const LEN = 6400;
  function funeral(dead) {
    const list = dead.slice(0, 3);
    play('march');
    Stage.line('sys', `Smútočný pochod: ${dead.map(s => s.name).join(' a ')} ${dead.length > 1 ? 'odchádzajú' : 'odchádza'} s prázdnymi vreckami.`);
    if (calm.matches) { Stage.banner('small', 'Česť pamiatke', dead.map(s => s.name).join(' a '), 3200); return; }
    const H = stage.clientHeight, W = stage.clientWidth, base = H * .58, row = h('div', 'cortege');
    row.append(...list.map(s => {
      const lid = svg('lid', [['path', { d: 'M4 14L20 2H140L156 14V46L140 58H20L4 46Z', fill: '#4b2a17', stroke: '#1f0f07', 'stroke-width': 3 }], ['path', { d: 'M72 14h10v10h12v8H82v18H72V32H60v-8h12z', fill: '#d8ab57' }]], '0 0 160 60');
      return h('div', 'bier', h('div', 'coffin', h('i', 'lining'), h('span', 'corpse', icon('a-' + s.avatar, 'avatar'), h('i', '', 'x x')), lid), h('div', 'bearers', ...Array.from({ length: 4 }, (_, i) => { const b = h('span', '', '🕴️'); b.style.animationDelay = i * -.23 + 's'; return b; })), h('b', '', s.name));
    }));
    $('fx').append(row);
    const w = row.offsetWidth, mid = (W - w) / 2;
    row.animate([{ transform: `translate(${-w - 20}px,${base}px)` }, { transform: `translate(${mid - 20}px,${base}px)`, offset: .3, easing: 'linear' }, { transform: `translate(${mid + 20}px,${base}px)`, offset: .66, easing: 'ease-in' }, { transform: `translate(${W + 20}px,${base}px)` }], { duration: LEN, easing: 'ease-out' }).onfinish = () => row.remove();
    for (const lid of row.querySelectorAll('.lid')) lid.animate([{ transform: 'translate(0,-46px) rotate(-14deg)' }, { transform: 'translate(0,-46px) rotate(-14deg)', offset: .4 }, { transform: 'none', offset: .5 }, { transform: 'none' }], { duration: LEN });
    for (const s of list) { const who = Stage.seat(s.no)?.querySelector('.who'); if (who) who.animate([{ opacity: 1 }, { opacity: .15, offset: .08 }, { opacity: .15, offset: .9 }, { opacity: 1 }], { duration: LEN }); }
  }

  function update(old, n) {
    S = n;
    if (!n.table.fun) { panel.hidden = $('barman').hidden = true; stage.classList.remove('tipsy'); offered = false; if (hen) { hen.el.remove(); hen = null; } hasSeen = true; return; }
    askPenalty();
    drunk();
    runHen();
    if (old && !document.hidden) {
      comment(old, n);
      const dead = ruined(old, n);
      if (dead.length) setTimeout(() => funeral(dead), n.game === 'faraon' || n.game === 'sedma' ? 3200 : 1700);
    }
    hasSeen = true;
  }
  const F = { decorate, landed, update, connect(fn) { request = fn; } };
  Stage.fun(F);
  return F;
})();
