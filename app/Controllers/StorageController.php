<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database as DB;
use App\Services\Access;
use App\Services\Activity;
use App\Services\Uploads;

/**
 * Storage (Workspace → Storage, permission "manage_storage"): every file, HTML page and site folder in the
 * organization with the task it belongs to, when it was added and last synced, and its size; bulk delete;
 * and a clean-up of leftover files on disk that no task uses any more.
 */
final class StorageController
{
    public function index(string $org): string
    {
        $o = Access::org($org);
        Access::require('manage_storage');
        $rows = DB::all(
            'SELECT a.id, a.task_id, a.comment_id, a.file_name, a.size, a.mime, a.created_at, a.updated_at, a.site_entry, a.share_token,
                    a.user_id, u.name AS user_name, t.title AS task_title, t.deleted_at AS task_deleted, t.parent_id,
                    p.id AS project_id, p.name AS project_name, p.is_inbox
             FROM attachments a JOIN tasks t ON t.id = a.task_id JOIN projects p ON p.id = t.project_id JOIN users u ON u.id = a.user_id
             WHERE p.org_id = ? ORDER BY a.created_at DESC, a.id DESC',
            [$o['id']]
        );
        $items = array_map(fn ($r) => [
            'id'       => (int) $r['id'],
            'name'     => $r['file_name'],
            'kind'     => self::kind($r),
            'bytes'    => (int) $r['size'],
            'added'    => $r['created_at'],
            'updated'  => $r['updated_at'],
            'by'       => (int) $r['user_id'],
            'byName'   => $r['user_name'],
            'task'     => ['id' => (int) $r['task_id'], 'title' => $r['task_title'], 'trashed' => $r['task_deleted'] !== null, 'sub' => $r['parent_id'] !== null,
                           'url' => url('/o/' . $o['slug'] . '/p/' . $r['project_id'], ['task' => (int) $r['task_id']])],
            'project'  => ['id' => (int) $r['project_id'], 'name' => (int) $r['is_inbox'] ? 'Inbox' : $r['project_name']],
            'comment'  => $r['comment_id'] !== null,
            'shared'   => $r['share_token'] !== null,
            'url'      => url('/files/' . $r['id'] . (Uploads::isHtml($r) ? '/view' : '')),
        ], $rows);

        $leftovers = self::leftovers((int) $o['id']);
        $boot = [
            'org'       => $o['slug'],
            'items'     => $items,
            'leftovers' => ['count' => count($leftovers), 'bytes' => array_sum(array_column($leftovers, 'bytes'))],
            'notes'     => self::notesBytes((int) $o['id']),
            'today'     => date('Y-m-d'),
            'csrf'      => csrf_token(),
            'base'      => url('/'),
        ];
        return view('org/storage', ['title' => 'Storage', 'boot' => $boot]);
    }

    /** Delete files and site folders for good (their tasks stay). Each task's history notes it. */
    public function delete(string $org): never
    {
        $o = Access::org($org);
        Access::require('manage_storage');
        $ids = array_slice(array_values(array_filter(array_map('intval', (array) (json_input()['ids'] ?? [])))), 0, 2000);
        if (!$ids) {
            abort(422, 'Choose some files first.');
        }
        $rows = DB::all(
            'SELECT a.* FROM attachments a JOIN tasks t ON t.id = a.task_id JOIN projects p ON p.id = t.project_id
             WHERE p.org_id = ? AND a.id IN (' . DB::placeholders($ids) . ')',
            [$o['id'], ...$ids]
        );
        $bytes = 0;
        foreach ($rows as $a) {
            $bytes += (int) $a['size'];
            Uploads::delete($a, (int) $o['id']);
            Activity::log((int) $a['task_id'], 'file_removed', $a['file_name']);
        }
        json_response(['deleted' => array_map(fn ($a) => (int) $a['id'], $rows), 'bytes' => $bytes]);
    }

    /** Remove leftovers: files on disk that no task uses any more (e.g. from tasks deleted for good). */
    public function cleanup(string $org): never
    {
        $o = Access::org($org);
        Access::require('manage_storage');
        $removed = self::leftovers((int) $o['id']);
        foreach ($removed as $l) {
            is_dir($l['path']) ? Uploads::removeDir($l['path']) : @unlink($l['path']);
        }
        // Task folders left empty.
        foreach (glob(config('storage_path') . '/uploads/' . (int) $o['id'] . '/*', GLOB_ONLYDIR) ?: [] as $d) {
            if (ctype_digit(basename($d))) {
                @rmdir($d);
            }
        }
        json_response(['count' => count($removed), 'bytes' => array_sum(array_column($removed, 'bytes'))]);
    }

    private static function kind(array $r): string
    {
        if (!empty($r['site_entry'])) {
            return 'site';
        }
        $ext = strtolower(pathinfo($r['file_name'], PATHINFO_EXTENSION));
        return match (true) {
            in_array($ext, ['html', 'htm'], true) => 'html',
            str_starts_with((string) $r['mime'], 'image/') => 'image',
            str_starts_with((string) $r['mime'], 'video/') || in_array($ext, ['mp4', 'mov', 'webm', 'm4v'], true) => 'video',
            in_array($ext, ['zip', 'rar', '7z', 'gz', 'tar'], true) => 'archive',
            in_array($ext, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'ppt', 'pptx', 'txt', 'md', 'key', 'pages', 'numbers'], true) => 'doc',
            in_array($ext, ['fig', 'sketch', 'psd', 'ai', 'xd', 'eps', 'svg', 'indd'], true) => 'design',
            default => 'other',
        };
    }

    /**
     * Things in storage/uploads/{org}/{task}/ that no attachment points to: [path, bytes].
     * Only task folders are looked at; meeting-notes images (in notes/) are managed with their docs.
     */
    private static function leftovers(int $orgId): array
    {
        $root = config('storage_path') . '/uploads/' . $orgId;
        if (!is_dir($root)) {
            return [];
        }
        $known = [];
        foreach (DB::all('SELECT a.task_id, a.stored_name FROM attachments a JOIN tasks t ON t.id = a.task_id JOIN projects p ON p.id = t.project_id WHERE p.org_id = ?', [$orgId]) as $r) {
            $known[(int) $r['task_id']][basename($r['stored_name'])] = true;
        }
        $out = [];
        foreach (glob($root . '/*', GLOB_ONLYDIR) ?: [] as $taskDir) {
            $taskId = basename($taskDir);
            if (!ctype_digit($taskId)) {
                continue;
            }
            foreach (scandir($taskDir) ?: [] as $name) {
                if ($name === '.' || $name === '..') {
                    continue;
                }
                $stored = preg_replace('/\.site(\.json)?$/', '', $name);
                if (isset($known[(int) $taskId][$stored])) {
                    continue;
                }
                $path = "$taskDir/$name";
                $out[] = ['path' => $path, 'bytes' => is_dir($path) ? Uploads::folderSize($path) : (int) filesize($path)];
            }
        }
        return $out;
    }

    private static function notesBytes(int $orgId): int
    {
        return Uploads::folderSize(config('storage_path') . '/uploads/' . $orgId . '/notes');
    }
}
