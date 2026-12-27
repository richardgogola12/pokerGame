/* Blackjack: ruky hráčov, krupiér, stávky a trpezlivosť krupiéra. */
'use strict';
(() => {
  const { h, num, short, chips, card } = UI;
  const { play, SOUND, tone, noise, calm, stage } = Stage;
  const $ = id => document.getElementById(id);
  const HEARTS = 3, DRAW = 800;

  Object.assign(SOUND, {
    bust: () => { tone(220, 0, .2, .14, 'sawtooth'); tone(147, .16, .4, .14, 'sawtooth'); },
    natural: () => [784, 988, 1175, 1568].forEach((f, i) => tone(f, i * .08, .35, .1, 'triangle')),
    crack: () => { noise(0, .06, 3400, .6); noise(.07, .05, 2200, .5); tone(392, .02, .25, .1, 'triangle'); tone(277, .16, .4, .1, 'triangle'); },
  });

  let S = null, round = 0, logged = 0, veil = 0, deadline = 0, hidden = 0;
  const nameOf = no => S.seats.find(s => s.no === no)?.name || 'Hráč';
  const veiled = () => performance.now() < veil;
  const sumText = v => v[1] && v[0] < 21 ? `${v[0] - 10}/${v[0]}` : v[0];

  /* ------------------------------------------------------------ ruky */
  function handNode(x, live) {
    const open = !veiled(), el = h('div', 'bj' + (live ? ' live' : ''), h('div', 'bj-cards', ...x.c.map(card)));
    const res = open && x.res, cls = x.st === 'bust' ? 'bust' : res === 'win' || res === 'bj' ? 'good' : res === 'lose' ? 'bad' : x.st === 'bj' ? 'good' : '';
    el.append(h('div', 'bj-sum ' + cls, x.st === 'bj' ? 'BJ' : String(x.st ? x.sum[0] : sumText(x.sum))));
    if (x.dbl) el.classList.add('dbl');
    return el;
  }
  function drawBank(old, moving) {
    const hd = S.hand, box = $('bank'), list = hd ? hd.dealer : [];
    const flip = moving && old && old.hand && hd && old.hand.id === hd.id && !old.hand.result && hd.result && !hd.result.cancelled;
    box.replaceChildren(...list.map(card));
    box.classList.toggle('many', list.length > 3);
    const badge = $('bank-sum');
    badge.hidden = !list.length;
    if (!list.length) return 0;
    const show = v => { badge.textContent = v; };
    show(hd.result ? (hd.result.bj ? 'Blackjack' : hd.result.sum) : sumText(hd.sum));
    badge.classList.toggle('bust', !!hd.result && hd.result.sum > 21);
    if (!flip) return 0;
    // Zakrytá karta sa otočí a ďalšie krupiér doberá po jednej.
    let at = hd.result.delay + 350;
    const cards = [...box.children], back = card(null);
    badge.classList.remove('bust');
    show(old.hand.sum ? sumText(old.hand.sum) : '');
    back.classList.add('cover');
    cards[1].append(back);
    back.animate([{ transform: 'none' }, { transform: 'rotateY(90deg)' }], { duration: 160, delay: at, fill: 'forwards' }).onfinish = () => { back.remove(); play('card'); };
    for (let i = 2; i < cards.length; i++) Stage.dealTo(cards[i], at + (i - 1) * DRAW - 400, true);
    const total = n => { let t = 0, a = 0; for (const c of list.slice(0, n)) { const r = c[0]; t += r === 'A' ? 11 : 'KQJT'.includes(r) ? 10 : +r; a += r === 'A'; } while (t > 21 && a) { t -= 10; a--; } return t; };
    for (let i = 2; i <= cards.length; i++) setTimeout(() => { if (S.hand && S.hand.id === hd.id && S.hand.result) { show(hd.result.bj ? 'Blackjack' : total(i)); badge.classList.toggle('bust', total(i) > 21); } }, at + (i - 2) * DRAW + 200);
    return at + (cards.length - 2) * DRAW + 450;
  }
  function drawHearts(now) {
    const n = S.hand ? (S.hand.result && !S.hand.result.cancelled && veiled() ? S.hand.result.was : S.hand.hearts) : HEARTS, box = $('hearts');
    // Po prémii má server srdcia znova plné, chvíľu však ukážeme, že krupiér o všetky prišiel.
    const left = S.hand && S.hand.result && S.hand.result.bonus && !veiled() ? 0 : n;
    if (box.dataset.n === String(left)) return;
    const lost = box.dataset.n && +box.dataset.n > left;
    box.dataset.n = left;
    box.setAttribute('aria-label', `Trpezlivosť krupiéra: ${left} z ${HEARTS}`);
    box.replaceChildren(...Array.from({ length: HEARTS }, (_, i) => h('i', i < left ? 'full' : '')), h('span', '', 'trpezlivosť krupiéra'));
    if (lost && now && !calm.matches) {
      play('crack');
      box.children[left].animate([{ transform: 'scale(2.2) rotate(-20deg)' }, { transform: 'scale(1)' }], { duration: 500, easing: 'ease-out' });
      for (const el of document.querySelectorAll('.d-hlava,.d-viecka')) el.animate([{ translate: 0 }, { translate: '-3px 1px' }, { translate: '3px 0' }, { translate: '-2px 1px' }, { translate: 0 }], { duration: 420 });
    }
  }

  function message() {
    const hd = S.hand;
    if (!hd) return S.me.seat ? 'Stávky sa otvoria, keď bude pri stole niekto so žetónmi.' : 'Vyberte si voľné miesto pri stole.';
    const me = S.seats.find(s => s.no === S.me.seat);
    if (hd.stage === 'bet') return S.legal ? 'Koľko stavíte?' : 'Čaká sa na stávky.';
    if (hd.stage === 'safe') return S.legal ? 'Krupiér má eso. Poistíte sa proti blackjacku?' : 'Hráči sa rozhodujú o poistení.';
    const r = hd.result;
    if (r) {
      if (r.cancelled) return 'Kolo sa zrušilo.';
      if (veiled()) return 'Na rade je krupiér.';
      const mine = me && r.net[me.no];
      const dealer = r.bj ? 'Krupiér má blackjack.' : r.sum > 21 ? `Krupiér má ${r.sum} a prehráva.` : `Krupiér má ${r.sum}.`;
      return dealer + (mine > 0 ? ` Získavate ${num(mine)}.` : mine < 0 ? ` Prišli ste o ${num(-mine)}.` : me && mine === 0 ? ' Stávka sa vracia.' : '');
    }
    if (S.legal) return me && me.hands.length > 1 ? `Hráte ${hd.at + 1}. ruku.` : 'Ste na ťahu.';
    return hd.turn ? `Na ťahu je ${nameOf(hd.turn)}.` : '';
  }
  function drawMessage() { const m = $('message'), t = message(); if (m.textContent !== t) m.textContent = t; }

  /* ------------------------------------------------------------ priebeh */
  const TEXT = {
    bet: e => `stavia ${num(e.amount)}`, bj: () => 'má blackjack', safe: e => `si platí poistenie ${num(e.amount)}`, stand: e => `stojí na ${e.sum}`, hit: e => `ťahá a má ${e.sum}`,
    double: e => `zdvojnásobuje a má ${e.sum}`, split: () => 'delí pár na dve ruky', leave: () => 'odchádza od stola',
  };
  function drawLog() {
    const hd = S.hand;
    if (!hd) return;
    if (round !== hd.id) { Stage.line('hd', `Kolo ${hd.no}`); logged = 0; }
    for (const e of hd.events) {
      if (e.n <= logged || (e.a === 'dealer' && veiled())) continue;
      logged = e.n;
      Stage.line('sys', e.a === 'dealer' ? [h('b', '', e.bj ? 'Krupiér má blackjack' : `Krupiér má ${e.sum}${e.sum > 21 ? ' a prehráva' : ''}`)] : `${e.name || nameOf(e.seat)} ${TEXT[e.a](e)}`);
      if (e.a === 'dealer') for (const [no, n] of Object.entries(hd.result.net)) if (n) Stage.line('sys', [h('b', n > 0 ? 'plus' : '', `${nameOf(+no)} ${n > 0 ? '+' : '−'}${num(Math.abs(n))}`)]);
    }
  }
  function dealAll() {
    const inHand = S.seats.filter(s => s.inHand && s.hands.length), order = [];
    for (const k of [0, 1]) {
      for (const s of inHand) order.push([Stage.seat(s.no).querySelectorAll('.bj-cards .card-p')[k], s.hands[0].c[k]]);
      order.push([$('bank').children[k], S.hand.dealer[k]]);
    }
    stage.classList.add('hide-sums');
    clearTimeout(hidden);
    hidden = setTimeout(() => stage.classList.remove('hide-sums'), 150 + order.length * 230 + 350);
    order.forEach(([el, c], i) => { if (el) Stage.dealTo(el, 150 + i * 230, !!c); });
    return 150 + order.length * 230 + 500;
  }
  /** Nové karty v rukách, ktoré sa od minula zmenili. */
  function newCards(old) {
    for (const s of S.seats) {
      const o = old.seats.find(x => x.no === s.no);
      if (!s.hands || !o || !o.hands) continue;
      const nodes = Stage.seat(s.no).querySelectorAll('.bj');
      s.hands.forEach((x, i) => {
        const had = o.hands.length === s.hands.length ? o.hands[i].c.length : 1;
        for (let k = had; k < x.c.length; k++) Stage.dealTo(nodes[i].querySelectorAll('.card-p')[k], (k - had) * 200 + (had === 1 ? i * 220 : 0), true);
        if (x.st === 'bust' && (!o.hands[i] || o.hands[i].st !== 'bust')) setTimeout(() => { play('bust'); if (!calm.matches) Stage.seat(s.no)?.querySelectorAll('.bj')[i]?.animate([{ translate: 0 }, { translate: '-6px' }, { translate: '6px' }, { translate: 0 }], { duration: 260 }); }, 520);
      });
    }
  }
  function payday(r) {
    for (const s of S.seats) {
      const n = r.net[s.no], p = Stage.spot(s.no).p;
      if (n > 0) Stage.fly(n, [50, 20], p, 0, 5);
      if (n < 0) Stage.fly(-n, p, [50, 16], 0, 4);
    }
    const mine = S.me.seat && r.net[S.me.seat];
    if (mine > 0) { play('win'); Stage.sparks(Stage.spot(S.me.seat).p); } else if (mine || Object.values(r.net).some(Boolean)) play('chip');
    if (r.bonus) setTimeout(() => {
      play('level');
      Stage.rain(34, 1300);
      Stage.banner('gold small', 'Krupiér to vzdal!', `Každý pri stole dostáva prémiu ${num(r.bonus)}`, 3200);
    }, 900);
  }

  const G = {
    id: 'blackjack', name: 'Blackjack', what: 'blackjack', four: true,
    waiting: 'Prisadnete si hneď po skončení tohto kola.',
    leaveNote: 'Ak odídete teraz, stávka ostane krupiérovi. Zvoľte to v ponuke ešte raz.',
    send: null,
    spot(turn, tall) {
      const L = { 2: [48], 3: [48, -48], 4: [64, 36, -48], 5: [64, 36, -36, -64], 6: [73, 49, 25, -36, -64] }[S.table.seats] || [];
      if (!turn) return { slot: 0, p: tall ? [50, 86, 50, 60] : [50, 84, 50, 60] };
      const y = L[turn - 1], side = y < 0 ? 88 : 12, at = tall ? Math.abs(y) : 14 + Math.abs(y) * .82;
      return { slot: y < 0 ? 7 : 2, p: [tall ? side : y < 0 ? 91 : 9, at, side, at] };
    },
    before(old, n) {
      S = n;
      if (n.hand && n.hand.left !== null) deadline = performance.now() + n.hand.left;
      if (old && old.hand && n.hand && old.hand.id === n.hand.id && !old.hand.result && n.hand.result && !n.hand.result.cancelled && !calm.matches && !document.hidden) {
        const wait = n.hand.result.delay + 350 + (n.hand.dealer.length - 2) * DRAW + 450;
        veil = performance.now() + wait;
        const id = n.hand.id;
        setTimeout(() => {
          veil = 0;
          if (!S.hand || S.hand.id !== id) return;
          Stage.redraw(); drawMessage(); drawHearts(true); drawLog(); payday(S.hand.result);
        }, wait);
      } else if (!n.hand || !n.hand.result) veil = 0;
    },
    draw(old, n, { moving, sounds }) {
      const hd = n.hand;
      drawBank(old, moving);
      $('pots').replaceChildren();
      drawMessage();
      drawHearts(moving);
      const same = old && old.hand && hd && old.hand.id === hd.id;
      if (moving && same && old.hand.stage === 'bet' && hd.stage !== 'bet' && hd.dealer.length) dealAll();
      else if (moving && same) newCards(old);
      if (sounds && same && hd.events.some(e => e.n > logged && (e.a === 'bet' || e.a === 'double' || e.a === 'split'))) play('chip');
      if (sounds && same && hd.events.some(e => e.n > logged && e.a === 'bj')) setTimeout(() => play('natural'), 2200);
      drawLog();
      round = hd ? hd.id : 0;
    },
    state: s => s.sitOut ? 'Pauza' : s.away ? 'Odpojený' : s.inHand ? num(s.hands.length ? s.hands.reduce((a, x) => a + x.bet, 0) : s.stakes) : 'Čaká',
    last(s) {
      const hd = S.hand;
      if (!hd) return null;
      if (hd.stage === 'bet') return s.inHand ? ['', 'Stavené'] : s.skip ? ['fold', 'Vynecháva'] : null;
      if (hd.result && !veiled() && s.net !== null && s.net !== undefined) return s.net > 0 ? ['won', '+' + num(s.net)] : s.net < 0 ? ['fold', '−' + num(-s.net)] : ['', 'Remíza'];
      return s.safe > 0 ? ['', 'Poistené'] : null;
    },
    hole(s, hero) {
      if (!s.hands || !s.hands.length) return null;
      const hd = S.hand;
      return h('div', 'bj-hands' + (s.hands.length > 1 ? ' pair-hands' : '') + (hero ? ' mine' : ''), ...s.hands.map((x, i) => handNode(x, hd.turn === s.no && hd.at === i)));
    },
    key: s => [veiled(), S.hand && S.hand.stage, S.hand && S.hand.turn === s.no && S.hand.at],
    title: () => `Stávky ${num(S.table.stake)} až ${num(S.table.stake * 20)}`,
    tally: () => null,
    fixed: () => false,
    risk: () => !!S.hand && ['safe', 'play'].includes(S.hand.stage) && !!S.seats.find(s => s.no === S.me.seat)?.inHand,
    ruined: () => [],
    quips(old, n) {
      const hd = n.hand, was = old.hand, out = [];
      if (!hd || !was || was.id !== hd.id) return out;
      const last = Math.max(0, ...was.events.map(e => e.n)), pts = c => c[0] === 'A' ? 1 : 'KQJT'.includes(c[0]) ? 10 : +c[0];
      for (const e of hd.events) {
        if (e.n <= last) continue;
        const add = (lines, chance, delay) => out.push({ lines, chance, delay, seed: hd.id + e.n * 31, no: e.seat });
        if (e.a === 'bet' && e.amount >= 20 * n.table.stake) add(['Najvyššia stávka? Volám si manažéra.', x => `${x} dnes nešetrí. To mám rád.`, 'S takou stávkou by som sa bál aj ja.'], 80, 200);
        if (e.a === 'bj') add([x => `${x} má blackjack. Kto vám to miešal? Aha, ja.`, 'Tri k dvom. To pôjde z mojej výplaty.', 'Začiatočnícke šťastie.'], 75, 2600);
        if (e.a === 'hit' || e.a === 'double') {
          if (e.sum > 21 && e.sum - pts(e.card) >= 17) add(['Kto by ťahal na takú kartu? No vy.', x => `${x}, odvaha sa cení. Stávka tiež.`], 90, 900);
          else if (e.sum > 21) add([`${e.sum}? Hra sa volá dvadsaťjeden.`, 'Ďalšia karta vás stála celú stávku.', x => `${x}, ďakujem za príspevok.`, 'Skoro. V tejto hre sa skoro nepočíta.'], 45, 900);
          else if (e.sum === 21) add(['Presne dvadsaťjeden. Podozrivé.', x => `${x}, chcem vidieť vaše rukávy.`], 60, 900);
        }
        if (e.a === 'stand' && e.sum <= 12) add([`Stáť na ${e.sum}? Uctievam vašu vieru.`, 'To je všetko? Dobre teda.'], 70, 300);
      }
      const r = hd.result;
      if (r && !was.result && !r.cancelled) {
        const wait = r.delay + 900 + (hd.dealer.length - 2) * DRAW, add = (lines, chance) => out.push({ lines, chance, delay: wait, seed: hd.id * 3 + 1, no: 0, big: true });
        const nets = Object.values(r.net);
        if (r.bonus) add(['Dosť! Berte si prémiu a dajte mi pokoj.', 'Končím! Teda, na päť sekúnd.'], 100);
        else if (r.bj) add(['Blackjack. Aj krupiér má narodeniny.', 'Dve karty a dobrú noc.'], 100);
        else if (r.sum > 21) add(['To som spravil schválne. Naozaj.', 'Nikomu to nehovorte.', 'Tie karty sú pokazené.'], 75);
        else if (nets.length > 1 && nets.every(x => x < 0)) add(['Všetci naraz? Dnes mám dobrý deň.', 'Kasíno ďakuje, prídte zas.'], 90);
        else if (nets.length && nets.every(x => x > 0)) add(['Všetci vyhrali. Šéf ma zabije.', 'Vy ste sa dohodli, však?'], 90);
        else if (r.sum === 21) add(['Dvadsaťjeden. Prepáčte, zvyk.'], 60);
      }
      return out;
    },
    controls(inner, wait, button, me) {
      const L = S.legal, hd = S.hand;
      if (me.sitOut) {
        const poor = S.me.chips < S.table.stake && !me.inHand;
        wait(h('span', '', poor ? `Najnižšia stávka je ${num(S.table.stake)}, na účte máte ${num(S.me.chips)}.` : 'Máte pauzu, karty nedostávate.'), button('btn btn-primary', 'Vrátiť sa do hry', '', () => G.send('sitout', { out: false })));
        return true;
      }
      const act = (action, amount = 0) => G.send('act', { action, amount, hand: S.hand.id, seq: S.hand.seq });
      if (L && L.bets) {
        const row = h('div', 'bet-row', ...L.bets.map(b => { const x = button('bet-chip', '', '', () => act('bet', b)); x.append(chips(b, 1, 1), h('b', '', short(b))); x.setAttribute('aria-label', `Staviť ${num(b)}`); return x; }),
          button('bet-chip none', 'Toto kolo nie', '', () => act('skip')));
        inner.append(timebar(hd), row);
      } else if (L && 'safe' in L) {
        inner.append(timebar(hd), h('div', 'moves-row two', button('mv f', 'Bez poistenia', '', () => act('safe', 0)), button('mv r', 'Poistiť sa za', num(L.safe), () => act('safe', 1))));
      } else if (L) {
        const list = [button('mv c', 'Ťahať', '', () => act('hit')), button('mv f', 'Stáť', '', () => act('stand'))];
        if (L.double) list.push(button('mv r', 'Dvojnásobok', '', () => act('double')));
        if (L.split) list.push(button('mv r', 'Rozdeliť', '', () => act('split')));
        const row = h('div', 'moves-row n' + list.length, ...list);
        inner.append(row);
      } else {
        wait(h('span', '', !hd ? 'Stávky sa otvoria o chvíľu.' : hd.stage === 'bet' ? (me.inHand ? 'Máte stavené. Čaká sa na ostatných.' : 'Toto kolo vynechávate.') : hd.result ? 'Ďalšie kolo sa začne o chvíľu.' : !me.inHand ? 'Staviť môžete v ďalšom kole.' : 'Počkajte, kým príde rad na vás.'));
      }
      return true;
    },
  };
  function timebar(hd) {
    const left = Math.max(0, deadline - performance.now()), bar = h('i');
    bar.animate([{ transform: `scaleX(${Math.min(1, left / hd.span)})` }, { transform: 'scaleX(0)' }], { duration: Math.max(1, left), fill: 'forwards' });
    return h('div', 'timebar', bar);
  }
  Stage.use(G);
})();
