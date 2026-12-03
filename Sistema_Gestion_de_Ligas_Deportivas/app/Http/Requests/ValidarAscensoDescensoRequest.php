<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// HU-058 (RF-11.4): validación manual de los casos de ascenso y descenso que la regla no resolvió sola
class ValidarAscensoDescensoRequest extends FormRequest
{
    // La autorización la hace el controlador con PropuestaAscensoDescensoPolicy
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'version' => ['bail', 'required', 'integer', 'min:1'],
            'ascenso' => ['sometimes', 'array'],
            'ascenso.*' => ['integer'],
            'descenso' => ['sometimes', 'array'],
            'descenso.*' => ['integer'],
            'motivo' => ['bail', 'required', 'string', 'min:3', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'version.*' => 'No se identificó la versión de la propuesta. Vuelve a abrir la pantalla.',
            'ascenso.*' => 'Los equipos elegidos para el ascenso no son válidos.',
            'descenso.*' => 'Los equipos elegidos para el descenso no son válidos.',
            'motivo.required' => 'Escribe el motivo de la validación; quedará en la bitácora.',
            'motivo.string' => 'El motivo de la validación no es válido.',
            'motivo.min' => 'El motivo debe tener al menos :min caracteres.',
            'motivo.max' => 'El motivo no debe superar los :max caracteres.',
        ];
    }
}
