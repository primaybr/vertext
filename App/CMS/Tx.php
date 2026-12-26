<?php

declare(strict_types=1);

namespace App\CMS;

use Core\Database\Connection;
use Core\Model;

/** One user action: everything it writes shares one connection and one transaction. */
class Tx
{
    /** @var array<int|string, callable> */
    private static array $afterCommit = [];

    /** @var array<string, list<mixed>> */
    private static array $collected = [];

    /**
     * Run $work in a transaction and return its result. Inside, use only the given
     * connection: Model::on($db, 'table'). A thrown exception undoes everything.
     *
     * @template T
     * @param  callable(Connection): T $work
     * @return T
     */
    public static function run(callable $work): mixed
    {
        [$outer, self::$afterCommit, $outerCollected, self::$collected] = [self::$afterCommit, [], self::$collected, []];
        try {
            $result = (new Model('settings'))->transaction(static fn(Model $orm): mixed => $work($orm->db));
            $after  = self::$afterCommit;
        } finally {
            self::$afterCommit = $outer;
            self::$collected   = $outerCollected;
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

    /**
     * Like afterCommit(), but once for everything collected under this name, so that an import of a thousand
     * records is announced as one event.
     *
     * @param callable(list<mixed>): void $callback
     */
    public static function collect(string $name, mixed $item, callable $callback): void
    {
        self::$collected[$name][] = $item;
        $items                    = self::$collected[$name];
        self::$afterCommit[$name] = static fn() => $callback($items);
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
