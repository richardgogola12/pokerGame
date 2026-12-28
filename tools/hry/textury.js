// Odfotí karty tak, ako ich kreslí hra, aby boli na obrázkoch rovnaké.
// Použitie: node textury.js <adresa prihlasovacej stránky hry> <priečinok na textúry>
const { chromium } = require('playwright');
const [url, out] = process.argv.slice(2);
(async () => {
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: 900, height: 700 }, deviceScaleFactor: 3 });
  await page.goto(url);
  await page.evaluate(() => {
    const box = document.createElement('div');
    box.style.cssText = 'display:flex;flex-wrap:wrap;gap:20px;padding:20px;--w:120px';
    const add = (el, name) => { el.dataset.name = name; box.append(el); };
    for (const c of ['Ks', 'Qh', 'As', 'Kh', 'Ah', 'Jh', 'Kd', 'Qs']) add(UI.card(c), c);
    for (const c of ['7c', 'Hg', 'Dz', 'Ac', '7z', 'Tg', '7l']) add(UI.sevenCard(c), 's' + c);
    add(UI.h('span', 'card-p joker', UI.h('b', '', '★')), 'joker');
    document.body.replaceChildren(box);
  });
  await page.waitForTimeout(1200);
  for (const el of await page.$$('[data-name]')) await el.screenshot({ path: `${out}/${await el.getAttribute('data-name')}.png` });
  await browser.close();
})();
