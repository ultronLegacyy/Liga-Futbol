<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Registro inmutable de ajustes manuales sobre borradores generados automáticamente (HU-034 / RF-07.4).
 *
 * @property int $id
 * @property int $grupo_id
 * @property int|null $jornada_id
 * @property int|null $partido_id
 * @property int $usuario_id
 * @property string $tipo_ajuste
 * @property int|null $equipo_local_anterior_id
 * @property int|null $equipo_visitante_anterior_id
 * @property int|null $equipo_local_nuevo_id
 * @property int|null $equipo_visitante_nuevo_id
 * @property int|null $cancha_anterior_id
 * @property int|null $cancha_nueva_id
 * @property Carbon|null $fecha_anterior
 * @property Carbon|null $fecha_nueva
 * @property string|null $hora_anterior
 * @property string|null $hora_nueva
 * @property string $motivo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AjusteProgramacion extends Model
{
    use Auditable;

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

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_anterior' => 'date:Y-m-d',
            'fecha_nueva' => 'date:Y-m-d',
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

    /** @return BelongsTo<Grupo, $this> */
    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class, 'grupo_id');
    }

    /** @return BelongsTo<Jornada, $this> */
    public function jornada(): BelongsTo
    {
        return $this->belongsTo(Jornada::class, 'jornada_id');
    }

    /** @return BelongsTo<Partido, $this> */
    public function partido(): BelongsTo
    {
        return $this->belongsTo(Partido::class, 'partido_id');
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    /** @return BelongsTo<Equipo, $this> */
    public function equipoLocalAnterior(): BelongsTo
    {
        return $this->belongsTo(Equipo::class, 'equipo_local_anterior_id');
    }

    /** @return BelongsTo<Equipo, $this> */
    public function equipoVisitanteAnterior(): BelongsTo
    {
        return $this->belongsTo(Equipo::class, 'equipo_visitante_anterior_id');
    }

    /** @return BelongsTo<Equipo, $this> */
    public function equipoLocalNuevo(): BelongsTo
    {
        return $this->belongsTo(Equipo::class, 'equipo_local_nuevo_id');
    }

    /** @return BelongsTo<Equipo, $this> */
    public function equipoVisitanteNuevo(): BelongsTo
    {
        return $this->belongsTo(Equipo::class, 'equipo_visitante_nuevo_id');
    }

    /** @return BelongsTo<Cancha, $this> */
    public function canchaAnterior(): BelongsTo
    {
        return $this->belongsTo(Cancha::class, 'cancha_anterior_id');
    }

    /** @return BelongsTo<Cancha, $this> */
    public function canchaNueva(): BelongsTo
    {
        return $this->belongsTo(Cancha::class, 'cancha_nueva_id');
    }

    public function cambioEnfrentamiento(): bool
    {
        return $this->equipo_local_anterior_id !== $this->equipo_local_nuevo_id
            || $this->equipo_visitante_anterior_id !== $this->equipo_visitante_nuevo_id;
    }

    public function cambioCancha(): bool
    {
        return $this->cancha_anterior_id !== $this->cancha_nueva_id;
    }

    public function cambioHorario(): bool
    {
        $fechaAnterior = $this->fecha_anterior?->toDateString();
        $fechaNueva = $this->fecha_nueva?->toDateString();

        return $fechaAnterior !== $fechaNueva
            || $this->normalizarHora($this->hora_anterior) !== $this->normalizarHora($this->hora_nueva);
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

    private function normalizarHora(?string $hora): ?string
    {
        if ($hora === null || $hora === '') {
            return null;
        }

        return Carbon::parse($hora)->format('H:i:s');
    }
}
