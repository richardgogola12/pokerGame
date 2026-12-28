/* Piškvorky: krížik, krúžok, trojuholník a štvorec. Na dotyk sa políčko najprv označí a potom potvrdí. */
'use strict';
(() => {
  const { h } = UI, P = Party;
  const { play, noise, calm } = Stage;
  const NS = 'http://www.w3.org/2000/svg', N = 15;
  let aim = null, seq = 0;
  function node(tag, a) { const e = document.createElementNS(NS, tag); for (const k in a) e.setAttribute(k, a[k]); return e; }
  const order = no => P.S.seats.filter(s => s.inHand).map(s => s.no).indexOf(no);
  /** Značka hráča na políčku. */
  function mark(k, x, y, cls = '') {
    if (k === 1) return node('circle', { cx: x + .5, cy: y + .5, r: .31, class: 'm1 ' + cls });
    const d = [`M${x + .22} ${y + .22}l.56 .56M${x + .78} ${y + .22}l-.56 .56`, '', `M${x + .5} ${y + .18}l.34 .6h-.68z`, `M${x + .23} ${y + .23}h.54v.54h-.54z`][k];
    return node('path', { d, class: `m${k} ${cls}` });
  }
  const send = i => { aim = null; P.act('put', { i }); };
  P.game({
    id: 'piskvorky', name: 'Piškvorky', what: 'značky',
    sounds: { pen: () => { noise(0, .06, 2600, .3); noise(.08, .06, 3000, .3); } },
    before(old, n) { if (n.hand && n.hand.seq !== seq) { seq = n.hand.seq; aim = null; } },
    board(box, S, old, moving) {
      const d = S.hand;
      const again = P.once(box, [d.id, d.cells, d.last, d.line, aim, P.mine()], () => {
        const svg = node('svg', { viewBox: `0 0 ${N} ${N}` });
        if (d.last !== null) svg.append(node('rect', { x: d.last % N, y: Math.floor(d.last / N), width: 1, height: 1, class: 'cellmark' }));
        [...d.cells].forEach((c, i) => { if (c !== '0') svg.append(mark(Math.max(0, order(+c)), i % N, Math.floor(i / N), i === d.last ? 'last' : '')); });
        if (d.line.length) { const s = [...d.line].sort((a, b) => a - b), a = s[0], b = s[s.length - 1]; svg.append(node('path', { d: `M${a % N + .5} ${Math.floor(a / N) + .5}L${b % N + .5} ${Math.floor(b / N) + .5}`, class: 'strike' })); }
        if (aim !== null) svg.append(node('rect', { x: aim % N + .05, y: Math.floor(aim / N) + .05, width: .9, height: .9, rx: .15, class: 'aim' }), mark(order(P.me()), aim % N, Math.floor(aim / N), 'ghost'));
        const g = h('div', 'gomoku', svg);
        g.setAttribute('role', 'application'); g.setAttribute('aria-label', 'Hracia plocha 15 krát 15');
        g.addEventListener('click', e => {
          if (!P.mine()) return;
          const r = g.getBoundingClientRect(), x = Math.min(N - 1, Math.max(0, Math.floor((e.clientX - r.left) / r.width * N))), y = Math.min(N - 1, Math.max(0, Math.floor((e.clientY - r.top) / r.height * N))), i = y * N + x;
          if (P.S.hand.cells[i] !== '0') return;
          if (aim === i || r.width / N > 34 || matchMedia('(pointer:fine)').matches) send(i); else { aim = i; P.repaint(); P.redraw(); }
        });
        return g;
      });
      if (again && moving && old && old.hand && old.hand.cells !== d.cells && !calm.matches) box.querySelector('.last')?.animate([{ opacity: 0, strokeWidth: .3 }, { opacity: 1, strokeWidth: .13 }], { duration: 260 });
    },
    message: S => S.hand.stage === 'show' ? (S.hand.line.length ? `Partiu vyhráva ${P.name(+S.hand.cells[S.hand.line[0]])}.` : 'Plocha je plná, partia je bez víťaza.') : P.mine() ? `Ste na ťahu, treba ${S.hand.len} v rade.` : `Na ťahu je ${P.name(S.hand.turn)}.`,
    event(e, snd) { if (snd) play(e.a === 'put' ? 'pen' : e.a === 'line' ? 'win' : ''); },
    log: e => e.a === 'line' ? `${P.name(e.seat)} vyhráva partiu` : e.a === 'full' ? 'Plocha je plná' : e.a === 'time' ? `${P.name(e.seat)} vynecháva ťah` : '',
    badge: s => `${s.pts} : ${P.S.hand.target}`,
    dress(who, s) { const v = node('svg', { viewBox: '0 0 1 1' }); v.append(mark(Math.max(0, order(s.no)), 0, 0)); who.append(h('span', 'mark-badge', v)); },
    title: S => `Partia ${S.hand.round}, na ${P.plural(S.hand.target, 'výhru', 'výhry', 'výhier')}`,
    watch: () => aim,
    panel(S, L) {
      if (!L) return null;
      if (aim === null) return P.note('Ťuknite na políčko, kam chcete zahrať.', true);
      return P.row(P.button('r', 'Zahrať sem', 'alebo ťuknite na políčko znova', () => send(aim)));
    },
    idle: S => S.hand.stage === 'show' ? 'Ďalšia partia sa začne o chvíľu.' : `Na ťahu je ${P.name(S.hand.turn)}.`,
  });
})();
