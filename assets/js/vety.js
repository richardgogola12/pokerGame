/* Doplň vetu: všetci dopĺňajú tú istú vetu a hlasujú o najvtipnejšej. */
'use strict';
(() => {
  const { h } = UI, P = Party;
  const { play } = Stage;
  let again = false, at = '';
  const whole = (t, x) => { const [a, b] = t.split('___'); return [a, h('b', '', x), b === '.' && /[.!?]$/.test(x) ? '' : b]; };
  P.game({
    id: 'vety', name: 'Doplň vetu', what: 'doplňovanie viet', botless: true, min: 3, squeeze: true,
    before(old, n) { const k = n.hand ? `${n.hand.id}.${n.hand.round}.${n.hand.stage}` : ''; if (k !== at) { at = k; again = false; } },
    board(box, S) {
      const d = S.hand, sh = d.shown;
      box.classList.add('scroll');
      if (d.result) { P.once(box, ['r', d.id], () => P.table()); return; }
      const top = sh ? Math.max(1, ...sh.list.map(x => x.votes)) : 0;
      P.once(box, [d.id, d.round, d.stage, d.my, d.vote, !!S.legal], () => h('div', 'guess-list', h('div', 'sheet-card', h('b', 'big', ...(d.my && d.stage === 'write' ? whole(d.text, d.my) : [d.text.replace('___', '……')]))),
        sh ? h('div', 'picks', ...[...sh.list].sort((a, b) => b.votes - a.votes).map(x => h('div', 'pick' + (x.votes === top ? ' good' : ''), h('span', '', x.text, h('em', '', `${P.name(x.by)}, ${P.plural(x.votes, 'hlas', 'hlasy', 'hlasov')}`))))) : null,
        sh && !sh.list.length ? P.note('Nikto nič nenapísal.') : null,
        !sh && d.list ? h('div', 'picks', ...d.list.map((x, i) => {
          const b = h('button', 'pick', h('span', '', x.text, x.mine ? h('em', '', 'Vaša veta') : null));
          b.type = 'button'; b.disabled = !S.legal || x.mine; b.setAttribute('aria-pressed', d.vote === i);
          b.addEventListener('click', () => P.act('pick', { i }));
          return b;
        })) : null, sh ? P.table(sh.gain) : null));
    },
    message: S => ({ write: S.hand.my ? 'Čaká sa na ostatných.' : 'Doplňte vetu čo najvtipnejšie.', pick: S.hand.vote !== null ? 'Voľbu môžete ešte zmeniť.' : 'Hlasujte za najvtipnejšiu.', show: 'Každý hlas je bod, víťaz kola má bod navyše.' }[S.hand.stage] || ''),
    event(e, snd) { if (snd && e.a === 'best') play('win'); },
    log: e => e.a === 'best' ? `${P.name(e.seat)}: ${e.text}` : '',
    key: s => s.ready,
    dress: (who, s) => { if (s.ready) who.append(h('span', 'badge-emo', '✅')); },
    title: S => `Veta ${S.hand.round} z ${S.hand.of}`,
    watch: () => again,
    panel(S, L) {
      const d = S.hand;
      if (!L) return P.note(d.stage === 'show' ? 'Ďalšia veta príde o chvíľu.' : 'Čaká sa na ostatných.');
      if (d.stage === 'pick') return P.note(d.vote !== null ? 'Hotovo, čaká sa na ostatných.' : 'Ťuknite na vetu, ktorá vás najviac pobavila.', d.vote === null);
      if (d.my && !again) return P.row(P.button('', 'Prepísať', 'kým ostatní píšu', () => { P.draft('w', d.my); again = true; P.redraw(); }));
      return P.writer('w', 'Čo tam patrí?', 'Hotovo', 80, async text => { const ok = await P.act('write', { text }); if (ok) { again = false; P.redraw(); } return ok; });
    },
  });
})();
