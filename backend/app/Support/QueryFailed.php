<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use RuntimeException;

/**
 * A database error as it is logged and sent to Sentry: the SQL with its
 * placeholders and the error code, but never the values. Those are names,
 * emails and message texts (QueryException puts them into its message, and
 * the database's own message can repeat them in its DETAIL line).
 */
class QueryFailed extends RuntimeException
{
    public static function from(QueryException $e): self
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());

        return new self(
            "Database query failed [SQLSTATE {$sqlState}] on connection {$e->getConnectionName()}: {$e->getSql()}",
            is_int($e->getCode()) ? $e->getCode() : 0,
        );
    }
}
