<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reconciliacion_decisiones', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('reconciliacion_id')
                ->constrained('reconciliaciones')
                ->cascadeOnDelete();

            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            // aplicar | aprobar | rechazar | revertir
            $table->string('accion', 20);
            $table->string('estado_anterior', 20)->nullable();
            $table->string('estado_nuevo', 20)->nullable();
            $table->integer('existencias_restauradas')->nullable();

            $table->timestamps();

            $table->index(['reconciliacion_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciliacion_decisiones');
    }
};
