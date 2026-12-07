<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reconciliaciones', function (Blueprint $table): void {
            $table->id();

            // Articulo tal como llega del sistema heredado.
            $table->string('codigo_articulo', 64);
            $table->string('descripcion', 255);
            $table->string('categoria', 64)->nullable();
            $table->string('bodega', 64)->nullable();

            // Producto del motor. null = el articulo no corresponde a ninguno.
            $table->unsignedBigInteger('id_producto')->nullable();

            $table->decimal('confianza', 4, 3)->nullable();
            $table->text('justificacion')->nullable();

            // pendiente | aprobada | rechazada
            $table->string('estado', 20)->default('pendiente');

            // sku | ia (para auditoria del flujo)
            $table->string('origen', 20)->default('ia');

            $table->integer('existencias_anteriores')->nullable();
            $table->integer('existencias_nuevas')->nullable();

            // Correlacion de una misma ejecucion del comando/endpoint.
            $table->uuid('run_id')->nullable();

            $table->unsignedBigInteger('decidido_por')->nullable();
            $table->timestamp('decidido_en')->nullable();

            $table->timestamps();

            $table->index(['estado', 'codigo_articulo']);
            $table->index('run_id');
            $table->index('id_producto');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciliaciones');
    }
};
