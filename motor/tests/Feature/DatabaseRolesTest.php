<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Support\RefreshDatabaseAsOwner;

class DatabaseRolesTest extends TestCase
{
    use RefreshDatabaseAsOwner;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Esta prueba requiere PostgreSQL y roles configurados.');
        }
    }

    public function test_application_role_has_no_elevated_privileges(): void
    {
        $role = DB::selectOne("
            SELECT
                rolname,
                rolsuper,
                rolcreatedb,
                rolcreaterole,
                rolbypassrls
            FROM pg_roles
            WHERE rolname = current_user
        ");

        $this->assertNotNull($role);
        $appRole = (string) config('database.connections.pgsql.username');
        $this->assertSame($appRole, $role->rolname);
        $this->assertSame('0', (string) DB::scalar("
            SELECT CASE
                WHEN rolsuper
                  OR rolcreatedb
                  OR rolcreaterole
                  OR rolbypassrls
                THEN 1 ELSE 0 END
            FROM pg_roles
            WHERE rolname = current_user
        "));
    }

    public function test_application_cannot_create_tables(): void
    {
        $canCreate = DB::scalar("
            SELECT CASE
                WHEN has_schema_privilege(
                    current_user, 'public', 'CREATE'
                )
                THEN 1 ELSE 0 END
        ");

        $this->assertEquals(0, $canCreate);
    }

    public function test_application_does_not_own_database_tables(): void
    {
        $this->assertSame('rdc_repuestos_api_testing', DB::connection()->getDatabaseName());

        $adminRole = (string) config('database.connections.pgsql_admin.username');
        $appRole = (string) config('database.connections.pgsql.username');

        $ownerTables = DB::scalar(
            "SELECT COUNT(*)
             FROM pg_tables
             WHERE schemaname = 'public'
               AND tableowner = ?",
            [$adminRole]
        );

        $appTables = DB::scalar(
            "SELECT COUNT(*)
             FROM pg_tables
             WHERE schemaname = 'public'
               AND tableowner = ?",
            [$appRole]
        );

        $this->assertGreaterThan(0, (int) $ownerTables);
        $this->assertSame(0, (int) $appTables);
    }

    public function test_application_can_read_and_write_cache_table(): void
    {
        $appRole = (string) config('database.connections.pgsql.username');
        $this->assertSame('rdc_repuestos_api_testing', DB::connection()->getDatabaseName());
        $this->assertSame($appRole, DB::scalar('SELECT current_user'));

        $key = 'role_check_' . bin2hex(random_bytes(8));

        DB::beginTransaction();

        try {
            $inserted = DB::table('cache')->insert([
                'key' => $key,
                'value' => 'prueba',
                'expiration' => time() + 300,
            ]);

            $this->assertTrue($inserted);

            $record = DB::selectOne(
                'SELECT "value" AS cache_value FROM public.cache WHERE "key" = ?',
                [$key]
            );

            $this->assertNotNull($record);
            $this->assertSame('prueba', $record->cache_value);

            $updated = DB::update(
                'UPDATE public.cache SET "value" = ? WHERE "key" = ?',
                ['actualizado', $key]
            );

            $this->assertSame(1, $updated);

            $record = DB::selectOne(
                'SELECT "value" AS cache_value, ctid::text AS row_location FROM public.cache WHERE "key" = ?',
                [$key]
            );

            $this->assertNotNull($record);
            $this->assertSame('actualizado', $record->cache_value, 'Valor obtenido: ' . $record->cache_value . ' | Ubicacion de fila: ' . $record->row_location);

            $deleted = DB::delete('DELETE FROM public.cache WHERE "key" = ?', [$key]);
            $this->assertSame(1, $deleted);

            $remaining = DB::scalar('SELECT COUNT(*) FROM public.cache WHERE "key" = ?', [$key]);
            $this->assertSame(0, (int) $remaining);
        } finally {
            DB::rollBack();
        }
    }
}
