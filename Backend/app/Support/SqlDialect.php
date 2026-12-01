<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * PostgreSQL date expressions, with SQLite support for isolated tests.
 */
final class SqlDialect
{
    public static function driver(): string
    {
        return DB::connection()->getDriverName();
    }

    /**
     * Build an expression that formats a date column.
     *
     * Supported formats: 'YYYY-MM' (year and month) and 'MM' (month only).
     * Returns a raw SQL string suitable for selectRaw()/select().
     */
    public static function monthExpression(string $column, string $format = 'YYYY-MM'): string
    {
        $driver = self::driver();

        return match ($driver) {
            'pgsql' => sprintf(
                "TO_CHAR(%s, '%s')",
                $column,
                $format === 'MM' ? 'MM' : 'YYYY-MM',
            ),
            default => sprintf(
                "strftime('%s', %s)",
                $format === 'MM' ? '%m' : '%Y-%m',
                $column,
            ),
        };
    }
}
