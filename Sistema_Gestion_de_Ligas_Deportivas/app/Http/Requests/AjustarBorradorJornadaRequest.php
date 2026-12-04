<?php

namespace App\Http\Requests;

use App\Models\Jornada;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

// Validación para ajustes manuales entre partidos del borrador de una jornada (HU-034 / RF-07.4)
class AjustarBorradorJornadaRequest extends FormRequest
{
    public function authorize(): Response
    {
        $jornada = $this->route('jornada');

        return $jornada instanceof Jornada
            ? Gate::forUser($this->user())->inspect('ajustarBorrador', $jornada)
            : Response::deny('La jornada no existe.');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $jornada = $this->route('jornada');
        $jornadaId = $jornada instanceof Jornada ? $jornada->id : 0;
        $operacion = is_string($this->input('operacion')) ? $this->input('operacion') : '';
        $tipoDestino = is_string($this->input('tipo_destino')) ? $this->input('tipo_destino') : '';

        return [
            'operacion' => ['bail', 'required', 'string', Rule::in(['intercambiar_horarios', 'intercambiar_equipos'])],
            'partido_origen_id' => [
                'bail',
                'required',
                'integer',
                Rule::exists('partidos', 'id')->where('jornada_id', $jornadaId),
            ],
            'lado_origen' => [
                'bail',
                Rule::requiredIf($operacion === 'intercambiar_equipos'),
                'nullable',
                'string',
                Rule::in(['local', 'visitante']),
            ],
            'tipo_destino' => [
                'bail',
                Rule::requiredIf($operacion === 'intercambiar_equipos'),
                'nullable',
                'string',
                Rule::in(['partido', 'descanso']),
            ],
            'partido_destino_id' => [
                'bail',
                Rule::requiredIf($operacion === 'intercambiar_horarios' || ($operacion === 'intercambiar_equipos' && $tipoDestino === 'partido')),
                'nullable',
                'integer',
                'different:partido_origen_id',
                Rule::exists('partidos', 'id')->where('jornada_id', $jornadaId),
            ],
            'lado_destino' => [
                'bail',
                Rule::requiredIf($operacion === 'intercambiar_equipos' && $tipoDestino === 'partido'),
                'nullable',
                'string',
                Rule::in(['local', 'visitante']),
            ],
            'motivo' => ['bail', 'required', 'string', 'min:10', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'operacion.required' => 'Debe seleccionar el tipo de ajuste manual a realizar.',
            'operacion.string' => 'La operación de ajuste debe ser una cadena de texto válida.',
            'operacion.in' => 'La operación de ajuste seleccionada no es válida.',
            'partido_origen_id.required' => 'Debe seleccionar el partido de origen.',
            'partido_origen_id.integer' => 'El partido de origen seleccionado no es válido.',
            'partido_origen_id.exists' => 'El partido de origen debe pertenecer a la jornada.',
            'lado_origen.required' => 'Debe indicar si ajustará al equipo local o visitante del partido de origen.',
            'lado_origen.string' => 'El rol del equipo de origen debe ser una cadena de texto válida.',
            'lado_origen.in' => 'El rol del equipo de origen debe ser local o visitante.',
            'tipo_destino.required' => 'Debe indicar si el intercambio será con otro partido o con el equipo en descanso.',
            'tipo_destino.string' => 'El destino del intercambio debe ser una cadena de texto válida.',
            'tipo_destino.in' => 'El destino del intercambio no es válido.',
            'partido_destino_id.required' => 'Debe seleccionar el partido de destino para completar el intercambio.',
            'partido_destino_id.integer' => 'El partido de destino seleccionado no es válido.',
            'partido_destino_id.different' => 'El partido de destino debe ser distinto al partido de origen.',
            'partido_destino_id.exists' => 'El partido de destino debe pertenecer a la jornada.',
            'lado_destino.required' => 'Debe indicar si intercambiará al equipo local o visitante del partido de destino.',
            'lado_destino.string' => 'El rol del equipo de destino debe ser una cadena de texto válida.',
            'lado_destino.in' => 'El rol del equipo de destino debe ser local o visitante.',
            'motivo.required' => 'Debe registrar el motivo del ajuste manual (mínimo 10 caracteres).',
            'motivo.string' => 'El motivo del ajuste debe ser una cadena de texto válida.',
            'motivo.min' => 'El motivo del ajuste manual debe contener al menos 10 caracteres explicativos.',
            'motivo.max' => 'El motivo del ajuste no puede exceder los 1000 caracteres.',
        ];
    }
}
