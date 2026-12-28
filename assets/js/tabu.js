/* Zakázané slová: karta pre opisujúceho a strážcov, hádanie písaním alebo naživo. */
'use strict';
(() => {
  const { h } = UI, P = Party;
  const { play } = Stage;
  const TEAM = ['Červení', 'Modrí'];
  P.game({
    id: 'tabu', name: 'Zakázané slová', what: 'zakázané slová', botless: true, squeeze: true,
    sounds: { ban: () => { for (let i = 0; i < 2; i++) Stage.tone(150, i * .16, .14, .3, 'square'); } },
    board(box, S) {
      const d = S.hand, sh = d.shown;
      if (d.result) { P.once(box, ['r', d.id], () => P.table()); return; }
      P.once(box, [d.id, d.round, d.stage, d.card, d.word, d.talk, S.seats.map(s => [s.pts, s.team])], () => {
        const score = d.side === null ? null : h('div', 'sides', ...[0, 1].map(t => { const s = S.seats.find(x => x.inHand && x.team === t); return h('span', d.side === t ? 'on' : '', `${TEAM[t]} ${s ? s.pts : 0}`); }));
        if (sh) return [score, h('div', 'sheet-card', h('b', 'big', P.plural(sh.done.filter(x => x[1] > 0).length, 'uhádnuté slovo', 'uhádnuté slová', 'uhádnutých slov')), sh.word ? h('p', '', `Posledné bolo: ${sh.word}`) : null), h('ul', 'donelist', ...sh.done.map(([w, k]) => h('li', k > 0 ? 'hit' : k < 0 ? 'ban' : '', `${w}${k > 0 ? ' ✓' : k < 0 ? ', zakázané' : ', preskočené'}`)))];
        if (d.stage === 'ready') return [score, h('div', 'sheet-card', h('b', 'big', d.who === P.me() ? 'Opisujete vy' : `Opisuje ${P.name(d.who)}`), h('p', '', d.who === P.me() ? 'Dostanete slovo a päť zakázaných. Opíšte ho tak, aby ste žiadne z nich nepoužili.' : d.side === null || P.seat(P.me())?.team === d.side ? 'Pripravte sa hádať.' : 'Hrá súper, strážte zakázané slová.'))];
        const talk = h('div', 'talk', ...d.talk.map(([no, k, t]) => h('p', k, h('small', '', P.name(no)), t)));
        setTimeout(() => { talk.scrollTop = talk.scrollHeight; }, 0);
        return [score, d.word ? h('div', 'taboo', h('b', '', d.word), h('ul', '', ...d.bans.map(x => h('li', '', x)))) : null, d.aloud ? (d.word ? null : h('div', 'sheet-card', h('b', 'big', 'Hádajte nahlas'), h('p', '', `${d.card + 1}. slovo, opisuje ${P.name(d.who)}`))) : talk];
      });
    },
    message: S => { const d = S.hand; return d.stage === 'show' ? 'Ide ďalší.' : d.stage === 'ready' ? (P.mine() ? 'Keď ste pripravení, začnite.' : `Čaká sa na hráča ${P.name(d.who)}.`) : `${d.card + 1}. slovo v tomto ťahu`; },
    event(e, snd) { if (snd) play({ hit: 'good', ban: 'ban', skip: 'fold' }[e.a] || ''); if (e.a === 'hit') Stage.banner('small gold', e.word, 'uhádnuté', 1300); if (e.a === 'ban') Stage.banner('small', 'Zakázané!', e.word, 1500); },
    log: e => ({ hit: () => `Uhádnuté: ${e.word}`, ban: () => `Zakázané slovo pri: ${e.word}`, skip: () => `Preskočené: ${e.word}`, time: () => `${P.name(e.seat)} vynecháva` }[e.a]?.() || ''),
    key: s => [s.team, s.who],
    dress(who, s) { if (s.team !== null) who.append(h('i', 'team t' + s.team)); if (s.who) who.append(h('span', 'badge-emo', '🎤')); },
    title: S => `Ťah ${S.hand.round} z ${S.hand.of}`,
    panel(S, L, panel) {
      const d = S.hand, card = { card: d.card };
      if (!L) return P.note(d.stage === 'ready' ? `Začína ${P.name(d.who)}.` : d.stage === 'show' ? 'Ide ďalší hráč.' : d.aloud ? 'Hádajte nahlas.' : 'Teraz hádajú súperi.');
      if (L.do === 'start') return P.row(P.button('r', 'Začať opisovať', '', () => P.act('start')));
      const skip = P.button('', 'Preskočiť', `ešte ${d.skips}×`, () => P.act('skip', card));
      skip.disabled = !d.skips;
      if (L.do === 'watch') return P.row(P.button('f', 'Zakázané!', 'zaznelo jedno zo slov', () => P.act('ban', card)));
      if (L.do === 'guess') return P.writer('g', 'Čo to je?', 'Hádať', 40, text => P.act('guess', { text }), true);
      if (d.aloud) {
        if (panel === 'who') return [P.note('Kto slovo uhádol?', true), P.people(P.others().map(s => s.no), no => { P.redraw(''); P.act('hit', { by: no, ...card }); }), P.row(P.button('', 'Späť', '', () => P.redraw('')))];
        const one = P.others().length === 1 ? P.others()[0].no : 0;
        return [P.row(P.button('r', 'Uhádnuté', '', () => d.side === null && !one ? P.redraw('who') : P.act('hit', { by: one, ...card }))), P.row(skip, P.button('f', 'Zaznelo zakázané', '', () => P.act('ban', card)))];
      }
      return [P.writer('c', 'Opíšte slovo', 'Poslať', 100, text => P.act('clue', { text, ...card }), true), P.row(skip)];
    },
  });
})();
