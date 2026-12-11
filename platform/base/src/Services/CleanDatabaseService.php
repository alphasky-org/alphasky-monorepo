<?php

namespace Alphasky\Base\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

class CleanDatabaseService
{
    public function getIgnoreTables(): array
    {
        return [
            'migrations',
            'pages',
            'users',
            'activations',
            'settings',
            'translations',
            'widgets',
            'menus',
            'menu_nodes',
        ];
    }

    public function execute(array $except = []): bool
    {
        $except = array_merge($except, $this->getIgnoreTables());

        try {
            $tables = array_map(function (array $table) {
                return $table['name'];
            }, Schema::getTables(Schema::getCurrentSchemaName()));

            $tables = array_diff($tables, $except);
        } catch (Throwable) {
            $tables = [];
        }

        if (empty($tables)) {
            return false;
        }

        $this->clearTables($tables);

        return true;
    }

    /** Only the selected tables in this tenant can be cleared by a settings operation. */
    public function clearSelected(array $selected): void
    {
        $registered = array_column(Schema::getTables(Schema::getCurrentSchemaName()), 'name');
        if (!$selected || array_diff($selected, array_diff($registered, $this->getIgnoreTables()))) {
            throw new \RuntimeException('invalid_cleanup_tables');
        }

        // This settings operation confirms deletion of database rows only.
        $this->clearTables($selected, false);
    }

    private function clearTables(array $tables, bool $clearMediaFiles = true): void
    {
        Schema::withoutForeignKeyConstraints(static function () use ($tables): void {
            foreach ($tables as $table) {
                DB::table($table)->truncate();
            }
        });

        if ($clearMediaFiles && in_array('media_files', $tables, true)) {
            File::cleanDirectory(Storage::disk()->path(''));
        }
    }
}
