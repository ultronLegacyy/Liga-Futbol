<?php

namespace App\Models;

use App\Exceptions\InconformidadInmutableException;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Inconformidad de primera instancia ante el Tribunal de Penas (HU-048) y recurso de apelación
 * en segunda instancia ante el Presidente / Consejo Directivo (HU-049, RF-10.5).
 *
 * @property int $id
 * @property string|null $folio
 * @property int|null $sancion_id
 * @property int|null $partido_id
 * @property int|null $expediente_id
 * @property int $club_apelante_id
 * @property string $instancia
 * @property int|null $recurso_origen_id
 * @property string $motivo_impugnacion
 * @property string|null $fundamentos
 * @property string|null $evidencia_pdf
 * @property string|null $comprobante_fianza
 * @property string|null $monto_fianza
 * @property string|null $referencia_fianza
 * @property string|null $resolucion
 * @property string $estado
 * @property int|null $presentado_por_usuario_id
 * @property \Illuminate\Support\Carbon|null $presentado_en
 * @property int|null $resuelto_por_usuario_id
 * @property string|null $resuelto_por_cargo
 * @property \Illuminate\Support\Carbon|null $resuelto_en
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Sancion|null $sancion
 * @property-read Partido|null $partido
 * @property-read ExpedienteDisciplinario|null $expediente
 * @property-read Club $clubApelante
 * @property-read RecursoInconformidad|null $recursoOrigen
 * @property-read RecursoInconformidad|null $recursoSegundaInstancia
 * @property-read User|null $presentadoPor
 * @property-read User|null $resueltoPor
 * @property-read Collection<int, HistorialRecursoInconformidad> $historial
 */
class RecursoInconformidad extends Model
{
    use Auditable;
    use HasFactory;

    public const ZONA_HORARIA = 'America/Mexico_City';

    public const INSTANCIA_PRIMERA = 'primera';

    public const INSTANCIA_SEGUNDA = 'segunda';

    public const ESTADO_PENDIENTE = 'Pendiente';

    public const ESTADO_ADMITIDO = 'Admitido';

    public const ESTADO_RECHAZADO = 'Rechazado';

    /** @var array<string, string> */
    public const MOTIVOS_PRIMERA_INSTANCIA = [
        'reporte_arbitral' => 'Reporte arbitral',
        'alineacion_indebida' => 'Alineación indebida',
        'resultado' => 'Resultado oficial del partido',
        'sancion' => 'Sanción disciplinaria dictaminada',
    ];

    public const MOTIVO_SEGUNDA_INSTANCIA = 'fallo_primera_instancia';

    /** @var array<string, string> */
    public const ETIQUETAS_MOTIVO = [
        'reporte_arbitral' => 'Reporte arbitral',
        'alineacion_indebida' => 'Alineación indebida',
        'resultado' => 'Resultado oficial del partido',
        'sancion' => 'Sanción disciplinaria dictaminada',
        'fallo_primera_instancia' => 'Fallo desfavorable en primera instancia',
    ];

    /** @var array<string, string> */
    public const ETIQUETAS_ESTADO = [
        self::ESTADO_PENDIENTE => 'Pendiente de resolución',
        self::ESTADO_ADMITIDO => 'Admitido / Procedente',
        self::ESTADO_RECHAZADO => 'Rechazado / En contra del club',
    ];

    protected $table = 'recursos_inconformidad';

    protected $fillable = [
        'folio',
        'sancion_id',
        'partido_id',
        'expediente_id',
        'club_apelante_id',
        'instancia',
        'recurso_origen_id',
        'motivo_impugnacion',
        'fundamentos',
        'evidencia_pdf',
        'comprobante_fianza',
        'monto_fianza',
        'referencia_fianza',
        'resolucion',
        'estado',
        'presentado_por_usuario_id',
        'presentado_en',
        'resuelto_por_usuario_id',
        'resuelto_por_cargo',
        'resuelto_en',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monto_fianza' => 'decimal:2',
            'presentado_en' => 'datetime',
            'resuelto_en' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $modelo): void {
            if ($modelo->getRawOriginal('estado') !== self::ESTADO_PENDIENTE) {
                throw new InconformidadInmutableException(
                    'La resolución de una inconformidad o recurso es inmutable una vez emitida.'
                );
            }
        });

        static::deleting(function (self $modelo): void {
            if ($modelo->getRawOriginal('estado') !== self::ESTADO_PENDIENTE) {
                throw new InconformidadInmutableException(
                    'No se puede eliminar una inconformidad o recurso ya resuelto.'
                );
            }
        });
    }

    public function estaPendiente(): bool
    {
        return $this->estado === self::ESTADO_PENDIENTE;
    }

    public function estaResuelto(): bool
    {
        return $this->estado !== self::ESTADO_PENDIENTE;
    }

    public function esPrimeraInstancia(): bool
    {
        return $this->instancia === self::INSTANCIA_PRIMERA;
    }

    public function esSegundaInstancia(): bool
    {
        return $this->instancia === self::INSTANCIA_SEGUNDA;
    }

    public function puedeApelarseEnSegundaInstancia(): bool
    {
        return $this->esPrimeraInstancia()
            && $this->estado === self::ESTADO_RECHAZADO
            && ! $this->recursoSegundaInstancia()->exists();
    }

    public function fechaLimiteApelacion(): ?\Illuminate\Support\Carbon
    {
        $plazoHoras = (int) config('disciplina.plazo_apelacion_segunda_instancia_horas', 72);
        if ($plazoHoras <= 0 || $this->resuelto_en === null || ! $this->esPrimeraInstancia()) {
            return null;
        }

        return $this->resuelto_en->copy()->timezone(self::ZONA_HORARIA)->addHours($plazoHoras);
    }

    public function plazoApelacionVencido(): bool
    {
        $limite = $this->fechaLimiteApelacion();

        return $limite !== null && now(self::ZONA_HORARIA)->greaterThan($limite);
    }

    public function etiquetaMotivo(): string
    {
        return self::ETIQUETAS_MOTIVO[$this->motivo_impugnacion] ?? $this->motivo_impugnacion;
    }

    public function etiquetaEstado(): string
    {
        return self::ETIQUETAS_ESTADO[$this->estado] ?? $this->estado;
    }

    public function temporadaRelacionada(): ?Temporada
    {
        $partido = $this->partido;
        if ($partido === null && $this->expediente !== null) {
            $partido = $this->expediente->partido;
        }
        if ($partido === null && $this->sancion !== null) {
            $partido = $this->sancion->expediente->partido;
        }

        if ($partido === null) {
            return null;
        }

        $grupo = $partido->jornada->grupo;

        return $grupo->temporada ?? $grupo->categoria?->temporada;
    }

    /** @return BelongsTo<Sancion, $this> */
    public function sancion(): BelongsTo
    {
        return $this->belongsTo(Sancion::class, 'sancion_id');
    }

    /** @return BelongsTo<Partido, $this> */
    public function partido(): BelongsTo
    {
        return $this->belongsTo(Partido::class, 'partido_id');
    }

    /** @return BelongsTo<ExpedienteDisciplinario, $this> */
    public function expediente(): BelongsTo
    {
        return $this->belongsTo(ExpedienteDisciplinario::class, 'expediente_id');
    }

    /** @return BelongsTo<Club, $this> */
    public function clubApelante(): BelongsTo
    {
        return $this->belongsTo(Club::class, 'club_apelante_id');
    }

    /** @return BelongsTo<RecursoInconformidad, $this> */
    public function recursoOrigen(): BelongsTo
    {
        return $this->belongsTo(self::class, 'recurso_origen_id');
    }

    /** @return HasOne<RecursoInconformidad, $this> */
    public function recursoSegundaInstancia(): HasOne
    {
        return $this->hasOne(self::class, 'recurso_origen_id');
    }

    /** @return BelongsTo<User, $this> */
    public function presentadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'presentado_por_usuario_id');
    }

    /** @return BelongsTo<User, $this> */
    public function resueltoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resuelto_por_usuario_id');
    }

    /** @return HasMany<HistorialRecursoInconformidad, $this> */
    public function historial(): HasMany
    {
        return $this->hasMany(HistorialRecursoInconformidad::class, 'recurso_id')->orderBy('id');
    }

    /** @return HasMany<HistorialRecursoInconformidad, $this> */
    public function historialUnificado(): HasMany
    {
        return $this->hasMany(HistorialRecursoInconformidad::class, 'recurso_original_id')->orderBy('id');
    }
}
