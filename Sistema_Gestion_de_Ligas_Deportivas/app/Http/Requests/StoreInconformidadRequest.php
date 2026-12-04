<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\DescartaArreglosEnCamposDeTexto;
use App\Models\RecursoInconformidad;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Validación de presentación de inconformidad en primera instancia con evidencia y fianza (HU-048 CA1).
 */
class StoreInconformidadRequest extends FormRequest
{
    use DescartaArreglosEnCamposDeTexto;

    /**
     * @return list<string>
     */
    protected function camposDeTexto(): array
    {
        return [
            'partido_id',
            'sancion_id',
            'club_apelante_id',
            'motivo_impugnacion',
            'fundamentos',
            'monto_fianza',
            'referencia_fianza',
        ];
    }

    public function authorize(): Response
    {
        return Gate::inspect('create', RecursoInconformidad::class);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $extensiones = implode(',', (array) config('disciplina.extensiones_permitidas', ['pdf', 'jpg', 'jpeg', 'png']));
        $maxKb = (int) config('disciplina.tamano_maximo_archivo_kb', 5120);
        $fianzaObligatoria = (bool) config('disciplina.requiere_comprobante_fianza', true);

        return [
            'partido_id' => ['bail', 'nullable', 'integer', 'exists:partidos,id'],
            'sancion_id' => ['bail', 'nullable', 'integer', 'exists:sanciones,id'],
            'club_apelante_id' => ['bail', 'nullable', 'integer', 'exists:clubes,id'],
            'motivo_impugnacion' => ['bail', 'required', 'string', Rule::in(array_keys(RecursoInconformidad::MOTIVOS_PRIMERA_INSTANCIA))],
            'fundamentos' => ['bail', 'required', 'string', 'min:15', 'max:4000'],
            'evidencia_pdf' => ['bail', 'required', 'file', "mimes:{$extensiones}", "max:{$maxKb}"],
            'comprobante_fianza' => ['bail', $fianzaObligatoria ? 'required' : 'nullable', 'file', "mimes:{$extensiones}", "max:{$maxKb}"],
            'monto_fianza' => ['bail', 'nullable', 'numeric', 'gt:0', 'decimal:0,2', 'max:999999.99'],
            'referencia_fianza' => ['bail', 'nullable', 'string', 'max:100'],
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
            'partido_id.integer' => 'El partido seleccionado no es válido.',
            'partido_id.exists' => 'El partido seleccionado no existe en el sistema.',
            'sancion_id.integer' => 'La sanción seleccionada no es válida.',
            'sancion_id.exists' => 'La sanción seleccionada no existe en el sistema.',
            'club_apelante_id.integer' => 'El club apelante debe ser un identificador válido.',
            'club_apelante_id.exists' => 'El club apelante seleccionado no existe en el catálogo.',
            'motivo_impugnacion.required' => 'Debe seleccionar el motivo de la inconformidad.',
            'motivo_impugnacion.in' => 'El motivo de impugnación seleccionado no es válido.',
            'fundamentos.required' => 'La exposición escrita y fundamentos de la inconformidad son obligatorios.',
            'fundamentos.min' => 'Los fundamentos deben detallar al menos 15 caracteres.',
            'fundamentos.max' => 'Los fundamentos no deben superar los 4,000 caracteres.',
            'evidencia_pdf.required' => 'Debe adjuntar la evidencia documental de respaldo.',
            'evidencia_pdf.file' => 'La evidencia debe ser un archivo válido.',
            'evidencia_pdf.uploaded' => "No se pudo subir la evidencia documental; verifica que no exceda el tamaño máximo permitido ({$maxMb} MB).",
            'evidencia_pdf.mimes' => 'La evidencia debe ser un archivo PDF, JPG o PNG.',
            'evidencia_pdf.max' => "La evidencia no debe superar el tamaño máximo permitido ({$maxMb} MB).",
            'comprobante_fianza.required' => 'Debe adjuntar el comprobante de fianza para admitir a trámite la inconformidad.',
            'comprobante_fianza.file' => 'El comprobante de fianza debe ser un archivo válido.',
            'comprobante_fianza.uploaded' => "No se pudo subir el comprobante de fianza; verifica que no exceda el tamaño máximo permitido ({$maxMb} MB).",
            'comprobante_fianza.mimes' => 'El comprobante de fianza debe ser un archivo PDF, JPG o PNG.',
            'comprobante_fianza.max' => "El comprobante de fianza no debe superar el tamaño máximo permitido ({$maxMb} MB).",
            'monto_fianza.numeric' => 'El monto de fianza debe ser un valor numérico válido.',
            'monto_fianza.gt' => 'El monto de fianza debe ser mayor a cero.',
            'monto_fianza.decimal' => 'El monto de fianza debe tener máximo dos decimales.',
            'monto_fianza.max' => 'El monto de fianza excede el límite permitido.',
            'referencia_fianza.max' => 'La referencia del comprobante de fianza no debe exceder 100 caracteres.',
        ];
    }
}
