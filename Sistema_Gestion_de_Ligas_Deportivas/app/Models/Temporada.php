<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\TemporadaFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Temporada extends Model
{
    use Auditable;

    /** @use HasFactory<TemporadaFactory> */
    use HasFactory;

    // Clasificación del torneo (HU-061 / RF-11.7)
    public const TIPO_LIGA = 'liga';

    public const TIPO_COPA = 'copa';

    public const TIPO_ESPECIAL = 'especial';

    /** @var array<string, string> */
    public const TIPOS = [
        self::TIPO_LIGA => 'Torneo de Liga',
        self::TIPO_COPA => 'Torneo de Copa',
        self::TIPO_ESPECIAL => 'Torneo Especial',
    ];

    protected $table = 'temporadas';

    protected $fillable = ['liga_id', 'nombre', 'tipo', 'tipo_detalle', 'fecha_inicio', 'fecha_fin', 'estado'];

    /**
     * Indica si la temporada corresponde a Copa o a un torneo especial fuera del torneo regular de liga.
     */
    public function esEspecial(): bool
    {
        return ($this->tipo ?? self::TIPO_LIGA) !== self::TIPO_LIGA;
    }

    /**
     * Etiqueta legible del tipo de torneo (incluyendo el subtipo o nombre especial cuando aplica).
     */
    public function etiquetaTipo(): string
    {
        $tipo = $this->tipo ?? self::TIPO_LIGA;

        if ($tipo === self::TIPO_ESPECIAL && filled($this->tipo_detalle)) {
            return 'Torneo Especial ('.trim((string) $this->tipo_detalle).')';
        }

        return self::TIPOS[$tipo] ?? self::TIPOS[self::TIPO_LIGA];
    }

    /**
     * Filtra temporadas por tipo ('liga', 'copa', 'especial' o 'especiales').
     *
     * @param  Builder<Temporada>  $consulta
     * @return Builder<Temporada>
     */
    public function scopeDeTipo(Builder $consulta, ?string $tipo): Builder
    {
        if ($tipo === null || $tipo === '') {
            return $consulta;
        }

        if ($tipo === 'especiales') {
            return $consulta->whereIn('tipo', [self::TIPO_COPA, self::TIPO_ESPECIAL]);
        }

        if (array_key_exists($tipo, self::TIPOS)) {
            return $consulta->where('tipo', $tipo);
        }

        return $consulta;
    }

    // Convocatorias publicadas para la temporada
    /** @return HasMany<Convocatoria, $this> */
    public function convocatorias(): HasMany
    {
        return $this->hasMany(Convocatoria::class);
    }

    // Categorías de la temporada (RF-02.1)
    /** @return HasMany<Categoria, $this> */
    public function categorias(): HasMany
    {
        return $this->hasMany(Categoria::class);
    }

    // Grupos de todas las categorías de la temporada (RF-02.2)
    /** @return HasMany<Grupo, $this> */
    public function grupos(): HasMany
    {
        return $this->hasMany(Grupo::class);
    }

    /** @return HasMany<Equipo, $this> */
    public function equipos(): HasMany
    {
        return $this->hasMany(Equipo::class);
    }

    /** @return HasManyThrough<Jugador, Equipo, $this> */
    public function jugadores(): HasManyThrough
    {
        return $this->hasManyThrough(Jugador::class, Equipo::class, 'temporada_id', 'equipo_id', 'id', 'id');
    }

    /** @return HasMany<TarjetonDigital, $this> */
    public function tarjetonesDigitales(): HasMany
    {
        return $this->hasMany(TarjetonDigital::class);
    }

    // Cuotas y cargos financieros (HU-050)
    /** @return HasMany<CargoFinanciero, $this> */
    public function cargos(): HasMany
    {
        return $this->hasMany(CargoFinanciero::class);
    }
}
