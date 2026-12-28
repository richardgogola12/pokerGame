/* Obesenec: každý hráč visí na vlastnej šibenici a hlavou je jeho obrázok. */
'use strict';
(() => {
  const { h, num } = UI;
  const { play, SOUND, tone, noise, sweep, calm, stage } = Stage;
  const $ = id => document.getElementById(id);
  const ROWS = ['QWERTZUIOP', 'ASDFGHJKL', 'YXCVBNM'], NS = 'http://www.w3.org/2000/svg', PARTS = 6;
  const PLAIN = s => s.toUpperCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

  Object.assign(SOUND, {
    reveal: () => { tone(880, 0, .14, .1, 'triangle'); tone(1320, .08, .22, .1, 'triangle'); },
    wood: () => { noise(0, .06, 480, .9); noise(.09, .08, 300, .8); },
    trap: () => { sweep(700, 120, 0, .5, .6, 2); noise(.42, .12, 200, 1); tone(98, .45, .7, .2, 'sawtooth'); },
    snip: () => { noise(0, .03, 5200, .6); noise(.12, .04, 4300, .6); },
    knot: () => sweep(300, 1100, 0, .28, .35, 6),
  });

  let S = null, logged = 0, game = 0, writing = '', field = null, lastWord = '';
  const nameOf = no => S.seats.find(s => s.no === no)?.name || 'Hráč';

  /* ------------------------------------------------------------ šibenica, súradnice sú v stotinách obrázka hráča */
  const FIG = [
    ['M50-34V-2M34 98C34 88 66 88 66 98C66 108 34 108 34 98Z', 'rope'], ['M50 102V146', 'limb'], ['M50 112L24 134', 'limb'], ['M50 112L76 134', 'limb'], ['M50 145L30 178', 'limb'], ['M50 145L70 178', 'limb'],
  ];
  function path(d, cls) { const p = document.createElementNS(NS, 'path'); p.setAttribute('d', d); p.setAttribute('class', cls); return p; }
  function gallows(parts, from) {
    const el = document.createElementNS(NS, 'svg'), swing = document.createElementNS(NS, 'g');
    el.setAttribute('viewBox', '-60 -46 190 240');
    el.setAttribute('class', 'gallows');
    el.append(path('M-54 190H112', 'wood'), path('M-34 190V-36H66', 'wood'), path('M-34 6L2-34', 'wood thin'), path('M50-36V-18', 'rope'), swing);
    swing.setAttribute('class', 'swing');
    FIG.slice(0, parts).forEach(([d, cls], i) => {
      const p = path(d, cls);
      swing.append(p);
      if (i >= from && !calm.matches) { p.setAttribute('pathLength', 1); p.animate([{ strokeDasharray: '0 1' }, { strokeDasharray: '1 0' }], { duration: 380, delay: (i - from) * 260, fill: 'backwards', easing: 'ease-out' }); }
    });
    return el;
  }

  /* ------------------------------------------------------------ slovo na stole */
  function drawWord(old, moving) {
    const hd = S.hand, box = $('word'), key = hd ? hd.id + JSON.stringify([hd.word, hd.hint]) : '';
    $('cat').replaceChildren(...(hd && hd.word.length ? [hd.cat, ...(hd.hint ? [h('span', 'clue', hd.hint)] : [])] : []));
    if (key === lastWord) return;
    lastWord = key;
    if (!hd) { box.replaceChildren(); return; }
    const words = [[]];
    hd.word.forEach((c, i) => (c === ' ' ? words.push([]) : words[words.length - 1].push([c, i])));
    const was = old && old.hand && old.hand.id === hd.id ? old.hand.word : null;
    let k = 0;
    box.replaceChildren(...words.map(w => h('span', 'w', ...w.map(([c, i]) => {
      const el = h('span', 'l' + (c ? '' : ' no'), c || '');
      if (moving && c && was && !was[i]) el.animate([{ transform: 'rotateX(90deg)', opacity: 0 }, { transform: 'rotateX(0)', opacity: 1 }], { duration: 300, delay: 90 * k++, fill: 'backwards', easing: 'cubic-bezier(.2,.8,.3,1.4)' });
      return el;
    }))));
    fit();
    box.setAttribute('aria-label', hd.word.map(c => c === ' ' ? ',' : c || 'chýba').join(' '));
  }

  /** Najväčšie písmená, s ktorými sa slovo zmestí na plátno. */
  function fit() {
    const box = $('word'), felt = document.querySelector('.felt'), wide = felt.clientWidth * .88, room = felt.clientHeight * .94 - $('cat').offsetHeight - 34;
    box.style.width = wide + 'px';
    for (let s = Math.min(56, Math.round(wide / 6.5)); s >= 12; s--) {
      box.style.setProperty('--lw', s + 'px');
      if (box.scrollHeight <= room && box.scrollWidth <= wide + 1) break;
    }
  }
  addEventListener('resize', () => { if (S && S.hand) fit(); });

  function message() {
    const hd = S.hand;
    if (!hd) return S.me.seat ? 'Hra sa začne, keď budú pri stole aspoň dvaja.' : 'Vyberte si voľné miesto pri stole.';
    if (hd.result) {
      if (hd.result.cancelled) return 'Hra sa zrušila.';
      const names = hd.result.win.map(nameOf).join(' a ');
      return `${hd.result.win.length > 1 ? 'Vyhrávajú' : 'Vyhráva'} ${names}${hd.pot ? `, bank je ${num(hd.pot)}` : ''}.`;
    }
    if (hd.stage === 'show') return !hd.shown.by ? 'Všetci visia, slovo ostalo tajomstvom.' : hd.shown.by === S.me.seat ? 'Slovo je vaše!' : `Slovo uhádol hráč ${nameOf(hd.shown.by)}.`;
    if (hd.stage === 'set') return hd.turn === S.me.seat ? 'Vymyslite slovo pre ostatných.' : `${nameOf(hd.turn)} vymýšľa slovo.`;
    if (hd.stage === 'cut') return hd.turn === S.me.seat ? 'Viac naraz! Čo s povrazom?' : `${nameOf(hd.turn)} má v ruke nožnice.`;
    if (hd.turn === S.me.seat) return hd.streak ? 'Trafené, hádajte ďalej.' : 'Ste na ťahu.';
    return hd.turn ? `Na ťahu je ${nameOf(hd.turn)}.` : '';
  }

  /* ------------------------------------------------------------ priebeh */
  const TEXT = {
    miss: e => `háda ${e.c}, vedľa`, hit: e => `háda ${e.c}, ${e.x}× za ${e.p} b.`, wrong: e => `skúša „${e.text}“ a mýli sa`, solve: e => `pozná slovo, ${e.p} b. navyše`,
    cut: () => 'si odstrihne kus povrazu', tie: e => `priväzuje kus hráčovi ${nameOf(e.to)}`, hang: () => 'visí', time: () => 'nestíha', leave: () => 'odchádza od stola',
  };
  function drawLog() {
    const hd = S.hand;
    if (!hd) return;
    const id = Math.floor(hd.id / 1000);
    if (game !== id) { game = id; logged = 0; }
    for (const e of hd.events) {
      if (e.n <= logged) continue;
      logged = e.n;
      if (e.a === 'word') Stage.line('hd', e.hint ? `${e.cat}, nápoveda: ${e.hint}` : e.cat);
      else if (e.a === 'end') Stage.line('sys', [h('b', '', `Slovo: ${e.word}`)]);
      else Stage.line('sys', `${e.name || nameOf(e.seat)} ${TEXT[e.a](e)}`);
    }
  }
  function plus(no, text, cls = '') {
    const who = Stage.seat(no)?.querySelector('.who');
    if (!who || calm.matches) return;
    const r = who.getBoundingClientRect(), box = stage.getBoundingClientRect(), el = h('div', 'plus-points ' + cls, text);
    el.style.left = r.left - box.left + r.width / 2 + 'px'; el.style.top = r.top - box.top + 'px';
    $('fx').append(el);
    el.animate([{ opacity: 0, translate: '0 10px' }, { opacity: 1, translate: '0 -8px', offset: .2 }, { opacity: 1, translate: '0 -20px', offset: .75 }, { opacity: 0, translate: '0 -34px' }], { duration: 1500 }).onfinish = () => el.remove();
  }
  function effects(old, n, sounds) {
    for (const e of Room.fresh(old, n)) {
      if (e.a === 'hit') { sounds && play('reveal'); plus(e.seat, `+${e.p}`); }
      if (e.a === 'miss' || e.a === 'time') { sounds && play('wood'); plus(e.seat, e.c || '⏳', 'bad'); }
      if (e.a === 'wrong') { sounds && play('wood'); Stage.say(nameOf(e.seat), { text: e.text + '?', id: 'w' + e.n }, 3200); }
      if (e.a === 'cut') { sounds && play('snip'); plus(e.seat, '✂️'); }
      if (e.a === 'tie') { sounds && play('knot'); plus(e.to, '🪢', 'bad'); }
      if (e.a === 'hang') setTimeout(() => { sounds && play('trap'); if (!calm.matches) stage.animate([{ translate: '0 0' }, { translate: '0 5px' }, { translate: '0 -2px' }, { translate: '0 0' }], { duration: 260 }); }, 500);
      if (e.a === 'solve') { plus(e.seat, `+${e.p}`); sounds && play(e.seat === n.me.seat ? 'win' : 'reveal'); if (e.seat === n.me.seat && !calm.matches) Stage.sparks([50, 60]); }
    }
    const r = n.hand && n.hand.result;
    if (r && !r.cancelled && old && old.hand && !old.hand.result) {
      if (r.win.includes(n.me.seat)) { sounds && play('level'); if (!calm.matches) Stage.sparks(Stage.spot(n.me.seat).p); }
      if (n.hand.pot) for (const no of r.win) Stage.fly(r.won[no], [50, 44], Stage.spot(no).p, 300, 7);
      Stage.banner('small gold', r.win.length > 1 ? 'Remíza' : nameOf(r.win[0]), `${r.pts[r.win[0]]} bodov${n.hand.pot ? ` a ${num(r.won[r.win[0]])} žetónov` : ''}`, 3600);
    }
  }

  /* ------------------------------------------------------------ ovládanie */
  const act = (action, more = {}) => { writing = ''; field = null; return G.send('act', { action, hand: S.hand.id, seq: S.hand.seq, ...more }); };
  function keyboard(live, button) {
    const used = S.hand.used, box = h('div', 'keys');
    ROWS.forEach((r, i) => {
      const line = h('div', 'keys-row');
      for (const c of r) {
        const b = button('key' + (c in used ? (used[c] ? ' yes' : ' nope') : ''), c, '', () => act('letter', { text: c }));
        b.disabled = b.disabled || !live || c in used;
        if (c in used) b.setAttribute('aria-label', `${c}, ${used[c] ? 'je v slove' : 'nie je v slove'}`);
        line.append(b);
      }
      if (i === 2) { const b = button('key solve', 'Celé slovo', '', () => { writing = S.hand.id + '|' + S.hand.seq; G.redraw(); if (field) field.focus(); }); b.disabled = b.disabled || !live; line.append(b); }
      box.append(line);
    });
    return box;
  }
  /** Políčko na písanie. Počas písania sa neprekresľuje, inak by sa zavrela klávesnica telefónu. */
  function input(label, go, action, max, cancel) {
    const box = h('form', 'typing'), i = h('input', 'form-control'), b = h('button', 'mv r', go);
    i.maxLength = max; i.autocomplete = 'off'; i.placeholder = label; i.setAttribute('aria-label', label); i.enterKeyHint = 'send'; i.spellcheck = false; i.setAttribute('autocorrect', 'off');
    box.append(i, b);
    if (cancel) { const x = h('button', 'mv f', 'Späť'); x.type = 'button'; x.addEventListener('click', () => { writing = ''; field = null; G.redraw(); }); box.append(x); }
    box.addEventListener('submit', async e => {
      e.preventDefault();
      const text = i.value.trim();
      if (!text) return;
      const keep = writing;
      if (!await act(action, { text }) && S.legal) { writing = keep; G.redraw(); const again = document.querySelector('.typing input'); if (again) { again.value = text; again.focus(); } }
    });
    field = i;
    setTimeout(() => { if (field === i) i.focus(); }, 30);
    return box;
  }

  /** Slovo pre ostatných a nápoveda k nemu. Pri chybe políčka ostanú, ako boli. */
  let own = { word: '', hint: '' };
  function setter() {
    const box = h('form', 'typing own'), b = h('button', 'mv r', 'Dať hádať');
    const make = (key, label, max, more) => {
      const i = h('input', 'form-control');
      i.maxLength = max; i.autocomplete = 'off'; i.spellcheck = false; i.setAttribute('autocorrect', 'off'); i.placeholder = more; i.value = own[key];
      i.addEventListener('input', () => { own[key] = i.value; });
      box.append(h('label', 'slot', h('span', '', label), i));
      return i;
    };
    const word = make('word', 'Slovo', 24, 'Napríklad veterný mlyn'), hint = make('hint', 'Nápoveda', 60, 'Nepovinná, uvidia ju všetci');
    word.enterKeyHint = 'next'; hint.enterKeyHint = 'send';
    box.append(b);
    let busy = false;
    box.addEventListener('submit', async e => {
      e.preventDefault();
      if (busy) return;
      if (!word.value.trim()) { word.focus(); return; }
      if (document.activeElement === word && e.submitter !== b && !hint.value.trim()) { hint.focus(); return; }
      busy = true;
      if (await G.send('act', { action: 'word', text: word.value.trim(), hint: hint.value.trim(), hand: S.hand.id, seq: S.hand.seq })) own = { word: '', hint: '' };
      busy = false;
    });
    field = word;
    setTimeout(() => { if (field === word) word.focus(); }, 30);
    return box;
  }

  const G = {
    id: 'obesenec', name: 'Obesenec', what: 'obesenca', croupier: true,
    waiting: 'Prisadnete si hneď po skončení tejto hry.',
    send: null, redraw: null,
    spot: (turn, tall) => Room.row(turn, S.table.seats, tall ? 13 : 17),
    before(old, n) { S = n; Room.clock(n.hand); },
    draw(old, n, { moving, sounds }) {
      $('pots').replaceChildren();
      drawWord(old, moving);
      const m = $('message'), t = message();
      if (m.textContent !== t) m.textContent = t;
      if (moving) effects(old, n, sounds);
      drawLog();
    },
    state: s => s.sitOut ? 'Pauza' : s.away ? 'Odpojený' : s.inHand ? `${s.pts} b.` : 'Čaká',
    last(s) {
      const hd = S.hand;
      if (!hd || !s.inHand) return null;
      if (hd.result && !hd.result.cancelled) return hd.result.won[s.no] ? ['won', '+' + num(hd.result.won[s.no])] : null;
      if (hd.stage === 'show' && hd.shown.gain[s.no]) return ['won', `+${hd.shown.gain[s.no]} b.`];
      return s.dead ? ['fold', 'Visí'] : s.setter ? ['won', 'Vymýšľa'] : null;
    },
    hole: () => null,
    dress(who, s) {
      if (!s.inHand) return;
      const was = parts.get(s.no) || 0;
      parts.set(s.no, s.parts);
      who.append(gallows(s.parts, s.parts > was ? was : s.parts));
      who.classList.toggle('dead', !!s.dead);
    },
    key: s => [S.hand && S.hand.stage, S.hand && S.hand.shown && S.hand.shown.gain[s.no]],
    title: () => S.hand ? `Slovo ${S.hand.round} z ${S.hand.of}${S.hand.pot ? `, bank ${num(S.hand.pot)}` : ''}` : `${S.table.stake ? `Vklad ${num(S.table.stake)}` : 'Bez žetónov'}, na ${S.table.goal} slov`,
    tally: () => null,
    fixed: () => false,
    risk: () => !!S.hand && !S.hand.result && S.hand.pot > 0 && !!S.seats.find(s => s.no === S.me.seat)?.inHand,
    ruined(old, n) {
      const r = n.hand && n.hand.result;
      if (!r || r.cancelled || !old.hand || old.hand.result) return [];
      return n.seats.filter(s => s.inHand && r.pts[s.no] === 0 && !r.win.includes(s.no));
    },
    quips(old, n) {
      const out = [], hd = n.hand;
      for (const e of Room.fresh(old, n)) {
        const add = (lines, chance, delay = 700) => out.push({ lines, chance, delay, seed: hd.id + e.n * 31, no: e.seat, big: e.a === 'hang' });
        if (e.a === 'miss' && 'QWX'.includes(e.c)) add([`${e.c}? V slovenskom slove? Odvážne.`, x => `${x}, akou rečou hráme?`], 95);
        else if (e.a === 'miss') add([`${e.c} tu nemáme. Povraz áno.`, x => `${x}, pristane vám to tam hore.`], 9);
        if (e.a === 'hang') add([x => `${x} visí. Nohy od stola, prosím.`, x => `${x}, aspoň máte dobrý výhľad.`, 'Ďalší. Povrazu mám dosť.'], 60, 1300);
        if (e.a === 'tie') add([x => `${x}, takto sa strácajú priatelia.`, 'Pekný uzol. Skautský?'], 25);
        if (e.a === 'wrong') add([`„${e.text}“? Zapíšem si to do zbierky.`, 'Slovník práve zaplakal.'], 45);
        if (e.a === 'solve' && e.p >= 10) add([x => `${x} má v hlave slovník.`, 'Vy ste to slovo videli vopred, však?'], 70);
      }
      return out;
    },
    hold: () => !!field && field.isConnected && !!S.legal && (S.legal.do === 'set' || writing === S.hand.id + '|' + S.hand.seq),
    controls(inner, wait, button, me) {
      const L = S.legal, hd = S.hand;
      field = null;
      if (Room.paused(S, me, wait, button, G.send)) return true;
      if (!hd || hd.result || !me.inHand) {
        wait(h('span', '', !hd ? 'Hra sa začne, keď budú pri stole aspoň dvaja.' : hd.result ? 'Ďalšia hra sa začne o chvíľu.' : hd.pot ? 'Pridáte sa v ďalšej hre.' : 'Pridáte sa pri ďalšom slove.'), !hd && S.table.owner ? button('btn btn-primary', 'Pridať bota', '', () => G.send('bot')) : null);
      } else if (L && L.do === 'set') {
        inner.append(Room.timebar(hd), setter());
      } else if (L && L.do === 'cut') {
        inner.append(Room.timebar(hd), h('div', 'cut-row', ...(L.own ? [button('mv c', '✂️ Odstrihnúť', 'sebe', () => act('cut'))] : []), ...L.to.map(no => button('mv f', '🪢 Priviazať', nameOf(no), () => act('cut', { to: no })))));
      } else if (L && writing === hd.id + '|' + hd.seq) {
        inner.append(Room.timebar(hd), h('p', 'hint', 'Napíšte celé slovo, na dĺžňoch nezáleží. Omyl stojí dve časti postavy.'), input('Celé slovo', 'Hádať', 'solve', 45, true));
      } else if (hd.secret || hd.stage === 'set') {
        wait(h('span', '', hd.secret ? h('span', '', 'Ostatní hádajú vaše slovo ', h('b', '', hd.secret), '. Za každého obeseného máte 3 body.') : `${nameOf(hd.turn)} vymýšľa slovo.`));
      } else {
        inner.append(L ? Room.timebar(hd) : h('div', 'timebar off'), keyboard(!!L, button));
      }
      return true;
    },
  };
  const parts = new Map();
  addEventListener('keydown', e => {
    if (!S || !S.legal || S.legal.do !== 'play' || e.ctrlKey || e.metaKey || e.altKey || e.target.closest('input,textarea,.modal')) return;
    const c = PLAIN(e.key);
    if (/^[A-Z]$/.test(c) && !(c in S.hand.used)) act('letter', { text: c });
  });
  Stage.use(G);
})();
