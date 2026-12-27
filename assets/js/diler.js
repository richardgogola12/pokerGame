/* Díler: hlava a ruky sú pásy hotových obrázkov, pohyb je iba posúvanie pásu. Robí ich tools/diler. */
'use strict';
const Diler = (() => {
  const head = document.querySelector('.d-telo'), arms = document.querySelector('.d-ruky'), stage = document.getElementById('stage');
  const calm = matchMedia('(prefers-reduced-motion: reduce)');
  const HEAD = ['0', 'B', 'D', 'L1', 'L2', 'R1', 'R2'], ARMS = ['0', 'G', 'L1', 'L2', 'L3', 'C1', 'C2', 'C3', 'R1', 'R2', 'R3', 'S1', 'S2', 'S3'];
  const COLS = 4;
  const still = () => !arms || calm.matches || document.hidden;

  /** Prehráva naplánované snímky jedného pásu. Nový pohyb zruší tie staré, ktoré by mu zavadzali. */
  function strip(img, names) {
    const rows = Math.ceil(names.length / COLS);
    let plan = [], timer = 0, now = '0';
    function show(name) {
      if (name === now) return;
      now = name;
      const i = names.indexOf(name);
      img.style.transform = `translate(${-(i % COLS) * 100 / COLS}%,${-Math.floor(i / COLS) * 100 / rows}%)`;
    }
    function tick() {
      const t = performance.now();
      let next = null;
      while (plan.length && plan[0][0] <= t + 4) next = plan.shift()[1];
      if (next) show(next);
      timer = plan.length ? setTimeout(tick, plan[0][0] - performance.now()) : 0;
    }
    return {
      get now() { return now; }, get busy() { return plan.length > 0; },
      play(at, frames) {
        const start = performance.now() + at;
        plan = plan.filter(f => f[0] < start + frames[0][0]).concat(frames.map(([t, name]) => [start + t, name]));
        clearTimeout(timer);
        timer = setTimeout(tick, Math.max(0, plan[0][0] - performance.now()));
      },
    };
  }
  const H = head && strip(head, HEAD), A = arms && strip(arms, ARMS);

  /** Strana stola podľa polohy v ňom: vľavo, pred dílerom, vpravo. */
  const side = x => { const k = x / stage.clientWidth; return k < .4 ? 'L' : k > .6 ? 'R' : 'C'; };

  /** Zoberie kartu z balíčka a hodí ju. Karta vyletí presne v čase delay. */
  function deal(x, delay) {
    if (still()) return;
    const s = side(x);
    A.play(delay, [[-55, 'G'], [0, s + '1'], [32, s + '2'], [68, s + '3'], [230, s + '2'], [280, s + '1'], [330, '0']]);
    H.play(delay, [[-55, s === 'C' ? 'D' : s + '1'], [420, '0']]);
  }
  /** Stiahne k sebe zložené karty. */
  function gather(x) {
    if (still() || A.busy) return;
    const s = side(x);
    A.play(60, [[0, s + '1'], [60, s + '2'], [120, s + '3'], [260, s + '2'], [340, s + '1'], [420, 'G'], [520, '0']]);
    H.play(60, [[0, s === 'C' ? 'D' : s + '1'], [520, '0']]);
  }
  /** Pozrie sa na hráča, ktorý je na ťahu, a po chvíli zase pred seba. */
  function look(x) {
    if (still() || A.busy) return;
    const k = x / stage.clientWidth - .5, s = k < 0 ? 'L' : 'R', far = Math.abs(k) > .3;
    if (Math.abs(k) < .12) return H.play(0, [[0, '0'], [90, 'D'], [900, '0']]);
    H.play(0, far ? [[0, s + '1'], [80, s + '2'], [1900, s + '1'], [1980, '0']] : [[0, s + '1'], [1900, '0']]);
  }
  /** Premieša balíček medzi hrami. */
  function shuffle() {
    const deck = document.getElementById('deck');
    if (still() || A.busy || !deck) return false;
    const N = 7, STEP = 120, frames = [[0, 'S3']];
    for (let i = 0; i < N; i++) frames.push([90 + i * STEP, i % 2 ? 'S2' : 'S1']);
    A.play(0, [...frames, [90 + N * STEP, 'S3'], [200 + N * STEP, '0']]);
    H.play(0, [[0, 'D'], [250 + N * STEP, '0']]);
    [...deck.children].forEach((c, i) => c.animate([
      { transform: 'none' }, { transform: `translate(${[-7, 7, 0][i % 3]}px,${[1, 0, -4][i % 3]}px) rotate(${[-9, 9, 0][i % 3]}deg)`, offset: .5 }, { transform: 'none' },
    ], { duration: 2 * STEP, delay: 90, iterations: Math.ceil(N / 2), easing: 'ease-in-out' }));
    return true;
  }
  if (H) (function blink() {
    setTimeout(() => {
      if (!still() && H.now === '0' && !H.busy) H.play(0, [[0, 'B'], [120, '0']]);
      blink();
    }, 2200 + Math.random() * 3800);
  })();
  return { deal, gather, look, shuffle };
})();
