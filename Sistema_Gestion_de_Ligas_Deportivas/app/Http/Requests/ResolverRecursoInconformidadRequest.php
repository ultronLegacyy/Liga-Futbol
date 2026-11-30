<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\DescartaArreglosEnCamposDeTexto;
use App\Models\RecursoInconformidad;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Validación de dictamen en primera instancia (HU-048 CA2) y segunda instancia (HU-049 CA1/CA2).
 */
class ResolverRecursoInconformidadRequest extends FormRequest
{
    use DescartaArreglosEnCamposDeTexto;

    /**
     * @return list<string>
     */
    protected function camposDeTexto(): array
    {
        return ['estado', 'resolucion', 'anular_sancion_vinculada', 'revocar_sancion_vinculada'];
    }

    public function authorize(): Response
    {
        $recurso = $this->route('recurso');
        if (! $recurso instanceof RecursoInconformidad) {
            return Response::deny('No se identificó el registro de inconformidad o recurso.');
        }

        if ($this->routeIs('disciplina.inconformidades.resolver-segunda')) {
            return Gate::inspect('resolverSegundaInstancia', $recurso);
        }

        return Gate::inspect('resolverPrimeraInstancia', $recurso);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'estado' => ['bail', 'required', 'string', Rule::in([RecursoInconformidad::ESTADO_ADMITIDO, RecursoInconformidad::ESTADO_RECHAZADO])],
            'resolucion' => ['bail', 'required', 'string', 'min:15', 'max:4000'],
            'anular_sancion_vinculada' => ['bail', 'nullable', 'boolean'],
            'revocar_sancion_vinculada' => ['bail', 'nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'estado.required' => 'Debe seleccionar el sentido de la resolución (Admitido o Rechazado).',
            'estado.in' => 'El sentido de resolución debe ser Admitido o Rechazado.',
            'resolucion.required' => 'La fundamentación de la resolución es obligatoria.',
            'resolucion.min' => 'La resolución debe redactarse con al menos 15 caracteres.',
            'resolucion.max' => 'La resolución no debe superar los 4,000 caracteres.',
            'anular_sancion_vinculada.boolean' => 'El indicador de anulación de sanción debe ser verdadero o falso.',
            'revocar_sancion_vinculada.boolean' => 'El indicador de revocación de sanción debe ser verdadero o falso.',
        ];
    }
}
