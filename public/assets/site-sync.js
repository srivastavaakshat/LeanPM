// Site folders, synced like an FTP client: pick (or drop) a folder on your computer, see what's new,
// changed or gone compared with the server, and upload only that, into the same site folder.
//   LPMSiteSync.open({ fileId })            sync into an existing site
//   LPMSiteSync.open({ taskId, onDone })    upload a folder as a new site on a task
// Also: LPMZipChoice(files) asks, for each .zip, "website / Claude artifact" (unpack) or "just a zip".
(() => {
  'use strict';
  const meta = n => document.querySelector(`meta[name="${n}"]`)?.content || '';
  const base = () => (meta('lpm-base') || '/').replace(/\/$/, '');
  const IGNORE = /(^|\/)(\.[^/]*|__MACOSX|node_modules|Thumbs\.db|desktop\.ini)(\/|$)/i;

  function h(tag, attrs = {}, ...kids) {
    const el = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs || {})) {
      if (v == null || v === false) continue;
      if (k === 'class') el.className = v;
      else if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
      else el.setAttribute(k, v === true ? '' : v);
    }
    for (const kid of kids.flat()) if (kid != null && kid !== false) el.append(kid.nodeType ? kid : document.createTextNode(String(kid)));
    return el;
  }
  const size = b => b < 1024 ? `${b} B` : b < 1048576 ? `${Math.max(1, Math.round(b / 1024))} KB` : `${(b / 1048576).toFixed(1)} MB`;
  const plural = (n, one, many = one + 's') => `${n} ${n === 1 ? one : many}`;

  async function call(method, path, body) {
    const opts = { method, headers: { 'X-CSRF-Token': meta('csrf'), Accept: 'application/json' } };
    if (body instanceof FormData) opts.body = body;
    else if (body !== undefined) { opts.body = JSON.stringify(body); opts.headers['Content-Type'] = 'application/json'; }
    const res = await fetch(base() + path, opts);
    const d = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(d.error || `The server said ${res.status}.`);
    return d;
  }

  function modal(title, sub) {
    const dlg = h('dialog', { class: 'dialog sync-dialog' });
    const body = h('div', { class: 'sync-body' });
    const foot = h('div', { class: 'actions' });
    dlg.append(h('h2', {}, title), sub ? h('p', { class: 'muted small sync-sub' }, sub) : null, body, foot);
    document.body.append(dlg);
    dlg.addEventListener('close', () => dlg.remove());
    dlg.showModal();
    return { dlg, body, foot };
  }

  // ---------- reading a folder (picker or drop) ----------
  /** [{ path, file }] with the top folder's name taken off, junk (dotfiles, __MACOSX, node_modules) skipped. */
  function fromPicker(fileList) {
    const out = [];
    let root = '';
    for (const f of fileList) {
      const rel = f.webkitRelativePath || f.name;
      if (!root) root = rel.includes('/') ? rel.split('/')[0] : '';
      const path = root && rel.startsWith(root + '/') ? rel.slice(root.length + 1) : rel;
      if (!IGNORE.test(path)) out.push({ path, file: f });
    }
    return { root, files: out };
  }
  async function fromDrop(items) {
    const entries = [...items].map(i => i.webkitGetAsEntry?.()).filter(Boolean);
    const out = [];
    const readDir = dir => new Promise(res => { const r = dir.createReader(); const all = []; const next = () => r.readEntries(b => { if (!b.length) res(all); else { all.push(...b); next(); } }, () => res(all)); next(); });
    const walk = async (entry, prefix) => {
      if (entry.isFile) {
        const file = await new Promise((res, rej) => entry.file(res, rej));
        const path = prefix + entry.name;
        if (!IGNORE.test(path)) out.push({ path, file });
      } else if (entry.isDirectory) {
        for (const e of await readDir(entry)) await walk(e, prefix + entry.name + '/');
      }
    };
    // One folder dropped: its contents are the site. Several things: all of them, as they are.
    if (entries.length === 1 && entries[0].isDirectory) {
      for (const e of await readDir(entries[0])) await walk(e, '');
      return { root: entries[0].name, files: out };
    }
    for (const e of entries) await walk(e, '');
    return { root: '', files: out };
  }

  async function sha256(file) {
    const buf = await file.arrayBuffer();
    const d = await crypto.subtle.digest('SHA-256', buf);
    return [...new Uint8Array(d)].map(b => b.toString(16).padStart(2, '0')).join('');
  }

  // ---------- the sync window ----------
  async function open({ fileId = null, taskId = null, onDone = null } = {}) {
    const isNew = !fileId;
    const ui = modal(isNew ? 'Upload a folder as a site' : 'Sync a folder', isNew
      ? 'Pick the folder of a website or Claude artifact (with its index.html, pictures and videos). It opens like a page, and you can sync changes into it later.'
      : 'Pick the folder on your computer. Only new and changed files are uploaded, into this same site.');
    let info = null;
    if (!isNew) {
      ui.body.append(h('p', { class: 'muted' }, 'Reading the site on the server…'));
      try { info = await call('GET', `/api/files/${fileId}/folder`); } catch (e) { ui.body.replaceChildren(h('p', { class: 'sync-error' }, e.message)); ui.foot.append(h('button', { type: 'button', class: 'btn', onclick: () => ui.dlg.close() }, 'Close')); return; }
    }
    pickStep();

    function pickStep() {
      const input = h('input', { type: 'file', webkitdirectory: true, directory: true, multiple: true, hidden: true });
      const zone = h('div', { class: 'sync-drop', tabindex: '0', role: 'button' },
        h('strong', {}, 'Choose a folder'), h('span', { class: 'muted small' }, 'or drop it here'), input);
      zone.addEventListener('click', () => input.click());
      zone.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); } });
      zone.addEventListener('dragover', e => { e.preventDefault(); zone.classList.add('is-over'); });
      zone.addEventListener('dragleave', () => zone.classList.remove('is-over'));
      zone.addEventListener('drop', async e => { e.preventDefault(); zone.classList.remove('is-over'); chosen(await fromDrop(e.dataTransfer.items)); });
      input.addEventListener('change', () => input.files.length && chosen(fromPicker(input.files)));
      ui.body.replaceChildren(
        info ? h('div', { class: 'sync-server' }, h('span', { class: 'sync-tag' }, 'On the server'),
          h('strong', {}, info.name), h('span', { class: 'muted small' }, ` · ${plural(info.files.length, 'file')}, ${size(info.bytes)}`)) : null,
        zone);
      ui.foot.replaceChildren(h('button', { type: 'button', class: 'btn', onclick: () => ui.dlg.close() }, 'Cancel'));
    }

    async function chosen({ root, files }) {
      if (!files.length) { pickStep(); ui.body.append(h('p', { class: 'sync-error' }, 'That folder is empty.')); return; }
      if (!files.some(f => /\.html?$/i.test(f.path))) { pickStep(); ui.body.append(h('p', { class: 'sync-error' }, 'There’s no web page (.html) in that folder. To share other files, upload them to the task as files.')); return; }
      const total = files.reduce((n, f) => n + f.file.size, 0);
      const bar = h('progress', { max: files.length, value: 0 });
      ui.body.replaceChildren(h('p', {}, `Comparing ${plural(files.length, 'file')} with the server…`), bar);
      const server = new Map((info?.files || []).map(f => [f.path, f]));
      const plan = { new: [], changed: [], same: [], gone: [] };
      let i = 0;
      for (const f of files) {
        const s = server.get(f.path);
        if (!s) plan.new.push(f);
        else if (s.size !== f.file.size) plan.changed.push(f);
        else { f.hash = await sha256(f.file); (f.hash === s.hash ? plan.same : plan.changed).push(f); }
        bar.value = ++i;
      }
      const local = new Set(files.map(f => f.path));
      plan.gone = (info?.files || []).filter(f => !local.has(f.path)).map(f => f.path);
      review({ root, files, total, plan });
    }

    function review({ root, files, total, plan }) {
      const limitMb = info?.limits.fileMb || 25;
      const tooBig = files.filter(f => f.file.size > limitMb * 1048576);
      const mode = h('div', { class: 'sync-modes' });
      const pages = files.map(f => f.path).filter(p => /\.html?$/i.test(p)).sort((a, b) => a.split('/').length - b.split('/').length || a.localeCompare(b));
      const current = info?.entry && pages.includes(info.entry) ? info.entry : (pages.includes('index.html') ? 'index.html' : pages[0]);
      const entrySel = h('select', { class: 'pill-select' }, pages.map(p => h('option', { value: p, selected: p === current ? true : null }, p)));
      const del = h('input', { type: 'checkbox' });
      if (!isNew) {
        mode.append(
          h('label', { class: 'check' }, h('input', { type: 'radio', name: 'sync-mode', value: 'changed', checked: true }), h('span', {}, h('strong', {}, 'Only new and changed files'), h('span', { class: 'muted small' }, ' (recommended)'))),
          h('label', { class: 'check' }, h('input', { type: 'radio', name: 'sync-mode', value: 'all' }), h('span', {}, h('strong', {}, 'Upload all files again'), h('span', { class: 'muted small' }, ' (overwrites every file)'))),
          plan.gone.length ? h('label', { class: 'check sync-del' }, del, h('span', {}, `Delete ${plural(plan.gone.length, 'file')} on the server that ${plan.gone.length === 1 ? 'isn’t' : 'aren’t'} in this folder`)) : null);
      }
      const list = (label, items, cls) => items.length ? h('details', { class: 'sync-list ' + cls }, h('summary', {}, h('span', { class: 'sync-count' }, items.length), label),
        h('ul', {}, items.slice(0, 300).map(x => h('li', {}, typeof x === 'string' ? x : `${x.path} · ${size(x.file.size)}`)), items.length > 300 ? h('li', { class: 'muted' }, `…and ${items.length - 300} more`) : null)) : null;
      ui.body.replaceChildren(
        h('div', { class: 'sync-server' }, h('span', { class: 'sync-tag is-local' }, 'Your folder'), h('strong', {}, root || 'Folder'), h('span', { class: 'muted small' }, ` · ${plural(files.length, 'file')}, ${size(total)}`)),
        h('div', { class: 'sync-plan' },
          isNew ? list('files to upload', plan.new, 'is-new') : [list('new', plan.new, 'is-new'), list('changed', plan.changed, 'is-changed'), list('unchanged (skipped)', plan.same, 'is-same'), list('only on the server', plan.gone, 'is-gone')]),
        !isNew && !plan.new.length && !plan.changed.length ? h('p', { class: 'sync-ok' }, 'Everything is already up to date.') : null,
        tooBig.length ? h('p', { class: 'sync-error' }, `${plural(tooBig.length, 'file')} over ${limitMb} MB will be skipped: ${tooBig.slice(0, 3).map(f => f.path).join(', ')}${tooBig.length > 3 ? '…' : ''}`) : null,
        mode,
        pages.length > 1 ? h('label', { class: 'field sync-entry' }, h('span', {}, 'Open on this page'), entrySel) : null);
      const go = h('button', { type: 'button', class: 'btn btn-primary' });
      const label = () => {
        const all = ui.body.querySelector('input[name=sync-mode]:checked')?.value === 'all';
        const n = isNew || all ? files.length - tooBig.length : plan.new.length + plan.changed.filter(f => !tooBig.includes(f)).length;
        const d = del.checked ? plan.gone.length : 0;
        go.textContent = n || d ? [n ? `Upload ${plural(n, 'file')}` : null, d ? `delete ${d}` : null].filter(Boolean).join(' and ') : (info && current !== info.entry ? 'Save start page' : 'Nothing to sync');
        go.disabled = !n && !d && !(info && entrySel.value !== info.entry);
      };
      ui.body.addEventListener('change', label);
      label();
      go.addEventListener('click', () => {
        const all = ui.body.querySelector('input[name=sync-mode]:checked')?.value === 'all';
        const send = (isNew || all ? files : [...plan.new, ...plan.changed]).filter(f => !tooBig.includes(f));
        run({ send, remove: del.checked ? plan.gone : [], entry: entrySel.value || current, counts: { added: plan.new.filter(f => send.includes(f)).length, changed: send.length - plan.new.filter(f => send.includes(f)).length, removed: del.checked ? plan.gone.length : 0 }, root });
      });
      ui.foot.replaceChildren(h('button', { type: 'button', class: 'btn', onclick: () => pickStep() }, 'Choose another folder'), go);
    }

    async function run({ send, remove, entry, counts, root }) {
      const bytes = send.reduce((n, f) => n + f.file.size, 0);
      const bar = h('progress', { max: Math.max(1, bytes), value: 0 });
      const status = h('p', {}, 'Starting…');
      const errors = [];
      ui.body.replaceChildren(status, bar);
      ui.foot.replaceChildren();
      ui.dlg.addEventListener('cancel', e => e.preventDefault()); // don't close mid-upload
      try {
        if (isNew) {
          info = await call('POST', `/api/tasks/${taskId}/sites`, { name: root || 'Site' });
          fileId = info.id;
        }
        const per = info.limits.perRequest;
        const cap = Math.max(1048576, Math.floor(info.limits.requestBytes * 0.8));
        let done = 0, doneBytes = 0;
        for (let i = 0; i < send.length;) {
          const fd = new FormData();
          let n = 0, b = 0;
          while (i < send.length && n < per && (n === 0 || b + send[i].file.size <= cap)) {
            fd.append('files[]', send[i].file, send[i].file.name);
            fd.append('paths[]', send[i].path);
            b += send[i].file.size; n++; i++;
          }
          status.textContent = `Uploading ${done + 1}–${done + n} of ${send.length} · ${size(doneBytes)} of ${size(bytes)}`;
          const d = await call('POST', `/api/files/${fileId}/folder/files`, fd);
          errors.push(...d.errors);
          done += n; doneBytes += b; bar.value = doneBytes;
        }
        if (remove.length) { status.textContent = `Deleting ${plural(remove.length, 'file')}…`; await call('POST', `/api/files/${fileId}/folder/remove`, { paths: remove }); }
        info = await call('POST', `/api/files/${fileId}/folder/finish`, { ...counts, entry });
      } catch (e) {
        errors.push(e.message);
      }
      const parts = [counts.added ? `${counts.added} new` : null, counts.changed ? `${counts.changed} changed` : null, counts.removed ? `${counts.removed} deleted` : null].filter(Boolean);
      ui.body.replaceChildren(
        h('p', { class: errors.length ? 'sync-error' : 'sync-ok' }, errors.length ? 'Finished with problems:' : (parts.length ? `Synced: ${parts.join(', ')}.` : 'Saved.')),
        errors.length ? h('ul', { class: 'sync-errors' }, errors.slice(0, 20).map(e => h('li', {}, e))) : null,
        info ? h('p', { class: 'muted small' }, `${info.name} now has ${plural(info.files.length, 'file')}, ${size(info.bytes)}. Opens on ${info.entry}.`) : null);
      ui.foot.replaceChildren(
        h('button', { type: 'button', class: 'btn', onclick: () => ui.dlg.close() }, 'Close'),
        info ? h('a', { class: 'btn btn-primary', href: info.url, target: isNew ? '_blank' : null, onclick: () => { if (!isNew) { ui.dlg.close(); location.reload(); } } }, isNew ? 'Open site ↗' : 'Show the new version') : null);
      onDone?.(info);
    }
  }

  // ---------- "Is this zip a website?" ----------
  function zipChoice(files) {
    const zips = [...files].filter(f => /\.zip$/i.test(f.name));
    if (!zips.length) return Promise.resolve([]);
    return new Promise(resolve => {
      const ui = modal(zips.length === 1 ? 'How should this zip be added?' : 'How should these zips be added?');
      let answered = false;
      const done = v => { answered = true; resolve(v); ui.dlg.close(); };
      ui.dlg.addEventListener('close', () => { if (!answered) resolve(null); });
      const opt = (zip, value, title, text, checked) => h('label', { class: 'zip-opt' }, h('input', { type: 'radio', name: 'z' + zips.indexOf(zip), value, checked: checked || null }),
        h('span', {}, h('strong', {}, title), h('span', { class: 'muted small' }, text)));
      ui.body.append(...zips.map(z => h('fieldset', { class: 'zip-choice' }, h('legend', {}, z.name),
        opt(z, 'site', 'Website / Claude artifact', 'Unpack it and open its page (index.html) right here, with its pictures and videos. You can sync changes into it later.', true),
        opt(z, 'file', 'Just a zip file', 'Keep it as one .zip to download, e.g. a batch of photos.', false))));
      ui.foot.append(h('button', { type: 'button', class: 'btn', onclick: () => done(null) }, 'Cancel'),
        h('button', { type: 'button', class: 'btn btn-primary', onclick: () => done(zips.filter(z => ui.body.querySelector(`input[name="z${zips.indexOf(z)}"]:checked`)?.value === 'site').map(z => z.name)) }, 'Upload'));
    });
  }

  window.LPMSiteSync = { open };
  window.LPMZipChoice = zipChoice;
})();
