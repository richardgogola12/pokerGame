'use strict';
(() => {
  const { h, icon, num, api, say, toast } = UI;
  const box = document.getElementById('tables');   // na stránke výberu hry nie je
  const game = box ? box.dataset.game : '';
  const $inv = document.getElementById('invites');
  let last = '';

  // Výber podľa počtu ľudí: hry, ktoré sa v toľkých nedajú hrať, sa schovajú. Druhé ťuknutie na to isté číslo ukáže zasa všetky.
  const many = document.getElementById('howmany');
  if (many) many.addEventListener('click', e => {
    const btn = e.target.closest('button');
    if (!btn) return;
    const n = btn.getAttribute('aria-pressed') === 'true' ? 0 : +btn.value;
    let left = 0;
    for (const b of many.querySelectorAll('button')) b.setAttribute('aria-pressed', n === +b.value);
    for (const s of document.querySelectorAll('.shelf')) {
      let some = 0;
      for (const g of s.querySelectorAll('.game')) { g.hidden = n > 0 && (n < +g.dataset.min || n > +g.dataset.max); some += !g.hidden; }
      s.hidden = !some;
      document.querySelector(`.shelf-nav .${s.id}`).hidden = !some;
      left += some;
    }
    document.getElementById('howmany-note').textContent = !n ? '' : `${left} ${left === 1 ? 'hra' : left > 1 && left < 5 ? 'hry' : 'hier'} ${n === 1 ? 'pre jedného, súperov nahradia boti' : `pre ${n}${n === 8 ? ' a viac' : ''} hráčov`}.`;
  });

  const stakes = t => (t.game !== 'poker' ? (t.game === 'blackjack' ? 'Stávka od ' + num(t.entry) : t.entry ? 'Vklad ' + num(t.entry) + ' na každú hru' : 'Bez žetónov') : t.tour ? (t.entry ? 'Turnaj, vstup ' + num(t.entry) : 'Turnaj, vstup zadarmo') : `Blindy ${num(t.sb)}/${num(t.bb)}, vklad od ${num(t.min)}`) + (t.private ? ', súkromný' : '');

  function tableCard(t) {
    const wrap = h('div', 'mini-wrap', h('div', 'mini', h('b', '', t.game !== 'poker' ? (t.entry ? num(t.entry) : 'Voľná hra') : t.tour ? 'Turnaj' : `${num(t.sb)}/${num(t.bb)}`), h('span', '', t.running ? 'práve sa hrá' : `${t.players.length} z ${t.seats} miest`)));
    for (let i = 0; i < t.seats; i++) {
      const p = t.players.find(x => x.no === i + 1);
      const a = Math.PI / 2 + i / t.seats * 2 * Math.PI;
      const s = h('span', 'mini-seat', p ? icon('a-' + p.avatar, 'avatar') : null);
      if (p) { s.style.border = '0'; s.title = p.name; }
      s.style.left = 50 + 43 * Math.cos(a) + '%';
      s.style.top = 50 + 38 * Math.sin(a) + '%';
      wrap.append(s);
    }
    const a = h('a', 'tcard', wrap, h('h2', '', t.name),
      h('p', '', t.mine ? 'Tu sedíte, vrátiť sa k hre' : `${t.game !== 'poker' ? (t.game === 'blackjack' ? 'Stávka od ' + num(t.entry) : t.entry ? 'Vklad na každú hru' : 'Bez žetónov') : t.tour ? (t.entry ? 'Vstup ' + num(t.entry) : 'Vstup zadarmo') : `Vklad ${num(t.min)} až ${num(t.max)}`}${t.private ? ', súkromný' : ''}`));
    a.href = 'table.php?t=' + encodeURIComponent(t.code);
    return a;
  }

  function freeRow(t) {
    const a = h('a', 'free-row', h('b', '', t.name), h('span', '', stakes(t)), h('span', 'free-seats', t.seats + (t.seats > 4 ? ' miest' : ' miesta')));
    a.href = 'table.php?t=' + encodeURIComponent(t.code);
    return a;
  }

  function drawInvites(list) {
    $inv.replaceChildren(...list.map(i => {
      const go = h('a', 'btn btn-sm btn-primary', 'Prisadnúť'), hide = h('button', 'btn btn-sm btn-outline-light', 'Skryť');
      go.href = 'table.php?t=' + encodeURIComponent(i.code);
      const row = h('div', 'install-hint', icon('a-' + i.avatar, 'avatar'), h('span', 'grow', h('b', '', i.sender), ` vás pozýva ${i.kind === 'sng' ? 'na turnaj' : { faraon: 'na faraóna,', sedma: 'na krížovú sedmu,', blackjack: 'na blackjack,', obesenec: 'na obesenca,', kreslenie: 'na kreslenie a hádanie,', zolik: 'na žolíka,', clovece: 'na hru Človeče, nehnevaj sa,', futbal: 'na slovný futbal s bombou,', spion: 'na hru Kto je špión,', mesto: 'na Meno, mesto, zviera, vec,' }[i.kind] || 'k stolu'} ${i.name}`), hide, go);
      hide.addEventListener('click', async () => { row.remove(); try { await api('hideinvite', { id: i.id }); } catch (e) { say(e); } });
      return row;
    }));
  }

  // Počítadlo dobehne na novú výšku, aby bolo vidno, ako jackpot rastie.
  let shown = 0, spin = 0;
  function drawJackpot({ amount, last }) {
    const out = document.getElementById('jackpot-sum'), from = shown || Math.max(0, amount - 400), t0 = performance.now();
    shown = amount;
    cancelAnimationFrame(spin);
    const step = t => { const k = Math.min(1, (t - t0) / 1200); out.textContent = num(Math.round(from + (amount - from) * (1 - (1 - k) ** 3))); if (k < 1) spin = requestAnimationFrame(step); };
    if (matchMedia('(prefers-reduced-motion: reduce)').matches || from === amount) out.textContent = num(amount); else spin = requestAnimationFrame(step);
    document.getElementById('jackpot-last').textContent = last ? `Naposledy vyhral hráč ${last.name}: ${num(last.amount)} (${last.hand})` : 'Vyhrá ho ten, kto vyloží poker alebo postupku v jednej farbe.';
  }

  async function load() {
    try {
      const d = await api('lobby', null, { hra: game });
      for (const w of document.querySelectorAll('[data-wallet]')) w.textContent = num(d.chips);
      drawInvites(d.invites);
      if (!box) return setTimeout(load, document.hidden ? 20000 : 5000);
      if (game === 'poker') drawJackpot(d.jackpot);
      const key = JSON.stringify(d.tables);
      if (key !== last) {
        last = key;
        // Hore stoly, pri ktorých niekto sedí, prázdne verejné stoly pod nimi v krátkom zozname.
        const full = d.tables.filter(t => t.mine || t.players.length), free = d.tables.filter(t => !full.includes(t));
        box.replaceChildren(...(d.tables.length ? [...full.map(tableCard), free.length ? h('section', 'free-list', h('h2', '', full.length ? 'Voľné stoly' : 'Nikto práve nehrá, sadnite si k voľnému stolu'), ...free.map(freeRow)) : '']
          : [h('div', 'empty', h('h2', '', 'Žiadny stôl zatiaľ nie je otvorený'), h('p', 'muted', 'Založte si vlastný a pošlite kamarátom odkaz.' + (document.querySelector('[name=bots]') ? ' Ak je vás málo, k stolu si pridáte botov.' : '')))]));
      }
    } catch (e) { if (e.game) say(e); }
    setTimeout(load, document.hidden ? 20000 : 5000);
  }
  load();

  if (!box) return;
  const bonus = document.getElementById('bonus');
  let ready = Date.now() + bonus.dataset.left * 1000;
  function drawBonus() {
    const s = Math.ceil((ready - Date.now()) / 1000);
    bonus.disabled = s > 0;
    bonus.textContent = s > 0 ? `Žetóny zadarmo o ${Math.floor(s / 3600)}:${String(Math.floor(s / 60) % 60).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}` : `Vziať ${num(bonus.dataset.amount)} žetónov zadarmo`;
  }
  drawBonus();
  setInterval(drawBonus, 1000);
  bonus.addEventListener('click', async () => {
    bonus.disabled = true;
    try {
      const d = await api('bonus', {});
      ready = Date.now() + 4 * 3600e3;
      for (const w of document.querySelectorAll('[data-wallet]')) w.textContent = num(d.chips);
      toast(`Pribudlo vám ${num(d.bonus)} žetónov.`);
    } catch (e) { say(e); }
    drawBonus();
  });

  const form = document.getElementById('create-form');
  const priv = document.getElementById('f-private');
  priv.addEventListener('change', () => { document.getElementById('f-pass-box').hidden = !priv.checked; });
  function drawKind() {
    const kind = new FormData(form).get('kind');
    if (game !== 'poker') return;
    for (const el of form.querySelectorAll('[data-only]')) el.hidden = el.dataset.only !== kind;
    document.getElementById('kind-note').textContent = kind === 'sng' ? 'Rovnaký štart pre všetkých, blindy rastú a hrá sa do posledného hráča.' : 'Každý si prinesie vlastné žetóny a môže kedykoľvek odísť.';
  }
  for (const r of form.querySelectorAll('[name=kind]')) r.addEventListener('change', drawKind);
  drawKind();
  form.addEventListener('submit', async e => {
    e.preventDefault();
    const f = new FormData(form), btn = form.querySelector('.modal-footer .btn');
    btn.disabled = true;
    try {
      const d = await api('create', { kind: f.get('kind'), entry: +f.get('entry'), level: +f.get('level'), name: f.get('name'), blind: +f.get('blind'), seats: +f.get('seats'), turn: +f.get('turn'), bots: !!f.get('bots'), fun: !!f.get('fun'), bomb: +f.get('bomb'), seven: !!f.get('seven'), twice: !!f.get('twice'), stake: +f.get('stake'), goal: +f.get('goal'), mode: +f.get('mode'), red: !!f.get('red'), green: !!f.get('green'), private: priv.checked, password: priv.checked ? f.get('password') : '' });
      location.href = 'table.php?t=' + d.code;
    } catch (err) { say(err); btn.disabled = false; }
  });
})();
