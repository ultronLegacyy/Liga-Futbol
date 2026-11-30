<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Parámetros de inconformidades y recursos (RF-10.5 / HU-048 / HU-049)
    |--------------------------------------------------------------------------
    | El Anexo B (pregunta 8) de la ERS deja los plazos "por definir"; por
    | omisión permanecen en 0 (abiertos) mientras la Liga confirma los límites.
    */
    'plazo_presentacion_inconformidad_horas' => (int) env('DISCIPLINA_PLAZO_INCONFORMIDAD_HORAS', 0),
    'plazo_apelacion_segunda_instancia_horas' => (int) env('DISCIPLINA_PLAZO_APELACION_HORAS', 0),
    'requiere_comprobante_fianza' => (bool) env('DISCIPLINA_REQUIERE_FIANZA', true),
    'tamano_maximo_archivo_kb' => (int) env('DISCIPLINA_ARCHIVO_MAX_KB', 5120),
    'extensiones_permitidas' => ['pdf', 'jpg', 'jpeg', 'png'],
];
