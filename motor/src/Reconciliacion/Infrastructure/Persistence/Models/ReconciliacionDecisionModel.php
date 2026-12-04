<?php

declare(strict_types=1);

namespace Src\Reconciliacion\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReconciliacionDecisionModel extends Model
{
    protected $table = 'reconciliacion_decisiones';

    protected $fillable = [
        'reconciliacion_id',
        'user_id',
        'accion',
        'estado_anterior',
        'estado_nuevo',
        'existencias_restauradas',
    ];

    protected $casts = [
        'reconciliacion_id' => 'integer',
        'user_id' => 'integer',
        'existencias_restauradas' => 'integer',
    ];

    public function reconciliacion(): BelongsTo
    {
        return $this->belongsTo(ReconciliacionModel::class, 'reconciliacion_id');
    }
}
