<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Reloj de demostración en la captura del árbitro
    |--------------------------------------------------------------------------
    |
    | Solo para exposiciones: la captura rápida muestra un reloj simulado que recorre los 90 minutos en unos
    | cinco minutos reales, y los eventos se registran con ese minuto. Apagado por defecto: en uso real el minuto
    | sale del reloj real desde la hora programada o se escribe a mano.
    |
    */

    'reloj_demostracion' => (bool) env('CAPTURA_RELOJ_DEMOSTRACION', false),

];
