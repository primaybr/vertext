<?php

declare(strict_types=1);

namespace App\Modules\ErpCore\Controllers\Admin;

use App\Modules\ErpCore\Company;

class CompanyController extends ErpController
{
    /** Field => maximum length */
    private const FIELDS = [
        'legal_name' => 200, 'tax_number' => 40, 'address' => 1000, 'city' => 100, 'postal_code' => 20, 'phone' => 50, 'email' => 180, 'currency_symbol' => 8, 'payment_details' => 500,
    ];

    public function index(): void
    {
        $this->requirePermission('erp.settings');
        $this->adminRender('modules/erp-core/admin/company', [
            'company'    => Company::current(),
            'hasPeriods' => (bool) $this->db('erp_periods')->select('id')->get(1),
        ], 'Company Profile', 'erp-core.company');
    }

    public function update(): void
    {
        $this->act('erp.settings', 'erp.company.update', function ($db): array {
            $data = ['country' => strtoupper($this->text('country'))];
            foreach (self::FIELDS as $field => $max) {
                $data[$field] = $this->text($field, $max);
            }
            // Fields that are switched off are not posted, and then keep their value
            if ($this->text('currency_code') !== '') {
                $data['currency_code']     = strtoupper($this->text('currency_code'));
                $data['currency_decimals'] = (int) $this->text('currency_decimals');
            }
            if ($this->text('fiscal_start_month') !== '') {
                $data['fiscal_start_month'] = (int) $this->text('fiscal_start_month');
            }
            // One choice for both separators; a space would not survive text()
            [$data['thousands_separator'], $data['decimal_separator']] = match ($this->text('number_format')) {
                'comma' => [',', '.'],
                'dot'   => ['.', ','],
                'space' => [' ', ','],
                'none'  => ['', '.'],
                default => throw new \DomainException('Choose how numbers are written.'),
            };
            Company::update($db, $data);

            return ['message' => 'Company profile saved.'];
        });
    }
}
