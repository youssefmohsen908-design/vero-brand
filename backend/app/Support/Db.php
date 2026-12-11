<?php

namespace App\Support;

class Db
{
    /** Case-insensitive LIKE operator for the current database (PostgreSQL: ilike). */
    public static function like(): string
    {
        return \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
    }
}
