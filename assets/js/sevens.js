/* Sedmové karty pri stole: ruka, vejár súpera a rozdávanie. Spoločné pre faraóna a krížovú sedmu. */
'use strict';
const Sevens = (() => {
  const { h, sevenCard, sevenName, loadSevens } = UI;
  const { play, stage } = Stage;
  const $ = id => document.getElementById(id);
  const deckArt = loadSevens(); // odkaz drží obrázky v pamäti
  const RANKS = '789TDHKA', SUITS = 'czlg', FLIGHT = 380;
  const cardsWord = n => `${n} ${n === 1 ? 'karta' : n > 1 && n < 5 ? 'karty' : 'kariet'}`;
  const cardsAcc = n => `${n} ${n === 1 ? 'kartu' : n > 1 && n < 5 ? 'karty' : 'kariet'}`;
  const sort = list => [...list].sort((a, b) => SUITS.indexOf(a[1]) - SUITS.indexOf(b[1]) || RANKS.indexOf(a[0]) - RANKS.indexOf(b[0]));

  function layout(box, n) {
    const W = Math.min(stage.clientWidth - 14, 760), w = parseFloat(getComputedStyle(box).getPropertyValue('--w')) || 64;
    const rows = n > 1 && (W - w) / (n - 1) < 31 ? 2 : 1, per = Math.ceil(n / rows);
    const step = per > 1 ? Math.min(w + 5, (W - w) / (per - 1)) : 0;
    return { rows, per, step, w };
  }
  /** Vlastné karty ako tlačidlá. */
  function hand(list, tap) {
    const box = h('div', 'my-hand');
    // Rozmery sa čítajú zo stola, lebo ruka ešte nie je v stránke.
    const { rows, per, step, w } = layout(stage.querySelector('.hand-size') || stage.appendChild(h('div', 'hand-size')), list.length);
    for (let r = 0; r < rows; r++) {
      const row = h('div', 'my-row');
      list.slice(r * per, (r + 1) * per).forEach((c, i) => {
        const b = h('button', 'my-card', sevenCard(c));
        b.type = 'button';
        b.dataset.code = c;
        b.setAttribute('aria-label', sevenName(c));
        if (i) b.style.marginLeft = step - w + 'px';
        b.addEventListener('click', () => tap(c));
        row.append(b);
      });
      box.append(row);
    }
    return box;
  }
  /** Karta, ktorá sa teraz položiť nedá, sa iba zatrasie. */
  const refuse = c => stage.querySelector(`.my-card[data-code="${c}"]`)?.animate([{ translate: 0 }, { translate: '-5px' }, { translate: '5px' }, { translate: 0 }], { duration: 180 });
  /** Karty iného hráča zozadu. */
  function fan(count) {
    const n = Math.min(count, 6), box = h('div', 'hole fan', ...Array.from({ length: n }, () => sevenCard(null)));
    [...box.children].forEach((c, i) => { c.style.rotate = (i - (n - 1) / 2) * 9 + 'deg'; });
    return box;
  }
  function flyBacks(no, n, delay) {
    const seat = Stage.seat(no)?.querySelector('.who');
    if (!seat) return;
    const box = stage.getBoundingClientRect(), a = $('deck').getBoundingClientRect(), b = seat.getBoundingClientRect();
    for (let i = 0; i < Math.min(n, 6); i++) {
      const el = sevenCard(null);
      el.classList.add('fly');
      el.style.setProperty('--w', a.width + 'px');
      el.style.opacity = 0;
      $('fx').append(el);
      const x0 = a.left - box.left, y0 = a.top - box.top, x = b.left - box.left + b.width / 2 - a.width / 2, y = b.top - box.top;
      el.animate([
        { transform: `translate(${x0}px,${y0}px)`, opacity: 1 },
        { transform: `translate(${x}px,${y}px) rotate(200deg) scale(.45)`, opacity: 1, offset: .92 },
        { transform: `translate(${x}px,${y}px) rotate(200deg) scale(.4)`, opacity: 0 },
      ], { duration: FLIGHT, delay: delay + i * 90, easing: 'cubic-bezier(.3,.6,.35,1)' }).onfinish = () => el.remove();
      setTimeout(() => play('card'), delay + i * 90);
    }
  }

  return { RANKS, SUITS, FLIGHT, cardsWord, cardsAcc, sort, hand, refuse, fan, flyBacks, deckArt };
})();
