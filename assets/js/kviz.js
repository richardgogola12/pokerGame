/* Kvíz */
'use strict';
(() => {
  const { h } = UI, P = Party;
  const { play } = Stage;
  let sent = null, forRound = '';
  P.game({
    id: 'kviz', name: 'Kvíz', what: 'kvíz',
    before(old, n) { const k = n.hand ? `${n.hand.id}.${n.hand.round}` : ''; if (k !== forRound) { forRound = k; sent = null; } },
    board(box, S) {
      const d = S.hand, sh = d.shown, my = d.my ?? sent;
      if (d.result) { P.once(box, ['r', d.id], () => P.table()); return; }
      P.once(box, [d.id, d.round, d.stage, my, !!S.legal], () => h('div', 'quiz', h('div', 'sheet-card', h('b', 'big', d.ask)), h('div', 'picks', ...d.list.map((t, i) => {
        const b = h('button', 'pick' + (sh ? (i === sh.good ? ' good' : my === i ? ' bad' : '') : ''), h('span', '', t), sh ? P.voters(S.seats.filter(s => sh.says[s.no] === i)) : null);
        b.type = 'button'; b.disabled = !S.legal || my !== null; b.setAttribute('aria-pressed', !sh && my === i);
        b.addEventListener('click', async () => { if (sent !== null) return; sent = i; P.repaint(); if (!await P.act('pick', { i })) { sent = null; P.repaint(); } });
        return b;
      }))));
    },
    message: S => S.hand.stage === 'show' ? (S.hand.my === S.hand.shown.good ? `Správne, máte ${P.points(S.hand.shown.gain[P.me()] || 0)}.` : 'Správna odpoveď je zelená.') : S.legal ? 'Čím rýchlejšie, tým viac bodov.' : 'Čaká sa na ostatných.',
    event(e, snd, n) { if (snd && e.a === 'good') play(n.hand.shown && n.hand.shown.says[n.me.seat] === n.hand.shown.good ? 'good' : 'bad'); },
    log: e => e.a === 'good' ? `${e.ask} ${e.text}` : '',
    key: s => s.ready,
    dress: (who, s) => { if (s.ready) who.append(h('span', 'badge-emo', '✅')); },
    title: S => `Otázka ${S.hand.round} z ${S.hand.of}`,
    panel: (S, L) => S.hand.stage === 'ask' ? P.note(L ? 'Vyberte odpoveď.' : 'Odpoveď je odoslaná.', !!L) : P.note('Ďalšia otázka príde o chvíľu.'),
  });
})();
