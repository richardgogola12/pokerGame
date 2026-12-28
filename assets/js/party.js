/* Základ hier z verzie 3.0.0. Hra dodá obsah plochy, ovládanie a texty, o všetko ostatné sa postará Party.game(). */
'use strict';
const Party = (() => {
  const { h, num, toast } = UI;
  const { play, calm, stage } = Stage;
  const $ = id => document.getElementById(id);
  const flat = matchMedia('(orientation:landscape) and (min-width:500px)');
  let S = null, G = null, logged = 0, game = 0, drawn = '', panel = '', drafts = {}, draftFor = 0, field = null, O = null;

  const seat = no => S.seats.find(s => s.no === no), name = no => seat(no)?.name || 'Hráč';
  const me = () => S.me.seat, mine = () => !!S.hand && S.hand.turn === S.me.seat && !!S.legal;
  const others = () => S.seats.filter(s => s.inHand && s.no !== S.me.seat);
  const act = (action, more = {}) => G.send('act', { action, hand: S.hand.id, seq: S.hand.seq, ...more });
  /** Príkaz, ktorý platí celé kolo, aj keď sa medzitým zmenil ťah. */
  const quick = (action, more = {}) => act(action, { seq: undefined, ...more });
  /** Prekreslí ovládanie, napríklad po otvorení podponuky. */
  const redraw = (p = panel) => { panel = p; drawn = ''; G.redraw(); };
  /** Prekreslí plochu a hlásenie po zmene, ktorá sa stala iba v prehliadači. */
  const repaint = () => { if (S && S.hand && O) { O.board($('party'), S, null, false); if (!S.hand.result) $('message').textContent = O.message(S); } };
  /** Skloňovanie pri číslach: plural(3, 'bod', 'body', 'bodov'). */
  const plural = (n, one, few, many) => `${num(n)} ${n === 1 ? one : n > 1 && n < 5 ? few : many}`;
  const points = n => plural(n, 'bod', 'body', 'bodov');

  function button(cls, text, sub, fn) {
    const b = h('button', 'mv ' + cls, text, sub ? h('small', '', sub) : null);
    b.type = 'button';
    b.addEventListener('click', fn);
    return b;
  }
  const row = (...k) => h('div', 'party-row', ...k);
  const note = (t, hot) => h('p', 'party-note' + (hot ? ' hot' : ''), t);
  /** Hráči na výber. */
  function people(list, pick, on = null, sub = null) {
    return h('div', 'suspects', ...list.map(no => {
      const s = seat(no), b = h('button', 'suspect', UI.icon('a-' + s.avatar, 'avatar'), h('span', '', s.name), sub ? h('small', '', sub(s)) : null);
      b.type = 'button';
      b.setAttribute('aria-pressed', no === on);
      b.addEventListener('click', () => pick(no, b));
      return b;
    }));
  }
  /** Políčko na písanie, rozpísaný text prežije prekreslenie. */
  function entry(id, label, max) {
    const i = h('input', 'form-control');
    i.maxLength = max; i.autocomplete = 'off'; i.setAttribute('autocorrect', 'off'); i.spellcheck = false; i.placeholder = label; i.setAttribute('aria-label', label); i.enterKeyHint = 'send';
    i.value = drafts[id] || '';
    i.addEventListener('input', () => { drafts[id] = i.value; });
    field = field || i;
    return i;
  }
  /** Jedno políčko s tlačidlom. Po odoslaní ostáva klávesnica otvorená. */
  function writer(id, label, go, max, send, stay = false) {
    const i = entry(id, label, max), b = h('button', 'mv r', go), box = h('form', 'typing', i, b);
    let busy = false;
    box.addEventListener('submit', async e => {
      e.preventDefault();
      const text = i.value.trim();
      if (!text || busy) { i.focus(); return; }
      busy = true;
      drafts[id] = '';
      if (await send(text)) { if (i.isConnected) i.value = ''; } else drafts[id] = i.value;
      busy = false;
      if (stay && i.isConnected) i.focus();
    });
    return box;
  }

  function game_(o) {
    Object.assign(Stage.SOUND, o.sounds || {});
    const box = $('party');
    O = o;
    G = {
      id: o.id, name: o.name, what: o.what, botless: !!o.botless, squeeze: !!o.squeeze, croupier: true, waiting: 'Prisadnete si hneď po skončení tejto hry.', send: null, redraw: null,
      spot(turn) {
        let n = S.table.seats;
        // Kto už sedí, nepotrebuje vidieť voľné miesta a mená majú viac priestoru.
        if (S.me.seat) {
          const taken = S.seats.map(s => (s.no - S.me.seat + S.table.seats) % S.table.seats).sort((a, b) => a - b);
          if (!taken.includes(turn)) return { slot: 0, p: [50, 50, 50, 50], hidden: true };
          turn = taken.indexOf(turn);
          n = Math.max(2, taken.length);
        }
        const slot = turn < n / 2 ? 4 : 5;
        if (!flat.matches) { const x = (turn + .5) / n * 100; stage.style.setProperty('--sw', Math.min(104, stage.clientWidth / n - 3) + 'px'); return { slot: x < 50 ? 4 : 5, p: [x, 6, x, 30] }; }
        stage.style.removeProperty('--sw');
        const left = Math.ceil(n / 2), side = turn < left, i = side ? left - 1 - turn : turn - left, k = side ? left : n - left, rows = Math.max(k, 2);
        return { slot, p: [side ? 8 : 92, (i + .5) / rows * (stage.clientHeight < 400 ? 82 : 86) + 3, side ? 22 : 78, 50] };
      },
      before(old, n) {
        S = n;
        Room.clock(n.hand);
        const id = n.hand ? n.hand.id : 0;
        if (id !== draftFor) { draftFor = id; drafts = {}; panel = ''; }
        if (o.before) o.before(old, n);
      },
      draw(old, n, { moving, sounds }) {
        $('pots').replaceChildren();
        box.classList.toggle('empty', !n.hand);
        if (n.hand) o.board(box, S, moving ? old : null, moving); else { box.replaceChildren(); box.dataset.k = ''; }
        const m = $('message'), r = n.hand && n.hand.result;
        const t = !n.hand ? (n.me.seat ? `Hra sa začne, keď ${{ 2: 'budú pri stole aspoň dvaja', 3: 'budú pri stole aspoň traja', 4: 'budú pri stole aspoň štyria' }[o.min || 2]}.` : 'Vyberte si voľné miesto pri stole.')
          : r ? (r.cancelled ? 'Hra sa zrušila.' : `${r.win.length > 1 ? 'Vyhrávajú' : 'Vyhráva'} ${r.win.map(name).join(' a ')}.`) : o.message(S);
        if (m.textContent !== t) m.textContent = t;
        if (moving && n.hand) for (const e of Room.fresh(old, n)) { if (o.event) o.event(e, sounds, n); }
        if (moving) finale(old, n, sounds);
        log();
      },
      state: s => s.sitOut ? 'Pauza' : s.away ? 'Preč' : !s.inHand ? 'Čaká' : o.badge ? o.badge(s, S) : `${num(s.pts)} b.`,
      last(s) { const r = S.hand && S.hand.result; return r && !r.cancelled ? (r.won[s.no] ? ['won', '+' + num(r.won[s.no])] : null) : o.tag && S.hand && s.inHand ? o.tag(s, S) : null; },
      hole: () => null,
      dress(who, s) { if (o.dress && S.hand && s.inHand) o.dress(who, s, S); },
      key: s => [s.pts, stage.clientWidth, stage.clientHeight, S.hand && S.hand.stage, o.key ? o.key(s, S) : 0],
      title: () => S.hand ? `${o.title ? o.title(S) : `Hra ${S.hand.no}`}${S.hand.pot ? `, bank ${num(S.hand.pot)}` : ''}` : S.table.stake ? `Vklad ${num(S.table.stake)}` : 'Bez žetónov',
      tally: () => null, fixed: () => false, ruined: () => [],
      risk: () => !!S.hand && !S.hand.result && S.hand.pot > 0 && !!seat(me())?.inHand,
      quips: (old, n) => o.quips ? o.quips(old, n, Room.fresh(old, n)) : [],
      fault: e => o.fault ? o.fault(e, S) : false,
      hold() {
        const my = seat(me());
        if (!my) { drawn = ''; return false; }
        const hd = S.hand, key = JSON.stringify([hd && [hd.id, hd.stage, hd.seq, !!hd.result], S.legal, panel, my.sitOut, my.inHand, !!hd, flat.matches, o.watch ? o.watch(S) : 0]);
        if (key === drawn && document.querySelector('.controls .inner')) return true;
        drawn = key;
        return false;
      },
      controls(inner, wait, make, my) {
        const hd = S.hand, focus = document.activeElement && document.activeElement.closest('.controls') && document.activeElement.matches('input') ? document.activeElement.getAttribute('aria-label') : '';
        const free = (...a) => { const b = make(...a); b.disabled = false; return b; };
        field = null;
        if (Room.paused(S, my, wait, free, G.send)) return true;
        const list = hd && !hd.result && my.inHand ? o.panel(S, S.legal, panel) : null;
        if (list) {
          inner.append(...(hd.left !== null && !o.untimed ? [Room.timebar(hd)] : []), ...(Array.isArray(list) ? list : [list]).filter(Boolean));
          const again = focus && [...inner.querySelectorAll('input')].find(i => i.getAttribute('aria-label') === focus) || (field && flat.matches && matchMedia('(pointer:fine)').matches ? field : null);
          if (again) setTimeout(() => { if (again.isConnected) again.focus(); }, 0);
          return true;
        }
        const bot = !o.botless && S.table.owner && !hd;
        wait(h('span', '', !hd ? (o.botless ? 'Čaká sa na ďalších hráčov.' : 'Chýbajú súperi.') : hd.result ? 'Ďalšia hra sa začne o chvíľu.' : my.inHand ? (o.idle ? o.idle(S) : 'Čaká sa na ostatných.') : hd.pot ? 'Pridáte sa v ďalšej hre.' : 'Pridáte sa, len čo sa to dá.'),
          !hd ? (bot ? free('btn btn-primary', 'Pridať bota', '', () => G.send('bot')) : free('btn btn-primary', 'Pozvať', '', () => $('btn-invite').click())) : null);
        return true;
      },
    };
    function log() {
      const hd = S.hand;
      if (!hd) return;
      const id = Math.floor(hd.id / 1000);
      if (game !== id) { game = id; logged = 0; Stage.line('hd', `Hra ${hd.no}`); }
      for (const e of hd.events) {
        if (e.n <= logged) continue;
        logged = e.n;
        const t = e.a === 'leave' ? `${e.name} odchádza od stola` : e.a === 'win' ? `Vyhráva ${e.win.map(name).join(' a ')}` : o.log ? o.log(e, S) : '';
        if (t) Stage.line('sys', e.a === 'win' ? [h('b', '', t)] : t);
      }
    }
    function finale(old, n, sounds) {
      const r = n.hand && n.hand.result;
      if (!r || r.cancelled || !old || !old.hand || old.hand.result) return;
      setTimeout(() => {
        const won = r.win.includes(n.me.seat);
        if (sounds) play(won ? 'level' : 'win');
        if (won && !calm.matches) Stage.sparks([50, 60]);
        if (n.hand.pot) for (const no of r.win) Stage.fly(r.won[no], [50, 50], Stage.spot(no).p, 300, 6);
        Stage.banner('small gold', r.win.length > 1 ? 'Remíza' : name(r.win[0]), [o.pointless ? '' : points(r.pts[r.win[0]] || 0), n.hand.pot ? `${num(r.won[r.win[0]])} žetónov` : ''].filter(Boolean).join(', ') || 'Víťaz hry', 4000);
      }, o.pause || 700);
    }
    Stage.use(G);
  }
  /** Postaví obsah znova iba pri zmene kľúča. */
  function once(box, key, make) {
    const k = typeof key === 'string' ? key : JSON.stringify(key);
    if (box.dataset.k === k && box.firstChild) return false;
    box.dataset.k = k;
    const kids = make();
    box.replaceChildren(...(Array.isArray(kids) ? kids : [kids]).filter(Boolean));
    return true;
  }
  const pop = (el, delay = 0) => { if (!calm.matches && el) el.animate([{ scale: .6, opacity: 0 }, { scale: 1.08, opacity: 1, offset: .7 }, { scale: 1 }], { duration: 260, delay, fill: 'backwards' }); };
  /** Zatrasie prvkom a zavibruje, keď niečo nejde. */
  function no(el, text) { if (text) toast(text, true); if (el && !calm.matches) el.animate([{ translate: '0' }, { translate: '-7px' }, { translate: '6px' }, { translate: '-3px' }, { translate: '0' }], { duration: 240 }); }
  /** Karty v ruke: pri veľkom počte idú do dvoch radov, aby sa dali pohodlne ťuknúť. */
  function fan(cls, w, cards) {
    const n = cards.length, wide = Math.min(innerWidth - 28, 700), rows = !flat.matches && n * w * .72 > wide ? 2 : 1, per = Math.ceil(n / rows);
    const lap = per > 1 ? Math.min(4, Math.max(w * -.62, (wide - w * per) / (per - 1) - .5)) : 0;
    const line = list => { const r = h('div', `handrow ${cls}` + (w * per + lap * (per - 1) > wide + 2 ? ' many' : ''), ...list); r.style.setProperty('--lap', lap + 'px'); return r; };
    return rows === 1 ? line(cards) : h('div', 'hands', line(cards.slice(0, per)), line(cards.slice(per)));
  }
  /** Malé obrázky hráčov, ktorí si vybrali túto možnosť. */
  const voters = list => list.length ? h('span', 'who', ...list.slice(0, 6).map(s => { const i = UI.icon('a-' + s.avatar, 'avatar'); i.removeAttribute('aria-hidden'); i.setAttribute('aria-label', s.name); return i; })) : null;
  /** Hracia kocka. */
  const PIPS = { 1: [4], 2: [0, 8], 3: [0, 4, 8], 4: [0, 2, 6, 8], 5: [0, 2, 4, 6, 8], 6: [0, 2, 3, 5, 6, 8] };
  const die = v => { const d = h('span', 'ldie', ...Array.from({ length: 9 }, (_, i) => h('i', (PIPS[v] || []).includes(i) ? 'on' : ''))); d.setAttribute('role', 'img'); d.setAttribute('aria-label', `Kocka ${v || ''}`); return d; };
  Object.assign(Stage.SOUND, { dice: () => { for (let i = 0; i < 6; i++) Stage.noise(i * .07 + Math.random() * .03, .04, 1500 + Math.random() * 1500, .5); Stage.noise(.5, .06, 700, .8); }, good: () => [784, 1175].forEach((f, i) => Stage.tone(f, i * .08, .16, .12, 'triangle')), bad: () => [240, 180].forEach((f, i) => Stage.tone(f, i * .12, .18, .1, 'square')) });
  /** Poradie hráčov podľa bodov. */
  const table = (gain = null) => h('ol', 'party-table', ...S.seats.filter(s => s.inHand).sort((a, b) => b.pts - a.pts).map(s => h('li', s.no === me() ? 'me' : '', UI.icon('a-' + s.avatar, 'avatar'), h('span', '', s.name), gain ? h('i', gain[s.no] > 0 ? 'plus' : '', gain[s.no] > 0 ? '+' + num(gain[s.no]) : gain[s.no] < 0 ? '−' + num(-gain[s.no]) : '') : null, h('b', '', num(s.pts)))));
  return { game: game_, button, row, note, people, entry, writer, once, pop, no, fan, voters, die, table, act, quick, redraw, repaint, seat, name, me, mine, others, plural, points, flat, get S() { return S; }, get panel() { return panel; }, draft: (id, v) => { if (v !== undefined) drafts[id] = v; return drafts[id] || ''; } };
})();
