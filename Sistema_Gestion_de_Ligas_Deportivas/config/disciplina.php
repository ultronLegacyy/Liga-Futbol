<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Parámetros configurables de inconformidades y recursos (RF-10.5 / HU-048 / HU-049)
    |--------------------------------------------------------------------------
    | La ERS (Anexo B / sección 2.5) deja plazos, fianza y efectos cautelares
    | como parámetros configurables por la directiva de la Liga, nunca fijos.
    */
    'plazo_presentacion_inconformidad_horas' => (int) env('DISCIPLINA_PLAZO_INCONFORMIDAD_HORAS', 48),
    'plazo_apelacion_segunda_instancia_horas' => (int) env('DISCIPLINA_PLAZO_APELACION_HORAS', 72),
    'requiere_comprobante_fianza' => (bool) env('DISCIPLINA_REQUIERE_FIANZA', true),
    'monto_fianza_sugerido' => (float) env('DISCIPLINA_MONTO_FIANZA_SUGERIDO', 500.00),
    'suspender_sancion_en_tramite' => (bool) env('DISCIPLINA_SUSPENDER_SANCION_EN_TRAMITE', false),
    'tamano_maximo_archivo_kb' => (int) env('DISCIPLINA_ARCHIVO_MAX_KB', 5120),
    'extensiones_permitidas' => ['pdf', 'jpg', 'jpeg', 'png'],
];
