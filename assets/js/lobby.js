'use strict';
(() => {
  const { h, icon, num, api, say, toast } = UI;
  const box = document.getElementById('tables');
  let last = '';

  function tableCard(t) {
    const wrap = h('div', 'mini-wrap', h('div', 'mini', h('b', '', `${num(t.sb)}/${num(t.bb)}`), h('span', '', `${t.players.length} z ${t.seats} miest`)));
    for (let i = 0; i < t.seats; i++) {
      const p = t.players.find(x => x.no === i + 1);
      const a = Math.PI / 2 + i / t.seats * 2 * Math.PI;
      const s = h('span', 'mini-seat', p ? icon('a-' + p.avatar, 'avatar') : null);
      if (p) { s.style.border = '0'; s.title = p.name; }
      s.style.left = 50 + 43 * Math.cos(a) + '%';
      s.style.top = 50 + 38 * Math.sin(a) + '%';
      wrap.append(s);
    }
    const a = h('a', 'tcard', wrap, h('h2', '', t.name),
      h('p', '', t.mine ? 'Tu sedíte, vrátiť sa k hre' : `Vklad ${num(t.min)} až ${num(t.max)}${t.private ? ', súkromný' : ''}`));
    a.href = 'table.php?t=' + encodeURIComponent(t.code);
    return a;
  }

  async function load() {
    try {
      const d = await api('lobby');
      for (const w of document.querySelectorAll('[data-wallet]')) w.textContent = num(d.chips);
      const key = JSON.stringify(d.tables);
      if (key !== last) {
        last = key;
        box.replaceChildren(...(d.tables.length ? d.tables.map(tableCard)
          : [h('div', 'empty', h('h2', '', 'Žiadny stôl zatiaľ nie je otvorený'), h('p', 'muted', 'Založte si vlastný a pošlite kamarátom odkaz. Ak je vás málo, k stolu si pridáte botov.'))]));
      }
    } catch (e) { if (e.game) say(e); }
    setTimeout(load, document.hidden ? 20000 : 5000);
  }
  load();

  const bonus = document.getElementById('bonus');
  let ready = Date.now() + bonus.dataset.left * 1000;
  function drawBonus() {
    const s = Math.ceil((ready - Date.now()) / 1000);
    bonus.disabled = s > 0;
    bonus.textContent = s > 0 ? `Žetóny zadarmo o ${Math.floor(s / 3600)}:${String(Math.floor(s / 60) % 60).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}` : `Vziať ${num(bonus.dataset.amount)} žetónov zadarmo`;
  }
  drawBonus();
  setInterval(drawBonus, 1000);
  bonus.addEventListener('click', async () => {
    bonus.disabled = true;
    try {
      const d = await api('bonus', {});
      ready = Date.now() + 4 * 3600e3;
      for (const w of document.querySelectorAll('[data-wallet]')) w.textContent = num(d.chips);
      toast(`Pribudlo vám ${num(d.bonus)} žetónov.`);
    } catch (e) { say(e); }
    drawBonus();
  });

  const form = document.getElementById('create-form');
  const priv = document.getElementById('f-private');
  priv.addEventListener('change', () => { document.getElementById('f-pass-box').hidden = !priv.checked; });
  form.addEventListener('submit', async e => {
    e.preventDefault();
    const f = new FormData(form), btn = form.querySelector('.modal-footer .btn');
    btn.disabled = true;
    try {
      const d = await api('create', { name: f.get('name'), blind: +f.get('blind'), seats: +f.get('seats'), turn: +f.get('turn'), private: priv.checked, password: priv.checked ? f.get('password') : '' });
      location.href = 'table.php?t=' + d.code;
    } catch (err) { say(err); btn.disabled = false; }
  });
})();
