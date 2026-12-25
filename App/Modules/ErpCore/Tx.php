<?php

declare(strict_types=1);

namespace App\Modules\ErpCore;

use Core\Database\Connection;
use Core\Model;

/** One user action: everything it writes shares one connection and one transaction. */
final class Tx
{
    /**
     * Run $work in a transaction and return its result. Inside, use only the given
     * connection: Model::on($db, 'erp_...'). A thrown exception undoes everything.
     *
     * @template T
     * @param  callable(Connection): T $work
     * @return T
     */
    public static function run(callable $work): mixed
    {
        return (new Model('erp_company'))->transaction(static fn(Model $orm): mixed => $work($orm->db));
    }

    /** Refuse to go on outside a transaction, where a lock would be released at once. */
    public static function require(Connection $db): void
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('This has to run inside Tx::run().');
        }
    }

    /**
     * Move a record from one status to the next. Of two people, or a double click,
     * only the first gets through; the other sees the exception.
     *
     * @param  array<string, mixed> $extra Other columns to set together with the status
     * @throws \DomainException The message is meant for the user
     */
    public static function advance(Connection $db, string $table, string $id, string $from, string $to, array $extra = []): void
    {
        self::require($db);
        $changed = Model::on($db, $table)->where('id', $id)->where('status', $from)->update(['status' => $to] + $extra);
        if ($changed !== 1) {
            throw new \DomainException('Someone else has changed this in the meantime. Reload the page and try again.');
        }
    }
}
