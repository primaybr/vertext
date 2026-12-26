<?php

declare(strict_types=1);

namespace App\Modules\ErpCore;

use Core\Database\Connection;
use Core\Model;

/** One user action: everything it writes shares one connection and one transaction. */
final class Tx
{
    /** @var list<callable> */
    private static array $afterCommit = [];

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
        [$outer, self::$afterCommit] = [self::$afterCommit, []];
        try {
            $result = (new Model('erp_company'))->transaction(static fn(Model $orm): mixed => $work($orm->db));
            $after  = self::$afterCommit;
        } finally {
            self::$afterCommit = $outer;
        }
        foreach ($after as $callback) {
            try {
                $callback();
            } catch (\Throwable $e) {
                error_log('Work after a saved transaction failed: ' . $e->getMessage()); // it is saved, so the user must not see an error
            }
        }

        return $result;
    }

    /** Do something once Tx::run() has saved everything, such as telling other modules. Forgotten when it is undone. */
    public static function afterCommit(callable $callback): void
    {
        self::$afterCommit[] = $callback;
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
