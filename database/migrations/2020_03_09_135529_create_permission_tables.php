<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreatePermissionTables extends Migration
{
    /**
     * Only treat real BASE TABLEs as existing — Schema::hasTable() can be true for views,
     * which breaks foreign keys (MySQL error 1824).
     */
    private function baseTableExists(string $table): bool
    {
        $connection = Schema::getConnection();
        $database = $connection->getDatabaseName();
        $prefix = $connection->getTablePrefix();
        $fullName = $prefix.$table;

        $row = $connection->selectOne(
            'SELECT 1 AS ok FROM information_schema.tables WHERE table_schema = ? AND table_name = ? AND table_type = ? LIMIT 1',
            [$database, $fullName, 'BASE TABLE']
        );

        return $row !== null;
    }

    private function hasPrimaryKey(string $table): bool
    {
        $connection = Schema::getConnection();
        $database = $connection->getDatabaseName();
        $prefix = $connection->getTablePrefix();
        $fullName = $prefix.$table;

        $row = $connection->selectOne(
            'SELECT 1 AS ok FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = ? AND TABLE_NAME = ? AND CONSTRAINT_TYPE = ? LIMIT 1',
            [$database, $fullName, 'PRIMARY KEY']
        );

        return $row !== null;
    }

    /**
     * Legacy imports may create roles/permissions without a primary key on id.
     * Foreign keys require the referenced column to be indexed uniquely.
     */
    private function ensureIdPrimaryKey(string $table): void
    {
        if (! $this->baseTableExists($table) || $this->hasPrimaryKey($table)) {
            return;
        }

        $connection = Schema::getConnection();
        $prefix = $connection->getTablePrefix();
        $fullName = $prefix.$table;

        $duplicates = $connection->selectOne(
            "SELECT COUNT(*) AS c FROM (SELECT `id` FROM `{$fullName}` GROUP BY `id` HAVING COUNT(*) > 1) AS dupes"
        );

        if ($duplicates && (int) $duplicates->c > 0) {
            throw new \RuntimeException("Cannot add PRIMARY KEY to {$table}: duplicate id values exist. Fix data manually to avoid data loss.");
        }

        $connection->statement(
            "ALTER TABLE `{$fullName}` MODIFY `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, ADD PRIMARY KEY (`id`)"
        );
    }

    /**
     * A failed prior migrate can leave pivot tables without keys/FKs. Drop only when empty.
     */
    private function dropEmptyIncompletePivotTable(string $table): void
    {
        if (! $this->baseTableExists($table) || $this->hasPrimaryKey($table)) {
            return;
        }

        $connection = Schema::getConnection();
        $prefix = $connection->getTablePrefix();
        $fullName = $prefix.$table;
        $count = (int) $connection->table($fullName)->count();

        if ($count > 0) {
            throw new \RuntimeException("Table {$table} is missing a primary key but contains {$count} row(s). Repair manually to avoid data loss.");
        }

        Schema::drop($table);
    }

    /**
     * Foreign keys require InnoDB. Legacy tables may be MyISAM.
     */
    private function ensureInnoDbBaseTable(string $table): void
    {
        if (! $this->baseTableExists($table)) {
            return;
        }

        $connection = Schema::getConnection();
        $database = $connection->getDatabaseName();
        $prefix = $connection->getTablePrefix();
        $fullName = $prefix.$table;

        $row = $connection->selectOne(
            'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? LIMIT 1',
            [$database, $fullName]
        );

        if ($row && isset($row->ENGINE) && strtoupper((string) $row->ENGINE) !== 'INNODB') {
            $connection->statement('ALTER TABLE `'.$fullName.'` ENGINE=InnoDB');
        }
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        $tableNames = config('permission.table_names');
        $columnNames = config('permission.column_names');

        if (empty($tableNames)) {
            throw new \Exception('Error: config/permission.php not found and defaults could not be merged. Please publish the package configuration before proceeding.');
        }

        if (! $this->baseTableExists($tableNames['permissions'])) {
        Schema::create($tableNames['permissions'], function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        }

        if (! $this->baseTableExists($tableNames['roles'])) {
        Schema::create($tableNames['roles'], function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        }

        $this->ensureInnoDbBaseTable($tableNames['permissions']);
        $this->ensureInnoDbBaseTable($tableNames['roles']);
        $this->ensureIdPrimaryKey($tableNames['permissions']);
        $this->ensureIdPrimaryKey($tableNames['roles']);

        $this->dropEmptyIncompletePivotTable($tableNames['model_has_permissions']);
        $this->dropEmptyIncompletePivotTable($tableNames['model_has_roles']);

        if (! $this->baseTableExists($tableNames['model_has_permissions'])) {
        Schema::create($tableNames['model_has_permissions'], function (Blueprint $table) use ($tableNames, $columnNames) {
            $table->unsignedBigInteger('permission_id');

            $table->string('model_type');
            $table->unsignedBigInteger($columnNames['model_morph_key']);
            $table->index([$columnNames['model_morph_key'], 'model_type'], 'model_has_permissions_model_id_model_type_index');

            $table->foreign('permission_id')
                ->references('id')
                ->on($tableNames['permissions'])
                ->onDelete('cascade');

            $table->primary(['permission_id', $columnNames['model_morph_key'], 'model_type'],
                    'model_has_permissions_permission_model_type_primary');
        });
        }

        if (! $this->baseTableExists($tableNames['model_has_roles'])) {
        Schema::create($tableNames['model_has_roles'], function (Blueprint $table) use ($tableNames, $columnNames) {
            $table->unsignedBigInteger('role_id');

            $table->string('model_type');
            $table->unsignedBigInteger($columnNames['model_morph_key']);
            $table->index([$columnNames['model_morph_key'], 'model_type'], 'model_has_roles_model_id_model_type_index');

            $table->foreign('role_id')
                ->references('id')
                ->on($tableNames['roles'])
                ->onDelete('cascade');

            $table->primary(['role_id', $columnNames['model_morph_key'], 'model_type'],
                    'model_has_roles_role_model_type_primary');
        });
        }

        if (! $this->baseTableExists($tableNames['role_has_permissions'])) {
        Schema::create($tableNames['role_has_permissions'], function (Blueprint $table) use ($tableNames) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');

            $table->foreign('permission_id')
                ->references('id')
                ->on($tableNames['permissions'])
                ->onDelete('cascade');

            $table->foreign('role_id')
                ->references('id')
                ->on($tableNames['roles'])
                ->onDelete('cascade');

            $table->primary(['permission_id', 'role_id'], 'role_has_permissions_permission_id_role_id_primary');
        });
        }

        app('cache')
            ->store(config('permission.cache.store') != 'default' ? config('permission.cache.store') : null)
            ->forget(config('permission.cache.key'));
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        $tableNames = config('permission.table_names');

        if (empty($tableNames)) {
            throw new \Exception('Error: config/permission.php not found and defaults could not be merged. Please publish the package configuration before proceeding, or drop the tables manually.');
        }

        Schema::dropIfExists($tableNames['role_has_permissions']);
        Schema::dropIfExists($tableNames['model_has_roles']);
        Schema::dropIfExists($tableNames['model_has_permissions']);
        Schema::dropIfExists($tableNames['roles']);
        Schema::dropIfExists($tableNames['permissions']);
    }
}
