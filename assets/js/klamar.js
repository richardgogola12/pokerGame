/* Klamár: falošné významy čudných slov. */
'use strict';
(() => {
  const { h } = UI, P = Party;
  const { play } = Stage;
  let again = false, at = '';
  P.game({
    id: 'klamar', name: 'Klamár', what: 'klamára', botless: true, min: 3, squeeze: true,
    before(old, n) { const k = n.hand ? `${n.hand.id}.${n.hand.round}.${n.hand.stage}` : ''; if (k !== at) { at = k; again = false; } },
    board(box, S) {
      const d = S.hand, sh = d.shown;
      box.classList.add('scroll');
      if (d.result) { P.once(box, ['r', d.id], () => P.table()); return; }
      P.once(box, [d.id, d.round, d.stage, d.my, d.vote, !!S.legal], () => h('div', 'guess-list', h('div', 'sheet-card', h('b', 'big', d.word), d.stage === 'write' ? h('p', '', d.my ? `Váš význam: ${d.my}` : 'Čo to slovo znamená? Vymyslite význam, ktorému ostatní uveria.') : null),
        sh ? h('div', 'picks', ...sh.list.map((x, i) => h('div', 'pick' + (x.by.length ? '' : ' good'), h('span', '', x.text, h('em', '', x.by.length ? `Autor: ${x.by.map(P.name).join(', ')}` : 'Pravda')), P.voters(S.seats.filter(s => sh.votes[s.no] === i)))))
          : d.list ? h('div', 'picks', ...d.list.map((x, i) => {
            const b = h('button', 'pick', h('span', '', x.text, x.mine ? h('em', '', 'Váš význam') : null));
            b.type = 'button'; b.disabled = !S.legal || x.mine; b.setAttribute('aria-pressed', d.vote === i);
            b.addEventListener('click', () => P.act('pick', { i }));
            return b;
          })) : null, sh ? P.table(sh.gain) : null));
    },
    message: S => ({ write: S.hand.my ? 'Čaká sa na ostatných klamárov.' : 'Vymyslite falošný význam.', pick: S.hand.vote !== null ? 'Voľbu môžete ešte zmeniť.' : 'Ktorý význam je pravý?', show: 'Dva body za pravdu, bod za každého nachytaného.' }[S.hand.stage] || ''),
    event(e, snd) { if (snd && e.a === 'show') play('turn'); },
    log: e => e.a === 'show' ? `${e.word}: ${e.truth}` : '',
    key: s => s.ready,
    dress: (who, s) => { if (s.ready) who.append(h('span', 'badge-emo', '✅')); },
    title: S => `Slovo ${S.hand.round} z ${S.hand.of}`,
    watch: () => again,
    panel(S, L) {
      const d = S.hand;
      if (!L) return P.note(d.stage === 'show' ? 'Ďalšie slovo príde o chvíľu.' : 'Čaká sa na ostatných.');
      if (d.stage === 'pick') return P.note(d.vote !== null ? 'Hotovo, čaká sa na ostatných.' : 'Ťuknite na význam, ktorému veríte.', d.vote === null);
      if (d.my && !again) return P.row(P.button('', 'Prepísať', 'kým ostatní píšu', () => { P.draft('w', d.my); again = true; P.redraw(); }));
      return P.writer('w', 'Falošný význam', 'Hotovo', 90, async text => { const ok = await P.act('write', { text }); if (ok) { again = false; P.redraw(); } return ok; });
    },
  });
})();
