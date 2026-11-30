<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\DescartaArreglosEnCamposDeTexto;
use App\Models\RecursoInconformidad;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Validación de filtros del listado de inconformidades y recursos (HU-048, HU-049).
 */
class IndexInconformidadRequest extends FormRequest
{
    use DescartaArreglosEnCamposDeTexto;

    /**
     * @return list<string>
     */
    protected function camposDeTexto(): array
    {
        return ['buscar', 'instancia', 'estado'];
    }

    public function authorize(): Response
    {
        return Gate::inspect('viewAny', RecursoInconformidad::class);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'instancia' => ['bail', 'nullable', 'string', 'in:primera,segunda'],
            'estado' => ['bail', 'nullable', 'string', 'in:Pendiente,Admitido,Rechazado'],
            'buscar' => ['bail', 'nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'instancia.string' => 'La instancia del filtro debe ser texto válido.',
            'instancia.in' => 'La instancia seleccionada no es válida.',
            'estado.string' => 'El estado del filtro debe ser texto válido.',
            'estado.in' => 'El estado seleccionado no es válido.',
            'buscar.string' => 'El texto de búsqueda no es válido.',
            'buscar.max' => 'La búsqueda no debe superar los 100 caracteres.',
        ];
    }
}
