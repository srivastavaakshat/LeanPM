<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database as DB;
use App\Services\Access;
use App\Services\Activity;
use App\Services\Uploads;

/**
 * HTML pages attached to tasks, with their pictures, videos and other files, served from
 *   /h/{token}/{path}
 * where {token} is either the attachment's view key (used by the in-app viewer, shown only to members)
 * or its share key (the public link someone chose to share). No session is used here: a page in a
 * sandboxed frame has an origin of its own and its requests carry no LeanPM cookie anyway.
 *
 * Everything goes out with a CSP sandbox (no allow-same-origin), so even opened directly on this
 * domain a page's scripts run with an opaque origin: they can't read LeanPM's cookies, storage or pages.
 */
final class SiteController
{
    public const SANDBOX = 'sandbox allow-scripts allow-forms allow-popups allow-popups-to-escape-sandbox allow-modals allow-downloads allow-pointer-lock allow-presentation allow-orientation-lock';

    private const TYPES = [
        'html' => 'text/html; charset=utf-8', 'htm' => 'text/html; charset=utf-8', 'css' => 'text/css; charset=utf-8',
        'js' => 'text/javascript; charset=utf-8', 'mjs' => 'text/javascript; charset=utf-8', 'json' => 'application/json; charset=utf-8',
        'txt' => 'text/plain; charset=utf-8', 'csv' => 'text/plain; charset=utf-8', 'xml' => 'text/xml; charset=utf-8', 'map' => 'application/json; charset=utf-8',
        'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif',
        'webp' => 'image/webp', 'avif' => 'image/avif', 'ico' => 'image/x-icon', 'bmp' => 'image/bmp',
        'mp4' => 'video/mp4', 'm4v' => 'video/mp4', 'webm' => 'video/webm', 'mov' => 'video/quicktime', 'ogv' => 'video/ogg',
        'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'wav' => 'audio/wav', 'ogg' => 'audio/ogg', 'aac' => 'audio/aac',
        'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'otf' => 'font/otf',
        'pdf' => 'application/pdf', 'wasm' => 'application/wasm', 'glb' => 'model/gltf-binary', 'gltf' => 'model/gltf+json',
        'vtt' => 'text/vtt; charset=utf-8',
    ];

    /** A page or one of its files. /h/{token} alone goes to the page, so its relative links resolve. */
    public function show(string $token, string $path = ''): never
    {
        $a = preg_match('/^[a-f0-9]{32}$/', $token)
            ? DB::one('SELECT a.*, p.org_id, t.deleted_at FROM attachments a JOIN tasks t ON t.id = a.task_id JOIN projects p ON p.id = t.project_id WHERE a.view_token = ? OR a.share_token = ?', [$token, $token])
            : null;
        if (!$a || $a['deleted_at'] !== null || !Uploads::isHtml($a)) {
            self::missing();
        }
        $base = url('/h/' . $token . '/');
        $file = Uploads::path($a, (int) $a['org_id']);

        if (!empty($a['site_entry'])) {
            // A zipped website: files come from its unpacked folder.
            if ($path === '') {
                redirect($base . self::encodePath($a['site_entry']));
            }
            $root = realpath($file . '.site');
            $rel = Uploads::sitePath($path);
            $full = $root && $rel !== null ? realpath($root . '/' . $rel) : false;
            if (is_dir((string) $full)) {
                $full = is_file($full . '/index.html') ? $full . '/index.html' : false;
            }
            if (!$root || !$full || !str_starts_with($full, $root . DIRECTORY_SEPARATOR) || !is_file($full)) {
                self::missing();
            }
            self::send($full, basename($full));
        }

        // A single .html file: the page itself, plus any other file on the same task that the page names
        // (so a page and its pictures, uploaded together, still work). Only names written in the page are
        // served, so a shared page can't be used to fetch the task's other files.
        if ($path === '') {
            redirect($base . self::encodePath($a['file_name']));
        }
        if ($path === $a['file_name']) {
            self::send($file, $a['file_name']);
        }
        $name = basename($path);
        $html = is_file($file) && filesize($file) < 20 * 1048576 ? (string) file_get_contents($file) : '';
        $named = $name !== '' && (str_contains($html, $name) || str_contains($html, rawurlencode($name)));
        $sibling = $named ? DB::one('SELECT * FROM attachments WHERE task_id = ? AND file_name = ? AND id <> ? ORDER BY id DESC LIMIT 1', [$a['task_id'], $name, $a['id']]) : null;
        if (!$sibling) {
            self::missing();
        }
        self::send(Uploads::path($sibling, (int) $a['org_id']), $sibling['file_name']);
    }

    /** Make (or return) the public link to an HTML page. Members who can edit the task, or who added the file. */
    public function share(string $file): never
    {
        [$a, $task] = self::shareable((int) $file);
        $token = $a['share_token'];
        if (!$token) {
            $token = bin2hex(random_bytes(16));
            DB::update('attachments', ['share_token' => $token], 'id = ?', [$a['id']]);
            Activity::log((int) $task['id'], 'file_shared', null, $a['file_name']);
        }
        json_response(['url' => self::shareUrl($token)]);
    }

    /** Turn the public link off. The old link stops working at once; sharing again makes a new one. */
    public function unshare(string $file): never
    {
        [$a, $task] = self::shareable((int) $file);
        if ($a['share_token']) {
            DB::update('attachments', ['share_token' => null], 'id = ?', [$a['id']]);
            Activity::log((int) $task['id'], 'file_unshared', null, $a['file_name']);
        }
        json_response(['url' => null]);
    }

    public static function shareUrl(?string $token): ?string
    {
        return $token ? absolute_url('/h/' . $token . '/') : null;
    }

    public static function canShare(array $a, array $task): bool
    {
        return (int) $a['user_id'] === Auth::id() || Access::canTask('edit_tasks', $task);
    }

    private static function shareable(int $id): array
    {
        $a = DB::one('SELECT * FROM attachments WHERE id = ?', [$id]);
        if (!$a) {
            abort(404);
        }
        $task = Access::task((int) $a['task_id']);
        if (!Uploads::isHtml($a)) {
            abort(422, 'Only HTML pages can be shared as a link.');
        }
        if (!self::canShare($a, $task)) {
            abort(403, 'Only someone who can edit this task, or who added the file, can share it.');
        }
        return [$a, $task];
    }

    private static function encodePath(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }

    private static function missing(): never
    {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        header('Content-Security-Policy: sandbox');
        echo '<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><title>Not found</title>'
            . '<body style="font:16px system-ui,sans-serif;color:#14213D;display:grid;place-items:center;height:90vh;margin:0">'
            . '<div style="text-align:center"><h1 style="font-size:22px">This link isn’t available</h1>'
            . '<p style="color:#6b6f7b">It may have been turned off, or the file was removed.</p></div>';
        exit;
    }

    /** Stream a file with the right type, byte ranges (video seeking, Safari) and the sandbox. */
    private static function send(string $path, string $name): never
    {
        if (!is_file($path)) {
            self::missing();
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $type = self::TYPES[$ext] ?? null;
        $size = filesize($path);
        header_remove('X-Frame-Options'); // pages may frame their own files (a game in an iframe) from a sandboxed origin
        header('Referrer-Policy: no-referrer'); // never leak the link's key to other sites
        header('Content-Security-Policy: ' . self::SANDBOX);
        header('Access-Control-Allow-Origin: *'); // the sandboxed page's origin is "null": let it fetch its own files
        header('Cache-Control: private, max-age=300');
        header('Accept-Ranges: bytes');
        if ($type === null) {
            $type = 'application/octet-stream';
            header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', $name) . '"');
        }
        header('Content-Type: ' . $type);

        $start = 0;
        $end = $size - 1;
        if (preg_match('/^bytes=(\d*)-(\d*)$/', $_SERVER['HTTP_RANGE'] ?? '', $m) && ($m[1] !== '' || $m[2] !== '')) {
            if ($m[1] === '') {
                $start = max(0, $size - (int) $m[2]);
            } else {
                $start = (int) $m[1];
                $end = $m[2] !== '' ? min((int) $m[2], $size - 1) : $size - 1;
            }
            if ($start > $end || $start >= $size) {
                http_response_code(416);
                header("Content-Range: bytes */$size");
                exit;
            }
            http_response_code(206);
            header("Content-Range: bytes $start-$end/$size");
        }
        $length = $end - $start + 1;
        header('Content-Length: ' . $length);
        while (ob_get_level()) {
            ob_end_clean();
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
            exit;
        }
        $fh = fopen($path, 'rb');
        fseek($fh, $start);
        while ($length > 0 && !feof($fh)) {
            $chunk = fread($fh, (int) min(1048576, $length));
            echo $chunk;
            flush();
            $length -= strlen($chunk);
        }
        fclose($fh);
        exit;
    }
}
