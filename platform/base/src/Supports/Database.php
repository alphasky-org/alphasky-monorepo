<?php

namespace Alphasky\Base\Supports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class Database
{
    public static function restoreFromPath(string $pathToSqlFile, ?string $connection = null): void
    {
        if (! File::isFile($pathToSqlFile) || ! is_readable($pathToSqlFile) || File::size($pathToSqlFile) < 1024) {
            throw new RuntimeException('backup_archive_missing');
        }

        DB::purge($connection);
        $database = DB::connection($connection);
        try {
            $database->getSchemaBuilder()->dropAllTables();
            $database->unprepared(File::get($pathToSqlFile));
        } catch (Throwable) {
            // Some dumps include client directives that PDO cannot import. Check the CLI exit code too.
            $config = $database->getConfig();
            $arguments = ['mysql', "--init-command=SET sql_mode=''", '--user='.$config['username']];
            if (! empty($config['unix_socket'])) {
                $arguments[] = '--socket='.$config['unix_socket'];
            } else {
                $arguments[] = '--host='.$config['host'];
                $arguments[] = '--port='.$config['port'];
            }
            $arguments[] = '--';
            $arguments[] = $database->getDatabaseName();
            $input = fopen($pathToSqlFile, 'rb');
            if (! $input) {
                throw new RuntimeException('backup_archive_missing');
            }
            try {
                $process = new Process($arguments, null, ['MYSQL_PWD' => (string) ($config['password'] ?? '')], $input, null);
                $process->disableOutput();
                if ($process->run() !== 0) {
                    throw new RuntimeException('backup_database_import_failed');
                }
            } finally {
                fclose($input);
            }
        }
    }
}
