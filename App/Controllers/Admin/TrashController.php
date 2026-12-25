<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\CMS\Auth;
use App\CMS\Trash;

/**
 * Trash of all modules. Whoever may delete something may also restore it.
 *
 * GET  /admin/trash                      -> index()   (?type=posts)
 * POST /admin/trash/{type}/{id}/restore  -> restore()
 * POST /admin/trash/{type}/{id}/delete   -> delete()
 * POST /admin/trash/{type}/empty         -> emptyTrash()
 */
class TrashController extends BaseController
{
    private const PER_PAGE = 50;

    public function index(): void
    {
        $types = Trash::types([Auth::class, 'can']);
        if ($types === []) {
            $this->requirePermission('settings.manage'); // Nothing this user may see: answer like any other forbidden page
        }

        $current = (string) $this->input->get('type');
        $counts  = array_map(static fn(array $type): int => Trash::count($type['table']), $types);
        if (!isset($types[$current])) {
            $current = array_key_first(array_filter($counts)) ?? array_key_first($types);
        }

        $pages = max(1, (int) ceil(($counts[$current] ?? 0) / self::PER_PAGE));
        $page  = min(max(1, (int) $this->input->get('page')), $pages);

        $this->adminRender('admin/trash/index', [
            'types'   => array_map(static fn(array $type): string => (string) $type['label'], $types),
            'counts'  => $counts,
            'current' => $current,
            'items'   => $current === null ? [] : Trash::items($types[$current], self::PER_PAGE, ($page - 1) * self::PER_PAGE),
            'page'    => $page,
            'pages'   => $pages,
        ], 'Trash', 'trash');
    }

    public function restore(string $table, string $id): void
    {
        $type = $this->authorizeChange($table);

        try {
            $row = Trash::restore($type, $id);
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()]);
        }
        if ($row === null) {
            $this->json(['success' => false, 'message' => 'This item is no longer in the trash.'], 404);
        }

        Auth::audit('trash.restore', $table, $id, ['title' => $row[$type['title']]]);
        $this->json(['success' => true, 'message' => "\"{$row[$type['title']]}\" restored."]);
    }

    public function delete(string $table, string $id): void
    {
        $type = $this->authorizeChange($table);
        try {
            $purged = Trash::purge($type, $id);
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 409);
        }
        if (!$purged) {
            $this->json(['success' => false, 'message' => 'This item is no longer in the trash.'], 404);
        }

        Auth::audit('trash.purge', $table, $id);
        $this->json(['success' => true, 'message' => 'Deleted permanently.']);
    }

    public function emptyTrash(string $table): void
    {
        $count = Trash::purgeAll($this->authorizeChange($table));
        $kept  = Trash::count($table);

        Auth::audit('trash.empty', $table, '', ['count' => $count]);
        $this->json(['success' => true, 'message' => "{$count} item(s) deleted permanently." . ($kept > 0 ? " {$kept} still in use and kept." : '')]);
    }

    /** @return array The type's declaration, once this user is known to be allowed to change it */
    private function authorizeChange(string $table): array
    {
        $type = Trash::types()[$table] ?? null;
        if ($type === null) {
            $this->json(['success' => false, 'message' => 'Unknown type.'], 404);
        }
        $this->requirePermission($type['permission']);

        if (!$this->csrf->validateToken($this->input->post('csrf_token') ?? '')) {
            $this->json(['success' => false, 'message' => 'Security token invalid.'], 403);
        }

        return $type;
    }
}
