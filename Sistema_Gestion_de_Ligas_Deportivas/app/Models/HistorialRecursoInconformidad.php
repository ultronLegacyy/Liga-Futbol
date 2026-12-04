<?php

namespace App\Models;

use App\Exceptions\InconformidadInmutableException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bitácora append-only de actuaciones y resoluciones de inconformidades (HU-048 CA2)
 * y recursos de segunda instancia (HU-049 CA2). Inmutable tras su inserción.
 *
 * @property int $id
 * @property int $recurso_id
 * @property int|null $recurso_original_id
 * @property string $instancia
 * @property string $tipo_evento
 * @property string|null $estado_anterior
 * @property string $estado_nuevo
 * @property string $detalle
 * @property int|null $usuario_id
 * @property string|null $rol_usuario
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property-read RecursoInconformidad $recurso
 * @property-read RecursoInconformidad|null $recursoOriginal
 * @property-read User|null $usuario
 */
class HistorialRecursoInconformidad extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'historial_recursos_inconformidad';

    protected $fillable = [
        'recurso_id',
        'recurso_original_id',
        'instancia',
        'tipo_evento',
        'estado_anterior',
        'estado_nuevo',
        'detalle',
        'usuario_id',
        'rol_usuario',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new InconformidadInmutableException(
                'El historial de resoluciones de inconformidades y recursos es estrictamente inmutable.'
            );
        });

        static::deleting(function (): never {
            throw new InconformidadInmutableException(
                'No se permite eliminar entradas del historial de inconformidades y recursos.'
            );
        });
    }

    /** @return BelongsTo<RecursoInconformidad, $this> */
    public function recurso(): BelongsTo
    {
        return $this->belongsTo(RecursoInconformidad::class, 'recurso_id');
    }

    /** @return BelongsTo<RecursoInconformidad, $this> */
    public function recursoOriginal(): BelongsTo
    {
        return $this->belongsTo(RecursoInconformidad::class, 'recurso_original_id');
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
