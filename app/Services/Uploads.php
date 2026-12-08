<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database as DB;

/** Task and comment files, stored outside the web root and served only to members. */
final class Uploads
{
    // Never store anything the server could run. HTML pages are allowed, but only ever shown inside a
    // sandboxed viewer (FileController), where they can't reach the app or the signed-in session.
    private const BLOCKED_EXT = ['php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'pht', 'cgi', 'pl', 'py', 'sh', 'exe', 'bat', 'cmd', 'com', 'js', 'mjs', 'htaccess', 'shtml', 'xhtml', 'svgz'];

    public static function dir(int $orgId, int $taskId): string
    {
        return config('storage_path') . "/uploads/{$orgId}/{$taskId}";
    }

    /** Normalize $_FILES['files'] (single or multiple) into a list. */
    public static function fromRequest(string $field = 'files'): array
    {
        $f = $_FILES[$field] ?? null;
        if (!$f) {
            return [];
        }
        if (!is_array($f['name'])) {
            return [$f];
        }
        $out = [];
        foreach ($f['name'] as $i => $name) {
            $out[] = ['name' => $name, 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
        }
        return $out;
    }

    /** Did the person choose "website" for this zip? The form sends the chosen names as JSON in "unpack". */
    public static function wantsUnpack(array $file): bool
    {
        $names = json_decode((string) ($_POST['unpack'] ?? '[]'), true);
        return is_array($names) && in_array((string) $file['name'], array_map('strval', $names), true);
    }

    /** Store one uploaded file for a task. Returns the attachment row, or throws with a readable message. */
    /**
     * @param bool $unpack for a .zip: open it as a website (a Claude artifact, an exported prototype…) instead of
     *                     keeping it as a file. The person uploading chooses; ordinary zips are never unpacked.
     */
    public static function store(array $file, array $task, ?int $commentId = null, bool $unpack = false): array
    {
        $max = (int) config('upload_max_mb', 25) * 1048576;
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new \RuntimeException(match ($file['error'] ?? 0) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "{$file['name']} is larger than the server allows.",
                UPLOAD_ERR_NO_FILE => 'No file was sent.',
                default => "{$file['name']} didn’t upload. Please try again.",
            });
        }
        if ($file['size'] > $max) {
            throw new \RuntimeException("{$file['name']} is over " . config('upload_max_mb', 25) . ' MB.');
        }
        $name = self::cleanName((string) $file['name']);
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (in_array($ext, self::BLOCKED_EXT, true)) {
            throw new \RuntimeException("{$name}: this file type can’t be uploaded. Zip it first.");
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: 'application/octet-stream';
        $dir = self::dir((int) $task['org_id'], (int) $task['id']);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('The server couldn’t save files. Check that storage/uploads is writable.');
        }
        $stored = bin2hex(random_bytes(12)) . ($ext !== '' ? '.' . $ext : '');
        $ok = is_uploaded_file($file['tmp_name']) ? move_uploaded_file($file['tmp_name'], "$dir/$stored") : rename($file['tmp_name'], "$dir/$stored");
        if (!$ok) {
            throw new \RuntimeException("{$name} couldn’t be saved.");
        }
        $row = [
            'task_id'     => (int) $task['id'],
            'comment_id'  => $commentId,
            'user_id'     => Auth::id(),
            'file_name'   => $name,
            'stored_name' => $stored,
            'size'        => (int) $file['size'],
            'mime'        => mb_substr($mime, 0, 120),
            'created_at'  => now(),
        ];
        $row['id'] = DB::insert('attachments', $row);
        // A website (a page plus its pictures, videos, CSS…): unpack it into a site folder, then drop the zip,
        // so it isn't stored twice. Downloading the site zips the folder again.
        if ($unpack && $ext === 'zip') {
            $entry = self::unpackSite("$dir/$stored");
            if ($entry === null) {
                throw new \RuntimeException("{$name}: no web page (.html) inside, so it was kept as a zip file.");
            }
            @unlink("$dir/$stored");
            $set = ['site_entry' => $entry, 'size' => self::folderSize("$dir/$stored.site"), 'file_name' => preg_replace('/\.zip$/i', '', $name) ?: $name];
            DB::update('attachments', $set, 'id = ?', [$row['id']]);
            self::writeManifest("$dir/$stored.site", self::buildManifest("$dir/$stored.site"));
            $row = $set + $row;
        }
        Activity::log((int) $task['id'], 'file_added', null, $name);
        return $row;
    }

    public static function path(array $attachment, int $orgId): string
    {
        return self::dir($orgId, (int) $attachment['task_id']) . '/' . basename($attachment['stored_name']);
    }

    public static function delete(array $attachment, int $orgId): void
    {
        $path = self::path($attachment, $orgId);
        if (is_file($path)) {
            @unlink($path);
        }
        self::removeDir($path . '.site');
        if (is_file($path . '.site.json')) {
            @unlink($path . '.site.json');
        }
        DB::query('DELETE FROM attachments WHERE id = ?', [$attachment['id']]);
    }

    /** An HTML page (by its name, whatever finfo made of it), or a zipped website that was unpacked. */
    public static function isHtml(array $attachment): bool
    {
        return !empty($attachment['site_entry'])
            || in_array(strtolower(pathinfo((string) $attachment['file_name'], PATHINFO_EXTENSION)), ['html', 'htm'], true);
    }

    // ---------- zipped websites ----------
    private const SITE_MAX_FILES = 2000;
    private const SITE_MAX_BYTES = 500 * 1048576;

    /**
     * Unpack a .zip into {zip}.site/ when it holds a web page. Returns the page to open (index.html,
     * else the first .html), or null for an ordinary zip (then nothing is unpacked).
     * Paths are checked one by one: nothing can land outside the folder, and nothing is ever run.
     */
    public static function unpackSite(string $zipPath): ?string
    {
        if (!class_exists(\ZipArchive::class)) {
            return null;
        }
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return null;
        }
        $names = [];
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $st = $zip->statIndex($i);
            $name = self::sitePath((string) ($st['name'] ?? ''));
            if ($name === null || str_ends_with($st['name'], '/')) {
                continue;
            }
            $total += (int) $st['size'];
            $names[$i] = $name;
        }
        if (!$names || count($names) > self::SITE_MAX_FILES || $total > self::SITE_MAX_BYTES) {
            $zip->close();
            return null;
        }
        // Zipped as one folder ("My site/index.html …")? Open its contents as the site.
        $tops = array_unique(array_map(fn ($n) => str_contains($n, '/') ? strstr($n, '/', true) : '', $names));
        if (count($tops) === 1 && $tops[0] !== '') {
            $names = array_map(fn ($n) => substr($n, strlen($tops[0]) + 1), $names);
        }
        $pages = array_values(array_filter($names, fn ($n) => preg_match('/\.html?$/i', $n)));
        if (!$pages) {
            $zip->close();
            return null;
        }
        usort($pages, fn ($a, $b) => substr_count($a, '/') <=> substr_count($b, '/') ?: strlen($a) <=> strlen($b));
        $entry = in_array('index.html', $names, true) ? 'index.html' : (in_array('index.htm', $names, true) ? 'index.htm' : $pages[0]);

        $dir = $zipPath . '.site';
        self::removeDir($dir);
        foreach ($names as $i => $name) {
            $target = $dir . '/' . $name;
            if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0775, true) && !is_dir(dirname($target))) {
                continue;
            }
            $in = $zip->getStream($zip->getNameIndex($i));
            $out = $in ? fopen($target, 'wb') : false;
            if ($in && $out) {
                stream_copy_to_stream($in, $out, self::SITE_MAX_BYTES);
            }
            $in && fclose($in);
            $out && fclose($out);
        }
        $zip->close();
        return $entry;
    }

    /** A safe relative path inside a site, or null (parent folders, absolute paths, Mac junk). */
    public static function sitePath(string $name): ?string
    {
        $name = str_replace('\\', '/', $name);
        if ($name === '' || str_contains($name, "\0") || str_starts_with($name, '/') || preg_match('#^[a-z]:#i', $name)) {
            return null;
        }
        $parts = [];
        foreach (explode('/', $name) as $p) {
            if ($p === '' || $p === '.') {
                continue;
            }
            if ($p === '..' || $p === '__MACOSX' || $p === '.DS_Store' || str_starts_with($p, '._')) {
                return null;
            }
            $parts[] = $p;
        }
        return $parts ? implode('/', $parts) : null;
    }

    public static function removeDir(string $dir): void
    {
        if (!is_dir($dir) || is_link($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $item) {
            $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }

    // ---------- site folders: list, fingerprints (for syncing), size, download ----------

    public static function siteDir(array $attachment, int $orgId): string
    {
        return self::path($attachment, $orgId) . '.site';
    }

    /** Every file in a site folder: [relative path => [bytes, sha256]]. */
    public static function buildManifest(string $dir): array
    {
        $out = [];
        if (!is_dir($dir)) {
            return $out;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile() && !$f->isLink()) {
                $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($dir) + 1));
                $out[$rel] = [$f->getSize(), hash_file('sha256', $f->getPathname())];
            }
        }
        ksort($out);
        return $out;
    }

    /** The saved fingerprints (made once if missing, e.g. a site unpacked before syncing existed). */
    public static function manifest(string $dir): array
    {
        $saved = is_file($dir . '.json') ? json_decode((string) file_get_contents($dir . '.json'), true) : null;
        if (is_array($saved)) {
            return $saved;
        }
        $m = self::buildManifest($dir);
        self::writeManifest($dir, $m);
        return $m;
    }

    public static function writeManifest(string $dir, array $manifest): void
    {
        ksort($manifest);
        @file_put_contents($dir . '.json', json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    public static function folderSize(string $dir): int
    {
        $n = 0;
        if (is_dir($dir)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
                $n += $f->isFile() ? $f->getSize() : 0;
            }
        }
        return $n;
    }

    /** The pages in a site, shallowest first (index.html before sub/page.html). */
    public static function sitePages(array $manifest): array
    {
        $pages = array_values(array_filter(array_keys($manifest), fn ($p) => preg_match('/\.html?$/i', $p)));
        usort($pages, fn ($a, $b) => substr_count($a, '/') <=> substr_count($b, '/') ?: strcasecmp($a, $b));
        return $pages;
    }

    /** Zip a site folder into a temporary file, for Download. */
    public static function zipFolder(string $dir): ?string
    {
        if (!class_exists(\ZipArchive::class) || !is_dir($dir)) {
            return null;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'lpm');
        $zip = new \ZipArchive();
        if ($zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
            return null;
        }
        foreach (array_keys(self::buildManifestPaths($dir)) as $rel) {
            $zip->addFile($dir . '/' . $rel, $rel);
        }
        $zip->close();
        return $tmp;
    }

    private static function buildManifestPaths(string $dir): array
    {
        $out = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile() && !$f->isLink()) {
                $out[str_replace('\\', '/', substr($f->getPathname(), strlen($dir) + 1))] = true;
            }
        }
        return $out;
    }

    /** The random key in the viewer's URL for this page and its files (made on first use). */
    public static function viewToken(array $attachment): string
    {
        if (!empty($attachment['view_token'])) {
            return $attachment['view_token'];
        }
        $token = bin2hex(random_bytes(16));
        DB::update('attachments', ['view_token' => $token], 'id = ?', [$attachment['id']]);
        return $token;
    }

    public static function isImage(string $mime): bool
    {
        return in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/avif'], true);
    }

    public static function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F"<>|:*?]+/u', '', $name) ?? 'file';
        $name = trim($name, ". \t");
        return mb_substr($name !== '' ? $name : 'file', 0, 200);
    }
}
