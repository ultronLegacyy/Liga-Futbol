<?php

namespace App\Http\Requests;

use App\Models\Temporada;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validación de actualización de temporadas y torneos especiales (HU-061 / RF-11.7).
 */
class UpdateTemporadaRequest extends FormRequest
{
    public function authorize(): Response
    {
        $temporada = $this->route('temporada');

        return $temporada instanceof Temporada
            ? Gate::forUser($this->user())->inspect('update', $temporada)
            : Response::deny('La temporada solicitada no existe.');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nombre' => ['bail', 'required', 'string', 'max:255'],
            'tipo' => ['bail', 'nullable', 'string', Rule::in(array_keys(Temporada::TIPOS))],
            'tipo_detalle' => ['bail', 'nullable', 'string', 'max:100'],
            'fecha_inicio' => ['bail', 'required', 'string', 'date_format:Y-m-d'],
            'fecha_fin' => ['bail', 'required', 'string', 'date_format:Y-m-d', 'after:fecha_inicio'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $temporada = $this->route('temporada');
            $tipoSolicitado = $this->input('tipo');

            if (! $temporada instanceof Temporada || ! is_string($tipoSolicitado) || $tipoSolicitado === '') {
                return;
            }

            $tipoActual = $temporada->tipo ?? Temporada::TIPO_LIGA;
            if ($tipoSolicitado !== $tipoActual && $temporada->grupos()->whereHas('jornadas')->exists()) {
                $validator->errors()->add(
                    'tipo',
                    'No es posible cambiar el tipo de torneo porque ya existen jornadas registradas.'
                );
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre del torneo o temporada es obligatorio.',
            'nombre.string' => 'El nombre del torneo debe ser un texto válido.',
            'tipo.string' => 'El tipo de torneo debe ser un texto válido.',
            'tipo.in' => 'El tipo de torneo debe ser Liga, Copa o Especial.',
            'tipo_detalle.string' => 'La modalidad del torneo especial debe ser un texto válido.',
            'tipo_detalle.max' => 'La modalidad del torneo especial no debe exceder 100 caracteres.',
            'fecha_inicio.required' => 'La fecha de inicio es obligatoria.',
            'fecha_inicio.string' => 'La fecha de inicio debe ser un texto válido.',
            'fecha_inicio.date_format' => 'La fecha de inicio debe tener el formato AAAA-MM-DD.',
            'fecha_fin.required' => 'La fecha de fin es obligatoria.',
            'fecha_fin.string' => 'La fecha de fin debe ser un texto válido.',
            'fecha_fin.date_format' => 'La fecha de fin debe tener el formato AAAA-MM-DD.',
            'fecha_fin.after' => 'La fecha de fin debe ser posterior a la fecha de inicio.',
        ];
    }
}
