/* Živá hra. Server rozhoduje o všetkom, prehliadač iba kreslí stav a posiela ťahy. */
'use strict';
(() => {
  const { h, icon, num, chips, toast, api } = UI;
  const say2 = UI.say;
  const { play, pref, line, say, stage } = Stage;
  const $ = id => document.getElementById(id);
  const code = $('room').dataset.code;
  const game = Stage.game;   // iná hra než poker, pozri faraon.js a sedma.js

  let S = null;            // posledný stav zo servera
  let chatId = 0;
  let busy = false, raising = false, raiseTo = 0, preFold = false;

  /* Lišty prehliadača na Androide vedia prekryť spodok stránky. Stôl má preto presne takú výšku, akú naozaj vidno. */
  const view = window.visualViewport;
  function fit() {
    const typing = document.activeElement && document.activeElement.matches('input:not([type=range]):not([type=checkbox]),textarea');
    // Safari pri písaní posúva celú stránku, stôl sa preto posunie do časti, ktorú naozaj vidno.
    const keep = typing && game && game.squeeze && document.activeElement.closest('.typing');
    if (typing && !keep) return; // otvorená klávesnica
    const seen = Math.round(view.height * view.scale);
    // Pri kreslení sa plátno zmenší, aby bolo pri písaní vidno celé.
    document.body.classList.toggle('squeezed', !!keep && seen < window.screen.height * .72);
    if (keep) { window.scrollTo(0, 0); document.body.style.height = seen + 'px'; slide(); return; }
    if (window.scrollY) window.scrollTo(0, 0);
    document.body.style.top = '';
    document.body.style.height = seen < window.innerHeight + 1 && seen > 200 ? seen + 'px' : '';
  }
  function slide() { document.body.style.top = view.offsetTop > 1 ? Math.round(view.offsetTop) + 'px' : ''; }
  if (view) {
    view.addEventListener('resize', fit);
    view.addEventListener('scroll', () => { if (document.body.classList.contains('squeezed')) slide(); });
    addEventListener('resize', fit);
    addEventListener('focusin', () => setTimeout(fit, 300));
    addEventListener('focusout', () => setTimeout(fit, 300));
    fit();
  }

  // Ťuknutie na tlačidlo pri políčku nesmie zavrieť klávesnicu, Safari by ju potom samo neotvorilo.
  addEventListener('mousedown', e => {
    const b = e.target.closest('.typing button'), on = document.activeElement;
    if (b && on && on.matches('input') && b.closest('.typing').contains(on)) e.preventDefault();
  });

  let lock = null;
  async function keepAwake() {
    const want = S && S.me.seat && !document.hidden;
    try {
      if (want && !lock && navigator.wakeLock) { lock = await navigator.wakeLock.request('screen'); lock.addEventListener('release', () => { lock = null; }); }
      else if (!want && lock) await lock.release();
    } catch { lock = null; }
  }

  /* ------------------------------------------------------------ sieť */
  /* Server s odpoveďou počká, kým sa pri stole niečo stane, takže ťah druhého hráča príde hneď.
     Keď čakanie nejde alebo hosting pri ňom nestíha, prehliadač sa na chvíľu vráti k častým otázkam. */
  let timer = 0, fails = 0, turn = 0, stop = null;
  let slow = 0, askUntil = 0;
  async function poll() {
    clearTimeout(timer);
    if (stop) stop.abort();
    const mine = ++turn, ctl = stop = new AbortController();
    const wait = !document.hidden && S && performance.now() > askUntil;
    const from = performance.now(), limit = setTimeout(() => ctl.abort(), 12000);
    let next = 0;
    try {
      const d = await api('state', null, { t: code, v: S ? S.v : 0, chat: chatId, ...(document.hidden ? { h: 1 } : wait ? { w: 1 } : {}), ...(game && game.query ? game.query() : {}) }, ctl.signal);
      if (mine !== turn) return;
      fails = 0;
      $('offline').hidden = true;
      if (!d.same && !(S && d.v === S.v)) apply(d);
      if (game && game.data) game.data(d);
      if (wait) {
        const waited = d.waited || 0;
        slow = performance.now() - from - waited > 1500 ? slow + 1 : 0;
        if (slow > 2) { slow = 0; askUntil = performance.now() + 120000; }
        if (!d.same || waited > 150 || (d.ink && d.ink.data)) next = 40;
      }
    } catch (e) {
      if (mine !== turn) return;
      if (e.game && e.status < 500 && e.status !== 401) { $('offline').textContent = e.message; $('offline').hidden = false; timer = setTimeout(poll, 15000); return; }
      if (++fails > 1) $('offline').hidden = false;
      if (wait) askUntil = performance.now() + 20000;
    } finally { clearTimeout(limit); }
    const active = S && S.hand;
    timer = setTimeout(poll, fails ? Math.min(8000, 1000 * fails) : document.hidden ? 4000 : next || (active ? (game && game.pace ? game.pace() : 900) : 1800));
  }
  document.addEventListener('visibilitychange', () => {
    keepAwake();
    // Server sa hneď dozvie, že sa hráč nepozerá, a pri ťahu mu pošle upozornenie.
    if (document.hidden) fetch(`api.php?do=state&h=1&v=${S ? S.v : 0}&t=${code}`, { keepalive: true }).catch(() => {});
    else poll();
  });
  addEventListener('online', poll);

  async function send(action, body = {}) {
    if (busy) return null;
    busy = true;
    drawControls();
    try {
      const d = await api(action, { t: code, chat: chatId, ...body });
      apply(d);
      return d;
    } catch (e) { if (!(e.status === 400 && game && game.fault && game.fault(e))) say2(e); poll(); return null; }
    finally { busy = false; drawControls(); }
  }
  if (game) { game.send = send; game.redraw = () => drawControls(); }
  Fun.connect(async (what, body) => apply(await api(what, { t: code, chat: chatId, ...body })));
  const act = (action, amount = 0) => { raising = false; return send('act', { action, amount, hand: S.hand.id, seq: S.hand.seq }); };

  /* ------------------------------------------------------------ prijatie stavu */
  let levelAt = 0;
  function apply(n) {
    if (S && n.v < S.v) return;
    const old = S;
    S = n;
    const hd = n.hand, ohd = old && old.hand;
    const newHand = hd && (!ohd || ohd.id !== hd.id);
    const wasMine = old && old.legal;
    if (newHand || !n.legal || !wasMine || ohd.seq !== hd.seq) raising = false;
    if (newHand) preFold = false;
    Stage.apply(n);
    if (old && n.me.level.level > old.me.level.level) levelUp(n.me.level.level);
    if (n.tour) levelAt = performance.now() + n.tour.nextIn * 1000;
    if (old && old.table.name !== n.table.name) $('table-name').textContent = n.table.name;
    drawTitle();
    drawChat(n.chat, !old);
    drawMenu();

    if (n.legal && !wasMine) {
      if (preFold) { preFold = false; const a = n.legal.check ? 'check' : 'fold'; setTimeout(() => { if (S.legal && !busy) act(a); }, 250); }
      else { play('turn'); if (navigator.vibrate && old) { try { navigator.vibrate([90, 60, 90]); } catch { /* nepodporované */ } } }
    }
    document.title = `${n.legal ? 'Ste na ťahu!' : n.table.name} | ${game ? game.name : 'Poker'} s kamarátmi`;
    drawControls();
    keepAwake();
  }
  /* ------------------------------------------------------------ úrovne a kasína */
  const UNLOCKS = JSON.parse($('room').dataset.unlocks);
  function levelUp(level) {
    // Najprv dobehnú žetóny z banku, až potom oslava.
    setTimeout(() => {
      play('level');
      Stage.rain(24, 900);
      Stage.banner('', `Úroveň ${level}`, `+${num(500 * level)} žetónov na účet${UNLOCKS[level] ? `. Máte ${UNLOCKS[level]}.` : ''}`, 4200);
    }, S.hand && S.hand.result && (S.hand.result.jackpot || S.hand.result.seven) ? 7000 : 2200);
  }
  function drawCasinos() {
    const L = S.me.level;
    $('casino-level').textContent = `Máte úroveň ${L.level}. Do ďalšej chýba ${num(L.to - L.xp)} bodov.`;
    for (const b of document.querySelectorAll('[data-casino]')) { const open = L.level >= +b.dataset.level; b.disabled = !open; b.querySelector('small').hidden = open; }
  }
  $('m-casino').addEventListener('click', () => { if (S) { drawCasinos(); modal('casino').show(); } });
  for (const b of document.querySelectorAll('[data-casino]')) b.addEventListener('click', async () => {
    try {
      await api('casino', { casino: b.dataset.casino });
      document.body.className = document.body.className.replace(/\bcasino-\w+/, `casino-${b.dataset.casino}`);
      for (const x of document.querySelectorAll('[data-casino]')) x.setAttribute('aria-pressed', x === b);
      modal('casino').hide();
    } catch (e) { say2(e); }
  });

  function drawTitle() {
    if (!S) return;
    const T = S.tour;
    const soon = S.table.bombIn && S.table.bombIn <= 5 ? S.table.bombIn : 0;
    const extra = S.hand && S.hand.bomb ? 'bomb pot' : soon ? `bomb pot ${soon === 1 ? 'v ďalšej hre' : `o ${soon} ${soon < 5 ? 'hry' : 'hier'}`}` : S.hand && !T ? `hra ${S.hand.no}` : '';
    let text = game ? game.title() : `Blindy ${num(S.table.sb)}/${num(S.table.bb)}${extra ? ', ' + extra : ''}`;
    if (T && T.state === 'on') {
      const s = Math.max(0, Math.ceil((levelAt - performance.now()) / 1000));
      text += `, o ${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')} už ${num(T.nextSb)}/${num(T.nextSb * 2)}`;
    }
    if ($('blinds').textContent !== text) $('blinds').textContent = text;
  }
  setInterval(drawTitle, 1000);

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
    if (!S || (game && game.hold && game.hold())) return; // rozpísané slovo sa nesmie zmazať
    const inner = h('div', 'inner');
    const me = S.seats.find(s => s.no === S.me.seat && !s.gone);
    const L = S.legal, hd = S.hand;
    const wait = (...k) => inner.append(h('div', 'wait', ...k));

    const T = S.tour;
    if (game && me && game.controls(inner, wait, button, me)) {
      // ovládanie nakreslila iná hra
    } else if (T && T.state === 'done') {
      wait(h('span', '', T.myPlace ? `Skončili ste na ${T.myPlace}. mieste.` : 'Turnaj sa skončil.'), T.myPlace || S.table.owner ? button('btn btn-primary', 'Otvoriť nové kolo', '', () => send('again')) : null);
    } else if (T && T.state === 'on' && (!S.me.seat || !me)) {
      wait(h('span', '', T.myPlace ? `Skončili ste na ${T.myPlace}. mieste. Môžete sa pozerať ďalej.` : 'Turnaj už beží, môžete sa pozerať.'));
    } else if (S.me.waiting) {
      wait(h('span', '', game && game.waiting || 'Prisadnete si hneď po skončení tejto hry.'), button('btn btn-outline-light', 'Zrušiť', '', () => send('unwait')));
    } else if (!S.me.seat || !me) {
      wait(h('span', '', S.me.chips >= S.table.minBuyin ? `Pozeráte sa. Na účte máte ${num(S.me.chips)} žetónov.` : `K stolu treba aspoň ${num(S.table.minBuyin)} žetónov, na účte máte ${num(S.me.chips)}.`),
        S.me.chips >= S.table.minBuyin && freeSeat() ? button('btn btn-primary', 'Prisadnúť', '', () => openBuyin(freeSeat())) : null);
    } else if (T && T.state === 'wait') {
      wait(h('span', '', S.table.owner ? (T.players < 2 ? 'Na začiatok treba aspoň dvoch hráčov.' : 'Začnite, keď budete všetci.') : 'Čaká sa, kým sa turnaj začne.'),
        S.table.owner && T.players < S.table.seats ? button('btn btn-outline-light', 'Pridať bota', '', () => send('bot')) : null,
        S.table.owner && T.players > 1 ? button('btn btn-primary', 'Začať turnaj', '', () => send('start')) : null);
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
      wait(h('span', '', T ? 'Máte pauzu. Blindy sa platia ďalej a karty sa skladajú samy.' : me.stack + me.pending ? 'Máte pauzu, karty nedostávate.' : 'Došli vám žetóny.'),
        T || me.stack + me.pending ? button('btn btn-primary', 'Vrátiť sa do hry', '', () => send('sitout', { out: false }))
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
    if (raising && box.querySelector('.raise-box') && !busy) return;
    box.replaceChildren(inner);
  }

  function raisePanel(L) {
    const hd = S.hand;
    const me = S.seats.find(s => s.no === S.me.seat);
    const cur = Math.max(0, ...S.seats.map(s => s.bet || 0));
    const potBet = f => clamp(Math.round(cur + (hd.pot + Math.max(0, cur - (me.bet || 0))) * f), L);
    const box = h('div', 'raise-box'), pre = h('div', 'presets');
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
    if (game && game.free) return game.free();
    for (let i = 1; i <= S.table.seats; i++) if (!S.seats.some(s => s.no === i)) return i;
    // Bot miesto prenechá, pri rozohranej hre až po jej skončení.
    const bot = !S.tour && S.seats.find(s => s.bot);
    return bot ? bot.no : 0;
  }

  addEventListener('keydown', e => {
    if (e.target.closest('input,textarea,.modal') || e.ctrlKey || e.metaKey || e.altKey || !S || !S.legal || busy || game) return;
    const k = e.key.toLowerCase();
    if (k === 'f') act('fold');
    else if (k === 'c') act(S.legal.check ? 'check' : 'call');
    else if (k === 'r') $('raise-go')?.click();
    else if (k === 'escape' && raising) { raising = false; $('controls').replaceChildren(); drawControls(); }
  });

  /* ------------------------------------------------------------ vklad */
  const modal = id => bootstrap.Modal.getOrCreateInstance($(id));
  let buyinSeat = 0;
  function openBuyin(seat) {
    if (game) { send('sit', { seat }); return; } // vklad sa platí až pri rozdaní
    if (S.tour) {
      buyinSeat = seat;
      const e = S.tour.entry;
      $('buyin-h').textContent = e ? 'Prihlásiť sa do turnaja?' : 'Turnaj zadarmo';
      $('buyin-go').textContent = e ? `Zaplatiť vstup ${num(e)}` : 'Prihlásiť sa';
      $('buyin-note').textContent = `Všetci začínajú s ${num(S.tour.stack)} turnajovými žetónmi. Do začiatku sa môžete odhlásiť a vstup sa vráti.`;
      const r = $('buyin-range');
      r.hidden = true; r.min = r.max = e; r.value = e;
      drawBuyin();
      modal('buyin').show();
      return;
    }
    $('buyin-range').hidden = false;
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
    if (S.tour) return S.tour.entry;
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

  /* ------------------------------------------------------------ chat */
  function drawChat(list, first) {
    for (const m of list) {
      if (m.id <= chatId) continue;
      chatId = m.id;
      const [item, ...who] = m.message.split(' '), target = who.join(' ');
      line(m.kind === 'throw' || m.kind === 'hen' ? 'sys' : '', m.kind === 'hen' ? `${m.name} má sliepku a ${num(+m.message)} žetónov` : m.kind === 'throw' ? `${m.name}: ${item} pre hráča ${target}` : [h('b', '', m.name + ': '), m.message]);
      if (first || m.kind === 'hen') continue;
      if (!m.mine && !$('side').classList.contains('open') && m.kind === 'text') $('unread').hidden = false;
      // Boti odpovedajú až po chvíli, aby to vyzeralo prirodzene.
      const bot = S.seats.some(s => s.name === m.name && s.bot);
      if (m.kind === 'throw') Stage.hurl(m.name, target, item, bot ? 1700 : 0);
      else if (bot) setTimeout(() => (m.kind === 'emote' ? Stage.react(m.name, m.message) : say(m.name, { text: m.message, id: m.id }, 4500)), 1100);
      else if (m.kind === 'emote') Stage.react(m.name, m.message);
      else say(m.name, { text: m.message.length > 60 ? m.message.slice(0, 58) + '…' : m.message, id: m.id }, 4500);
    }
  }
  // Reakcie sú v chate aj pri stole, na telefóne je chat zatvorený.
  const reactions = on => { $('react-list').hidden = !on; $('btn-react').setAttribute('aria-expanded', on); };
  for (const x of ['👍', '👏', '😂', '😮', '😎', '😡', '🍀', '🤔']) {
    for (const box of [$('emotes'), $('react-list')]) {
      const b = h('button', '', x); b.type = 'button';
      b.addEventListener('click', () => { reactions(false); chat('emote', x); });
      box.append(b);
    }
  }
  $('btn-react').addEventListener('click', () => reactions($('react-list').hidden));
  addEventListener('pointerdown', e => { if (!e.target.closest('#react')) reactions(false); });

  /* ------------------------------------------------------------ hráč: kto to je a čo po ňom hodiť */
  const person = $('person');
  const ITEMS = Object.entries(JSON.parse($('room').dataset.items));
  const closePerson = () => { person.hidden = true; };
  function openPerson(no) {
    const s = S.seats.find(x => x.no === no && !x.gone);
    if (!s) return;
    reactions(false);
    const x = h('button', 'btn-close'); x.type = 'button'; x.setAttribute('aria-label', 'Zavrieť');
    x.addEventListener('click', closePerson);
    const level = s.bot ? h('span', `stars s${s.stars}`, ['', 'ľahký súper', 'stredný súper', 'ťažký súper'][s.stars]) : null;
    person.replaceChildren(h('div', 'person-head', icon('a-' + s.avatar, 'avatar'), h('div', '', h('b', '', s.name), h('span', '', s.bot ? s.title : `Úroveň ${s.level}`, level)), x),
      ...(s.bot ? [h('p', '', s.about)] : []),
      S.me.seat ? h('div', 'throws', ...ITEMS.map(([item, [name, from]]) => {
        const b = h('button', '', h('span', '', item), h('small', '', S.me.level.level < from ? `úroveň ${from}` : name)); b.type = 'button';
        b.disabled = S.me.level.level < from;
        b.setAttribute('aria-label', `Hodiť ${name}, ${s.name}`);
        b.addEventListener('click', async () => {
          closePerson();
          try { apply(await api('throw', { t: code, chat: chatId, seat: no, item })); } catch (e) { say2(e); }
        });
        return b;
      })) : h('p', 'muted', 'Hádzať môže iba ten, kto sedí pri stole.'),
      ...(game && s.bot && !S.me.seat && !S.me.waiting ? [button('btn btn-primary w-100', 'Sadnúť si na toto miesto', '', () => { closePerson(); openBuyin(no); })] : []));
    person.hidden = false;
  }
  Stage.on.person = openPerson;
  addEventListener('pointerdown', e => { if (!e.target.closest('#person')) closePerson(); });
  addEventListener('keydown', e => { if (e.key === 'Escape') closePerson(); });

  async function chat(kind, message) {
    try { apply(await api('chat', { t: code, chat: chatId, kind, message })); return true; } catch (e) { say2(e); return false; }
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
    $('m-config').parentElement.hidden = !S.table.owner || !!(S.tour && S.tour.state !== 'wait');
    if (S.tour) { $('m-topup').parentElement.hidden = true; if (S.tour.state !== 'wait') $('m-bot').parentElement.hidden = true; if (S.tour.state !== 'on') $('m-sitout').parentElement.hidden = true; }
    $('m-leave').textContent = !S.tour ? 'Odísť od stola' : S.tour.state === 'on' ? 'Vzdať turnaj' : 'Odhlásiť sa z turnaja';
    if (me) $('m-sitout').textContent = me.sitOut ? 'Vrátiť sa do hry' : 'Dať si pauzu';
    $('m-sound').textContent = pref.sound ? 'Vypnúť zvuk' : 'Zapnúť zvuk';
    $('react').hidden = !me;
    if (game) { $('m-topup').parentElement.hidden = true; $('m-four').parentElement.hidden = !game.four; if (game.botless) $('m-bot').parentElement.hidden = true; }
    $('m-four').textContent = pref.four ? 'Dvojfarebné karty' : 'Štvorfarebné karty';
    stage.classList.toggle('four', pref.four);
  }
  $('m-topup').addEventListener('click', () => openBuyin(0));
  $('m-sitout').addEventListener('click', () => { const me = S.seats.find(s => s.no === S.me.seat); send('sitout', { out: !me.sitOut }); });
  $('m-bot').addEventListener('click', () => send('bot'));
  $('m-sound').addEventListener('click', () => { UI.prefs.set('poker-sound', pref.sound ? '0' : '1'); drawMenu(); });
  $('m-four').addEventListener('click', () => { UI.prefs.set('poker-four', pref.four ? '0' : '1'); drawMenu(); });
  let confirmLeave = false;
  $('m-leave').addEventListener('click', async () => {
    if (S.tour && S.tour.state === 'on' && !confirmLeave) { confirmLeave = true; setTimeout(() => { confirmLeave = false; }, 6000); toast('Naozaj vzdať turnaj? Zvoľte to v ponuke ešte raz.'); return; }
    if (game && !confirmLeave && game.risk()) { confirmLeave = true; setTimeout(() => { confirmLeave = false; }, 6000); toast(game.leaveNote || 'Ak odídete teraz, vklad ostane v banku. Zvoľte to v ponuke ešte raz.'); return; }
    const tour = S.tour, d = await send('leave');
    if (d) toast(d.left ? (tour ? 'Ste odhlásení a vstup máte späť na účte.' : game ? 'Odišli ste od stola.' : 'Odišli ste od stola. Žetóny máte späť na účte.') : 'Odídete hneď po skončení tejto hry.');
  });

  /* ------------------------------------------------------------ pozvánka */
  const url = new URL('table.php?t=' + code, location.href).href;
  $('invite-url').value = url;
  $('btn-invite').addEventListener('click', async () => {
    modal('invite').show();
    try {
      const { friends } = await api('friends');
      const here = new Set(S ? S.seats.filter(s => !s.gone).map(s => s.name) : []);
      const list = friends.filter(f => !here.has(f.name));
      $('invite-friends').replaceChildren(...list.map(f => {
        const b = button('btn btn-primary btn-sm', 'Pozvať', '', async () => {
          b.disabled = true;
          try { await api('invite', { t: code, name: f.name }); b.textContent = 'Pozvánka odoslaná'; } catch (e) { say2(e); b.disabled = false; }
        });
        return h('li', '', icon('a-' + f.avatar, 'avatar'), h('span', '', f.name, h('small', f.online ? 'on' : '', f.playing ? 'hrá pri stole' : f.online ? 'online' : 'offline')), b);
      }));
      $('invite-none').hidden = list.length > 0;
    } catch (e) { say2(e); }
  });
  if (navigator.share) {
    $('invite-share').hidden = false;
    $('invite-share').addEventListener('click', () => navigator.share({ title: game ? game.name : 'Poker', text: `Poď si zahrať ${game ? game.what : 'poker'}, sedím pri stole:`, url }).catch(() => {}));
  }

  /* ------------------------------------------------------------ nastavenia stola, iba zakladateľ */
  const cfg = $('config-form');
  if (cfg) {
    $('m-config').addEventListener('click', () => { if ($('f-bots')) $('f-bots').checked = S.table.autoBots; modal('config').show(); });
    $('f-private').addEventListener('change', () => { $('f-pass-box').hidden = !$('f-private').checked; });
    cfg.addEventListener('submit', async e => {
      e.preventDefault();
      const f = new FormData(cfg);
      const d = await send('config', {
        name: f.get('name'), blind: +f.get('blind'), level: +f.get('level'), seats: +f.get('seats'), turn: +f.get('turn'), bots: !!f.get('bots'), fun: !!f.get('fun'), bomb: +f.get('bomb'), seven: !!f.get('seven'), twice: !!f.get('twice'), stake: +f.get('stake'), goal: +f.get('goal'), mode: +f.get('mode'), red: !!f.get('red'), green: !!f.get('green'),
        private: $('f-private').checked, password: f.get('password'), nopass: !!f.get('nopass'),
      });
      if (!d) return;
      modal('config').hide();
      $('f-pass').value = '';
      $('table-name').textContent = d.table.name;
      toast(d.hand && d.hand.stage !== 'done' ? `Uložené. ${game ? 'Vklad sa zmení' : 'Blindy sa zmenia'} od ďalšej hry.` : 'Nastavenia sú uložené.');
    });
    let sure = false;
    $('config-close').addEventListener('click', async () => {
      if (!sure) { sure = true; $('config-close').textContent = `Naozaj zatvoriť a vrátiť všetkým ${game ? 'vklady' : 'žetóny'}?`; setTimeout(() => { sure = false; $('config-close').textContent = 'Zatvoriť stôl'; }, 5000); return; }
      try { await api('close', { t: code }); location.href = 'lobby.php?hra=' + (game ? game.id : 'poker'); } catch (err) { say2(err); }
    });
  }

  Stage.on.sit = openBuyin;
  Stage.on.kick = async seat => {
    const auto = S.table.autoBots && !S.tour, d = await send('kick', { seat });
    if (d && auto && !d.table.autoBots) toast('Bot odchádza a ďalší sa už nedoplnia. Zapnete to v nastaveniach stola.');
  };
  poll();
})();
