/* Smart Village — shared front-end helpers (vanilla JS, no dependencies). */

/* ------------------------------------------------------------------ icons */
export const ICONS = {
  home: '<path d="M3 11.5 12 4l9 7.5"/><path d="M6 10v10h12V10"/><path d="M10 20v-6h4v6"/>',
  water: '<path d="M12 3s6 6.5 6 10a6 6 0 0 1-12 0c0-3.5 6-10 6-10Z"/>',
  road: '<path d="M4 21 8 3"/><path d="M20 21 16 3"/><path d="M12 4v3"/><path d="M12 11v3"/><path d="M12 18v3"/>',
  bin: '<path d="M4 7h16"/><path d="M9 7V5h6v2"/><path d="M6 7l1 13h10l1-13"/>',
  lamp: '<path d="M9 21h6"/><path d="M12 21v-6"/><path d="M8 15a6 6 0 1 1 8 0Z"/>',
  drain: '<path d="M3 6h18"/><path d="M6 6v6"/><path d="M10 6v6"/><path d="M14 6v6"/><path d="M18 6v6"/><path d="M4 16h16l-2 4H6Z"/>',
  check: '<path d="m5 13 4 4L19 7"/>',
  sun: '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
  moon: '<path d="M21 13A9 9 0 1 1 11 3a7 7 0 0 0 10 10Z"/>',
  menu: '<path d="M4 7h16M4 12h16M4 17h16"/>',
  x: '<path d="m6 6 12 12M18 6 6 18"/>',
  camera: '<path d="M4 8h3l2-2h6l2 2h3v11H4Z"/><circle cx="12" cy="13" r="3.5"/>',
  pin: '<path d="M12 21s7-6.2 7-11a7 7 0 1 0-14 0c0 4.8 7 11 7 11Z"/><circle cx="12" cy="10" r="2.5"/>',
  users: '<circle cx="9" cy="8" r="3"/><path d="M3 20a6 6 0 0 1 12 0"/><path d="M16 5.5a3 3 0 0 1 0 5"/><path d="M17 14.5a5.5 5.5 0 0 1 4 5.5"/>',
  chart: '<path d="M4 20V10"/><path d="M10 20V4"/><path d="M16 20v-7"/><path d="M22 20H2"/>',
  clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
  team: '<path d="M16 20v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2"/><circle cx="9.5" cy="7" r="3.5"/><path d="M21 20v-2a4 4 0 0 0-3-3.9"/><path d="M15.5 3.6a4 4 0 0 1 0 6.8"/>',
};

export function icon(name, size = 18) {
  return `<svg viewBox="0 0 24 24" width="${size}" height="${size}" fill="none" stroke="currentColor"
    stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICONS[name] || ''}</svg>`;
}

/* ------------------------------------------------------------------ api */
export async function api(path, { method = 'GET', body, formData } = {}) {
  const options = { method, credentials: 'same-origin', headers: {} };
  if (formData) {
    options.body = formData;
  } else if (body !== undefined) {
    options.headers['Content-Type'] = 'application/json';
    options.body = JSON.stringify(body);
  }

  let response;
  try {
    response = await fetch(path, options);
  } catch (err) {
    throw new ApiError('Cannot reach the server. Check your connection and try again.', 0);
  }

  let payload = {};
  try {
    payload = await response.json();
  } catch {
    payload = { ok: false, error: 'The server returned an unexpected response.' };
  }
  if (!response.ok || payload.ok === false) {
    throw new ApiError(payload.error || 'Something went wrong.', response.status, payload.fields);
  }
  return payload;
}

export class ApiError extends Error {
  constructor(message, status = 0, fields = null) {
    super(message);
    this.status = status;
    this.fields = fields;
  }
}

/* ------------------------------------------------------------------ session */
export async function getSession() {
  try {
    const data = await api('/api/me.php');
    return data.user;
  } catch {
    return null;
  }
}

export async function signOut() {
  await api('/api/logout.php', { method: 'POST' });
  window.location.href = '/index.html';
}

/**
 * Returns a safe same-origin path from `?next=...`, or `fallback`.
 */
export function safeNextUrl(fallback = '') {
  const next = new URLSearchParams(window.location.search).get('next');
  if (!next || !next.startsWith('/') || next.startsWith('//') || next.startsWith('/\\')) {
    return fallback;
  }
  try {
    const parsed = new URL(next, window.location.origin);
    if (parsed.origin === window.location.origin) {
      return parsed.pathname + parsed.search + parsed.hash;
    }
  } catch {
    return fallback;
  }
  return fallback;
}

/**
 * Ensures an active session exists; otherwise redirects to the sign-in page.
 */
export async function requireAuth() {
  const user = await getSession();
  if (!user) {
    const next = encodeURIComponent(window.location.pathname + window.location.search);
    window.location.replace(`/login.html?next=${next}`);
    return null;
  }
  return user;
}

/* ------------------------------------------------------------------ toast */
export function toast(message, kind = 'success') {
  let host = document.querySelector('.toast-host');
  if (!host) {
    host = document.createElement('div');
    host.className = 'toast-host';
    host.setAttribute('role', 'status');
    host.setAttribute('aria-live', 'polite');
    document.body.appendChild(host);
  }
  const el = document.createElement('div');
  el.className = `toast${kind === 'error' ? ' toast--error' : kind === 'info' ? ' toast--info' : ''}`;
  el.textContent = message;
  host.appendChild(el);
  setTimeout(() => {
    el.style.opacity = '0';
    el.style.transition = 'opacity .25s ease';
    setTimeout(() => el.remove(), 260);
  }, 4200);
}

/* ------------------------------------------------------------------ utils */
export function esc(value) {
  return String(value ?? '').replace(/[&<>"']/g, (ch) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
  }[ch]));
}

export function formatDate(value) {
  if (!value) return '—';
  const date = new Date(String(value).replace(' ', 'T'));
  if (Number.isNaN(date.getTime())) return esc(value);
  return date.toLocaleString('en-IN', {
    day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit',
  });
}

export function formatDay(value) {
  if (!value) return '—';
  const date = new Date(String(value).replace(' ', 'T'));
  if (Number.isNaN(date.getTime())) return esc(value);
  return date.toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
}

export const CATEGORY_LABELS = {
  roads: 'Damaged road',
  water: 'Water leakage / supply',
  drainage: 'Drainage problem',
  garbage: 'Garbage collection',
  streetlight: 'Streetlight',
  other: 'Other problem',
};

export const STATUS_LABELS = {
  submitted: 'Submitted',
  assigned: 'Assigned',
  in_progress: 'In progress',
  resolved: 'Resolved',
  rejected: 'Not valid',
};

export const STATUS_ORDER = ['submitted', 'assigned', 'in_progress', 'resolved'];

export function categoryLabel(key) {
  return CATEGORY_LABELS[key] || key;
}

export function statusBadge(status) {
  return `<span class="badge badge--${esc(status)}">${esc(STATUS_LABELS[status] || status)}</span>`;
}

export function priorityBadge(priority) {
  return `<span class="badge badge--${esc(priority)}">${esc(priority)}</span>`;
}

export function priorityDot(priority) {
  return `<span class="dot dot--${esc(priority)}" aria-hidden="true"></span>`;
}

export function initials(name) {
  return String(name || '?')
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0].toUpperCase())
    .join('');
}

/**
 * Merges the opened and resolved monthly series into one ordered list so a
 * month that only has resolutions still appears on the chart.
 * Returns [{ month, opened, resolved }] for the last `count` months.
 */
export function mergeMonthly(stats, count = 6) {
  const opened = new Map();
  const resolved = new Map();
  for (const row of stats?.monthly || []) {
    opened.set(row.month, Number(row.opened) || 0);
  }
  for (const row of stats?.resolved_monthly || []) {
    resolved.set(row.month, Number(row.resolved) || 0);
  }
  const months = [...new Set([...opened.keys(), ...resolved.keys()])].sort();
  return months.slice(-count).map((month) => ({
    month,
    opened: opened.get(month) || 0,
    resolved: resolved.get(month) || 0,
  }));
}

/* ------------------------------------------------------------------ chrome */
export function renderChrome(active = '') {
  const header = document.querySelector('[data-site-header]');
  const footer = document.querySelector('[data-site-footer]');
  if (!header) return;

  const nav = [
    { href: '/index.html', label: 'Home', key: 'home' },
    { href: '/report.html', label: 'Report an issue', key: 'report' },
    { href: '/my-complaints.html', label: 'My complaints', key: 'mine' },
    { href: '/admin.html', label: 'Panchayat', key: 'admin', roles: ['panchayat'] },
    { href: '/team.html', label: 'My work', key: 'team', roles: ['team'] },
  ];

  header.className = 'site-header';
  header.innerHTML = `
    <div class="container site-header__inner">
      <a class="brand" href="/index.html">
        <span class="brand__mark">${icon('home', 20)}</span>
        <span>
          <span class="brand__name">Smart Village</span>
          <span class="brand__sub">Digital Maintenance &amp; Management</span>
        </span>
      </a>
      <button class="btn btn--outline btn--sm nav-toggle" type="button" aria-expanded="false" aria-label="Open menu">
        ${icon('menu', 18)}
      </button>
      <nav class="nav" aria-label="Main"></nav>
    </div>`;

  const navEl = header.querySelector('.nav');
  const toggle = header.querySelector('.nav-toggle');

  getSession().then((user) => {
    const items = nav.filter((item) => !item.roles || (user && item.roles.includes(user.role)));
    navEl.innerHTML = items
      .map((item) => `<a href="${item.href}"${item.key === active ? ' class="is-active"' : ''}>${item.label}</a>`)
      .join('');

    const actions = document.createElement('div');
    actions.className = 'nav';
    actions.style.marginLeft = 'auto';

    if (user) {
      actions.innerHTML = `
        <span class="badge" title="${esc(user.role)}">${esc(user.name)}</span>
        <button class="btn btn--ghost btn--sm" type="button" data-signout>Sign out</button>`;
    } else {
      actions.innerHTML = `
        <a href="/login.html">Sign in</a>
        <a class="btn btn--primary btn--sm" href="/register.html" style="color:var(--on-primary)">Register</a>`;
    }
    header.querySelector('.site-header__inner').appendChild(actions);

    actions.querySelector('[data-signout]')?.addEventListener('click', () => signOut());

    toggle.addEventListener('click', () => {
      const open = navEl.classList.toggle('is-open');
      toggle.setAttribute('aria-expanded', String(open));
      toggle.innerHTML = open ? icon('x', 18) : icon('menu', 18);
    });

    const themeBtn = document.querySelector('[data-theme-toggle]');
    if (themeBtn) {
      themeBtn.innerHTML = document.documentElement.dataset.theme === 'dark' ? icon('sun', 18) : icon('moon', 18);
      themeBtn.addEventListener('click', toggleTheme);
    }
  });

  if (footer) {
    footer.className = 'site-footer';
    footer.innerHTML = `
      <div class="container">
        <div class="grid cols-4">
          <div>
            <div class="brand" style="margin-bottom:.75rem">
              <span class="brand__mark">${icon('home', 20)}</span>
              <span>
                <span class="brand__name">Smart Village</span>
                <span class="brand__sub">Digital Maintenance &amp; Management</span>
              </span>
            </div>
            <p class="muted" style="font-size:.86rem">
              A digital maintenance and management system that connects villagers
              with the panchayat and the maintenance crews that keep the village running.
            </p>
          </div>
          <div>
            <h4>For residents</h4>
            <ul>
              <li><a href="/report.html">Report a problem</a></li>
              <li><a href="/my-complaints.html">Track my complaint</a></li>
              <li><a href="/register.html">Create an account</a></li>
              <li><a href="/visit.html">Field visit &amp; awareness</a></li>
            </ul>
          </div>
          <div>
            <h4>For the panchayat</h4>
            <ul>
              <li><a href="/admin.html">Panchayat dashboard</a></li>
              <li><a href="/login.html">Team sign in</a></li>
              <li><a href="/api/stats.php">Live statistics (JSON)</a></li>
            </ul>
          </div>
          <div>
            <h4>Problem types</h4>
            <ul>
              <li><a href="/report.html?category=roads">Damaged roads</a></li>
              <li><a href="/report.html?category=water">Water leakage</a></li>
              <li><a href="/report.html?category=drainage">Drainage</a></li>
              <li><a href="/report.html?category=garbage">Garbage collection</a></li>
              <li><a href="/report.html?category=streetlight">Streetlights</a></li>
            </ul>
          </div>
        </div>
        <div class="site-footer__bottom row row--between">
          <span>Smart Village — Digital Maintenance and Management System</span>
          <span>HTML · CSS · JavaScript · PHP · MySQL</span>
        </div>
      </div>`;
  }
}

export function toggleTheme() {
  const root = document.documentElement;
  const next = root.dataset.theme === 'dark' ? 'light' : 'dark';
  root.dataset.theme = next;
  try {
    localStorage.setItem('sv-theme', next);
  } catch (err) {
    /* storage unavailable */
  }
  const btn = document.querySelector('[data-theme-toggle]');
  if (btn) btn.innerHTML = next === 'dark' ? icon('sun', 18) : icon('moon', 18);
}

export function initTheme() {
  let stored = null;
  try {
    stored = localStorage.getItem('sv-theme');
  } catch (err) {
    /* storage unavailable */
  }
  const prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
  document.documentElement.dataset.theme = stored || (prefersDark ? 'dark' : 'light');
}
