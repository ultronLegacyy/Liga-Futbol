<?php

namespace App\Policies;

use App\Models\RecursoInconformidad;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Control de acceso para inconformidades de primera instancia (HU-048) y recursos de segunda instancia (HU-049).
 * Respeta el catálogo granular de Spatie (HU-083) y aisla los recursos de cada club.
 */
class RecursoInconformidadPolicy
{
    public function before(User $usuario, string $habilidad): ?bool
    {
        if ($usuario->hasRole('Administrador General')) {
            return true;
        }

        return null;
    }

    public function viewAny(User $usuario): Response
    {
        if (
            $usuario->can('disciplina.inconformidades.resolver')
            || $usuario->can('disciplina.recursos.resolver')
            || $usuario->can('disciplina.expedientes')
        ) {
            return Response::allow();
        }

        if ($usuario->can('disciplina.ver') || $usuario->can('disciplina.inconformidades.crear')) {
            if ($this->esRolDeClub($usuario) && $usuario->club_id === null) {
                return Response::deny('Su cuenta requiere un club asignado para consultar inconformidades.');
            }

            return Response::allow();
        }

        return Response::deny('No cuenta con privilegios para consultar el módulo de inconformidades y recursos.');
    }

    public function view(User $usuario, RecursoInconformidad $recurso): Response
    {
        if (
            $usuario->can('disciplina.inconformidades.resolver')
            || $usuario->can('disciplina.recursos.resolver')
            || $usuario->can('disciplina.expedientes')
        ) {
            return Response::allow();
        }

        if ($usuario->can('disciplina.ver') || $usuario->can('disciplina.inconformidades.crear')) {
            if ($this->esRolDeClub($usuario)) {
                return $usuario->club_id !== null && (int) $usuario->club_id === (int) $recurso->club_apelante_id
                    ? Response::allow()
                    : Response::deny('Solo puede consultar las inconformidades y recursos presentados por su propio club.');
            }

            return Response::allow();
        }

        return Response::deny('No cuenta con privilegios para consultar esta inconformidad o recurso.');
    }

    public function create(User $usuario): Response
    {
        if (! $usuario->can('disciplina.inconformidades.crear')) {
            return Response::deny('Solo un Delegado del Club autorizado o Administrador General puede presentar una inconformidad.');
        }

        if ($this->esRolDeClub($usuario) && $usuario->club_id === null) {
            return Response::deny('Su cuenta debe estar vinculada a un club activo para presentar inconformidades.');
        }

        return Response::allow();
    }

    public function apelarSegundaInstancia(User $usuario, RecursoInconformidad $recurso): Response
    {
        if (! $usuario->can('disciplina.inconformidades.crear')) {
            return Response::deny('No cuenta con privilegios para interponer un recurso de segunda instancia.');
        }

        if ($this->esRolDeClub($usuario)) {
            if ($usuario->club_id === null || (int) $usuario->club_id !== (int) $recurso->club_apelante_id) {
                return Response::deny('Solo el club apelante original puede interponer el recurso de segunda instancia.');
            }
        }

        if (! $recurso->esPrimeraInstancia()) {
            return Response::deny('Solo se puede apelar una resolución emitida en primera instancia.');
        }

        if ($recurso->estado !== RecursoInconformidad::ESTADO_RECHAZADO) {
            return Response::deny('El recurso de segunda instancia solo procede cuando el fallo de primera instancia fue desfavorable (rechazado).');
        }

        return Response::allow();
    }

    public function resolverPrimeraInstancia(User $usuario, RecursoInconformidad $recurso): Response
    {
        if (! $usuario->can('disciplina.inconformidades.resolver')) {
            return Response::deny('Solo el Tribunal de Penas o autoridad habilitada puede resolver inconformidades de primera instancia.');
        }

        if (! $recurso->esPrimeraInstancia()) {
            return Response::deny('La segunda instancia no puede ser resuelta por la autoridad de primera instancia.');
        }

        return Response::allow();
    }

    public function resolverSegundaInstancia(User $usuario, RecursoInconformidad $recurso): Response
    {
        if (! $usuario->can('disciplina.recursos.resolver')) {
            return Response::deny('Solo la instancia superior autorizada (Presidente / Consejo Directivo) puede resolver recursos de segunda instancia.');
        }

        if (! $recurso->esSegundaInstancia()) {
            return Response::deny('Este registro pertenece a primera instancia; debe resolverse en la instancia correspondiente.');
        }

        return Response::allow();
    }

    public function verSoloPropioClub(User $usuario): bool
    {
        if (
            $usuario->hasRole('Administrador General')
            || $usuario->can('disciplina.inconformidades.resolver')
            || $usuario->can('disciplina.recursos.resolver')
            || $usuario->can('disciplina.expedientes')
        ) {
            return false;
        }

        return $this->esRolDeClub($usuario);
    }

    private function esRolDeClub(User $usuario): bool
    {
        return $usuario->hasAnyRole(['Delegado del Club', 'Presidente del Club']);
    }
}
