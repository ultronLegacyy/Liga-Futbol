<?php

namespace App\Exceptions;

use LogicException;

/**
 * Se lanza al intentar alterar o eliminar una inconformidad resuelta o su historial (HU-048 CA2, HU-049 CA2, RF-10.5).
 */
class InconformidadInmutableException extends LogicException
{
    public function __construct(string $message = 'Las resoluciones e historial de inconformidades y recursos son inmutables: no se pueden modificar ni eliminar.')
    {
        parent::__construct($message);
    }
}
