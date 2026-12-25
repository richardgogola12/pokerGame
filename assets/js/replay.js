/* Prehrávanie: z uložených ťahov poskladá stavy stola a kreslí ich rovnako ako živá hra. */
'use strict';
(() => {
  const $ = id => document.getElementById(id);
  const D = JSON.parse($('room').dataset.replay);
  const COUNT = { preflop: 0, flop: 3, turn: 4, river: 5 };
  const STREETS = ['preflop', 'flop', 'turn', 'river'];

  function build() {
    const P = D.players.map(p => ({ ...p, bet: 0, put: 0, folded: false, allIn: false }));
    const by = no => P.find(p => p.no === no);
    const out = [];
    let stage = 'preflop', seen = [], open = false, second = 0;
    const push = (turn, end) => {
      const bets = P.reduce((a, p) => a + p.bet, 0), all = P.reduce((a, p) => a + p.put, 0);
      out.push({
        table: { name: D.table, seats: D.seats, sb: D.sb, bb: D.bb, turnTime: 30, owner: false }, tour: null,
        me: { seat: D.me, chips: 0 }, legal: null, chat: [], actions: seen.slice(),
        seats: P.map(p => ({
          no: p.no, name: p.name, avatar: p.avatar, bot: p.bot, gone: false, pending: 0, sitOut: false, leaving: false, away: false, inHand: true,
          stack: end ? p.start - p.committed + p.won : p.start - p.put, bet: end ? 0 : p.bet, folded: p.folded, allIn: !end && p.allIn,
          won: end ? p.won : 0, handName: end ? p.handName : '', shown: p.shown && (open || !!end),
          cards: p.no === D.me || (p.shown && (open || end)) ? p.cards : null,
        })),
        hand: {
          id: D.hand, no: D.no, stage: end ? 'done' : stage, board: D.board.slice(0, COUNT[stage]), board2: D.board2.slice(0, second), runAt: open ? D.runAt : null, bomb: D.bomb, pots: end ? [] : [all - bets], pot: all,
          dealer: D.dealer, sb: D.sbSeat, bb: D.bbSeat, turn: turn ?? null, seq: seen.length ? seen[seen.length - 1].seq : 0, left: null, result: end ? D.result : null,
        },
      });
    };
    const street = to => {
      while (stage !== to) {
        stage = STREETS[STREETS.indexOf(stage) + 1];
        for (const p of P) p.bet = 0;
        push();
      }
    };
    push();
    D.actions.forEach((a, i) => {
      street(a.stage);
      const p = by(a.seat);
      seen.push(a);
      if (a.action === 'fold') p.folded = true;
      else if (a.action !== 'check') { p.put += a.amount - p.bet; p.bet = a.amount; p.allIn = p.put >= p.start; }
      const next = D.actions[i + 1];
      push(next && next.stage === stage ? next.seat : null);
    });
    const last = STREETS.find(s => COUNT[s] === D.board.length) || 'preflop';
    if (last !== stage) { open = true; push(); street(last); }
    // Druhé dohranie pridáva karty od miesta, kde hráči vsadili všetko.
    if (D.board2.length) for (let n = Math.max(3, D.runAt + 1); n <= 5; n++) { second = n; push(); }
    push(null, true);
    return out;
  }

  const states = build();
  const range = $('r-range'), btn = $('r-play');
  range.max = states.length - 1;
  let at = 0, timer = 0;
  function show(i, auto) {
    i = Math.max(0, Math.min(states.length - 1, i));
    if (i !== at + 1) { Stage.reset(); $('log').replaceChildren(); for (let k = 0; k < i; k++) Stage.apply(states[k], { sounds: false, deal: false }); }
    at = i;
    Stage.apply(states[i]);
    range.value = i;
    if (!auto) stop();
    else if (at >= states.length - 1) stop();
  }
  function stop() { clearTimeout(timer); timer = 0; btn.textContent = at >= states.length - 1 ? 'Prehrať znova' : 'Prehrať'; }
  function tick() {
    show(at + 1, true);
    if (at < states.length - 1) timer = setTimeout(tick, states[at].hand.board.length !== states[at - 1].hand.board.length ? 1500 : 1050);
  }
  function play() {
    if (timer) return stop();
    btn.textContent = 'Zastaviť';
    if (at >= states.length - 1) { Stage.reset(); $('log').replaceChildren(); at = 0; Stage.apply(states[0]); range.value = 0; }
    timer = setTimeout(tick, 700);
  }
  btn.addEventListener('click', play);
  $('r-first').addEventListener('click', () => show(0));
  $('r-prev').addEventListener('click', () => show(at - 1));
  $('r-next').addEventListener('click', () => show(at + 1));
  $('r-last').addEventListener('click', () => show(states.length - 1));
  range.addEventListener('input', () => show(+range.value));
  addEventListener('keydown', e => {
    if (e.target === range) return;
    if (e.key === 'ArrowRight') show(at + 1);
    else if (e.key === 'ArrowLeft') show(at - 1);
    else if (e.key === ' ' && e.target.tagName !== 'BUTTON') { e.preventDefault(); play(); }
  });
  $('btn-chat').addEventListener('click', () => $('side').classList.add('open'));
  $('side-close').addEventListener('click', () => $('side').classList.remove('open'));
  Stage.stage.classList.toggle('four', Stage.pref.four);
  Stage.apply(states[0]);
  play();
})();
