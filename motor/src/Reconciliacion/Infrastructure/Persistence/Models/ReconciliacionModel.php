<?php

declare(strict_types=1);

namespace Src\Reconciliacion\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Src\Catalogo\Productos\Infrastructure\Persistence\Models\ProductoModel;

class ReconciliacionModel extends Model
{
    protected $table = 'reconciliaciones';

    protected $fillable = [
        'codigo_articulo',
        'descripcion',
        'categoria',
        'bodega',
        'id_producto',
        'confianza',
        'justificacion',
        'estado',
        'origen',
        'existencias_anteriores',
        'existencias_nuevas',
        'run_id',
        'decidido_por',
        'decidido_en',
    ];

    protected $casts = [
        'id_producto' => 'integer',
        'confianza' => 'float',
        'existencias_anteriores' => 'integer',
        'existencias_nuevas' => 'integer',
        'decidido_por' => 'integer',
        'decidido_en' => 'datetime',
    ];

    public function producto(): BelongsTo
    {
        return $this->belongsTo(ProductoModel::class, 'id_producto');
    }

    public function decisiones(): HasMany
    {
        return $this->hasMany(ReconciliacionDecisionModel::class, 'reconciliacion_id')->orderBy('id');
    }

    public function estaPendiente(): bool
    {
        return $this->estado === 'pendiente';
    }

    public function estaAprobada(): bool
    {
        return $this->estado === 'aprobada';
    }

    public function toContractArray(): array
    {
        return [
            'id' => (int) $this->id,
            'codigo_articulo' => (string) $this->codigo_articulo,
            'descripcion' => (string) $this->descripcion,
            'categoria' => $this->categoria !== null ? (string) $this->categoria : null,
            'bodega' => $this->bodega !== null ? (string) $this->bodega : null,
            'id_producto' => $this->id_producto !== null ? (int) $this->id_producto : null,
            'confianza' => $this->confianza !== null ? (float) $this->confianza : null,
            'justificacion' => $this->justificacion !== null ? (string) $this->justificacion : null,
            'estado' => (string) $this->estado,
            'origen' => (string) $this->origen,
            'existencias_anteriores' => $this->existencias_anteriores !== null ? (int) $this->existencias_anteriores : null,
            'existencias_nuevas' => $this->existencias_nuevas !== null ? (int) $this->existencias_nuevas : null,
            'run_id' => $this->run_id !== null ? (string) $this->run_id : null,
            'decidido_por' => $this->decidido_por !== null ? (int) $this->decidido_por : null,
            'decidido_en' => $this->decidido_en?->toISOString(),
            'creado_en' => $this->created_at?->toISOString(),
            'actualizado_en' => $this->updated_at?->toISOString(),
        ];
    }
}
