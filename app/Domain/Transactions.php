<?php

namespace App\Domain;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Runs a unit of work in one database transaction.
 *
 * The consistency triggers are deferred so a transaction may update copies,
 * loans and holds in any order. They are forced to run before the closure
 * returns, which turns an inconsistent write into an exception here rather
 * than at commit time (and also inside test transactions, which never commit).
 * Deadlocks and serialization failures are retried.
 */
final class Transactions
{
    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function run(Closure $work): mixed
    {
        return DB::transaction(function () use ($work) {
            DB::statement('SET CONSTRAINTS ALL DEFERRED');
            $result = $work();
            DB::statement('SET CONSTRAINTS ALL IMMEDIATE');

            return $result;
        }, attempts: 3);
    }

    /** True when the exception is a violation of the named unique index or constraint. */
    public static function violates(QueryException $e, string $constraint): bool
    {
        return $e->getCode() === '23505' && str_contains($e->getMessage(), $constraint);
    }
}
