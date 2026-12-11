'use strict';

const $ = (id) => document.getElementById(id);
const BASE = document.body.dataset.base;
const TITLE = document.title;

// Everything is built as text nodes, never as HTML.
const el = (tag, attrs = {}, ...children) => {
  const node = document.createElement(tag);
  for (const [key, value] of Object.entries(attrs)) {
    if (value === undefined || value === null || value === false) continue;
    key === 'class' ? (node.className = value) : node.setAttribute(key, value);
  }
  node.append(...children.filter((child) => child !== null && child !== undefined && child !== false));
  return node;
};

const SVG = 'http://www.w3.org/2000/svg';
const ICONS = {
  up: 'M5 12.5l4.5 4.5L19 7.5', down: 'M6 6l12 12M18 6L6 18', warn: 'M12 5v9M12 18.5v.5',
  off: 'M7 12h10', unknown: 'M9 9a3 3 0 1 1 4 2.8c-.7.3-1 .9-1 1.7M12 17.5v.5', starting: 'M12 7v5l3 2',
  maintenance: 'M9 7v10M15 7v10', info: 'M12 11v6M12 7v.5',
};
const icon = (name) => {
  const svg = document.createElementNS(SVG, 'svg');
  svg.setAttribute('viewBox', '0 0 24 24');
  svg.setAttribute('aria-hidden', 'true');
  const path = document.createElementNS(SVG, 'path');
  for (const [k, v] of Object.entries({ d: ICONS[name], fill: 'none', stroke: 'currentColor', 'stroke-width': 3, 'stroke-linecap': 'round', 'stroke-linejoin': 'round' })) path.setAttribute(k, v);
  svg.append(path);
  return svg;
};

const WORDS = { up: 'Working', down: 'Down', off: 'Off', starting: 'Starting', maintenance: 'Maintenance', unknown: 'Not known' };
const state = (name, word) => el('span', { class: `state ${name}` }, icon(name), word ?? WORDS[name]);

const bytes = (n) => {
  if (n === undefined || n === null) return 'not known';
  const names = ['B', 'KB', 'MB', 'GB', 'TB'];
  let i = 0;
  while (n >= 1024 && i < 4) { n /= 1024; i++; }
  return `${n >= 100 || i === 0 ? Math.round(n) : n.toFixed(1)} ${names[i]}`;
};
const plural = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`;
const span = (seconds) => {
  const s = Math.max(0, Math.round(seconds));
  if (s < 60) return 'less than a minute';
  if (s < 3600) return plural(Math.round(s / 60), 'minute');
  if (s < 172800) {
    const h = Math.floor(s / 3600), m = Math.round((s % 3600) / 60);
    return h >= 24 || !m || m === 60 ? plural(Math.round(s / 3600), 'hour') : `${plural(h, 'hour')} ${m} min`;
  }
  return plural(Math.floor(s / 86400), 'day');
};
const ago = (at, now) => (now - at < 60 ? 'just now' : `${span(now - at)} ago`);
const percent = (n) => (n === null || n === undefined ? 'No history yet' : n >= 99.995 ? '100% up' : `${n.toFixed(2)}% up`);
const date = (at) => new Date(at * 1000).toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' });
const when = (at) => new Date(at * 1000).toLocaleString(undefined, { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });

// ---- pieces ----
const bars = (item, days = 90) => {
  const known = item.days.filter((d) => d.up !== null).length;
  const row = el('div', { class: 'bars', role: 'img', tabindex: '0', 'aria-label': `${item.label}: ${percent(item.uptime)}, ${plural(known, 'day')} of history` });
  for (const day of item.days.slice(-days)) {
    const kind = day.up === null ? '' : day.up >= 0.999 ? 'ok' : day.up >= 0.95 ? 'some' : 'lots';
    const bar = el('span', { class: kind });
    bar.tip = [date(day.day), day.up === null ? 'No data' : day.up >= 0.99995 ? 'No problems' : `${(day.up * 100).toFixed(2)}% up, down for about ${span((1 - day.up) * 86400)}`];
    row.append(bar);
  }
  return row;
};
const scale = (item, days = 90) => el('div', { class: 'scale' },
  days < 90 ? el('span', {}, `${days} days ago`) : el('span', {}, el('span', { class: 'long' }, '90 days ago'), el('span', { class: 'short' }, '45 days ago')),
  el('span', { title: 'Up to the last 90 days' }, item.uptime === null ? 'No history yet' : `${percent(item.uptime)} in 90 days`), el('span', {}, 'Today'));

const speed = (item) => {
  const points = item.speed.map((ms, i) => [i, ms]).filter(([, ms]) => ms !== null);
  if (points.length < 3) return null;
  const top = Math.max(...points.map(([, ms]) => ms)) * 1.1 || 1;
  const svg = document.createElementNS(SVG, 'svg');
  svg.setAttribute('viewBox', '0 0 47 38');
  svg.setAttribute('preserveAspectRatio', 'none');
  const path = document.createElementNS(SVG, 'path');
  // A gap in the data is a gap in the line.
  path.setAttribute('d', points.map(([i, ms], n) => `${n && points[n - 1][0] === i - 1 ? 'L' : 'M'}${i} ${(37 - (ms / top) * 35).toFixed(1)}`).join(' '));
  svg.append(path);
  const box = el('div', { class: 'speed', role: 'img', tabindex: '0', 'aria-label': `${item.label}: answer time over the last 24 hours, up to ${Math.round(top / 1.1)} milliseconds` }, el('p', {}, 'Answer time, last 24 hours'), svg);
  box.tips = item.speed.map((ms, i) => [`${span((48 - i) * 1800)} ago`, ms === null ? 'No data' : `${ms} ms to answer`]);
  return box;
};

// A server its owner put in maintenance: their message and when it ends.
const paused = (item) => item.state === 'maintenance' && (item.message || item.until)
  ? el('div', {}, item.message ? el('p', { class: 'note' }, item.message) : null, item.until ? el('p', { class: 'note' }, `Until ${when(item.until)}`) : null) : null;

const row = (item) => el('article', { class: 'panel row' },
  el('div', { class: 'row-top' }, el('h3', {}, item.label), item.ms !== undefined && item.state === 'up' ? el('span', { class: 'note' }, `${item.ms} ms`) : null, state(item.state)),
  item.note ? el('p', { class: 'note' }, item.note) : null, paused(item), el('div', { class: 'bars-gap' }), bars(item), scale(item), speed(item));

const game = (item, now) => {
  const facts = [];
  if (item.cpu !== undefined) facts.push(['Processor', `${Math.round(item.cpu)}%`, '100% is one core']);
  if (item.mem !== undefined) facts.push(['Memory', item.mem_limit ? `${bytes(item.mem)} of ${bytes(item.mem_limit)}` : bytes(item.mem)]);
  if (item.running_ms) facts.push(['Running for', span(item.running_ms / 1000)]);
  if (item.ms !== undefined && item.players !== undefined) facts.push(['Answers in', `${item.ms} ms`]);
  return el('article', { class: 'panel card' },
    el('div', { class: 'card-top' }, el('h3', {}, item.label), state(item.state)),
    item.note ? el('p', { class: 'note' }, item.note) : null,
    paused(item),
    item.players !== undefined ? el('p', { class: 'figure' }, el('b', {}, String(item.players)), el('span', {}, `of ${item.max} playing`)) : null,
    facts.length ? el('dl', {}, ...facts.map(([k, v, t]) => el('div', { title: t }, el('dt', {}, k), el('dd', {}, v)))) : null,
    el('div', { class: 'bars-gap' }), bars(item, 30), scale(item, 30));
};

const meter = (label, value, text, warn, bad) => el('div', { class: 'meter' },
  el('div', {}, el('span', {}, label), el('span', {}, text)),
  (() => {
    const fill = el('div', { class: `fill ${value >= bad ? 'bad' : value >= warn ? 'warn' : ''}` });
    fill.style.width = `${Math.max(1, Math.min(100, value))}%`;
    return el('div', { class: 'track', role: 'meter', 'aria-label': label, 'aria-valuenow': Math.round(value), 'aria-valuemin': 0, 'aria-valuemax': 100 }, fill);
  })());

const machineProblems = (m) => {
  if (!m.host) return [];
  const problems = [];
  if (m.host.disk_total && m.host.disk / m.host.disk_total >= 0.85) problems.push(`${m.label}: the disk is nearly full`);
  if (m.host.mem / m.host.mem_total >= 0.93) problems.push(`${m.label}: memory is nearly full`);
  return problems;
};
const machine = (m) => {
  const h = m.host;
  if (!h) return el('article', { class: 'panel card' }, el('div', { class: 'card-top' }, el('h3', {}, m.label), state('unknown')), el('p', { class: 'note' }, 'No reading right now.'));
  const bad = machineProblems(m).length;
  return el('article', { class: 'panel card' },
    el('div', { class: 'card-top' }, el('h3', {}, m.label), bad ? state('warn', 'Needs a look') : state('up', 'Fine')),
    meter('Processor', h.cpu, `${Math.round(h.cpu)}%`, 85, 97),
    meter('Memory', (100 * h.mem) / h.mem_total, `${bytes(h.mem)} of ${bytes(h.mem_total)}`, 85, 93),
    h.disk_total ? meter('Disk', (100 * h.disk) / h.disk_total, `${bytes(h.disk)} of ${bytes(h.disk_total)}`, 75, 85) : null);
};

// A backup is late when its own schedule says another should have run by now.
const backupState = (b, now) => (!b.at ? ['warn', 'None yet'] : !b.every ? ['off', 'No schedule'] : now - b.at > b.every * 1.1 + 3600 ? ['warn', 'Late'] : ['up', 'Up to date']);
const backup = (b, now) => el('div', { class: 'row' }, el('div', { class: 'row-top' }, el('h3', {}, b.label),
  b.at ? el('span', { class: 'note' }, `${ago(b.at, now)}, ${bytes(b.size)}, ${b.kept === 1 ? '1 copy' : `${b.kept} copies`} kept`) : null, state(...backupState(b, now))));
const certificateState = (c) => (c.days === null ? ['unknown', 'Not known'] : c.days < 0 ? ['down', 'Run out'] : c.days < 14 ? ['warn', 'Runs out soon'] : ['up', 'Valid']);
const certificate = (c) => el('div', { class: 'row' }, el('div', { class: 'row-top' }, el('h3', {}, c.label),
  c.days !== null ? el('span', { class: 'note' }, `${plural(c.days, 'day')} left`) : null, state(...certificateState(c))));

const incident = (i, now) => el('div', { class: 'row' }, el('div', { class: 'row-top' }, el('h3', {}, i.label),
  i.ended ? state('up', 'Fixed') : state('down', 'Still down')),
el('p', { class: 'note' }, i.ended ? `Down for ${span(i.ended - i.began)}, from ${when(i.began)}` : `Down since ${when(i.began)}, ${span(now - i.began)} so far`));

// Written by hand: a notice, a problem with its updates, or planned maintenance.
const postState = (p, now) => {
  if (p.ends && p.ends <= now) return p.kind === 'problem' ? ['up', 'Fixed'] : ['off', 'Done'];
  if (p.starts > now) return ['maintenance', 'Planned'];
  return { problem: ['down', 'Being fixed'], maintenance: ['maintenance', 'In progress'], notice: ['info', 'Notice'] }[p.kind];
};
const postTime = (p, now) => {
  if (p.kind === 'notice') return null;
  if (p.kind === 'maintenance') {
    if (p.starts > now) return `From ${when(p.starts)} to ${when(p.ends)}, about ${span(p.ends - p.starts)}`;
    return p.ends > now ? `Since ${when(p.starts)}, until about ${when(p.ends)}` : `From ${when(p.starts)}, took ${span(p.ends - p.starts)}`;
  }
  return p.ends && p.ends <= now ? `From ${when(p.starts)}, fixed after ${span(p.ends - p.starts)}` : `Since ${when(p.starts)}`;
};
const post = (p, now) => el('article', { class: `row post ${p.kind}` },
  el('div', { class: 'row-top' }, el('h3', {}, p.title), state(...postState(p, now))),
  postTime(p, now) ? el('p', { class: 'note' }, postTime(p, now)) : null,
  p.rows.length ? el('p', { class: 'note' }, `About: ${p.rows.join(', ')}`) : null,
  p.body ? el('p', { class: 'text' }, p.body) : null,
  p.updates.length ? el('ol', { class: 'updates' }, ...[...p.updates].reverse().map((u) => el('li', {}, el('time', {}, when(u.at)), el('p', { class: 'text' }, u.text)))) : null);

const group = (title, note, inner) => el('section', { class: 'group' }, el('h2', {}, title), note ? el('p', {}, note) : null, inner);

const draw = (data) => {
  const now = data.now;
  const items = data.groups.flatMap((g) => g.items);
  const down = items.filter((i) => i.state === 'down').map((i) => i.label);
  const posts = data.posts ?? [];
  // Problems first, then maintenance, then news; newest first within each.
  const open = posts.filter((p) => p.starts <= now && !(p.ends && p.ends <= now)).sort((a, b) => ['problem', 'maintenance', 'notice'].indexOf(a.kind) - ['problem', 'maintenance', 'notice'].indexOf(b.kind));
  const planned = posts.filter((p) => p.starts > now).sort((a, b) => a.starts - b.starts);
  const problems = open.filter((p) => p.kind === 'problem');
  const working = open.filter((p) => p.kind === 'maintenance');
  const resting = items.filter((i) => i.state === 'maintenance').map((i) => i.label);
  const look = [...data.machines.flatMap(machineProblems),
    ...data.backups.filter((b) => ['warn', 'down'].includes(backupState(b, now)[0])).map((b) => `${b.label}: ${backupState(b, now)[1].toLowerCase()}`),
    ...data.certificates.filter((c) => ['warn', 'down'].includes(certificateState(c)[0])).map((c) => `${c.label}: certificate ${certificateState(c)[1].toLowerCase()}`)];
  const stale = data.checked && now - data.checked > 300;

  let badge = ['', 'up'], title = 'Everything is working', text = `${plural(items.filter((i) => i.state === 'up').length, 'thing')} checked and fine.`;
  if (!data.checked) [badge, title, text] = [['none', 'unknown'], 'First check is running', 'This takes about a minute.'];
  else if (!data.online || stale) [badge, title, text] = [['none', 'unknown'], 'Checks are paused', 'The checker itself has a problem, so what you see below may be old.'];
  else if (down.length) [badge, title, text] = [['bad', 'down'], down.length === 1 ? `${down[0]} is down` : `${down.length} things are down`, down.length === 1 ? 'Everything else is shown below.' : down.join(', ')];
  else if (problems.length) [badge, title, text] = [['bad', 'down'], problems[0].title, problems.length === 1 ? 'Being fixed. Updates are below.' : `And ${plural(problems.length - 1, 'other problem')}. Updates are below.`];
  else if (working.length) [badge, title, text] = [['info', 'maintenance'], 'Maintenance in progress', working.map((p) => p.title).join('. ')];
  else if (resting.length) [badge, title, text] = [['info', 'maintenance'], 'Maintenance in progress', resting.join(', ')];
  else if (look.length) [badge, title, text] = [['warn', 'warn'], 'Working, but needs a look', look.join('. ')];
  $('summary').replaceChildren(el('div', { class: `badge ${badge[0]}` }, icon(badge[1])), el('div', {}, el('h2', {}, title), el('p', {}, text)));
  $('updated').textContent = data.checked ? `Checked ${ago(data.checked, now)}` : '';
  $('intro').textContent = data.intro ?? '';
  $('intro').hidden = !data.intro;
  const footer = data.footer && (data.footer.url ? el('a', { href: data.footer.url, rel: 'noopener noreferrer' }, data.footer.text) : data.footer.text);
  $('own-footer').replaceChildren(...(footer ? [footer] : []));
  $('own-footer').hidden = !footer;
  document.title = down.length ? `(${down.length} down) ${TITLE}` : TITLE;

  const parts = [];
  if (open.length) parts.push(group('News', null, el('div', { class: 'panel list' }, ...open.map((p) => post(p, now)))));
  if (data.incidents.some((i) => !i.ended)) parts.push(group('Happening now', null, el('div', { class: 'panel list' }, ...data.incidents.filter((i) => !i.ended).map((i) => incident(i, now)))));
  if (planned.length) parts.push(group('Planned maintenance', 'The rows it is about may be off for a while. That does not count as down time.', el('div', { class: 'panel list' }, ...planned.map((p) => post(p, now)))));
  const firstCards = data.groups.find((g) => g.items.every((i) => i.kind === 'game'));
  for (const g of data.groups) {
    const cards = g.items.every((i) => i.kind === 'game');
    parts.push(group(g.label, cards && g === firstCards ? 'A server someone turned off shows as Off and does not count as a problem.' : null, cards ? el('div', { class: 'cards' }, ...g.items.map((i) => game(i, now))) : el('div', { class: 'rows' }, ...g.items.map(row))));
  }
  if (data.machines.length) parts.push(group('Machines', 'What everything runs on.', el('div', { class: 'cards' }, ...data.machines.map(machine))));
  if (data.backups.length) parts.push(group('Backups', null, el('div', { class: 'panel list' }, ...data.backups.map((b) => backup(b, now)))));
  if (data.certificates.length) parts.push(group('Secure connections', null, el('div', { class: 'panel list' }, ...data.certificates.map(certificate))));
  // Problems found by the checks and those written up by hand, newest first.
  const past = [...data.incidents.filter((i) => i.ended).map((i) => [i.began, incident(i, now)]),
    ...posts.filter((p) => p.kind !== 'notice' && p.ends && p.ends <= now).map((p) => [p.starts, post(p, now)])].sort((a, b) => b[0] - a[0]).map(([, node]) => node);
  parts.push(group('Last 14 days', null, el('div', { class: 'panel list' }, ...(past.length ? past : [el('p', { class: 'empty' }, data.incidents.length ? 'No earlier problems.' : 'No problems.')]))));
  $('content').replaceChildren(...parts);
};

// ---- hover, touch and keyboard details ----
const tip = $('tip');
const show = (lines, x, y) => {
  tip.replaceChildren(el('b', {}, lines[0]), lines[1]);
  tip.hidden = false;
  const box = tip.getBoundingClientRect();
  tip.style.left = `${Math.max(8, Math.min(innerWidth - box.width - 8, x - box.width / 2))}px`;
  tip.style.top = `${y - box.height - 12 < 8 ? y + 18 : y - box.height - 12}px`;
};
const hide = () => { tip.hidden = true; document.querySelectorAll('.bars .on').forEach((b) => b.classList.remove('on')); };
document.addEventListener('pointermove', (event) => {
  const bar = event.target.closest?.('.bars span');
  const line = event.target.closest?.('.speed');
  if (bar) return show(bar.tip, event.clientX, bar.getBoundingClientRect().top);
  if (line) {
    const box = line.querySelector('svg').getBoundingClientRect();
    return show(line.tips[Math.max(0, Math.min(47, Math.floor(((event.clientX - box.left) / box.width) * 48)))], event.clientX, box.top);
  }
  hide();
});
document.addEventListener('pointerleave', hide);
document.addEventListener('scroll', hide, { passive: true });
document.addEventListener('focusout', hide);
document.addEventListener('keydown', (event) => {
  const target = event.target.closest?.('.bars, .speed');
  if (!target || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
  event.preventDefault();
  const list = target.classList.contains('bars') ? [...target.children].filter((b) => b.offsetWidth) : target.tips;
  const at = Math.max(0, Math.min(list.length - 1, (target.at ?? list.length) + (event.key === 'ArrowLeft' ? -1 : 1)));
  target.at = at;
  hide();
  const box = target.getBoundingClientRect();
  if (list[at].classList) list[at].classList.add('on');
  show(list[at].tip ?? list[at], box.left + ((at + 0.5) / list.length) * box.width, box.top);
});

// ---- locking, unlocking and refreshing ----
let timer = null;
const locked = (ready) => {
  clearTimeout(timer);
  $('content').replaceChildren();
  $('page').hidden = true;
  $('lock').hidden = false;
  $('lock-text').textContent = ready ? 'Enter the PIN.' : 'No PIN has been set yet.';
  $('pin').disabled = !ready;
  if (ready) $('pin').focus();
};
const load = async () => {
  clearTimeout(timer);
  try {
    const answer = await fetch(`${BASE}/api/status`, { cache: 'no-store' });
    if (answer.status === 401) return locked((await answer.json()).ready);
    if (!answer.ok) throw new Error();
    const data = await answer.json();
    $('lock').hidden = true;
    $('page').hidden = false;
    // A redraw would close an open detail, so it waits until that is gone.
    if (tip.hidden) draw(data);
  } catch {
    $('page').hidden ? locked(true) : ($('updated').textContent = 'Cannot reach the status page');
  }
  timer = setTimeout(load, 30000);
};

$('pin-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const button = event.target.querySelector('button');
  button.disabled = true;
  $('pin-error').textContent = '';
  try {
    const answer = await fetch(`${BASE}/api/unlock`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ pin: $('pin').value }) });
    if (answer.ok) {
      $('pin').value = '';
      await load();
    } else {
      const body = await answer.json().catch(() => ({}));
      $('pin-error').textContent = body.wait ? `Too many tries. Wait ${span(body.wait)}.` : body.error ?? 'That did not work. Try again.';
      $('pin').select();
    }
  } catch {
    $('pin-error').textContent = 'Cannot reach the status page.';
  }
  button.disabled = false;
});
document.addEventListener('visibilitychange', () => { if (!document.hidden && !$('page').hidden) load(); });
load();
