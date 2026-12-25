<?php

declare(strict_types=1);

namespace App\Modules\ErpCore\Controllers\Admin;

use App\Modules\ErpCore\Sequence;
use Core\Database\Connection;

/** How document numbers look. The modules that issue documents create the sequences. */
class SequencesController extends ErpController
{
    public function index(): void
    {
        $this->requirePermission('erp.settings');
        $sequences = $this->db('erp_sequences')->orderBy('name', 'ASC')->get() ?: [];
        foreach ($sequences as &$sequence) {
            $sequence['next'] = Sequence::preview($sequence, date('Y-m-d'));
        }
        unset($sequence);

        $this->adminRender('modules/erp-core/admin/sequences', ['sequences' => $sequences], 'Document Numbers', 'erp-core.sequences');
    }

    public function form(string $id): void
    {
        $this->requirePermission('erp.settings');
        $sequence = $this->find('erp_sequences', $id);
        $this->renderPartial('modules/erp-core/admin/_sequence_form', [
            'sequence' => $sequence,
            'isUsed'   => Sequence::isUsed($this->db('erp_sequences')->db, $id),
            'action'   => $this->baseUrl . "/admin/erp/sequences/{$id}/update",
        ]);
    }

    public function update(string $id): void
    {
        $this->act('erp.settings', 'erp.sequence.update', function (Connection $db) use ($id): array {
            $data = ['pattern' => $this->text('pattern', 60), 'reset_every' => $this->text('reset_every')];
            Sequence::change($db, $id, $data['pattern'], $data['reset_every']);

            return ['message' => 'Document number saved.', 'id' => $id, 'details' => $data];
        });
    }
}
