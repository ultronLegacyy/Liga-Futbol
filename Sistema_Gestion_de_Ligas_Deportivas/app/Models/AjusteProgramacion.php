<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Registro inmutable de ajustes manuales sobre borradores generados automáticamente (HU-034 / RF-07.4).
 */
class AjusteProgramacion extends Model
{
    use Auditable;
    use HasFactory;

    public const TIPO_CANCHA = 'cancha';

    public const TIPO_HORARIO = 'horario';

    public const TIPO_ENFRENTAMIENTO = 'enfrentamiento';

    public const TIPO_MULTIPLE = 'multiple';

    public const TIPOS_VALIDOS = [
        self::TIPO_CANCHA,
        self::TIPO_HORARIO,
        self::TIPO_ENFRENTAMIENTO,
        self::TIPO_MULTIPLE,
    ];

    protected $table = 'ajustes_programacion';

    protected $fillable = [
        'grupo_id',
        'jornada_id',
        'partido_id',
        'usuario_id',
        'tipo_ajuste',
        'equipo_local_anterior_id',
        'equipo_visitante_anterior_id',
        'equipo_local_nuevo_id',
        'equipo_visitante_nuevo_id',
        'cancha_anterior_id',
        'cancha_nueva_id',
        'fecha_anterior',
        'fecha_nueva',
        'hora_anterior',
        'hora_nueva',
        'motivo',
    ];

    protected function casts(): array
    {
        return [
            'fecha_anterior' => 'date',
            'fecha_nueva' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('El historial de ajustes de programación es inmutable y no puede modificarse.');
        });

        static::deleting(function (): void {
            throw new LogicException('El historial de ajustes de programación es inmutable y no puede eliminarse.');
        });
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class, 'grupo_id');
    }

    public function jornada(): BelongsTo
    {
        return $this->belongsTo(Jornada::class, 'jornada_id');
    }

    public function partido(): BelongsTo
    {
        return $this->belongsTo(Partido::class, 'partido_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function equipoLocalAnterior(): BelongsTo
    {
        return $this->belongsTo(Equipo::class, 'equipo_local_anterior_id');
    }

    public function equipoVisitanteAnterior(): BelongsTo
    {
        return $this->belongsTo(Equipo::class, 'equipo_visitante_anterior_id');
    }

    public function equipoLocalNuevo(): BelongsTo
    {
        return $this->belongsTo(Equipo::class, 'equipo_local_nuevo_id');
    }

    public function equipoVisitanteNuevo(): BelongsTo
    {
        return $this->belongsTo(Equipo::class, 'equipo_visitante_nuevo_id');
    }

    public function canchaAnterior(): BelongsTo
    {
        return $this->belongsTo(Cancha::class, 'cancha_anterior_id');
    }

    public function canchaNueva(): BelongsTo
    {
        return $this->belongsTo(Cancha::class, 'cancha_nueva_id');
    }

    public function etiquetaTipo(): string
    {
        return match ($this->tipo_ajuste) {
            self::TIPO_CANCHA => 'Cancha',
            self::TIPO_HORARIO => 'Horario',
            self::TIPO_ENFRENTAMIENTO => 'Enfrentamiento',
            self::TIPO_MULTIPLE => 'Múltiple',
            default => ucfirst((string) $this->tipo_ajuste),
        };
    }
}
