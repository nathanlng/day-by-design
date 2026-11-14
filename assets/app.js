(() => {
  'use strict';

  const CSRF = document.querySelector('meta[name="csrf"]').content;
  const STREAK_MIN = 70; // % minimum pour qu'un jour compte dans la série
  const CATEGORIES = window.CATEGORIES;
  if (!Array.isArray(CATEGORIES) || !document.getElementById('prio-list')) {
    const target = document.getElementById('habits') || document.body;
    target.insertAdjacentHTML('afterbegin', '<p class="card">Habitudes introuvables : envoie sur le serveur le dernier <code>index.php</code> et <code>assets/habits.js</code>, puis recharge la page.</p>');
    return;
  }
  const DAILY = CATEGORIES.flatMap((c) => c.habits);

  /* ---------- Dates (toujours en heure locale) ---------- */
  const pad = (n) => String(n).padStart(2, '0');
  const ymd = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
  const parse = (s) => { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d); };
  const ymOf = (s) => s.slice(0, 7);
  const today = () => ymd(new Date());
  const addDays = (s, n) => { const d = parse(s); d.setDate(d.getDate() + n); return ymd(d); };
  const mondayOf = (s) => addDays(s, -((parse(s).getDay() + 6) % 7));
  const addMonths = (ym, n) => { const [y, m] = ym.split('-').map(Number); return ymd(new Date(y, m - 1 + n, 1)).slice(0, 7); };
  const dayIndex = (s) => { const d = parse(s); return Math.floor(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()) / 86400000); };
  const fmt = (s, opts) => parse(s).toLocaleDateString('fr-FR', opts);
  const cap = (s) => s.charAt(0).toUpperCase() + s.slice(1);

  /* ---------- Mélange déterministe (même ordre pour tout le monde, chaque jour) ---------- */
  function shuffled(list, seed) {
    const a = list.slice();
    let s = seed >>> 0;
    const rand = () => { s = (s + 0x6d2b79f5) >>> 0; let t = s; t = Math.imul(t ^ (t >>> 15), t | 1); t ^= t + Math.imul(t ^ (t >>> 7), t | 61); return ((t ^ (t >>> 14)) >>> 0) / 4294967296; };
    for (let i = a.length - 1; i > 0; i--) { const j = Math.floor(rand() * (i + 1)); [a[i], a[j]] = [a[j], a[i]]; }
    return a;
  }
  const QUOTES = shuffled(window.QUOTES, 7);
  const FACTS = shuffled(window.FACTS, 42);

  /* ---------- État ---------- */
  const store = {
    checks: new Map(), // 'YYYY-MM-DD' -> Set(habitId)
    wins: new Map(),   // id -> {id, day, text, created_at}
    prios: new Map(),  // 'YYYY-MM-DD' -> {1: {text, done}, 2: …, 3: …}
    loaded: new Set(), // mois déjà chargés
    stats: { total: 0, memory: null },
  };
  const ui = { selected: today(), month: ymOf(today()), quoteOffset: 0 };

  const $ = (id) => document.getElementById(id);

  /* ---------- API ---------- */
  async function api(action, { params = {}, body } = {}) {
    const qs = new URLSearchParams({ action, ...params });
    const res = await fetch(`api.php?${qs}`, {
      method: body ? 'POST' : 'GET',
      credentials: 'same-origin',
      headers: body ? { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF } : {},
      body: body ? JSON.stringify({ ...body, _csrf: CSRF }) : undefined,
    });
    if (res.status === 401) { location.reload(); throw new Error('auth'); }
    const data = await res.json().catch(() => null);
    if (!res.ok || data === null) throw new Error(data?.error || `réponse invalide du serveur (HTTP ${res.status})`);
    return data;
  }

  async function loadMonth(ym) {
    if (store.loaded.has(ym)) return;
    const data = await api('month', { params: { month: ym } });
    for (const [day, ids] of Object.entries(data.checks)) store.checks.set(day, new Set(ids));
    for (const w of data.wins) store.wins.set(w.id, w);
    for (const [day, slots] of Object.entries(data.priorities || {})) store.prios.set(day, slots);
    store.stats = data.stats;
    store.loaded.add(ym);
  }

  /* ---------- Calculs ---------- */
  const isChecked = (day, id) => store.checks.get(day)?.has(id) ?? false;
  const winsOf = (day) => [...store.wins.values()].filter((w) => w.day === day).sort((a, b) => a.created_at.localeCompare(b.created_at) || a.id - b.id);
  const prioOf = (day, slot) => store.prios.get(day)?.[slot] ?? { text: '', done: false };
  const prioFilled = (day) => [1, 2, 3].every((i) => prioOf(day, i).text.trim() !== '');
  const isDone = (day, h) => (h.auto === 'win' ? winsOf(day).length > 0 : h.auto === 'prio' ? prioFilled(day) : isChecked(day, h.id));
  const doneCount = (day, habits = DAILY) => habits.filter((h) => isDone(day, h)).length;
  const pctOf = (day) => Math.round((doneCount(day) / DAILY.length) * 100);
  const level = (p) => (p === 0 ? 0 : p < 25 ? 1 : p < 50 ? 2 : p < 75 ? 3 : p < 100 ? 4 : 5);

  function setCheck(day, id, on) {
    if (!store.checks.has(day)) store.checks.set(day, new Set());
    store.checks.get(day)[on ? 'add' : 'delete'](id);
  }

  function streak() {
    let day = today();
    if (pctOf(day) < STREAK_MIN) day = addDays(day, -1); // la journée n'est pas finie
    let n = 0;
    while (store.loaded.has(ymOf(day)) && pctOf(day) >= STREAK_MIN) { n++; day = addDays(day, -1); }
    return n;
  }

  /* ---------- Rendu : en-tête ---------- */
  const RING_C = 2 * Math.PI * 52;
  function renderHeader() {
    const isToday = ui.selected === today();
    $('date-label').textContent = (isToday ? "Aujourd'hui · " : '') + cap(fmt(ui.selected, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }));
    $('back-today').hidden = isToday;
    const p = pctOf(ui.selected);
    $('ring-pct').textContent = `${p} %`;
    $('ring-sub').textContent = `${doneCount(ui.selected)} / ${DAILY.length}`;
    const ring = $('ring-fill');
    ring.style.strokeDasharray = RING_C;
    ring.style.strokeDashoffset = RING_C * (1 - p / 100);
    ring.classList.toggle('full', p === 100);
  }

  /* ---------- Rendu : habitudes ---------- */
  const AUTO_HINT = {
    win: 'Se coche dès que tu notes une réussite',
    prio: 'Se coche quand tes 3 priorités sont écrites',
  };
  function buildHabits() {
    const root = $('habits');
    const item = (h, weekly = false) => `
      <li>
        <label class="check${h.auto ? ' auto' : ''}">
          <input type="checkbox" data-habit="${h.id}" ${weekly ? 'data-weekly="1"' : ''} ${h.auto ? 'disabled' : ''}>
          <span class="box" aria-hidden="true"></span>
          <span class="txt">${h.label}${h.auto ? `<small>${AUTO_HINT[h.auto]}</small>` : ''}</span>
        </label>
      </li>`;
    root.innerHTML = CATEGORIES.map((c) => `
      <article class="card cat" data-cat="${c.id}">
        <header class="cat-head">
          <h2><span class="ico" aria-hidden="true">${c.icon}</span>${c.title}</h2>
          <span class="count" data-count></span>
        </header>
        <div class="bar" aria-hidden="true"><span data-bar></span></div>
        <ul class="list">${c.habits.map((h) => item(h)).join('')}</ul>
        ${c.weekly ? `<p class="sub">Objectif de la semaine</p><ul class="list">${c.weekly.map((h) => item(h, true)).join('')}</ul>` : ''}
      </article>`).join('');
  }

  function renderHabits() {
    const day = ui.selected;
    const monday = mondayOf(day);
    for (const c of CATEGORIES) {
      const card = document.querySelector(`.cat[data-cat="${c.id}"]`);
      const done = doneCount(day, c.habits);
      card.querySelector('[data-count]').textContent = `${done}/${c.habits.length}`;
      card.querySelector('[data-bar]').style.width = `${(done / c.habits.length) * 100}%`;
      card.classList.toggle('complete', done === c.habits.length);
      for (const h of c.habits) card.querySelector(`[data-habit="${h.id}"]`).checked = isDone(day, h);
      for (const h of c.weekly || []) card.querySelector(`[data-habit="${h.id}"]`).checked = isChecked(monday, h.id);
    }
  }

  /* ---------- Rendu : calendrier ---------- */
  function renderCalendar() {
    const ym = ui.month;
    const first = parse(`${ym}-01`);
    const daysInMonth = new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate();
    const lead = (first.getDay() + 6) % 7;
    const t = today();

    $('cal-title').textContent = cap(first.toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' }));
    $('cal-next').disabled = ym >= ymOf(t);

    let html = '<span class="cal-pad"></span>'.repeat(lead);
    const elapsed = [];
    for (let d = 1; d <= daysInMonth; d++) {
      const day = `${ym}-${pad(d)}`;
      const future = day > t;
      const p = future ? 0 : pctOf(day);
      if (!future) elapsed.push(p);
      const cls = ['cal-day', `l${future ? 'f' : level(p)}`, day === t ? 'today' : '', day === ui.selected ? 'selected' : ''].join(' ');
      const label = `${fmt(day, { weekday: 'long', day: 'numeric', month: 'long' })}${future ? '' : ` : ${p} %`}`;
      html += `<button type="button" class="${cls}" data-day="${day}" ${future ? 'disabled' : ''} title="${label}" aria-label="${label}">${d}</button>`;
    }
    $('cal-grid').innerHTML = html;

    const avg = elapsed.length ? Math.round(elapsed.reduce((a, b) => a + b, 0) / elapsed.length) : 0;
    const perfect = elapsed.filter((p) => p === 100).length;
    const s = streak();
    $('month-stats').innerHTML = `
      <div><dt>Moyenne du mois</dt><dd>${avg} %</dd></div>
      <div><dt>Jours à 100 %</dt><dd>${perfect}</dd></div>
      <div><dt>Série ≥ ${STREAK_MIN} %</dt><dd>${s} j</dd></div>`;
  }

  /* ---------- Rendu : réussites ---------- */
  function renderWins() {
    const list = winsOf(ui.selected);
    const ul = $('win-list');
    ul.innerHTML = '';
    for (const w of list) {
      const li = document.createElement('li');
      const time = document.createElement('time');
      time.textContent = w.created_at.slice(11, 16).replace(':', 'h');
      const span = document.createElement('span');
      span.textContent = w.text;
      const del = document.createElement('button');
      del.type = 'button';
      del.className = 'del';
      del.dataset.id = w.id;
      del.setAttribute('aria-label', 'Supprimer cette réussite');
      del.textContent = '×';
      li.append(time, span, del);
      ul.append(li);
    }
    $('win-empty').hidden = list.length > 0;

    const monthCount = [...store.wins.values()].filter((w) => ymOf(w.day) === ymOf(ui.selected)).length;
    $('wins-count').textContent = `${monthCount} ce mois · ${store.stats.total} au total`;

    const m = store.stats.memory;
    $('memory').hidden = !m;
    if (m) $('memory-text').textContent = `« ${m.text} » — ${fmt(m.day, { day: 'numeric', month: 'long', year: 'numeric' })}`;
  }

  /* ---------- Rendu : priorités ---------- */
  function renderPriorities() {
    let done = 0;
    for (const li of document.querySelectorAll('.prio')) {
      const p = prioOf(ui.selected, li.dataset.slot);
      const text = li.querySelector('[data-prio-text]');
      const box = li.querySelector('[data-prio-done]');
      if (document.activeElement !== text) text.value = p.text;
      box.checked = p.done && p.text !== '';
      box.disabled = text.value.trim() === '';
      li.classList.toggle('done', box.checked);
      if (box.checked) done++;
    }
    $('prio-count').textContent = `${done}/3 faites`;
  }

  /* ---------- Rendu : inspiration ---------- */
  function renderInspire() {
    const i = dayIndex(today());
    const q = QUOTES[(i + ui.quoteOffset) % QUOTES.length];
    $('quote-text').textContent = `« ${q.t} »`;
    $('quote-author').textContent = `— ${q.a}`;
    const f = FACTS[i % FACTS.length];
    $('fact-text').textContent = f.t;
    $('fact-tag').textContent = f.c;
  }

  function renderAll() { renderHeader(); renderPriorities(); renderHabits(); renderCalendar(); renderWins(); }

  /* ---------- Toast ---------- */
  let toastTimer;
  function toast(msg) {
    const el = $('toast');
    el.textContent = msg;
    el.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => el.classList.remove('show'), 6000);
  }
  const fail = (err) => {
    console.error(err);
    toast(`Impossible d'enregistrer : ${err?.message === 'Failed to fetch' ? 'pas de connexion' : err?.message || 'erreur inconnue'}`);
  };

  /* ---------- Événements ---------- */
  $('habits').addEventListener('change', async (e) => {
    const input = e.target.closest('input[data-habit]');
    if (!input) return;
    const id = input.dataset.habit;
    const day = input.dataset.weekly ? mondayOf(ui.selected) : ui.selected;
    const on = input.checked;
    setCheck(day, id, on);
    renderAll();
    try { await api('toggle', { body: { day, habit: id, checked: on } }); }
    catch (err) { setCheck(day, id, !on); renderAll(); fail(err); }
  });

  $('win-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const input = $('win-input');
    const text = input.value.trim();
    if (!text) return;
    input.disabled = true;
    try {
      const { win } = await api('win_add', { body: { day: ui.selected, text } });
      store.wins.set(win.id, win);
      store.stats.total++;
      input.value = '';
      renderAll();
    } catch (err) { fail(err); }
    input.disabled = false;
    input.focus();
  });

  $('win-list').addEventListener('click', async (e) => {
    const btn = e.target.closest('.del');
    if (!btn || !confirm('Supprimer cette réussite ?')) return;
    const id = Number(btn.dataset.id);
    const saved = store.wins.get(id);
    store.wins.delete(id);
    store.stats.total--;
    renderAll();
    try { await api('win_delete', { body: { id } }); }
    catch (err) { store.wins.set(id, saved); store.stats.total++; renderAll(); fail(err); }
  });

  /* Priorités : sauvegarde auto (pause de frappe, sortie du champ ou Entrée) */
  const prioTimers = {};
  function setPrio(day, slot, patch) {
    const cur = { ...prioOf(day, slot), ...patch };
    if (!store.prios.has(day)) store.prios.set(day, {});
    store.prios.get(day)[slot] = cur;
  }
  async function savePrio(day, slot) {
    clearTimeout(prioTimers[`${day}#${slot}`]);
    prioTimers[`${day}#${slot}`] = null;
    const p = prioOf(day, slot);
    try { await api('priority', { body: { day, slot: Number(slot), text: p.text.trim(), done: p.done } }); }
    catch (err) { fail(err); }
  }
  $('prio-list').addEventListener('input', (e) => {
    if (!e.target.matches('[data-prio-text]')) return;
    const day = ui.selected;
    const slot = e.target.closest('.prio').dataset.slot;
    setPrio(day, slot, { text: e.target.value, ...(e.target.value.trim() === '' ? { done: false } : {}) });
    renderHeader(); renderPriorities(); renderHabits(); renderCalendar();
    clearTimeout(prioTimers[`${day}#${slot}`]);
    prioTimers[`${day}#${slot}`] = setTimeout(() => savePrio(day, slot), 700);
  });
  $('prio-list').addEventListener('focusout', (e) => {
    if (!e.target.matches('[data-prio-text]')) return;
    const key = Object.keys(prioTimers).find((k) => k.endsWith(`#${e.target.closest('.prio').dataset.slot}`) && prioTimers[k]);
    if (key) { const [day, slot] = key.split('#'); prioTimers[key] = null; savePrio(day, slot); }
  });
  $('prio-list').addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && e.target.matches('[data-prio-text]')) {
      const next = e.target.closest('.prio').nextElementSibling;
      (next ? next.querySelector('[data-prio-text]') : e.target).focus();
      if (!next) e.target.blur();
    }
  });
  $('prio-list').addEventListener('change', async (e) => {
    if (!e.target.matches('[data-prio-done]')) return;
    const day = ui.selected;
    const slot = e.target.closest('.prio').dataset.slot;
    const on = e.target.checked;
    setPrio(day, slot, { done: on });
    renderPriorities();
    try { await api('priority', { body: { day, slot: Number(slot), text: prioOf(day, slot).text.trim(), done: on } }); }
    catch (err) { setPrio(day, slot, { done: !on }); renderPriorities(); fail(err); }
  });

  $('cal-grid').addEventListener('click', (e) => {
    const btn = e.target.closest('[data-day]');
    if (!btn || btn.disabled) return;
    ui.selected = btn.dataset.day;
    renderAll();
  });

  async function goMonth(ym) {
    ui.month = ym;
    try { await loadMonth(ym); } catch (err) { fail(err); }
    renderCalendar();
  }
  $('cal-prev').addEventListener('click', () => goMonth(addMonths(ui.month, -1)));
  $('cal-next').addEventListener('click', () => goMonth(addMonths(ui.month, 1)));

  $('back-today').addEventListener('click', async () => {
    ui.selected = today();
    await goMonth(ymOf(ui.selected));
    renderAll();
  });

  $('quote-next').addEventListener('click', () => { ui.quoteOffset++; renderInspire(); });

  // Si la page reste ouverte après minuit, on passe au nouveau jour.
  let lastToday = today();
  document.addEventListener('visibilitychange', async () => {
    if (document.hidden || today() === lastToday) return;
    const wasOnToday = ui.selected === lastToday;
    lastToday = today();
    store.loaded.delete(ymOf(lastToday));
    if (wasOnToday) { ui.selected = lastToday; ui.month = ymOf(lastToday); }
    try { await loadMonth(ymOf(lastToday)); } catch (err) { fail(err); }
    renderInspire();
    renderAll();
  });

  /* ---------- Récap (pied de page) ---------- */
  function renderRecap() {
    const recap = window.RECAP || { stats: [], pillars: [] };
    $('recap-stats').replaceChildren(...recap.stats.map((st) => {
      const div = document.createElement('div');
      const strong = document.createElement('strong');
      const span = document.createElement('span');
      strong.textContent = st.value;
      span.textContent = st.label;
      div.append(strong, span);
      return div;
    }));
    $('pillars').replaceChildren(...recap.pillars.map((p) => {
      const span = document.createElement('span');
      span.textContent = p;
      return span;
    }));
  }

  /* ---------- Démarrage ---------- */
  (async () => {
    renderRecap();
    buildHabits();
    renderInspire();
    renderAll();
    try {
      await Promise.all([loadMonth(ui.month), loadMonth(addMonths(ui.month, -1))]);
    } catch (err) { console.error(err); toast(`Impossible de charger tes données : ${err.message}`); }
    renderAll();
  })();
})();
