<?php

namespace Database\Migrations\Support;

use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use Illuminate\Database\Schema\Grammars\SQLiteGrammar;
use Illuminate\Support\Facades\DB;

final class SqliteCheckGrammar extends SQLiteGrammar
{
    /** @param Closure(Builder): void $definition */
    public static function apply(Closure $definition): void
    {
        $connection = DB::connection();
        $original = $connection->getSchemaGrammar();

        // SQLite adds CHECK as part of the column definition.
        $connection->setSchemaGrammar(new self($connection));

        try {
            $definition($connection->getSchemaBuilder());
        } finally {
            $connection->setSchemaGrammar($original);
        }
    }

    protected function getColumn(Blueprint $blueprint, $column)
    {
        $sql = parent::getColumn($blueprint, $column);
        $check = $column->get('sqliteCheck');

        return $check === null ? $sql : $sql.' CHECK ('.$check.')';
    }
}
