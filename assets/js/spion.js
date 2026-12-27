/* Kto je špión: tajný spis s miestom a rolou, výsluch a hlasovania. */
'use strict';
(() => {
  const { h, icon, num } = UI;
  const { play, SOUND, tone, noise, calm, stage } = Stage;
  const $ = id => document.getElementById(id);
  const flat = matchMedia('(orientation:landscape) and (min-width:500px)');

  Object.assign(SOUND, {
    stamp: () => { noise(0, .07, 260, 1.4); noise(.01, .03, 1800, .5); },
    gavel: () => { for (const t of [0, .22]) { noise(t, .05, 420, 1.3); tone(180, t, .09, .2, 'triangle'); } },
    note: () => tone(740, 0, .09, .07, 'triangle'),
    alarm: () => [0, .2, .4].forEach(t => { tone(620, t, .1, .12, 'square'); tone(460, t + .1, .1, .12, 'square'); }),
  });

  let S = null, fed = 0, sheet = 0, game = 0, logged = 0, endAt = 0, ticks = false, field = null, draft = '', target = 0, panel = '', drawnKey = '', dossierKey = '', hidden = false, struck = new Set();
  const seatOf = no => S.seats.find(s => s.no === no), nameOf = no => seatOf(no)?.name || 'Hráč';
  const cut = place => { const i = place.indexOf(' '); return [place.slice(0, i), place.slice(i + 1)]; };
  const cap = t => t[0].toUpperCase() + t.slice(1);

  /* ------------------------------------------------------------ hodiny kola */
  function clock() {
    const el = document.querySelector('.spy-clock');
    if (!el) return;
    const s = Math.max(0, Math.ceil((endAt - (ticks ? performance.now() : 0)) / 1000)), t = `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
    if (el.textContent !== t) el.textContent = t;
    el.classList.toggle('hot', s <= 30);
  }
  setInterval(clock, 500);

  /* ------------------------------------------------------------ spis */
  function dossier(moving) {
    const hd = S.hand, box = $('dossier'), m = hd && hd.mine, key = hd ? [hd.id, hd.shown ? 1 : 0, JSON.stringify(m), hidden, hd.rest === null, hd.result ? 1 : 0].join('|') : '';
    if (key === dossierKey) return;
    dossierKey = key;
    box.className = 'dossier';
    if (!hd || (!m && !hd.shown && hd.rest === null)) { box.replaceChildren(); return; }
    if (hd.shown) { reveal(box, hd.shown, moving); return; }
    const parts = [];
    if (m) {
      const [emo, name] = m.spy ? ['🕵️', 'Vy ste špión'] : cut(m.loc);
      const b = h('button', 'file' + (m.spy ? ' spy' : ''), h('span', 'emo', hidden ? '🙈' : emo), h('span', '', h('b', '', hidden ? 'Prísne tajné' : cap(name)), h('small', '', hidden ? 'ťuknutím ukážete' : m.spy ? 'Zistite, kde ste, a neprezraďte sa.' : `Vaša rola: ${m.role}`)));
      b.type = 'button';
      b.setAttribute('aria-label', hidden ? 'Ukázať tajný spis' : 'Skryť tajný spis');
      b.addEventListener('click', () => { hidden = !hidden; dossierKey = ''; dossier(false); });
      parts.push(b);
      if (moving && !calm.matches) b.animate([{ transform: 'translateY(-30px) rotate(-9deg)', opacity: 0 }, { transform: 'none', opacity: 1 }], { duration: 420, easing: 'cubic-bezier(.2,.8,.3,1.3)' });
    }
    if (hd.rest !== null) parts.push(h('div', 'spy-clock'));
    box.replaceChildren(...parts);
    clock();
  }
  const WHY = {
    caught: w => `${nameOf(w.by)} má dobrý nos, špión je odhalený.`, voted: () => 'Väčšina ukázala správne, špión je odhalený.', innocent: w => `Odsúdili ste nevinného hráča ${nameOf(w.who)}. Špión sa smeje.`,
    hidden: () => 'Nikoho ste neodsúdili a špión ušiel.', guessed: () => 'Špión uhádol, kde ste.', missed: w => `Špión hádal „${cut(w.guess)[1]}“ a prezradil sa.`, left: () => 'Špión utiekol od stola.', void: () => 'Ostalo málo hráčov, kolo sa nepočíta.',
  };
  function reveal(box, w, moving) {
    const [emo, name] = cut(w.loc), spy = seatOf(w.spy);
    box.classList.add('open');
    const card = h('div', 'reveal', h('span', 'emo', emo), h('b', 'where', cap(name)), h('p', '', WHY[w.how](w)),
      h('div', 'culprit', spy ? icon('a-' + spy.avatar, 'avatar') : '🕵️', h('span', '', 'Špión: ', h('b', '', spy ? spy.name : 'odišiel'))),
      h('ul', 'casts', ...Object.entries(w.roles).filter(([no]) => +no !== w.spy && seatOf(+no)).map(([no, r]) => h('li', '', h('b', '', nameOf(+no)), ` ${r}`))));
    box.replaceChildren(card);
    if (moving && !calm.matches) card.animate([{ transform: 'scale(1.5) rotate(-6deg)', opacity: 0 }, { transform: 'none', opacity: 1 }], { duration: 320, easing: 'ease-out' });
  }

  /* ------------------------------------------------------------ výsluch */
  function feed(moving) {
    const hd = S.hand, box = $('feed');
    box.hidden = !hd || !!hd.shown;
    if (!hd) { box.replaceChildren(); return; }
    if (sheet !== hd.id) { sheet = hd.id; fed = 0; target = 0; panel = ''; draft = ''; struck = new Set(); box.replaceChildren(); }
    let from = 0, added = false;
    for (const e of hd.events) if (e.a === 'deal' && e.round === hd.round) from = e.n;
    const near = box.scrollHeight - box.scrollTop - box.clientHeight < 80;
    for (const e of hd.events) {
      if (e.n <= fed || e.n < from) continue;
      fed = e.n;
      const mine = e.seat === S.me.seat, who = e.name || (e.seat ? nameOf(e.seat) : '');
      let el = null;
      if (e.a === 'deal') el = h('p', 'sys', hd.aloud ? `Rozprávajte sa naživo. Prvý sa pýta ${who}, kto odpovedal, pýta sa ďalej.` : `Prvú otázku má ${who}.`);
      if (e.a === 'ask') el = h('div', 'q' + (mine ? ' me' : ''), h('small', '', `${who} sa pýta: ${nameOf(e.to)}`), e.text);
      if (e.a === 'answer') el = h('div', 'a' + (mine ? ' me' : ''), h('small', '', who), e.text);
      if (e.a === 'mute') el = h('p', 'sys', `${who} neodpovedá. Podozrivé.`);
      if (e.a === 'skip') el = h('p', 'sys', `${who} mlčí, pýta sa niekto iný.`);
      if (e.a === 'accuse') el = h('p', 'sys hot', `${who} obviňuje: špión je ${nameOf(e.who)}!`);
      if (e.a === 'free') el = h('p', 'sys', e.seat ? `${who} nesúhlasí, hrá sa ďalej.` : 'Všetci nesúhlasili, hrá sa ďalej.');
      if (e.a === 'final') el = h('p', 'sys hot', 'Čas vypršal. Všetci naraz ukážte na špióna.');
      if (e.a === 'leave') el = h('p', 'sys', `${who} odchádza od stola.`);
      if (el) { box.append(el); added = true; }
    }
    if (added && (near || !moving)) box.scrollTop = box.scrollHeight;
  }
  function drawLog() {
    const hd = S.hand;
    if (!hd) return;
    if (game !== Math.floor(hd.id / 1000)) { game = Math.floor(hd.id / 1000); logged = 0; }
    for (const e of hd.events) {
      if (e.n <= logged) continue;
      logged = e.n;
      if (e.a === 'deal') Stage.line('hd', `Kolo ${e.round}`);
      if (e.a === 'ask') Stage.line('sys', `${nameOf(e.seat)} sa pýta, ${nameOf(e.to)}: ${e.text}`);
      if (e.a === 'answer') Stage.line('sys', `${nameOf(e.seat)}: ${e.text}`);
      if (e.a === 'end') Stage.line('sys', [h('b', '', `Miesto: ${cut(e.loc)[1]}, špión: ${nameOf(e.seat)}`)]);
    }
  }
  function message() {
    const hd = S.hand, L = S.legal;
    if (!hd) return S.me.seat ? 'Treba aspoň troch ľudí.' : 'Vyberte si voľné miesto pri stole.';
    const r = hd.result;
    if (r) return r.cancelled ? 'Hra sa zrušila.' : `${r.win.length > 1 ? 'Vyhrávajú' : 'Vyhráva'} ${r.win.map(nameOf).join(' a ')}.`;
    if (hd.shown) return '';
    if (hd.vote) return `Je špión ${nameOf(hd.vote.who)}? Súhlasiť musia všetci.`;
    if (hd.stage === 'final') return 'Kto je špión?';
    if (hd.stage === 'talk') return '';
    if (L && L.do === 'ask') return 'Pýtate sa vy.';
    if (L && L.do === 'answer') return 'Odpovedáte vy.';
    return `${hd.stage === 'ask' ? 'Pýta sa' : 'Odpovedá'} ${nameOf(hd.turn)}.`;
  }
  function effects(old, n, sounds) {
    for (const e of Room.fresh(old, n)) {
      if (e.a === 'deal') sounds && play('stamp');
      if (e.a === 'ask' || e.a === 'answer') { if (e.seat !== n.me.seat) { sounds && play('note'); if (!flat.matches) continue; Stage.say(nameOf(e.seat), { text: e.text, id: 's' + e.n }, 4500); } }
      if (e.a === 'accuse') { sounds && play('gavel'); if (!calm.matches) stage.animate([{ translate: '0 0' }, { translate: '0 5px' }, { translate: '0 -3px' }, { translate: '0 0' }], { duration: 240 }); if (e.who === n.me.seat && navigator.vibrate) { try { navigator.vibrate([80, 50, 80]); } catch { /* nepodporované */ } } }
      if (e.a === 'final') sounds && play('alarm');
      if (e.a === 'end') { const w = n.hand.shown; sounds && play('stamp'); if (w && w.gain[n.me.seat] > 0) { sounds && setTimeout(() => play('win'), 300); if (!calm.matches) Stage.sparks([50, 50]); } }
    }
    const r = n.hand && n.hand.result;
    if (r && !r.cancelled && old && old.hand && !old.hand.result) {
      if (r.win.includes(n.me.seat)) sounds && play('level');
      if (n.hand.pot) for (const no of r.win) Stage.fly(r.won[no], [50, 55], Stage.spot(no).p, 300, 7);
      Stage.banner('small gold', r.win.length > 1 ? 'Remíza' : nameOf(r.win[0]), `Body: ${r.pts[r.win[0]]}${n.hand.pot ? `, žetóny: ${num(r.won[r.win[0]])}` : ''}`, 4000);
    }
  }

  /* ------------------------------------------------------------ ovládanie */
  const act = (action, more = {}) => G.send('act', { action, hand: S.hand.id, seq: S.hand.seq, ...more });
  const open = p => { panel = p; G.redraw(); };
  function people(list, on, pick) {
    return h('div', 'suspects', ...list.map(no => {
      const s = seatOf(no), b = h('button', 'suspect', icon('a-' + s.avatar, 'avatar'), h('span', '', s.name));
      b.type = 'button';
      b.setAttribute('aria-pressed', no === on);
      b.addEventListener('click', () => pick(no));
      return b;
    }));
  }
  function writer(label, go, ready) {
    const box = h('form', 'typing'), i = h('input', 'form-control'), b = h('button', 'mv r', go);
    i.maxLength = 140; i.autocomplete = 'off'; i.placeholder = label; i.setAttribute('aria-label', label); i.enterKeyHint = 'send'; i.value = draft;
    i.addEventListener('input', () => { draft = i.value; });
    box.append(i, b);
    box.addEventListener('submit', async e => {
      e.preventDefault();
      const text = i.value.trim();
      if (!text) { i.focus(); return; }
      const more = ready();
      if (!more) return;
      draft = '';
      if (!await act(more.action, { text, ...more })) { draft = text; drawnKey = ''; G.redraw(); }
    });
    field = i;
    return box;
  }
  /** Zoznam miest. Špión z neho háda, ostatní si pozrú, čo pripadá do úvahy. */
  function places(guess) {
    let armed = -1;
    return h('div', 'places', ...S.hand.list.map((p, i) => {
      const [emo, name] = cut(p), b = h('button', 'place' + (struck.has(p) ? ' off' : ''), h('span', '', emo), h('em', '', name));
      b.type = 'button';
      b.addEventListener('click', () => {
        if (!guess) { struck.has(p) ? struck.delete(p) : struck.add(p); b.classList.toggle('off'); return; }
        if (armed === i) { panel = ''; act('guess', { place: i }); return; }
        armed = i;
        b.parentElement.querySelectorAll('.armed').forEach(x => x.classList.remove('armed'));
        b.classList.add('armed');
        const note = document.querySelector('.panel-note');
        if (note) note.textContent = `Je to ${name}? Ťuknite ešte raz.`;
      });
      return b;
    }));
  }

  const G = {
    id: 'spion', name: 'Kto je špión', what: 'hru Kto je špión', botless: true, squeeze: true,
    waiting: 'Prisadnete si hneď po skončení tejto hry.',
    send: null, redraw: null,
    spot(turn) {
      const n = S.table.seats, slot = turn < n / 2 ? 4 : 5;
      if (!flat.matches) { const x = (turn + .5) / n * 100; stage.style.setProperty('--sw', Math.min(96, stage.clientWidth / n - 3) + 'px'); return { slot: x < 50 ? 4 : 5, p: [x, 6, x, 30] }; }
      stage.style.removeProperty('--sw');
      const left = Math.ceil(n / 2), side = turn < left, i = side ? left - 1 - turn : turn - left, k = side ? left : n - left, rows = Math.max(k, 2);
      return { slot, p: [side ? 8 : 92, (i + .5) / rows * (stage.clientHeight < 400 ? 82 : 86) + 3, side ? 22 : 78, 50] };
    },
    pace: () => S.hand && S.hand.vote ? 700 : 1100,
    before(old, n) {
      S = n;
      Room.clock(n.hand);
      if (n.hand && n.hand.rest !== null) { ticks = n.hand.ticks; endAt = n.hand.rest + (ticks ? performance.now() : 0); }
    },
    draw(old, n, { moving, sounds }) {
      $('pots').replaceChildren();
      feed(moving);
      dossier(moving);
      const m = $('message'), t = message();
      if (m.textContent !== t) m.textContent = t;
      if (moving) effects(old, n, sounds);
      drawLog();
    },
    state: s => s.sitOut ? 'Pauza' : s.away ? 'Preč' : s.inHand ? `${s.pts} b.` : 'Čaká',
    last(s) {
      const hd = S.hand;
      if (!hd || !s.inHand) return null;
      if (hd.result && !hd.result.cancelled) return hd.result.won[s.no] ? ['won', '+' + num(hd.result.won[s.no])] : null;
      return hd.shown && hd.shown.gain[s.no] ? ['won', `+${hd.shown.gain[s.no]}`] : null;
    },
    hole: () => null,
    dress(who, s) {
      const hd = S.hand;
      if (!hd || !s.inHand) return;
      if (hd.shown && hd.shown.spy === s.no) who.append(h('span', 'badge-emo', '🕵️'));
      else if (hd.vote) who.append(hd.vote.who === s.no ? h('span', 'badge-emo', '⚖️') : hd.vote.yes.includes(s.no) ? h('span', 'tick', '✓') : '');
      else if (s.voted) who.append(h('span', 'tick', '✓'));
      else if (hd.turn === s.no && !hd.aloud) who.append(h('span', 'badge-emo', hd.stage === 'ask' ? '❓' : '💬'));
    },
    key: s => [JSON.stringify(S.hand && S.hand.vote), S.hand && S.hand.stage, s.voted, s.pts, !!(S.hand && S.hand.shown), stage.clientWidth],
    title: () => S.hand ? `Kolo ${Math.max(1, S.hand.round)} z ${S.hand.of}${S.hand.pot ? `, bank ${num(S.hand.pot)}` : ''}` : S.table.stake ? `Vklad ${num(S.table.stake)}` : 'Bez žetónov',
    tally: () => null,
    fixed: () => false,
    risk: () => !!S.hand && !S.hand.result && S.hand.pot > 0 && !!seatOf(S.me.seat)?.inHand,
    ruined: () => [],
    quips(old, n) {
      const w = n.hand && n.hand.shown;
      if (!w || !old.hand || old.hand.id !== n.hand.id || old.hand.shown) return [];
      const lines = { innocent: ['Ďalší justičný omyl.', 'Nevinnosť dnes nikoho nezaujíma.'], hidden: ['Špión odchádza zadným vchodom.', 'Sherlock by plakal.'], missed: ['Tento špión potrebuje mapu.'], caught: [x => `${x}, zložte si falošné fúzy.`], voted: [x => `${x}, zložte si falošné fúzy.`], guessed: ['Hovorili ste príliš nahlas.'] }[w.how];
      return lines ? [{ lines, chance: 70, delay: 1200, seed: n.hand.id, no: w.spy, big: true }] : [];
    },
    hold() {
      const me = seatOf(S.me.seat);
      if (!S.hand || !me) { drawnKey = ''; return false; }
      const key = JSON.stringify([S.hand.id, S.hand.stage, S.hand.seq, S.legal, panel, me.sitOut, me.inHand, S.seats.map(s => s.no + s.name), S.hand.vote]);
      if (key === drawnKey && document.querySelector('.controls .spy-box')) return true;
      drawnKey = key;
      return false;
    },
    controls(inner, wait, make, me) {
      // Ovládanie sa po odoslaní neprekresľuje, tlačidlá preto nesmú ostať vypnuté. Dvojité ťuknutie zastaví send().
      const button = (...a) => { const b = make(...a); b.disabled = false; return b; };
      const L = S.legal, hd = S.hand, box = h('div', 'spy-box');
      field = null;
      if (Room.paused(S, me, wait, button, G.send)) return true;
      if (!hd || !L || hd.shown) {
        wait(h('span', '', !hd ? 'Treba aspoň troch ľudí. Pošlite kamarátom pozvánku.' : hd.result ? 'Ďalšia hra sa začne o chvíľu.' : hd.shown ? 'O chvíľu sa začne ďalšie kolo.' : hd.pot ? 'Pridáte sa v ďalšej hre.' : 'Pridáte sa v ďalšom kole.'), !hd ? button('btn btn-primary', 'Pozvať', '', () => $('btn-invite').click()) : null);
        return true;
      }
      const all = S.seats.filter(s => s.plays && s.no !== S.me.seat).map(s => s.no), note = t => h('p', 'panel-note', t), back = () => h('div', 'spy-row', button('mv f', 'Späť', '', () => open('')));
      if ((panel === 'accuse' && !L.accuse) || (panel === 'guess' && !L.guess) || L.do === 'vote' || L.do === 'suspect') panel = '';
      if (panel === 'accuse') box.append(note('Koho obviňujete? V kole to môžete raz a súhlasiť musia všetci ostatní.'), people(all, 0, no => { panel = ''; act('accuse', { seat: no }); }), back());
      else if (panel === 'guess' || panel === 'list') box.append(note(panel === 'guess' ? 'Kde ste? Máte jediný pokus.' : 'Jedno z týchto miest to je. Ťuknutím si ho vyškrtnete.'), places(panel === 'guess'), back());
      else {
        if (hd.stage !== 'talk') box.append(Room.timebar(hd));
        if (L.do === 'ask') {
          if (!L.to.includes(target)) target = L.to.length === 1 ? L.to[0] : 0;
          const list = people(L.to, target, no => { target = no; list.querySelectorAll('.suspect').forEach((b, i) => b.setAttribute('aria-pressed', L.to[i] === no)); if (field) field.focus(); });
          box.append(list, writer('Vaša otázka', 'Opýtať', () => {
            if (target) return { action: 'ask', seat: target };
            if (!calm.matches) list.animate([{ translate: '0' }, { translate: '-8px' }, { translate: '7px' }, { translate: '0' }], { duration: 240 });
            UI.toast('Vyberte, koho sa pýtate.');
            return null;
          }));
        } else if (L.do === 'answer') box.append(writer('Vaša odpoveď', 'Odpovedať', () => ({ action: 'answer' })));
        else if (L.do === 'vote') box.append(h('div', 'spy-row', button('mv r', 'Súhlasím', '', () => act('vote', { yes: 1 })), button('mv f', 'Nesúhlasím', '', () => act('vote', { yes: 0 }))));
        else if (L.do === 'suspect') box.append(people(all, L.pick, no => act('suspect', { seat: no })));
        else if (hd.vote) box.append(note(hd.vote.who === S.me.seat ? 'Rozhoduje sa o vás. Tvárte sa nevinne.' : 'Čaká sa na ostatných.'));
        if (!hd.vote && hd.stage !== 'final') {
          const row = h('div', 'spy-row');
          row.append(L.guess ? button('mv c', 'Uhádnuť miesto', '', () => open('guess')) : button('mv c', 'Miesta', '', () => open('list')));
          if (L.accuse) row.append(button('mv f', 'Obviniť', '', () => open('accuse')));
          box.append(row);
        }
      }
      inner.append(box);
      if (field && (L.do === 'answer' || target) && document.activeElement === document.body && flat.matches) field.focus();
      return true;
    },
  };
  // Po otvorení klávesnice alebo zoznamu miest ostáva vidno posledné správy.
  new ResizeObserver(() => { $('feed').scrollTop = $('feed').scrollHeight; }).observe($('feed'));
  Stage.use(G);
})();
