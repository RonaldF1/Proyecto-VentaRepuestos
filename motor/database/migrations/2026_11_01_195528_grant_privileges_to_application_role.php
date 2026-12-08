<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private function validarRol(string $rol): string
    {
        if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $rol)) {
            throw new InvalidArgumentException("Nombre de rol PostgreSQL inválido: {$rol}");
        }

        return $rol;
    }

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql' || !config('database.connections.pgsql_admin')) {
            return;
        }

        $appRole = $this->validarRol((string) (config('database.connections.pgsql.username') ?: 'rdc_app_user'));
        $adminRole = $this->validarRol((string) (config('database.connections.pgsql_admin.username') ?: 'rdc_api_user'));
        $db = DB::connection('pgsql_admin');

        // Permitir el uso del esquema.
        $db->statement(
            "GRANT USAGE ON SCHEMA public TO {$appRole}"
        );

        // Permisos sobre las tablas existentes.
        $db->statement(
            "GRANT SELECT, INSERT, UPDATE, DELETE
             ON ALL TABLES IN SCHEMA public
             TO {$appRole}"
        );

        // Permisos sobre las secuencias existentes.
        $db->statement(
            "GRANT USAGE, SELECT
             ON ALL SEQUENCES IN SCHEMA public
             TO {$appRole}"
        );

        // Permisos para las tablas que se creen después.
        $db->statement(
            "ALTER DEFAULT PRIVILEGES
             FOR ROLE {$adminRole}
             IN SCHEMA public
             GRANT SELECT, INSERT, UPDATE, DELETE
             ON TABLES TO {$appRole}"
        );

        // Permisos para las secuencias futuras.
        $db->statement(
            "ALTER DEFAULT PRIVILEGES
             FOR ROLE {$adminRole}
             IN SCHEMA public
             GRANT USAGE, SELECT
             ON SEQUENCES TO {$appRole}"
        );
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql' || !config('database.connections.pgsql_admin')) {
            return;
        }

        $appRole = $this->validarRol((string) (config('database.connections.pgsql.username') ?: 'rdc_app_user'));
        $adminRole = $this->validarRol((string) (config('database.connections.pgsql_admin.username') ?: 'rdc_api_user'));
        $db = DB::connection('pgsql_admin');

        $db->statement(
            "ALTER DEFAULT PRIVILEGES
             FOR ROLE {$adminRole}
             IN SCHEMA public
             REVOKE SELECT, INSERT, UPDATE, DELETE
             ON TABLES FROM {$appRole}"
        );

        $db->statement(
            "ALTER DEFAULT PRIVILEGES
             FOR ROLE {$adminRole}
             IN SCHEMA public
             REVOKE USAGE, SELECT
             ON SEQUENCES FROM {$appRole}"
        );

        $db->statement(
            "REVOKE SELECT, INSERT, UPDATE, DELETE
             ON ALL TABLES IN SCHEMA public
             FROM {$appRole}"
        );

        $db->statement(
            "REVOKE USAGE, SELECT
             ON ALL SEQUENCES IN SCHEMA public
             FROM {$appRole}"
        );

        $db->statement(
            "REVOKE USAGE ON SCHEMA public
             FROM {$appRole}"
        );
    }
};
