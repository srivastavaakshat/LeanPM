<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database as DB;
use App\Services\Access;
use App\Services\Uploads;

/** Streams an attachment to members who can see its task. */
final class FileController
{
    public function show(string $file): never
    {
        $a = DB::one('SELECT * FROM attachments WHERE id = ?', [(int) $file]);
        if (!$a) {
            abort(404);
        }
        $task = Access::task((int) $a['task_id'], withDeleted: true);
        $path = Uploads::path($a, (int) $task['org_id']);
        if (Uploads::isHtml($a) && !isset($_GET['download'])) {
            // Pages open in the viewer, which loads them (and their pictures and videos) from /h/{key}/.
            redirect('/files/' . (int) $a['id'] . '/view');
        }
        if (!empty($a['site_entry'])) {
            // A site folder downloads as a zip of its current files.
            $zip = Uploads::zipFolder($path . '.site');
            if (!$zip) {
                abort(404, 'This site’s folder is missing on the server.');
            }
            $name = preg_replace('/\.zip$/i', '', $a['file_name']) . '.zip';
            register_shutdown_function(fn () => @unlink($zip));
            self::send($zip, 'application/zip', 'attachment', $name, "default-src 'none'; sandbox");
        }
        if (!is_file($path)) {
            abort(404, 'This file is missing on the server.');
        }
        // Images open in the browser; everything else downloads. Never sniffed, never run.
        $inline = Uploads::isImage($a['mime']) || $a['mime'] === 'application/pdf';
        self::send($path, $inline ? $a['mime'] : 'application/octet-stream', $inline ? 'inline' : 'attachment', $a['file_name'],
            "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
    }

    /** An HTML file, shown in a sandboxed frame under a bar that says what it is. */
    public function view(string $file): string
    {
        $a = DB::one('SELECT * FROM attachments WHERE id = ?', [(int) $file]);
        if (!$a) {
            abort(404);
        }
        $task = Access::task((int) $a['task_id'], withDeleted: true);
        if (!Uploads::isHtml($a)) {
            redirect('/files/' . (int) $a['id']);
        }
        $by = DB::value('SELECT name FROM users WHERE id = ?', [$a['user_id']]);
        return view('files/html', [
            'file' => $a, 'task' => $task, 'by' => $by,
            'src' => url('/h/' . Uploads::viewToken($a) . '/'),
            'share' => SiteController::shareUrl($a['share_token']),
            'canShare' => SiteController::canShare($a, $task),
            'canEdit' => !empty($a['site_entry']) && Access::can('upload') && SiteController::canShare($a, $task) && $task['deleted_at'] === null,
            'pages' => !empty($a['site_entry']) ? Uploads::sitePages(Uploads::manifest(Uploads::siteDir($a, (int) $task['org_id']))) : [],
            'csrf' => csrf_token(),
            'taskUrl' => url('/o/' . Access::$org['slug'] . '/p/' . $task['project_id'], ['task' => (int) $task['id']]),
        ], null);
    }

    public static function send(string $path, string $type, string $disposition, string $fileName, string $csp): never
    {
        $name = str_replace(['"', "\r", "\n"], '', $fileName);
        header('Content-Type: ' . $type);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: ' . $disposition . '; filename="' . addcslashes($name, '\\') . '"; filename*=UTF-8\'\'' . rawurlencode($fileName));
        header('Content-Security-Policy: ' . $csp);
        header('Cache-Control: private, max-age=86400');
        while (ob_get_level()) {
            ob_end_clean();
        }
        readfile($path);
        exit;
    }
}
