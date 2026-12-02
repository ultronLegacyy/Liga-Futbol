<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Jornada de un grupo con programación, estados y publicación semanal (HU-027, RF-06.1; HU-028, RF-06.2; HU-030, RF-06.5)
 *
 * @property int $id
 * @property int $grupo_id
 * @property int|null $fase_id
 * @property int $numero_jornada
 * @property \Carbon\Carbon|string $fecha_inicio
 * @property \Carbon\Carbon|string $fecha_fin
 * @property int|null $equipo_descanso_id
 * @property string $estado
 * @property int|null $aprobado_por_id
 * @property \Carbon\Carbon|null $fecha_aprobacion
 * @property \Carbon\Carbon|null $fecha_publicacion
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property-read Grupo $grupo
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Partido> $partidos
 * @property-read Equipo|null $equipoDescanso
 * @property-read User|null $aprobadoPor
 */
class Jornada extends Model
{
    use HasFactory;
    use Auditable;

    // Estados del ciclo de vida de la jornada (HU-030 / RF-06.5 / SCRUM-199)
    public const ESTADO_BORRADOR = 'borrador';
    public const ESTADO_EN_REVISION = 'en_revision';
    public const ESTADO_APROBADA = 'aprobada';
    public const ESTADO_PUBLICADA = 'publicada';

    protected $table = 'jornadas';

    protected $fillable = [
        'grupo_id',
        'fase_id',
        'numero_jornada',
        'fecha_inicio',
        'fecha_fin',
        'equipo_descanso_id',
        'estado',
        'generada_automaticamente',
        'aprobado_por_id',
        'fecha_aprobacion',
        'fecha_publicacion',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'numero_jornada' => 'integer',
            'generada_automaticamente' => 'boolean',
            'fecha_inicio' => 'date:Y-m-d',
            'fecha_fin' => 'date:Y-m-d',
            'fecha_aprobacion' => 'datetime',
            'fecha_publicacion' => 'datetime',
        ];
    }

    public function esGeneradaAutomaticamente(): bool
    {
        return (bool) $this->generada_automaticamente;
    }

    public function esBorrador(): bool
    {
        return $this->estado === self::ESTADO_BORRADOR;
    }

    public function esEnRevision(): bool
    {
        return $this->estado === self::ESTADO_EN_REVISION;
    }

    public function esAprobada(): bool
    {
        return $this->estado === self::ESTADO_APROBADA;
    }

    public function esPublicada(): bool
    {
        return $this->estado === self::ESTADO_PUBLICADA;
    }

    /** @return BelongsTo<Grupo, $this> */
    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class);
    }

    /** @return HasMany<Partido, $this> */
    public function partidos(): HasMany
    {
        return $this->hasMany(Partido::class);
    }

    /** @return HasMany<AjusteProgramacion, $this> */
    public function ajustesProgramacion(): HasMany
    {
        return $this->hasMany(AjusteProgramacion::class, 'jornada_id')->latest();
    }

    /** @return BelongsTo<Equipo, $this> */
    public function equipoDescanso(): BelongsTo
    {
        return $this->belongsTo(Equipo::class, 'equipo_descanso_id');
    }

    /** @return BelongsTo<User, $this> */
    public function aprobadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aprobado_por_id');
    }

    public function tieneDescanso(): bool
    {
        return $this->equipo_descanso_id !== null;
    }

    /**
     * Atributos necesarios para devolver la jornada a borrador cuando sufre cambios tras enviarse, aprobarse o publicarse.
     *
     * @return array{estado: string, aprobado_por_id: null, fecha_aprobacion: null, fecha_publicacion: null}
     */
    public function datosReversionABorrador(): array
    {
        return [
            'estado' => self::ESTADO_BORRADOR,
            'aprobado_por_id' => null,
            'fecha_aprobacion' => null,
            'fecha_publicacion' => null,
        ];
    }

    /**
     * Devuelve true si la jornada requiere volver a borrador ante el cambio realizado.
     */
    public function debeRevertirsePorCambio(bool $incluirPublicada = true): bool
    {
        $estados = $incluirPublicada
            ? [self::ESTADO_EN_REVISION, self::ESTADO_APROBADA, self::ESTADO_PUBLICADA]
            : [self::ESTADO_EN_REVISION, self::ESTADO_APROBADA];

        return in_array($this->estado, $estados, true);
    }

    /**
     * Revierte la jornada a estado borrador (anulando aprobación y publicación previas).
     */
    public function revertirABorradorPorModificacion(bool $incluirPublicada = true): void
    {
        if (! $this->debeRevertirsePorCambio($incluirPublicada)) {
            return;
        }

        $this->update($this->datosReversionABorrador());
    }
}
