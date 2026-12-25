/* Spoločné pomôcky: karty, žetóny, oznámenia, volanie servera, PWA. */
'use strict';

const UI = (() => {
  const version = document.querySelector('meta[name=version]').content;
  const csrf = document.querySelector('meta[name=csrf]').content;
  const SVG = 'http://www.w3.org/2000/svg';
  const CHIPS = [[100000, 'c100k', '100K'], [25000, 'c25k', '25K'], [5000, 'c5k', '5K'], [1000, 'c1k', '1K'], [500, 'c500', '500'], [100, 'c100', '100'], [25, 'c25', '25'], [5, 'c5', '5'], [1, 'c1', '1']];

  /** Vytvorí prvok. Text sa vkladá vždy ako text, nikdy ako HTML. */
  function h(tag, cls, ...kids) {
    const el = document.createElement(tag);
    if (cls) el.className = cls;
    for (const k of kids) if (k !== null && k !== undefined && k !== false) el.append(k);
    return el;
  }

  function icon(id, cls = '') {
    const s = document.createElementNS(SVG, 'svg');
    if (cls) s.setAttribute('class', cls);
    s.setAttribute('aria-hidden', 'true');
    const u = document.createElementNS(SVG, 'use');
    u.setAttribute('href', `assets/img/sprite.svg?v=${encodeURIComponent(version)}#${id}`);
    s.append(u);
    return s;
  }

  const num = n => String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '\u00a0');
  /** Krátky zápis na malé štítky: 12 500 → 12,5K */
  function short(n) {
    if (n < 100000) return num(n);
    const [d, s] = n < 1e6 ? [1e3, 'K'] : [1e6, 'M'];
    return String(Math.floor(n / d * 10) / 10).replace('.', ',') + s;
  }

  const SUITS = { s: 'pikové', h: 'srdcové', d: 'kárové', c: 'krížové' };
  function card(code) {
    if (!code) {
      const b = h('span', 'card-p back');
      b.setAttribute('role', 'img');
      b.setAttribute('aria-label', 'Zakrytá karta');
      return b;
    }
    const r = code[0] === 'T' ? '10' : code[0];
    const c = h('span', `card-p ${code[1]}`, h('i', '', r), icon(`s-${code[1]}`));
    c.dataset.code = code;
    c.setAttribute('role', 'img');
    c.setAttribute('aria-label', `${SUITS[code[1]]} ${r}`);
    return c;
  }

  /** Rozmení sumu na žetóny. Pri malom počte stĺpcov vynechá najdrobnejšie. */
  function chips(amount, cols = 3, perCol = 5) {
    const wrap = h('span', 'chips');
    wrap.setAttribute('aria-hidden', 'true');
    let left = amount, used = 0;
    for (const [value, cls, label] of CHIPS) {
      const n = Math.floor(left / value);
      if (!n) continue;
      if (used++ >= cols) break;
      const col = h('span', 'chip-col');
      for (let i = 0; i < Math.min(n, perCol); i++) col.append(h('span', `chip ${cls}`, i === Math.min(n, perCol) - 1 ? label : ''));
      wrap.append(col);
      left -= n * value;
    }
    return wrap;
  }

  function toast(text, bad = false) {
    const el = h('div', 'toast-msg' + (bad ? ' bad' : ''), text);
    document.getElementById('toasts').append(el);
    setTimeout(() => el.remove(), 4200);
  }

  async function api(action, body, params = {}) {
    const url = 'api.php?' + new URLSearchParams({ do: action, ...params });
    const opt = { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } };
    if (body) {
      opt.method = 'POST';
      opt.headers['Content-Type'] = 'application/json';
      opt.headers['X-CSRF-Token'] = csrf;
      opt.body = JSON.stringify(body);
    }
    if (AbortSignal.timeout) opt.signal = AbortSignal.timeout(12000);
    const res = await fetch(url, opt);
    let data;
    try { data = await res.json(); } catch { throw new Error('net'); }
    if (data.login) { location.href = 'index.php'; }
    if (!res.ok) { const e = new Error(data.error || 'Neznáma chyba.'); e.game = true; e.status = res.status; throw e; }
    return data;
  }

  const say = e => toast(e.game ? e.message : 'Server neodpovedá. Skontrolujte pripojenie.', true);

  async function copy(text) {
    try { await navigator.clipboard.writeText(text); }
    catch {
      const t = h('textarea'); t.value = text; document.body.append(t); t.select();
      document.execCommand('copy'); t.remove();
    }
    toast('Skopírované.');
  }

  // Statické karty a žetóny v stránkach z PHP
  for (const el of document.querySelectorAll('[data-cards]')) {
    el.classList.add('cards');
    el.append(...el.dataset.cards.split(' ').filter(Boolean).map(card));
  }
  for (const el of document.querySelectorAll('[data-chips]')) el.append(chips(+el.dataset.chips, 4));
  for (const el of document.querySelectorAll('[data-copy]')) el.addEventListener('click', () => {
    const src = document.querySelector(el.dataset.copy);
    copy(src.value || src.textContent);
  });
  for (const f of document.querySelectorAll('form[data-once]')) f.addEventListener('submit', () => {
    const b = f.querySelector('button'); b.disabled = true; b.textContent = f.dataset.once;
  });

  // PWA
  if ('serviceWorker' in navigator) navigator.serviceWorker.register('sw.js?v=' + encodeURIComponent(version)).catch(() => {});
  let prompt = null;
  const hint = document.getElementById('install-hint');
  addEventListener('beforeinstallprompt', e => { e.preventDefault(); prompt = e; if (hint) hint.hidden = false; });
  addEventListener('appinstalled', () => { if (hint) hint.hidden = true; });
  if (hint) {
    const ios = /iphone|ipad|ipod/i.test(navigator.userAgent);
    if (ios && !navigator.standalone) {
      hint.hidden = false;
      hint.firstElementChild.textContent = 'Na iPhone ťuknite v Safari na Zdieľať a potom na Pridať na plochu. Hra pobeží na celú obrazovku.';
      document.getElementById('install').hidden = true;
    }
    document.getElementById('install').addEventListener('click', async () => { if (prompt) { prompt.prompt(); await prompt.userChoice; prompt = null; hint.hidden = true; } });
  }

  return { h, icon, num, short, card, chips, toast, api, say, copy };
})();
