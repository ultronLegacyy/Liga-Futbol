<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property \Illuminate\Support\Carbon|null $fecha_baja
 */
class Jugador extends Model
{
    use Auditable;

    /** Los 4 estados oficiales del jugador (HU-018, RF-04.3). */
    public const ESTADOS_ELEGIBILIDAD = ['Activo', 'Suspendido', 'Baja', 'Inelegible'];

    protected $table = 'jugadores_equipos';

    protected $fillable = ['persona_id', 'equipo_id', 'dorsal', 'estado_elegibilidad', 'motivo_baja', 'fecha_baja'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['fecha_baja' => 'date'];
    }

    /** @return HasMany<HistorialTransferenciaJugador, $this> */
    public function transferenciasOrigen(): HasMany
    {
        return $this->hasMany(HistorialTransferenciaJugador::class, 'jugador_origen_id');
    }

    /** @return HasMany<HistorialEstadoJugador, $this> */
    public function historialEstados(): HasMany
    {
        return $this->hasMany(HistorialEstadoJugador::class, 'jugador_id')->latest()->latest('id');
    }

    /**
     * Constancia del aviso de privacidad y del consentimiento del tutor (HU-020).
     *
     * @return HasOne<ConsentimientoPrivacidadJugador, $this>
     */
    public function consentimientoPrivacidad(): HasOne
    {
        return $this->hasOne(ConsentimientoPrivacidadJugador::class, 'jugador_id');
    }

    /** @return BelongsTo<Persona, $this> */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }

    /** Nombre corto para la cancha de la cédula: inicial del nombre y primer apellido («J. Pérez»). */
    public function nombreCorto(): string
    {
        $persona = $this->persona;

        if ($persona === null) {
            return 'Jugador';
        }

        return trim(mb_substr((string) $persona->nombre, 0, 1).'. '.explode(' ', trim((string) $persona->apellidos))[0]);
    }

    /** @return BelongsTo<Equipo, $this> */
    public function equipo(): BelongsTo
    {
        return $this->belongsTo(Equipo::class, 'equipo_id');
    }

    /** @return HasManyThrough<DocumentoPersona, Persona, $this> */
    public function documentos(): HasManyThrough
    {
        return $this->hasManyThrough(DocumentoPersona::class, Persona::class, 'id', 'persona_id', 'persona_id', 'id');
    }

}
