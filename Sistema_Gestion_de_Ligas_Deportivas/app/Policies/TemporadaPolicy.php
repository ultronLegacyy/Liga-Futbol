<?php

namespace App\Policies;

use App\Models\Temporada;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TemporadaPolicy
{
    // Evaluacion previa para otorgar acceso irrestricto al Administrador General salvo en operaciones de cierre
    public function before(User $usuario, string $habilidad): ?bool
    {
        // Se delega a update, delete, programarMasivo y cerrar para verificar la inmutabilidad de temporadas cerradas
        if (in_array($habilidad, ['update', 'delete', 'programarMasivo', 'cerrar'], true)) {
            return null;
        }

        if ($usuario->hasRole('Administrador General')) {
            return true;
        }

        return null;
    }

    // Autorizacion para consultar el listado general de temporadas
    public function viewAny(User $usuario): Response
    {
        return $usuario->can('temporadas.ver')
            ? Response::allow()
            : Response::deny('No cuenta con privilegios para consultar las temporadas.');
    }

    // Autorizacion para consultar el detalle de una temporada
    public function view(User $usuario, Temporada $temporada): Response
    {
        return $usuario->can('temporadas.ver')
            ? Response::allow()
            : Response::deny('No cuenta con privilegios para consultar el detalle de la temporada.');
    }

    // HU-060 CA3: campeón de goleo de cada categoría, para quien consulta temporadas
    public function verGoleo(User $usuario, Temporada $temporada): Response
    {
        return $usuario->can('temporadas.ver')
            ? Response::allow()
            : Response::deny('No cuenta con privilegios para consultar el campeón de goleo de la temporada.');
    }

    // Autorizacion para crear una nueva temporada deportiva
    public function create(User $usuario): Response
    {
        return $usuario->can('temporadas.crear')
            ? Response::allow()
            : Response::deny('No cuenta con privilegios para registrar temporadas o torneos.');
    }

    // Autorizacion para actualizar una temporada verificando que no se encuentre cerrada
    public function update(User $usuario, Temporada $temporada): Response
    {
        if ($temporada->estado === 'cerrada') {
            return Response::deny('Error: Una temporada cerrada no puede modificarse.');
        }

        return $usuario->can('temporadas.editar')
            ? Response::allow()
            : Response::deny('No cuenta con privilegios para modificar temporadas.');
    }

    // HU-059: emitir el informe final y cerrar la temporada con el permiso temporadas.cerrar del catálogo (SCRUM-14:
    // Presidente y Administrador General; se puede cambiar desde HU-083). Una temporada cerrada ya no se vuelve a cerrar
    public function cerrar(User $usuario, Temporada $temporada): Response
    {
        if ($temporada->estado === 'cerrada') {
            return Response::deny('La temporada ya está cerrada: su informe final solo se consulta.');
        }

        return $usuario->can('temporadas.cerrar')
            ? Response::allow()
            : Response::deny('No tienes permiso para emitir el informe final y cerrar la temporada.');
    }

    // Autorizacion para eliminar una temporada verificando que no se encuentre cerrada
    public function delete(User $usuario, Temporada $temporada): Response
    {
        if ($temporada->estado === 'cerrada') {
            return Response::deny('Error: Una temporada cerrada no puede eliminarse.');
        }

        return $usuario->can('temporadas.eliminar')
            ? Response::allow()
            : Response::deny('No cuenta con privilegios para eliminar temporadas.');
    }

    /**
     * Autorización para ejecutar la programación automática masiva sobre una temporada (HU-074 / RF-07.2).
     */
    public function programarMasivo(User $usuario, Temporada $temporada): Response
    {
        if ($temporada->estado === 'cerrada') {
            return Response::deny('Una temporada cerrada no admite cambios en su programación.');
        }

        return ($usuario->hasRole('Administrador General') || $usuario->can('partidos.programar'))
            ? Response::allow()
            : Response::deny('No cuenta con privilegios para ejecutar la programación automática masiva.');
    }

    /**
     * Autorización para consultar el resumen y estado (completado/cancelado/fallido) de la programación masiva,
     * incluso si la temporada fue cerrada posteriormente (HU-033 / HU-074).
     */
    public function verResumenProgramacionMasiva(User $usuario, Temporada $temporada): Response
    {
        return ($usuario->hasRole('Administrador General') || $usuario->can('partidos.programar'))
            ? Response::allow()
            : Response::deny('No cuenta con privilegios para consultar el resumen de programación masiva.');
    }
}
