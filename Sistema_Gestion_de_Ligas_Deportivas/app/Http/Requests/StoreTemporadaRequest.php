<?php

namespace App\Http\Requests;

use App\Models\Temporada;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Validación de alta de temporadas y torneos especiales (Liga, Copa o Especial - HU-061 / RF-11.7).
 */
class StoreTemporadaRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::forUser($this->user())->inspect('create', Temporada::class);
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
            'convocatoria_pdf' => ['required', 'mimes:pdf', 'max:5120'],
            'motivo' => ['bail', 'required', 'string', 'max:1000'],
        ];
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
            'convocatoria_pdf.required' => 'La convocatoria oficial en PDF es obligatoria.',
            'convocatoria_pdf.mimes' => 'La convocatoria debe ser un archivo PDF.',
            'motivo.required' => 'El motivo del registro es obligatorio.',
            'motivo.string' => 'El motivo del registro debe ser un texto válido.',
        ];
    }
}
