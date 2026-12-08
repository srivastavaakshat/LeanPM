<?php
// Viewer for an HTML page or a zipped website: a LeanPM bar on top, the page below in a sandboxed frame.
// The page and its pictures/videos load from /h/{view key}/ (SiteController), sent with a CSP sandbox
// and framed without allow-same-origin, so it runs with an origin of its own and can't touch the app.
$isSite = !empty($file['site_entry']);
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<meta name="csrf" content="<?= e($csrf) ?>">
<meta name="lpm-base" content="<?= e(url('/')) ?>">
<title><?= e($file['file_name']) ?> · LeanPM</title>
<link rel="icon" href="<?= e(asset('favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
</head>
<body class="html-viewer">
  <header class="hv-bar">
    <a class="hv-back" href="<?= e($taskUrl) ?>" title="Back to the task">←</a>
    <span class="hv-badge"><?= $isSite ? 'HTML SITE' : 'HTML' ?></span>
    <div class="hv-name">
      <strong title="<?= e($file['file_name']) ?>"><?= e($file['file_name']) ?></strong>
      <span>on <a href="<?= e($taskUrl) ?>"><?= e($task['title']) ?></a> · added by <?= e((string) $by) ?> · <?= e(human_size((int) $file['size'])) ?></span>
    </div>
    <?php if (count($pages) > 1): ?>
      <label class="hv-pages" title="<?= $canEdit ? 'The page this site opens on (saved for everyone)' : 'Pages in this site' ?>">
        <span><?= $canEdit ? 'Start page' : 'Page' ?></span>
        <select id="hv-page" data-save="<?= $canEdit ? '1' : '' ?>">
          <?php foreach ($pages as $p): ?><option value="<?= e($p) ?>" <?= $p === $file['site_entry'] ? 'selected' : '' ?>><?= e($p) ?></option><?php endforeach; ?>
        </select>
      </label>
    <?php endif; ?>
    <span class="hv-note" title="Scripts in this page run in a sandbox: it can't see LeanPM, your account or your other files.">Sandboxed preview</span>
    <?php if ($canEdit): ?>
      <button type="button" class="btn btn-sm" id="hv-sync" title="Upload a folder from your computer: only new and changed files go up, into this same site">
        <svg class="i" viewBox="0 0 20 20" aria-hidden="true"><path d="M4 10a6 6 0 0110.2-4.2L16 7.5M16 4v3.5h-3.5M16 10a6 6 0 01-10.2 4.2L4 12.5M4 16v-3.5h3.5"/></svg> Sync folder
      </button>
    <?php endif; ?>
    <button type="button" class="btn btn-sm" id="hv-reload" title="Reload the page">Reload</button>
    <a class="btn btn-sm" href="<?= e($src) ?>" target="_blank" rel="noopener" title="Open the page on its own, without this bar">Full page ↗</a>
    <?php if ($canShare || $share): ?>
    <div class="hv-share">
      <button type="button" class="btn btn-sm hv-share-btn<?= $share ? ' is-on' : '' ?>" id="hv-share-btn" aria-expanded="false" aria-controls="hv-share-pop">
        <svg class="i" viewBox="0 0 20 20" aria-hidden="true"><path d="M8.5 11.5a3.5 3.5 0 005 0l2.5-2.5a3.5 3.5 0 00-5-5l-1 1"/><path d="M11.5 8.5a3.5 3.5 0 00-5 0L4 11a3.5 3.5 0 005 5l1-1"/></svg>
        <span id="hv-share-label"><?= $share ? 'Shared' : 'Share link' ?></span>
      </button>
      <div class="hv-share-pop" id="hv-share-pop" hidden>
        <div data-state="off" <?= $share ? 'hidden' : '' ?>>
          <strong>Share this page with a link</strong>
          <p>Anyone with the link can open it, without signing in. It opens as the page alone: no LeanPM bar, pictures and videos included.</p>
          <?php if ($canShare): ?><button type="button" class="btn btn-sm btn-primary" id="hv-share-make">Create link and copy</button><?php endif; ?>
        </div>
        <div data-state="on" <?= $share ? '' : 'hidden' ?>>
          <strong>Anyone with this link can view</strong>
          <div class="hv-share-row">
            <input type="text" id="hv-share-url" value="<?= e((string) $share) ?>" readonly aria-label="Share link">
            <button type="button" class="btn btn-sm btn-primary" id="hv-share-copy">Copy</button>
          </div>
          <p class="hv-share-foot"><a href="<?= e((string) $share) ?>" id="hv-share-open" target="_blank" rel="noopener">Open link ↗</a>
            <?php if ($canShare): ?> · <button type="button" class="link-btn hv-danger" id="hv-share-off">Turn off link</button><?php endif; ?></p>
        </div>
      </div>
    </div>
    <?php endif; ?>
    <a class="btn btn-sm btn-primary" href="<?= e(url('/files/' . (int) $file['id'], ['download' => 1])) ?>">Download</a>
  </header>
  <iframe id="hv-frame" class="hv-frame" src="<?= e($src) ?>" title="<?= e($file['file_name']) ?>"
    sandbox="allow-scripts allow-forms allow-popups allow-popups-to-escape-sandbox allow-modals allow-downloads allow-pointer-lock allow-presentation"
    allow="autoplay; fullscreen; picture-in-picture" allowfullscreen referrerpolicy="no-referrer"></iframe>
<script>
(() => {
  const $ = id => document.getElementById(id);
  const frame = $('hv-frame');
  $('hv-reload').addEventListener('click', () => { frame.src = <?= json_encode($src) ?> + '?' + Date.now(); });
  $('hv-sync')?.addEventListener('click', () => window.LPMSiteSync.open({ fileId: <?= (int) $file['id'] ?> }));
  const pageSel = $('hv-page');
  pageSel?.addEventListener('change', async () => {
    frame.src = <?= json_encode($src) ?> + pageSel.value.split('/').map(encodeURIComponent).join('/');
    if (!pageSel.dataset.save) return;
    await fetch(<?= json_encode(url('/api/files/' . (int) $file['id'] . '/folder/entry')) ?>, { method: 'POST', headers: { 'X-CSRF-Token': <?= json_encode($csrf) ?>, 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ entry: pageSel.value }) });
  });
  const btn = $('hv-share-btn');
  if (!btn) return;
  const pop = $('hv-share-pop');
  const base = <?= json_encode(url('/api/files/' . (int) $file['id'])) ?>;
  const csrf = <?= json_encode($csrf) ?>;
  const toggle = open => { pop.hidden = !open; btn.setAttribute('aria-expanded', String(open)); };
  btn.addEventListener('click', e => { e.stopPropagation(); toggle(pop.hidden); });
  document.addEventListener('click', e => { if (!e.target.closest('.hv-share')) toggle(false); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') toggle(false); });
  const show = url => {
    pop.querySelector('[data-state=off]').hidden = !!url;
    pop.querySelector('[data-state=on]').hidden = !url;
    $('hv-share-label').textContent = url ? 'Shared' : 'Share link';
    btn.classList.toggle('is-on', !!url);
    if (url) { $('hv-share-url').value = url; $('hv-share-open').href = url; }
  };
  const copy = async () => {
    const url = $('hv-share-url').value;
    try { await navigator.clipboard.writeText(url); } catch { $('hv-share-url').select(); document.execCommand('copy'); }
    $('hv-share-copy').textContent = 'Copied ✓';
    setTimeout(() => { $('hv-share-copy').textContent = 'Copy'; }, 1600);
  };
  const call = async action => {
    const res = await fetch(`${base}/${action}`, { method: 'POST', headers: { 'X-CSRF-Token': csrf, Accept: 'application/json' } });
    const d = await res.json().catch(() => ({}));
    if (!res.ok) { alert(d.error || 'That didn’t work. Please try again.'); return undefined; }
    return d.url;
  };
  $('hv-share-make')?.addEventListener('click', async () => { const url = await call('share'); if (url) { show(url); copy(); } });
  $('hv-share-copy').addEventListener('click', copy);
  $('hv-share-url').addEventListener('focus', e => e.target.select());
  $('hv-share-off')?.addEventListener('click', async () => {
    if (!confirm('Turn off this link? Anyone who has it won’t be able to open the page any more.')) return;
    const url = await call('unshare');
    if (url === null) show(null);
  });
})();
</script>
<script src="<?= e(asset('site-sync.js')) ?>"></script>
</body>
</html>
