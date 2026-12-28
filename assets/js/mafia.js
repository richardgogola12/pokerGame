/* Mafia */
'use strict';
(() => {
  const { h } = UI, P = Party;
  const { play, tone, sweep } = Stage;
  const ROLE = {
    mafia: ['🕴️', 'Mafia', 'V noci vyberáte obeť. Cez deň sa tvárte ako občan.'], doktor: ['🩺', 'Doktor', 'Každú noc jedného hráča ochránite, aj seba. Nie však toho istého dvakrát po sebe.'],
    detektiv: ['🔎', 'Detektív', 'Každú noc zistíte o jednom hráčovi, či patrí k mafii.'], obcan: ['🏠', 'Občan', 'Cez deň hľadajte mafiu. V noci iba ťuknite, koho podozrievate, nech nikto nespozná, že nemáte čo robiť.'],
  };
  const role = r => r ? `${ROLE[r][0]} ${ROLE[r][1]}` : '';
  const news = n => !n ? '' : { killed: `V noci mafia odstránila hráča ${P.name(n.who)}` + (n.role ? `, rola: ${ROLE[n.role][1]}.` : '.'), quiet: 'Noc bola pokojná, nikomu sa nič nestalo.', saved: 'Mafia zaútočila, ale doktor obeť zachránil!', hanged: `Mesto poslalo preč: ${n.who ? P.name(n.who) : ''}${n.role ? `, rola: ${ROLE[n.role][1]}.` : '.'}`, nobody: 'Mesto sa nezhodlo, nikto neodchádza.' }[n.kind];
  P.game({
    id: 'mafia', name: 'Mafia', what: 'mafiu', botless: true, min: 4, pointless: true, pause: 1400,
    sounds: { night: () => [330, 262, 196].forEach((f, i) => tone(f, i * .28, .6, .1, 'triangle')), shot: () => { sweep(1800, 90, 0, .4, .8, 1); }, dawn: () => [392, 523, 659].forEach((f, i) => tone(f, i * .14, .35, .1, 'triangle')) },
    board(box, S) {
      const d = S.hand, st = d.stage;
      P.once(box, [d.id, d.round, st, d.role, d.news, d.known, d.pals, d.gone, d.side], () => {
        const r = ROLE[d.role], known = Object.entries(d.known).map(([no, bad]) => `${P.name(+no)} ${bad ? 'patrí k mafii' : 'nie je mafia'}`), votes = d.news && d.news.votes && st === 'verdict' ? Object.entries(d.news.votes) : [];
        const pals = Object.entries(d.roles).filter(([no, x]) => d.role === 'mafia' && x === 'mafia' && +no !== P.me()).map(([no]) => P.name(+no));
        return h('div', 'city ' + ({ night: 'night', roles: 'night', day: 'day', dawn: 'day', vote: 'vote', verdict: 'vote' }[st] || 'day'),
          d.side ? h('p', 'newsline', d.side === 'mafia' ? 'Mafia ovládla mesto.' : 'Mesto porazilo mafiu!') : st === 'dawn' || st === 'verdict' ? h('p', 'newsline', news(d.news)) : st === 'day' && d.news ? h('p', 'newsline', 'Radte sa: kto je mafia?') : null,
          votes.length ? h('div', 'ballots', ...votes.map(([no, to]) => h('span', '', `${P.name(+no)}: ${+to ? P.name(+to) : 'nikto'}`))) : null,
          st === 'done' ? h('div', 'ballots', ...Object.entries(d.roles).map(([no, x]) => h('span', '', `${P.name(+no)}: ${role(x)}`))) : r ? h('div', 'rolecard ' + d.role, h('span', 'emo', r[0]), h('b', '', ' ' + r[1]), h('p', '', d.gone ? 'Ste mimo hry. Vidíte všetky roly, ale neprezraďte ich.' : r[2]), pals.length ? h('p', '', `S vami hrá: ${pals.join(', ')}`) : null) : null,
          known.length ? h('div', 'ballots', ...known.map(t => h('span', '', t))) : null);
      });
    },
    message(S) {
      const d = S.hand;
      return { roles: 'Zapamätajte si svoju rolu a nikomu ju neukazujte.', night: 'Mesto spí.', dawn: 'Mesto sa zobudilo.', day: 'Radte sa nahlas alebo v správach.', vote: 'Kto má odísť z mesta?', verdict: 'Mesto rozhodlo.' }[d.stage] || '';
    },
    event(e, snd) { if (snd) play({ night: 'night', killed: 'shot', saved: 'good', quiet: 'dawn', hanged: 'bad' }[e.a] || ''); },
    log: e => ({ night: () => `${e.round}. noc`, killed: () => `Mafia odstránila hráča ${P.name(e.seat)}${e.role ? ` (${ROLE[e.role][1]})` : ''}`, hanged: () => `Mesto poslalo preč hráča ${P.name(e.seat)}${e.role ? ` (${ROLE[e.role][1]})` : ''}`, saved: () => 'Doktor obeť zachránil', quiet: () => 'Pokojná noc', nobody: () => 'Mesto sa nezhodlo', side: () => e.side === 'mafia' ? 'Mafia ovládla mesto' : 'Mesto porazilo mafiu' }[e.a]?.() || ''),
    badge: s => s.dead ? 'von' : s.ready ? 'hotovo' : 'hrá',
    key: s => [s.dead, s.ready, P.S.hand && P.S.hand.roles[s.no]],
    dress(who, s) { const r = P.S.hand.roles[s.no]; if (r) who.append(h('span', 'badge-emo', ROLE[r][0])); if (s.dead) who.closest('.seat')?.classList.add('gone'); },
    title: S => S.hand.round ? `${S.hand.round}. ${['night', 'dawn'].includes(S.hand.stage) ? 'noc' : 'deň'}` : `Hra ${S.hand.no}`,
    watch: S => S.hand && [S.hand.pick, S.hand.pals],
    panel(S, L) {
      const d = S.hand;
      if (!L) return P.note(d.gone ? 'Pozeráte sa, v hre už neradíte.' : { roles: 'O chvíľu padne noc.', dawn: 'O chvíľu sa začne debata.', verdict: 'O chvíľu padne noc.' }[d.stage] || 'Čaká sa na ostatných.');
      if (L.do === 'day') return d.pick !== null ? P.note('Čaká sa, kým budú chcieť hlasovať všetci.') : [P.note('Kto sa správa podozrivo?'), P.row(P.button('r', 'Môžeme hlasovať', 'začne sa, keď ťuknú všetci', () => P.act('ready')))];
      const text = L.do === 'vote' ? 'Koho pošlete preč?' : { mafia: 'Kto bude obeť?', doktor: 'Koho ochránite?', detektiv: d.pick !== null ? 'Ráno uvidíte výsledok.' : 'Koho preveríte?', obcan: 'Koho podozrievate?' }[d.role];
      const pal = s => Object.entries(d.pals).filter(([no, to]) => +no !== P.me() && to === s.no).map(([no]) => `← ${P.name(+no)}`).join(' ');
      if (!L.to.length) return P.note('Všetkých ste už preverili.');
      return [P.note(text, d.pick === null), P.people(L.to, to => P.act('pick', { to }), d.pick, d.role === 'mafia' && L.do === 'night' ? pal : null), L.do === 'vote' ? P.row(P.button(d.pick === 0 ? 'r' : '', 'Nikoho', '', () => P.act('pick', { to: 0 }))) : null];
    },
  });
})();
