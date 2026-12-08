// Storage page: every file and site folder with its task; filter, sort, select and delete in bulk.
(() => {
  'use strict';
  const boot = JSON.parse(document.getElementById('boot').textContent);
  const $ = id => document.getElementById(id);
  let items = boot.items;
  const picked = new Set();
  const sort = { key: 'added', dir: -1 };
  const store = { get(k) { try { return localStorage.getItem(k); } catch { return null; } }, set(k, v) { try { localStorage.setItem(k, v); } catch { /* ignore */ } } };

  function h(tag, attrs = {}, ...kids) {
    const el = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs || {})) {
      if (v == null || v === false) continue;
      if (k === 'class') el.className = v;
      else if (k === 'dataset') Object.assign(el.dataset, v);
      else if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
      else if (k === 'checked' || k === 'indeterminate' || k === 'disabled') el[k] = !!v;
      else el.setAttribute(k, v === true ? '' : v);
    }
    for (const kid of kids.flat()) if (kid != null && kid !== false) el.append(kid.nodeType ? kid : document.createTextNode(String(kid)));
    return el;
  }
  const size = b => b < 1024 ? `${b} B` : b < 1048576 ? `${Math.max(1, Math.round(b / 1024))} KB` : b < 1073741824 ? `${(b / 1048576).toFixed(1)} MB` : `${(b / 1073741824).toFixed(2)} GB`;
  const day = at => new Date(at.replace(' ', 'T')).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
  const time = at => new Date(at.replace(' ', 'T')).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' }).toLowerCase();
  const ageDays = at => Math.floor((Date.parse(boot.today) - Date.parse(at.slice(0, 10))) / 86400000);
  const KIND = { site: 'Site folder', html: 'HTML page', image: 'Image', video: 'Video', archive: 'Zip', doc: 'Doc', design: 'Design', other: 'File' };
  const lastChange = i => i.updated && i.updated > i.added ? i.updated : i.added;

  // Filters: remembered, and the project / person lists come from what's actually stored.
  const F = ['q', 'kind', 'project', 'user', 'age'];
  const projects = [...new Map(items.map(i => [i.project.id, i.project.name]))].sort((a, b) => a[1].localeCompare(b[1]));
  projects.forEach(([id, name]) => $('st-project').append(h('option', { value: id }, name)));
  const people = [...new Map(items.map(i => [i.by, i.byName]))].sort((a, b) => a[1].localeCompare(b[1]));
  people.forEach(([id, name]) => $('st-user').append(h('option', { value: id }, name)));
  F.forEach(k => { const el = $('st-' + k); if (k !== 'q') el.value = store.get('lpm:storage:' + k) || ''; el.addEventListener(k === 'q' ? 'input' : 'change', () => { if (k !== 'q') store.set('lpm:storage:' + k, el.value); render(); }); });
  $('st-trash').addEventListener('change', render);

  function shown() {
    const q = $('st-q').value.trim().toLowerCase();
    const kind = $('st-kind').value, project = +$('st-project').value || 0, user = +$('st-user').value || 0, age = +$('st-age').value || 0;
    const trash = $('st-trash').checked;
    const list = items.filter(i =>
      (!q || i.name.toLowerCase().includes(q) || i.task.title.toLowerCase().includes(q)) &&
      (!kind || i.kind === kind) && (!project || i.project.id === project) && (!user || i.by === user) &&
      (!age || (age > 0 ? ageDays(lastChange(i)) > age : ageDays(i.added) <= -age)) &&
      (!trash || i.task.trashed));
    const val = i => sort.key === 'bytes' ? i.bytes : sort.key === 'name' ? i.name.toLowerCase() : sort.key === 'task' ? i.task.title.toLowerCase() : sort.key === 'updated' ? lastChange(i) : i.added;
    return list.sort((a, b) => (val(a) < val(b) ? -1 : val(a) > val(b) ? 1 : 0) * sort.dir || b.id - a.id);
  }

  function stats() {
    const total = items.reduce((n, i) => n + i.bytes, 0);
    const by = {};
    items.forEach(i => { by[i.kind] = (by[i.kind] || 0) + i.bytes; });
    const top = Object.entries(by).sort((a, b) => b[1] - a[1]).slice(0, 3);
    const old = items.filter(i => ageDays(lastChange(i)) > 90);
    const card = (label, value, sub, action) => h('div', { class: 'card st-stat' }, h('span', { class: 'muted small' }, label), h('strong', {}, value), sub ? h('span', { class: 'muted small' }, sub) : null, action);
    $('st-stats').replaceChildren(
      card('Files in tasks', size(total), `${items.length} ${items.length === 1 ? 'item' : 'items'}${top.length ? ' · most in ' + top.map(([k, b]) => `${KIND[k].toLowerCase()}s (${size(b)})`).join(', ') : ''}`),
      card('Not changed in 90+ days', size(old.reduce((n, i) => n + i.bytes, 0)), `${old.length} ${old.length === 1 ? 'item' : 'items'}`,
        old.length ? h('button', { type: 'button', class: 'link-btn', onclick: () => { $('st-age').value = '90'; store.set('lpm:storage:age', '90'); render(); } }, 'Show them') : null),
      card('Meeting-notes images', size(boot.notes), 'Managed with their docs'),
      card('Leftovers on disk', size(boot.leftovers.bytes), boot.leftovers.count ? `${boot.leftovers.count} unused ${boot.leftovers.count === 1 ? 'file' : 'files'}, e.g. from tasks deleted for good` : 'Nothing unused',
        boot.leftovers.count ? h('button', { type: 'button', class: 'link-btn', onclick: cleanup }, 'Clean up') : null));
  }

  function render() {
    const list = shown();
    [...picked].forEach(id => { if (!list.some(i => i.id === id)) picked.delete(id); });
    const all = list.length && list.every(i => picked.has(i.id));
    const some = !all && list.some(i => picked.has(i.id));
    const th = (key, label, cls) => h('th', { class: cls }, key ? h('button', { type: 'button', class: 'th-sort' + (sort.key === key ? ' is-sorted' : ''), onclick: () => { sort.dir = sort.key === key ? -sort.dir : (key === 'name' || key === 'task' ? 1 : -1); sort.key = key; render(); } },
      label, sort.key === key ? (sort.dir > 0 ? ' ↑' : ' ↓') : '') : label);
    const head = h('thead', {}, h('tr', {},
      h('th', { class: 'st-tick' }, h('input', { type: 'checkbox', 'aria-label': 'Select all shown', checked: all, indeterminate: some, disabled: !list.length, onchange: e => { list.forEach(i => e.target.checked ? picked.add(i.id) : picked.delete(i.id)); render(); } })),
      th('name', 'File'), th('task', 'Task'), h('th', {}, 'Added by'), th('added', 'Uploaded'), th('updated', 'Last changed'), th('bytes', 'Size', 'right')));
    const rows = list.map(i => h('tr', { class: picked.has(i.id) ? 'is-picked' : null },
      h('td', { class: 'st-tick' }, h('input', { type: 'checkbox', 'aria-label': `Select ${i.name}`, checked: picked.has(i.id), onchange: e => { e.target.checked ? picked.add(i.id) : picked.delete(i.id); render(); } })),
      h('td', { class: 'st-file' },
        h('span', { class: `st-kind k-${i.kind}` }, KIND[i.kind]),
        h('a', { href: i.url, target: '_blank', rel: 'noopener', title: i.name }, i.name),
        i.shared ? h('span', { class: 'tag st-shared', title: 'Has a public share link' }, 'Shared') : null,
        i.comment ? h('span', { class: 'muted small' }, ' · in a comment') : null),
      h('td', { class: 'st-task' },
        h('a', { href: i.task.url }, i.task.title),
        h('span', { class: 'muted small' }, ` · ${i.project.name}`),
        i.task.trashed ? h('span', { class: 'tag st-trashed' }, 'In Trash') : null),
      h('td', { class: 'muted small nowrap' }, i.byName),
      h('td', { class: 'nowrap', title: i.added }, day(i.added), h('span', { class: 'muted small' }, ' ' + time(i.added))),
      h('td', { class: 'nowrap muted small', title: i.updated || '' }, i.updated && i.updated > i.added ? `${day(i.updated)} ${time(i.updated)}` : '—'),
      h('td', { class: 'right nowrap' }, size(i.bytes))));
    $('st-table').replaceChildren(head, h('tbody', {}, rows.length ? rows : h('tr', {}, h('td', { colspan: 7, class: 'muted pad center' }, items.length ? 'No files match these filters.' : 'No files uploaded yet.'))));
    const sum = list.reduce((n, i) => n + i.bytes, 0);
    $('st-foot').textContent = list.length ? `${list.length} shown · ${size(sum)}` : '';
    bulk();
    stats();
  }

  function bulk() {
    const bar = $('st-bulk');
    const sel = items.filter(i => picked.has(i.id));
    bar.hidden = !sel.length;
    if (!sel.length) return bar.replaceChildren();
    const sites = sel.filter(i => i.kind === 'site').length, shared = sel.filter(i => i.shared).length;
    bar.replaceChildren(
      h('strong', { class: 'bulk-count' }, `${sel.length} selected`),
      h('span', {}, size(sel.reduce((n, i) => n + i.bytes, 0))),
      h('button', { type: 'button', class: 'btn btn-sm bulk-trash', onclick: () => remove(sel, sites, shared) }, 'Delete for good'),
      h('button', { type: 'button', class: 'btn btn-sm bulk-clear', onclick: () => { picked.clear(); render(); } }, 'Clear'));
  }

  async function call(path, body) {
    const res = await fetch(boot.base.replace(/\/$/, '') + path, { method: 'POST', headers: { 'X-CSRF-Token': boot.csrf, 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(body || {}) });
    const d = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(d.error || 'That didn’t work.');
    return d;
  }

  async function remove(sel, sites, shared) {
    const extra = [sites ? `${sites} ${sites === 1 ? 'is a site folder' : 'are site folders'} (all ${sites === 1 ? 'its' : 'their'} files go)` : null, shared ? `${shared} ${shared === 1 ? 'has a share link that' : 'have share links that'} will stop working` : null].filter(Boolean);
    if (!confirm(`Delete ${sel.length} ${sel.length === 1 ? 'item' : 'items'} (${size(sel.reduce((n, i) => n + i.bytes, 0))}) for good?${extra.length ? '\n\n' + extra.join('; ') + '.' : ''}\n\nThe tasks stay. This can’t be undone.`)) return;
    try {
      const d = await call(`/api/o/${boot.org}/storage/delete`, { ids: sel.map(i => i.id) });
      const gone = new Set(d.deleted);
      items = items.filter(i => !gone.has(i.id));
      picked.clear();
      render();
      flash(`Deleted ${d.deleted.length} ${d.deleted.length === 1 ? 'item' : 'items'}, freed ${size(d.bytes)}.`);
    } catch (e) { flash(e.message, true); }
  }

  async function cleanup() {
    if (!confirm(`Remove ${boot.leftovers.count} unused ${boot.leftovers.count === 1 ? 'file' : 'files'} (${size(boot.leftovers.bytes)}) from the server? No task uses them.`)) return;
    try {
      const d = await call(`/api/o/${boot.org}/storage/cleanup`);
      boot.leftovers = { count: 0, bytes: 0 };
      render();
      flash(`Cleaned up ${d.count} ${d.count === 1 ? 'file' : 'files'}, freed ${size(d.bytes)}.`);
    } catch (e) { flash(e.message, true); }
  }

  function flash(text, bad = false) {
    let box = document.getElementById('toasts');
    if (!box) { box = h('div', { id: 'toasts', class: 'toasts' }); document.body.append(box); }
    const t = h('div', { class: 'toast' + (bad ? ' toast-error' : '') }, text);
    box.append(t);
    setTimeout(() => t.remove(), 4000);
  }

  render();
})();
