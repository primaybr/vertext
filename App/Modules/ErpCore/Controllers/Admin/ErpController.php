<?php

declare(strict_types=1);

namespace App\Modules\ErpCore\Controllers\Admin;

use App\CMS\ModuleLoader;
use App\Controllers\Admin\CrudController;
use App\Modules\ErpCore\Company;

/** Base of all ERP admin controllers. */
abstract class ErpController extends CrudController
{
    protected string $module = 'erp-core';

    /** The form that asks for the date and reason of a reversal. $min is the date of the document. */
    protected function askReversal(string $text, string $min, string $action): void
    {
        $this->renderPartial('modules/erp-core/admin/_reverse_form', ['text' => $text, 'min' => $min, 'action' => $this->baseUrl . $action]);
    }

    /**
     * Show a document on a page of its own, made for printing or saving as PDF.
     *
     * @param array{title: string, number: string, mark?: string, party_label: string, party: string, party_address: string, facts: array<string, string>,
     *              columns: array<string, bool>, rows: list<list<string>>, totals: array<string, string>, note: string, footer?: string, signatures?: list<string>} $document
     *        "columns" maps each label to whether it holds numbers
     */
    protected function printDocument(array $document): void
    {
        $version = ModuleLoader::manifests()['erp-core']['version'] ?? '';
        $this->render('modules/erp-core/admin/print', ['document' => $document, 'company' => Company::current(), 'version' => $version]);
    }
}
