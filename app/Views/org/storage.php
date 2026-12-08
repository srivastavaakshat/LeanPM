<div class="page storage-page">
  <header class="page-head">
    <h1>Storage</h1>
    <p class="muted">Every file, HTML page and site folder in this workspace, with the task it belongs to. Filter by age, type or project, then delete old ones in bulk. Tasks stay; only their files go.</p>
  </header>
  <div class="storage-stats" id="st-stats"></div>
  <div class="toolbar storage-toolbar">
    <label class="search"><svg class="i" viewBox="0 0 20 20"><circle cx="9" cy="9" r="5"/><path d="M13 13l4 4"/></svg><input type="search" id="st-q" placeholder="Search files or tasks"></label>
    <select id="st-kind" class="pill-select" aria-label="Type">
      <option value="">All types</option>
      <option value="site">Site folders</option>
      <option value="html">HTML pages</option>
      <option value="image">Images</option>
      <option value="video">Videos</option>
      <option value="archive">Zip files</option>
      <option value="doc">Docs &amp; PDFs</option>
      <option value="design">Design files</option>
      <option value="other">Other</option>
    </select>
    <select id="st-project" class="pill-select" aria-label="Project"><option value="">All projects</option></select>
    <select id="st-user" class="pill-select" aria-label="Added by"><option value="">Anyone</option></select>
    <select id="st-age" class="pill-select" aria-label="Age">
      <option value="">Any date</option>
      <option value="30">Older than 30 days</option>
      <option value="90">Older than 90 days</option>
      <option value="180">Older than 6 months</option>
      <option value="365">Older than a year</option>
      <option value="-7">Added in the last 7 days</option>
    </select>
    <label class="toggle-pill"><input type="checkbox" id="st-trash"> Only tasks in Trash</label>
  </div>
  <div class="bulk-bar storage-bulk" id="st-bulk" role="toolbar" aria-label="Selected files" hidden></div>
  <div class="card table-card"><table class="table storage-table" id="st-table"></table></div>
  <p class="muted small" id="st-foot"></p>
</div>
<script id="boot" type="application/json"><?= json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<script src="<?= e(asset('storage.js')) ?>"></script>
