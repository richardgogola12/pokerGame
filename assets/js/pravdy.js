/* Dve pravdy a lož */
'use strict';
(() => {
  const { h } = UI, P = Party;
  const { play } = Stage;
  let lie = 2;
  P.game({
    id: 'pravdy', name: 'Dve pravdy a lož', what: 'dve pravdy a lož', botless: true, squeeze: true,
    board(box, S) {
      const d = S.hand, sh = d.shown;
      box.classList.add('scroll');
      if (d.result) { P.once(box, ['r', d.id], () => P.table()); return; }
      P.once(box, [d.id, d.round, d.stage, d.who, d.vote, !!S.legal, d.wrote], () => {
        if (!d.texts) return h('div', 'guess-list', h('div', 'sheet-card', h('b', 'big', d.wrote ? 'Hotovo' : 'Tri vety o vás'), h('p', '', d.wrote ? 'Keď dopíšu ostatní, začne sa hádať.' : 'Dve sú pravda, jedna je lož. Tlačidlom Lož označte, ktorá. Ostatní ju budú hľadať.')));
        const s = P.seat(d.who), own = d.who === P.me();
        return h('div', 'guess-list', h('div', 'sheet-card', h('div', 'culprit', s ? UI.icon('a-' + s.avatar, 'avatar') : null, own ? 'Toto ste napísali vy' : `${P.name(d.who)} tvrdí`)), h('div', 'picks', ...d.texts.map((t, i) => {
          const b = h('button', 'pick' + (sh ? (i === sh.lie ? ' bad' : ' good') : ''), h('span', '', t, sh ? h('em', '', i === sh.lie ? 'Lož' : 'Pravda') : null), sh ? P.voters(S.seats.filter(x => sh.votes[x.no] === i)) : null);
          b.type = 'button'; b.disabled = !S.legal; b.setAttribute('aria-pressed', !sh && d.vote === i);
          b.addEventListener('click', () => P.act('pick', { i }));
          return b;
        })), sh ? P.table(sh.gain) : null);
      });
    },
    message: S => { const d = S.hand; return d.stage === 'write' ? (d.wrote ? 'Čaká sa na ostatných.' : 'Napíšte dve pravdy a jednu lož.') : d.stage === 'show' ? (d.vote === null ? 'Lož je odhalená.' : d.vote === d.shown.lie ? 'Správne, odhalili ste lož!' : 'Nachytali vás.') : d.who === P.me() ? 'Ostatní hľadajú vašu lož.' : 'Čo z toho je lož?'; },
    event(e, snd) { if (snd && e.a === 'lie') play('turn'); },
    log: e => e.a === 'lie' ? `${P.name(e.seat)}, lož bola: ${e.text}` : '',
    key: s => [s.ready, s.who],
    dress: (who, s) => { if (s.ready || s.who) who.append(h('span', 'badge-emo', s.ready ? '✅' : '🎤')); },
    title: S => S.hand.of > 1 ? `Kolo ${S.hand.round} z ${S.hand.of}` : `Hra ${S.hand.no}`,
    watch: () => lie,
    panel(S, L) {
      const d = S.hand;
      if (!L) return P.note(d.stage === 'write' ? 'Vety máte odoslané.' : d.stage === 'show' ? (d.rest ? `Na rad príde ešte ${P.plural(d.rest, 'hráč', 'hráči', 'hráčov')}.` : 'Kolo sa končí.') : 'Tvárte sa nenápadne.');
      if (L.do === 'pick') return P.note(d.vote !== null ? 'Voľbu môžete ešte zmeniť.' : 'Ťuknite na vetu, ktorá je podľa vás lož.', d.vote === null);
      const keys = ['a', 'b', 'c'], fields = keys.map((k, i) => P.entry(k, `${i + 1}. veta`, 90));
      return h('form', 'three', ...fields.map((f, i) => { const b = h('button', 'lie', 'Lož'); b.type = 'button'; b.setAttribute('aria-pressed', lie === i); b.addEventListener('click', () => { lie = i; f.closest('form').querySelectorAll('.lie').forEach((x, k) => x.setAttribute('aria-pressed', k === i)); }); f.enterKeyHint = i < 2 ? 'next' : 'done'; f.addEventListener('keydown', e => { if (e.key === 'Enter' && i < 2) { e.preventDefault(); fields[i + 1].focus(); } }); return h('div', 'd-flex gap-2', f, b); }),
        P.button('r', 'Odoslať', '', e => { e.preventDefault(); const t = fields.map(f => f.value.trim()), k = t.findIndex(x => !x); if (k >= 0) { fields[k].focus(); P.no(fields[k], 'Napíšte všetky tri vety.'); return; } P.act('write', { a: t[0], b: t[1], c: t[2], lie }); }));
    },
  });
})();
