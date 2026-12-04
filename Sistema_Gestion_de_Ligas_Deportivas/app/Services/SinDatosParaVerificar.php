<?php

namespace App\Services;

use RuntimeException;

/**
 * HU-019 (RNF-43): falta un dato para decidir la elegibilidad de un jugador. El mensaje dice cuál; el resultado
 * queda «no verificado» y el jugador no se habilita.
 */
class SinDatosParaVerificar extends RuntimeException
{
}
