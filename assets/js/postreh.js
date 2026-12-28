/* Postreh: farby sa menia podľa času od servera, reakciu meria prehliadač od okamihu, keď sa zelená naozaj ukázala. */
'use strict';
(() => {
  const { h, num } = UI, P = Party;
  const { play, buzz, tone } = Stage;
  let btn = null, timers = [], shownAt = 0, color = '', round = '', tapped = null, early = false;
  const clear = () => { timers.forEach(clearTimeout); timers = []; };
  function paint(c) {
    color = c;
    if (!btn) return;
    btn.className = 'reflex ' + (tapped !== null ? (early ? 'early' : 'done') : { r: '', y: 'y', b: 'bl', g: 'go' }[c]);
    const t = tapped !== null ? (early ? ['Priskoro!', 'Bod dolu. Čakajte na ďalšie kolo.'] : [`${num(tapped)} ms`, 'Čaká sa na ostatných.']) : { r: ['Čakajte', 'Ťuknite, až keď bude zelená'], y: ['Žltá', 'Toto nie je zelená!'], b: ['Modrá', 'Ani toto nie je zelená!'], g: ['ŤUK!', ''] }[c];
    btn.replaceChildren(h('b', '', t[0]), h('span', '', t[1]));
  }
  function green() {
    // Čas beží od snímky, v ktorej je zelená už na obrazovke.
    paint('g');
    requestAnimationFrame(t => { shownAt = t; });
  }
  async function tap(e) {
    if (e) e.preventDefault();
    if (tapped !== null || !P.S.hand || !P.seat(P.me())?.inHand || !P.S.legal) return;
    const now = e && e.timeStamp > 0 && e.timeStamp <= performance.now() ? e.timeStamp : performance.now();
    early = color !== 'g' || !shownAt;
    tapped = early ? 0 : Math.max(1, Math.round(now - shownAt));
    paint(color);
    play(early ? 'bad' : 'good'); buzz(early ? 150 : 20);
    // Stav sa medzitým mohol na serveri posunúť, preto sa skúsi aj druhý raz.
    if (!(await P.quick('tap', { ms: early ? 0 : tapped }))) setTimeout(() => P.quick('tap', { ms: early ? 0 : tapped }), 500);
  }
  document.addEventListener('keydown', e => { if ((e.key === ' ' || e.key === 'Enter') && btn && btn.isConnected && !e.repeat && !/INPUT|TEXTAREA/.test(document.activeElement.tagName)) { e.preventDefault(); tap(null); } });
  P.game({
    id: 'postreh', name: 'Postreh', what: 'body', untimed: true,
    sounds: { tick2: () => tone(880, 0, .05, .06, 'square') },
    board(box, S) {
      const d = S.hand;
      if (d.stage === 'show' || d.stage === 'done') {
        clear(); btn = null;
        P.once(box, ['s', d.id, d.round, !!d.result], () => {
          if (d.result) return P.table();
          const t = d.shown.times, list = S.seats.filter(s => s.inHand).sort((a, b) => (t[a.no] > 0 ? t[a.no] : 1e6) - (t[b.no] > 0 ? t[b.no] : 1e6));
          return h('div', 'times', h('ol', 'party-table', ...list.map(s => h('li', s.no === P.me() ? 'me' : '', UI.icon('a-' + s.avatar, 'avatar'), h('span', '', s.name), h('i', '', t[s.no] === undefined ? 'nič' : t[s.no] < 0 ? 'priskoro' : num(t[s.no]) + ' ms'), h('b', '', (d.shown.gain[s.no] > 0 ? '+' : '') + (d.shown.gain[s.no] || 0))))));
        });
        return;
      }
      const key = `${d.id}.${d.round}`;
      if (key !== round || !btn || !btn.isConnected) {
        round = key; clear(); shownAt = 0;
        tapped = d.my === null ? null : Math.max(0, d.my); early = d.my !== null && d.my < 0;
        btn = h('button', 'reflex'); btn.type = 'button';
        btn.addEventListener('pointerdown', tap);
        box.dataset.k = '';
        box.replaceChildren(btn);
        paint('r');
        if (d.stage === 'go') { green(); return; }
        const past = d.span - d.left;
        for (const [at, c] of d.fakes) {
          if (at > past) timers.push(setTimeout(() => paint(c), at - past));
          timers.push(setTimeout(() => { if (color === c) paint('r'); }, Math.max(0, at + 480 - past)));
        }
        timers.push(setTimeout(green, Math.max(0, d.left)));
      } else if (d.stage === 'go' && color !== 'g') { clear(); green(); }
    },
    message: S => S.hand.stage === 'show' ? 'Najrýchlejší má tri body.' : '',
    event(e, snd) { if (snd && e.a === 'fast') play('good'); },
    log: e => e.a === 'fast' ? `${P.name(e.seat)}: ${num(e.ms)} ms` : e.a === 'early' ? `${P.name(e.seat)} ťuká priskoro` : '',
    title: S => `Kolo ${S.hand.round} z ${S.hand.of}`,
    panel: S => S.hand.stage === 'show' ? P.note('Pripravte sa na ďalšie kolo.') : P.note('Čakajte na zelenú a ťuknite kamkoľvek na plochu.'),
  });
})();
