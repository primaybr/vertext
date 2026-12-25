<?php

declare(strict_types=1);

namespace App\Modules\ErpAccounting;

use App\Modules\ErpCore\Tx;
use Core\Database\Connection;
use Core\Model;

/** Chart of accounts, and which account each kind of automatic posting uses. */
final class Accounts
{
    /** Category => [label, type]. The type decides on which report and side an account appears. */
    public const CATEGORIES = [
        'cash'              => ['Cash and bank', 'asset'],
        'receivable'        => ['Receivables', 'asset'],
        'current_asset'     => ['Other current assets', 'asset'],
        'fixed_asset'       => ['Fixed assets', 'asset'],
        'payable'           => ['Payables', 'liability'],
        'current_liability' => ['Other current liabilities', 'liability'],
        'long_liability'    => ['Long-term liabilities', 'liability'],
        'equity'            => ['Equity', 'equity'],
        'income'            => ['Revenue', 'income'],
        'cogs'              => ['Cost of sales', 'expense'],
        'expense'           => ['Operating expenses', 'expense'],
        'other_income'      => ['Other income', 'income'],
        'other_expense'     => ['Other expenses', 'expense'],
    ];

    /** Every line on these accounts names a contact, so that the open items add up to the balance. */
    public const CONTROL = ['receivable', 'payable'];

    /** Role => [label, type of account it needs; receivable and payable need that category] */
    public const ROLES = [
        'receivable'       => ['Customer receivables', 'receivable'],
        'payable'          => ['Supplier payables', 'payable'],
        'inventory'        => ['Inventory', 'asset'],
        'goods_received'   => ['Goods received, not billed', 'liability'],
        'input_tax'        => ['Tax paid to suppliers', 'asset'],
        'output_tax'       => ['Tax charged to customers', 'liability'],
        'sales'            => ['Sales', 'income'],
        'cogs'             => ['Cost of goods sold', 'expense'],
        'price_variance'   => ['Purchase price differences', 'expense'],
        'stock_difference' => ['Stock count differences', 'expense'],
        'rounding'         => ['Rounding differences', 'expense'],
        'salaries'         => ['Salaries', 'expense'],
        'social_costs'     => ['Social security paid by the company', 'expense'],
        'net_pay'          => ['Salaries to be paid out', 'liability'],
        'wage_tax'         => ['Income tax withheld from employees', 'liability'],
        'social_payable'   => ['Social security to be paid', 'liability'],
    ];

    public static function type(string $category): string
    {
        return self::CATEGORIES[$category][1];
    }

    /** Whether the balance normally stands on the debit side. */
    public static function isDebit(string $category): bool
    {
        return in_array(self::type($category), ['asset', 'expense'], true);
    }

    /** @return list<string> */
    public static function categoriesOf(string ...$types): array
    {
        return array_keys(array_filter(self::CATEGORIES, static fn(array $category): bool => in_array($category[1], $types, true)));
    }

    /**
     * The account automatic postings use for a role, such as "receivable".
     *
     * @throws \DomainException The message is meant for the user
     */
    public static function forRole(Connection $db, string $role): string
    {
        $label = self::ROLES[$role][0] ?? throw new \LogicException("Unknown account role \"{$role}\".");
        $row   = Model::on($db, 'erp_account_roles')->where('role', $role)->get(1);

        return (string) ($row['account_id'] ?? throw new \DomainException("No account is chosen for \"{$label}\". Choose one under Accounting > Accounts > Default Accounts."));
    }

    /** @return array<string, string> Role => account id */
    public static function roles(Connection $db): array
    {
        return array_column(Model::on($db, 'erp_account_roles')->get() ?: [], 'account_id', 'role');
    }

    /** @param array<string, string> $accounts Role => account id, or '' for none */
    public static function setRoles(Connection $db, array $accounts): void
    {
        Tx::require($db);
        foreach (self::ROLES as $role => [$label, $wanted]) {
            $id = $accounts[$role] ?? '';
            if ($id !== '') {
                $account = Model::on($db, 'erp_accounts')->where('id', $id)->where('is_active', 1)->get(1);
                $control = in_array($account['category'] ?? '', self::CONTROL, true);
                $fits    = $account && ($control ? $account['category'] === $wanted : self::type($account['category']) === $wanted);
                if (!$fits) {
                    throw new \DomainException("The account chosen for \"{$label}\" does not fit.");
                }
            }
            $db->query('DELETE FROM erp_account_roles WHERE role = :role');
            $db->arrayBind([':role' => $role]);
            $db->execute();
            if ($id !== '') {
                $db->query('INSERT INTO erp_account_roles (role, account_id) VALUES (:role, :id)');
                $db->arrayBind([':role' => $role, ':id' => $id]);
                $db->execute();
            }
        }
    }

    /**
     * Create an account, or change an existing one.
     *
     * @param  array{code: string, name: string, category: string, description?: string, is_active?: int} $data
     * @throws \DomainException The message is meant for the user
     */
    public static function save(Connection $db, ?string $id, array $data): string
    {
        Tx::require($db);
        if ($data['name'] === '') {
            throw new \DomainException('The name is required.');
        }
        if (!isset(self::CATEGORIES[$data['category']])) {
            throw new \DomainException('Choose a category.');
        }
        if ($id === null) {
            return (string) Model::on($db, 'erp_accounts')->save($data);
        }

        $db->query('SELECT * FROM erp_accounts WHERE id = :id FOR UPDATE');
        $db->arrayBind([':id' => $id]);
        $before = $db->single() ?: throw new \DomainException('This account no longer exists.');
        $role   = Model::on($db, 'erp_account_roles')->where('account_id', $id)->get(1);
        if ($data['category'] !== $before['category']) {
            $control = in_array($before['category'], self::CONTROL, true) || in_array($data['category'], self::CONTROL, true);
            if ($role) {
                throw new \DomainException('This is a default account. Choose another one there before you change its category.');
            }
            if (($control || self::type($data['category']) !== self::type($before['category'])) && self::isUsed($db, $id)) {
                throw new \DomainException('This account has entries, so it can only move to a category of the same type.');
            }
        }
        if (empty($data['is_active']) && $role) {
            throw new \DomainException('This is a default account. Choose another one there before you deactivate it.');
        }
        Model::on($db, 'erp_accounts')->where('id', $id)->update($data);

        return $id;
    }

    /** Delete an account nobody has used. @return string Its name */
    public static function delete(Connection $db, string $id): string
    {
        Tx::require($db);
        $account = Model::on($db, 'erp_accounts')->where('id', $id)->get(1) ?: throw new \DomainException('This account no longer exists.');
        if (self::isUsed($db, $id)) {
            throw new \DomainException('This account has entries. Deactivate it instead.');
        }
        if (Model::on($db, 'erp_account_roles')->where('account_id', $id)->get(1)) {
            throw new \DomainException('This is a default account. Choose another one there first.');
        }
        Model::on($db, 'erp_accounts')->where('id', $id)->delete();

        return $account['name'];
    }

    public static function isUsed(Connection $db, string $id): bool
    {
        return (bool) Model::on($db, 'erp_journal_lines')->select('id')->where('account_id', $id)->get(1);
    }

    /** @return array<string, string> Chart key => label */
    public static function charts(): array
    {
        $charts = [];
        foreach (glob(__DIR__ . '/Charts/*.json') ?: [] as $file) {
            $charts[basename($file, '.json')] = json_decode((string) file_get_contents($file), true)['label'];
        }

        return $charts;
    }

    /** Fill an empty chart of accounts. @return int Number of accounts */
    public static function loadChart(Connection $db, string $chart): int
    {
        Tx::require($db);
        if (!isset(self::charts()[$chart])) {
            throw new \DomainException('Choose a chart of accounts.');
        }
        $db->query('LOCK TABLE erp_accounts IN SHARE ROW EXCLUSIVE MODE');
        $db->execute();
        if (Model::on($db, 'erp_accounts')->select('id')->get(1)) {
            throw new \DomainException('There are accounts already.');
        }
        $data = json_decode((string) file_get_contents(__DIR__ . "/Charts/{$chart}.json"), true);
        $ids  = [];
        foreach ($data['accounts'] as [$code, $name, $category]) {
            $ids[$code] = self::save($db, null, ['code' => $code, 'name' => $name, 'category' => $category]);
        }
        self::setRoles($db, array_map(static fn(string $code): string => $ids[$code], $data['roles']));

        return count($ids);
    }
}
