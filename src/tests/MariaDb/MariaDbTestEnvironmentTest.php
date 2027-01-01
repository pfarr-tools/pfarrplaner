<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <christoph@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

namespace Tests\MariaDb;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Stellt sicher, dass der MariaDB-Testlauf tatsächlich die isolierte MariaDB nutzt.
 */
class MariaDbTestEnvironmentTest extends TestCase
{
    /**
     * Der Lauf darf nicht stillschweigend auf SQLite ausweichen.
     */
    public function test_mariadb_test_run_uses_isolated_mysql_connection(): void
    {
        $connection = DB::connection();

        self::assertSame('mysql', $connection->getDriverName());
        self::assertSame('pfarrplaner_mariadb_test', $connection->getDatabaseName());

        $row = DB::selectOne('SELECT DATABASE() AS database_name, VERSION() AS version');
        self::assertIsObject($row);
        $values = get_object_vars($row);
        self::assertSame('pfarrplaner_mariadb_test', $values['database_name'] ?? null);
        self::assertIsString($values['version'] ?? null);
        self::assertStringContainsString('MariaDB', $values['version']);
    }
}
