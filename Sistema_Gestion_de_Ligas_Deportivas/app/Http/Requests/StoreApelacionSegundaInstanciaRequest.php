<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\DescartaArreglosEnCamposDeTexto;
use App\Models\RecursoInconformidad;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Validación para interponer recurso de segunda instancia cuando falla en contra la Comisión Disciplinaria (HU-049 CA1).
 */
class StoreApelacionSegundaInstanciaRequest extends FormRequest
{
    use DescartaArreglosEnCamposDeTexto;

    /**
     * @return list<string>
     */
    protected function camposDeTexto(): array
    {
        return ['fundamentos'];
    }

    public function authorize(): Response
    {
        $recurso = $this->route('recurso');
        if (! $recurso instanceof RecursoInconformidad) {
            return Response::deny('No se identificó la inconformidad original a apelar.');
        }

        return Gate::inspect('apelarSegundaInstancia', $recurso);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $extensiones = implode(',', (array) config('disciplina.extensiones_permitidas', ['pdf', 'jpg', 'jpeg', 'png']));
        $maxKb = (int) config('disciplina.tamano_maximo_archivo_kb', 5120);

        return [
            'fundamentos' => ['bail', 'required', 'string', 'min:15', 'max:4000'],
            'evidencia_pdf' => ['bail', 'nullable', 'file', "mimes:{$extensiones}", "max:{$maxKb}"],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $maxKb = (int) config('disciplina.tamano_maximo_archivo_kb', 5120);
        $maxMb = rtrim(rtrim(number_format($maxKb / 1024, 2, '.', ''), '0'), '.');

        return [
            'fundamentos.required' => 'Debe expresar los agravios y fundamentos de la apelación en segunda instancia.',
            'fundamentos.min' => 'Los fundamentos de apelación deben contener al menos 15 caracteres.',
            'fundamentos.max' => 'Los fundamentos no deben superar los 4,000 caracteres.',
            'evidencia_pdf.file' => 'La evidencia adicional debe ser un archivo válido.',
            'evidencia_pdf.uploaded' => "No se pudo subir la evidencia adicional; verifica que no exceda el tamaño máximo permitido ({$maxMb} MB).",
            'evidencia_pdf.mimes' => 'La evidencia adicional debe ser un archivo PDF, JPG o PNG.',
            'evidencia_pdf.max' => "La evidencia adicional no debe superar el tamaño máximo permitido ({$maxMb} MB).",
        ];
    }
}
