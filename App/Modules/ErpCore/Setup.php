<?php

declare(strict_types=1);

namespace App\Modules\ErpCore;

use Core\Database\Connection;
use Core\Model;

/** First setup: company, currency, taxes and units from a preset, and the first fiscal year. */
final class Setup
{
    /** @return array<string, string> Preset key => label */
    public static function presets(): array
    {
        $presets = [];
        foreach (glob(__DIR__ . '/Presets/*.json') ?: [] as $file) {
            $presets[basename($file, '.json')] = json_decode((string) file_get_contents($file), true)['label'];
        }

        return $presets;
    }

    /**
     * @param  array{legal_name: string, tax_number?: string, fiscal_start_month: int|string} $company
     * @throws \DomainException The message is meant for the user
     */
    public static function run(Connection $db, string $preset, array $company, int $fiscalYear): void
    {
        Tx::require($db);
        if (!isset(self::presets()[$preset])) {
            throw new \DomainException('Choose a preset.');
        }
        $db->query('SELECT setup_at FROM erp_company FOR UPDATE');
        if ($db->single()['setup_at'] !== null) {
            throw new \DomainException('The company has already been set up.');
        }
        $data = json_decode((string) file_get_contents(__DIR__ . "/Presets/{$preset}.json"), true);

        Company::update($db, $company + $data['company'] + ['setup_at' => date('Y-m-d H:i:s')]);
        foreach ($data['taxes'] as $tax) {
            // What somebody already entered by hand wins over the preset
            if (!Model::on($db, 'erp_taxes')->select('id')->where('code', $tax['code'])->whereNull('deleted_at')->get(1)) {
                $id = (string) Model::on($db, 'erp_taxes')->save(array_diff_key($tax, ['rates' => 1]));
                foreach ($tax['rates'] as $rate) {
                    Tax::setRate($db, $id, $rate);
                }
            }
        }
        foreach ($data['units'] as $unit) {
            if (!Model::on($db, 'erp_units')->select('id')->where('code', $unit['code'])->whereNull('deleted_at')->get(1)) {
                Model::on($db, 'erp_units')->save($unit);
            }
        }
        if (!Model::on($db, 'erp_periods')->select('id')->get(1)) {
            Period::createYear($db, $fiscalYear);
        }
    }
}
