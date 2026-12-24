<?php

declare(strict_types=1);

namespace App\Modules\Media\Controllers\Admin;

use App\Controllers\Admin\BaseController;
use App\Modules\Media\Support\MediaPickerUrlResolver;

/**
 * Returns a picker partial (HTML grid) for use inside the CRUD form modal
 * by other modules (e.g. Blog featured image).
 *
 * GET /admin/media/picker?selected=ID&context=any_string
 *
 * On click, the selected image calls:
 *   window.__vtxMediaPickerCallback(url, id)
 * and the caller closes the modal.
 */
class MediaPickerController extends BaseController
{
    protected string $module = 'media';

    public function __construct()
    {
        parent::__construct();
    }

    public function index(): void
    {
        $this->requirePermission('media.view');

        $search     = trim($this->input->get('search') ?? '');
        $folder     = trim($this->input->get('folder') ?? '');
        $page       = max(1, (int) ($this->input->get('page') ?? 1));
        $selectedId = trim($this->input->get('selected') ?? '');
        $perPage    = 20;
        $offset     = ($page - 1) * $perPage;

        $q  = $this->db('media_files')
            ->select('id, filename, thumbnail_path, original_name, alt_text, width, height, created_at')
            ->orderBy('created_at', 'DESC')
            ->limitOffset($perPage, $offset);

        $qc = $this->db('media_files');

        if ($search) {
            $binds = [':s' => "%{$search}%"];
            $q->whereRaw('original_name ILIKE :s', $binds);
            $qc->whereRaw('original_name ILIKE :s', $binds);
        }

        // Folder filter (v0.0.2)
        if ($folder === 'unfiled') {
            $q->whereNull('folder_id');
            $qc->whereNull('folder_id');
        } elseif ($folder !== '') {
            $q->where('folder_id', $folder);
            $qc->where('folder_id', $folder);
        }

        $folders = [];
        try {
            $folders = $this->db('media_folders')->whereNull('deleted_at')->orderBy('name', 'ASC')->get() ?: [];
        } catch (\Throwable) {
        }

        $total = (int) ($qc->totalRows() ?: 0);
        $files = $q->get() ?: [];

        foreach ($files as &$f) {
            $f = array_merge($f, MediaPickerUrlResolver::resolve($this->baseUrl, $f['filename'], $f['thumbnail_path'] ?: null));
        }
        unset($f);

        $this->renderPartial('modules/media/admin/media/picker', [
            'files'      => $files,
            'total'      => $total,
            'page'       => $page,
            'pages'      => max(1, (int) ceil($total / $perPage)),
            'search'     => $search,
            'selectedId' => $selectedId,
            'baseUrl'    => $this->baseUrl,
            'folders'    => $folders,
            'folder'     => $folder,
        ]);
    }
}
