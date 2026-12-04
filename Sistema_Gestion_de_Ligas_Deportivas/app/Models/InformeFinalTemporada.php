<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Informe final de una temporada (HU-059, RF-11.5): copia fija de sus resultados, emitida al cerrarla.
 *
 * @property int $id
 * @property int $temporada_id
 * @property array<string, mixed> $contenido
 * @property int|null $emitido_por_id
 * @property Carbon $emitido_en
 */
class InformeFinalTemporada extends Model
{
    use Auditable;

    protected $table = 'informes_finales_temporada';

    protected $fillable = ['temporada_id', 'contenido', 'emitido_por_id', 'emitido_en'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'contenido' => 'array',
            'emitido_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<Temporada, $this> */
    public function temporada(): BelongsTo
    {
        return $this->belongsTo(Temporada::class);
    }

    /** @return BelongsTo<User, $this> */
    public function emitidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'emitido_por_id');
    }
}
