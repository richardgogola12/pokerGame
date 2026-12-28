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

  /* Sedmové karty: hodnota 7 8 9 T D H K A a farba c z l g, napríklad Dz je zelený dolník. */
  const SK_SUITS = { c: ['červená', 'červený', 'červené', 'červeň'], z: ['zelená', 'zelený', 'zelené', 'zeleň'], l: ['žaluďová', 'žaluďový', 'žaluďové', 'žaluď'], g: ['guľová', 'guľový', 'guľové', 'guľa'] };
  const SK_RANKS = { 7: ['sedma', 0], 8: ['osma', 0], 9: ['deviatka', 0], T: ['desiatka', 0], D: ['dolník', 1], H: ['horník', 1], K: ['kráľ', 1], A: ['eso', 2] };
  const sevenName = c => `${SK_SUITS[c[1]][SK_RANKS[c[0]][1]]} ${SK_RANKS[c[0]][0]}`;
  const suitName = s => SK_SUITS[s][3];
  /** Obrázok sedmovej karty (Dz) alebo znaku farby (z). */
  function art(id, cls = '') {
    const s = h('img', cls);
    s.src = `assets/img/karty/${id}.png?v=${encodeURIComponent(version)}`;
    s.alt = '';
    s.draggable = false;
    return s;
  }
  const SEVENS = Object.keys(SK_SUITS).flatMap(s => Object.keys(SK_RANKS).map(r => r + s));
  /** Načíta celú sadu vopred, aby sa karty pri hre neobjavovali prázdne. */
  const loadSevens = () => SEVENS.map(c => art(c));
  function sevenCard(code) {
    if (!code) return card(null);
    const c = h('span', `card-p sk ${code[1]}`, art(code, 'art'));
    c.dataset.code = code;
    c.setAttribute('role', 'img');
    c.setAttribute('aria-label', sevenName(code));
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
      for (let i = 0; i < Math.min(n, perCol); i++) col.append(h('span', `chip ${cls}`, i === Math.min(n, perCol) - 1 ? h('span', '', label) : null));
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

  async function api(action, body, params = {}, stop = null) {
    const url = 'api.php?' + new URLSearchParams({ do: action, ...params });
    const opt = { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } };
    if (body) {
      opt.method = 'POST';
      opt.headers['Content-Type'] = 'application/json';
      opt.headers['X-CSRF-Token'] = csrf;
      opt.body = JSON.stringify(body);
    }
    if (stop) opt.signal = stop;
    else if (AbortSignal.timeout) opt.signal = AbortSignal.timeout(12000);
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

  /* Nastavenia zariadenia sa do prehliadača ukladajú iba so súhlasom, inak platia do obnovenia stránky. */
  const PREFS = ['poker-sound', 'poker-four', 'zolik-sort'], chosen = {};
  const mayStore = () => document.body.dataset.prefs === '1';
  const prefs = {
    get: k => chosen[k] ?? (mayStore() ? localStorage.getItem(k) : null),
    set(k, v) { chosen[k] = v; if (mayStore()) localStorage.setItem(k, v); },
  };
  const forget = () => { if (document.body.dataset.prefs === '0') for (const k of PREFS) localStorage.removeItem(k); };
  forget();
  const bar = document.getElementById('cookie-bar');
  if (bar) {
    // Stránka sa predĺži o výšku lišty, aby sa dalo dorolovať aj na to, čo je pod ňou.
    new ResizeObserver(() => document.body.style.setProperty('--cookie', `${bar.offsetHeight}px`)).observe(bar);
    bar.querySelector('form').addEventListener('submit', async e => {
      e.preventDefault();
      const allow = e.submitter.value, data = new FormData(e.target);
      data.set('allow', allow);
      try {
        const res = await fetch(e.target.action, { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } });
        if (!res.ok) throw new Error('net');
      } catch { toast('Voľbu sa nepodarilo uložiť. Skúste to znova.', true); return; }
      document.body.dataset.prefs = allow;
      forget();
      if (document.querySelector('main.legal')) { location.reload(); return; }
      bar.remove();
      document.body.style.removeProperty('--cookie');
    });
  }

  // Statické karty a žetóny v stránkach z PHP
  for (const el of document.querySelectorAll('[data-seven]')) {
    el.classList.add('cards');
    el.append(...el.dataset.seven.split(' ').filter(Boolean).map(sevenCard));
  }
  for (const el of document.querySelectorAll('[data-word]')) {
    el.classList.add('tile-word');
    el.replaceChildren(...[...el.dataset.word].map(c => h('span', c === '_' ? 'no' : '', c === '_' ? '' : c)));
  }
  for (const el of document.querySelectorAll('[data-sketch]')) {
    // Detská kresba domčeka na papieri.
    const s = document.createElementNS(SVG, 'svg');
    s.setAttribute('viewBox', '0 0 100 100');
    for (const [d, c, w] of [['M8 82C30 76 60 88 93 80', '#3aa655', 4], ['M27 80L29 48L66 46L67 81', '#2b2430', 4], ['M20 51L47 23L75 49', '#e5432f', 5], ['M42 80V62H54V80', '#8a5a2e', 4], ['M82 14a8 8 0 1 0 .1 0M82 4V0M94 20L99 18M68 19L63 17M91 31L95 35', '#f2a90c', 4]]) {
      const p = document.createElementNS(SVG, 'path');
      p.setAttribute('d', d); p.setAttribute('stroke', c); p.setAttribute('stroke-width', w); s.append(p);
    }
    el.classList.add('tile-sketch');
    el.append(s);
  }
  for (const el of document.querySelectorAll('[data-emoji]')) { el.classList.add('tile-emoji'); el.textContent = el.dataset.emoji; }
  for (const el of document.querySelectorAll('[data-cards]')) {
    el.classList.add('cards');
    el.append(...el.dataset.cards.split(' ').filter(Boolean).map(card));
  }
  // Prepínač hier sa na telefóne posúva do strán, vybraná hra má byť vždy vidieť.
  for (const el of document.querySelectorAll('.game-switch [aria-current]')) el.parentElement.scrollLeft = el.offsetLeft - el.parentElement.offsetLeft - (el.parentElement.clientWidth - el.offsetWidth) / 2;
  for (const el of document.querySelectorAll('[data-chips]')) el.append(chips(+el.dataset.chips, 4));
  for (const el of document.querySelectorAll('[data-copy]')) el.addEventListener('click', () => {
    const src = document.querySelector(el.dataset.copy);
    copy(src.value || src.textContent);
  });
  for (const f of document.querySelectorAll('form[data-once]')) f.addEventListener('submit', () => {
    const b = f.querySelector('button'); b.disabled = true; b.textContent = f.dataset.once;
  });

  // PWA. iPad sa hlási ako Mac, prezradí ho dotykový displej.
  const isIos = /iphone|ipad|ipod/i.test(navigator.userAgent) || (/macintosh/i.test(navigator.userAgent) && navigator.maxTouchPoints > 1);
  if ('serviceWorker' in navigator) navigator.serviceWorker.register('sw.js?v=' + encodeURIComponent(version)).catch(() => {});
  let prompt = null;
  const hint = document.getElementById('install-hint');
  addEventListener('beforeinstallprompt', e => { e.preventDefault(); prompt = e; if (hint) hint.hidden = false; });
  addEventListener('appinstalled', () => { if (hint) hint.hidden = true; });
  if (hint) {
    const ios = isIos;
    if (ios && !navigator.standalone) {
      hint.hidden = false;
      hint.firstElementChild.textContent = 'Na iPhone ťuknite v Safari na Zdieľať a potom na Pridať na plochu. Hra pobeží na celú obrazovku.';
      document.getElementById('install').hidden = true;
    }
    document.getElementById('install').addEventListener('click', async () => { if (prompt) { prompt.prompt(); await prompt.userChoice; prompt = null; hint.hidden = true; } });
  }

  /* Upozornenia: odber je viazaný na prihlásenie, preto sa po novom prihlásení potvrdí znova. */
  const pushOk = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  const me = document.body.dataset.user;
  const bytes = s => Uint8Array.from(atob(s.replace(/-/g, '+').replace(/_/g, '/')), c => c.charCodeAt(0));
  async function register(sub, test) {
    const k = sub.toJSON();
    await api('push', { endpoint: k.endpoint, p256dh: k.keys.p256dh, auth: k.keys.auth, test });
    localStorage.setItem('poker-push', me);
    sessionStorage.setItem('poker-push-sent', csrf);
  }
  async function pushOn() {
    if (await Notification.requestPermission() !== 'granted') { toast('Upozornenia sú zakázané. Povoľte ich v nastaveniach prehliadača pre túto stránku.', true); return; }
    const reg = await navigator.serviceWorker.ready;
    const { key } = await api('pushkey');
    let sub = await reg.pushManager.getSubscription();
    if (!sub) sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes(key) });
    await register(sub, true);
    toast('Upozornenia sú zapnuté.');
  }
  async function pushOff() {
    const sub = await (await navigator.serviceWorker.ready).pushManager.getSubscription();
    if (sub) { await api('unpush', { endpoint: sub.endpoint }); await sub.unsubscribe(); }
    localStorage.removeItem('poker-push');
    toast('Upozornenia sú vypnuté.');
  }
  async function pushSetup() {
    const buttons = document.querySelectorAll('[data-push]'), box = document.getElementById('push-hint'), note = document.getElementById('push-state');
    const iosTab = isIos && !navigator.standalone;
    if (!pushOk || iosTab) {
      if (note) note.textContent = iosTab ? 'Na iPhone si hru najprv pridajte na plochu cez Zdieľať a otvorte ju odtiaľ. Potom sa tu dajú upozornenia zapnúť.' : 'Tento prehliadač upozornenia nepodporuje.';
      for (const b of buttons) b.hidden = true;
      return;
    }
    const isOn = () => Notification.permission === 'granted' && localStorage.getItem('poker-push') === me;
    const draw = () => {
      if (box) box.hidden = isOn() || Notification.permission === 'denied';
      if (note) for (const b of buttons) b.textContent = isOn() ? 'Vypnúť upozornenia' : 'Zapnúť upozornenia';
    };
    draw();
    for (const b of buttons) b.addEventListener('click', async () => {
      b.disabled = true;
      try { await (isOn() ? pushOff() : pushOn()); } catch (e) { e.game ? toast(e.message, true) : toast('Upozornenia sa nepodarilo zapnúť. Skúste to znova.', true); }
      b.disabled = false; draw();
    });
    if (isOn() && sessionStorage.getItem('poker-push-sent') !== csrf) {
      try {
        const sub = await (await navigator.serviceWorker.ready).pushManager.getSubscription();
        if (sub) await register(sub, false); else { localStorage.removeItem('poker-push'); draw(); }
      } catch { /* skúsi sa pri ďalšej stránke */ }
    }
  }
  if (me) pushSetup();

  // Vzhľad stola: ukážka sa mení hneď pri výbere
  const looks = document.getElementById('looks-form');
  if (looks) {
    document.getElementById('back-sample').append(card(null), card(null));
    const draw = () => { document.getElementById('looks-preview').className = 'looks-preview ' + [...looks.querySelectorAll('input:checked')].map(i => `${i.name}-${i.value}`).join(' '); };
    looks.addEventListener('change', draw);
    draw();
  }

  // Niektoré telefóny s Androidom kreslia nainštalovanú hru až pod systémové tlačidlá a výšku lišty neoznámia.
  // Spoznáme to podľa toho, že oknu z výšky displeja chýba iba horný riadok.
  if (/android/i.test(navigator.userAgent) && matchMedia('(display-mode: standalone)').matches) {
    const pad = () => {
      const covered = innerHeight > innerWidth && screen.height - innerHeight < 50;
      document.documentElement.style.setProperty('--under', covered ? '48px' : '0px');
    };
    addEventListener('resize', pad);
    pad();
  }

  return { prefs, h, icon, num, short, card, chips, toast, api, say, copy, art, sevenCard, sevenName, suitName, loadSevens };
})();
