<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleAndPermissionSeeder extends Seeder
{
    // Catalogo de roles de la seccion 2.3 de la ERS. Los del Sprint 1 que no estan en la ERS pasaron a sus equivalentes (migracion 2026_10_23_120000)
    public const ROLES = [
        // Administracion del sistema
        'Administrador General',

        // Consejo Directivo y gobernanza (HU-071)
        'Presidente',
        'Secretario',
        'Tesorero',
        'Comision de la Rama Infantil',

        // Operacion deportiva y disciplina (HU-072)
        'Programador de Partidos',
        'Capturista',
        'Tribunal de Penas',
        'Comisión Arbitral',
        'Árbitro en Campo',

        // Clubes y jugadores (HU-073)
        'Presidente del Club',
        'Delegado del Club',
        'Jugador',
    ];

    // Sembrado y configuracion de roles de gobernanza y catalogo de permisos segun ERS Seccion 2.3 y Acuerdo PA-17 (HU-071)
    public function run(): void
    {
        // Limpieza de memoria cache de permisos de Spatie
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // 1. Los 13 roles con cuenta de la seccion 2.3 de la ERS (HU-080, CA1); el Publico General no tiene cuenta
        $roles = self::ROLES;

        $rolesCreados = [];
        foreach ($roles as $nombreRol) {
            $rolesCreados[$nombreRol] = Role::firstOrCreate([
                'name' => $nombreRol,
                'guard_name' => 'web',
            ]);
        }

        // 2. Catalogo completo de permisos atomicos estructurados bajo la convencion modulo.accion
        $catalogoPermisos = [
            // Modulo Gobernanza General
            'gobernanza.panel',

            // Modulo Gestion de Ligas
            'ligas.ver',
            'ligas.crear',
            'ligas.editar',
            'ligas.eliminar',

            // Modulo Temporadas Deportivas
            'temporadas.ver',
            'temporadas.crear',
            'temporadas.editar',
            'temporadas.eliminar',
            'temporadas.cerrar',

            // Modulo Convocatorias Oficiales
            'convocatorias.ver',
            'convocatorias.crear',
            'convocatorias.editar',
            'convocatorias.eliminar',

            // Modulo Reglas de Temporada (Homologado con HU-006 / PR #28)
            'reglas_temporada.ver',
            'reglas_temporada.editar',

            // Modulo Categorias y Grupos
            'categorias.ver',
            'categorias.crear',
            'categorias.editar',
            'categorias.eliminar',

            // Modulo Clubes y Sedes
            'clubes.ver',
            'clubes.crear',
            'clubes.editar',
            'clubes.eliminar',

            // Módulo de Tarjetón Digital de Afiliación
            'tarjetones.ver',
            'tarjetones.generar',

            // Modulo Equipos
            'equipos.ver',
            'equipos.crear',
            'equipos.editar',
            'equipos.eliminar',

            // Modulo Jugadores y Padron
            'jugadores.ver',
            'jugadores.crear',
            'jugadores.editar',
            'jugadores.eliminar',
            'jugadores.transferir',
            'jugadores.estado.cambiar',
            'jugadores.validar_edad',

            // Modulo Personas: identidad unica y roles por temporada (HU-013, RF-03.2)
            'personas.ver',
            'personas.crear',
            'personas.editar',

            // Modulo Canchas e Instalaciones
            'campos.ver',
            'campos.crear',
            'campos.editar',
            'campos.eliminar',
            'campos.bloquear',

            // Modulo Cuentas de Usuario (Exclusivo Administrador General - HU-080 / HU-071 CA4)
            'usuarios.ver',
            'usuarios.crear',
            'usuarios.editar',
            'usuarios.eliminar',
            'usuarios.asignar_rol',

            // Modulo Administracion de Roles y Permisos
            'roles.ver',
            'roles.crear',
            'roles.editar',
            'roles.eliminar',
            'roles.asignar_permiso',

            // Modulo Bitacora de Auditoria Inmutable
            'auditoria.ver',

            // Modulo Registro de Correos (HU-067): solo el Administrador General, que recibe todo el catalogo
            'correos.ver',

            // Modulo Comunicados (HU-066): Secretario y Administrador General
            'comunicados.enviar',

            // Difusión (HU-068, RF-16.1): exportar programación, tablas y boletín en PDF e imagen para la prensa
            'difusion.exportar',

            // Modulo Arbitraje y Padron de Colegios
            'arbitros.ver',
            'arbitros.crear',
            'arbitros.editar',
            'arbitros.asignar',

            // Modulo Programacion de Partidos y Calendario
            'partidos.ver',
            'partidos.programar',
            'partidos.reprogramar',
            'programacion.aprobar',

            // Modulo Cedulas y Captura de Resultados
            'cedulas.ver',
            'cedulas.capturar',
            'cedulas.firmar',
            'resultados.validar',

            // Modulo Regimen Disciplinario y Tribunal de Penas
            'disciplina.ver',
            'disciplina.expedientes',
            'disciplina.sancionar',
            'disciplina.inconformidades.crear',
            'disciplina.inconformidades.resolver',
            'disciplina.recursos.resolver',

            // Modulo Finanzas, Tesoreria y Cobros
            'finanzas.ver',
            'finanzas.cargos',
            'finanzas.pagos_validar',
            'finanzas.reportes',

            // Modulo Asambleas de delegados (HU-053, HU-054, RF-14)
            'asambleas.ver',
            'asambleas.convocar',
            'asambleas.asistencia',
            'asambleas.acuerdos.registrar',
            // Convertir un acuerdo en regla permanente requiere autorizacion expresa (RF-14.3)
            'asambleas.acuerdos.autorizar',
        ];

        // Creacion persistente de cada permiso en la base de datos
        foreach ($catalogoPermisos as $nombrePermiso) {
            Permission::firstOrCreate([
                'name' => $nombrePermiso,
                'guard_name' => 'web',
            ]);
        }

        // 3. Asignacion consolidada de permisos al Administrador General (salvo cedulas.firmar segun matriz)
        $permisosAdmin = array_values(array_filter($catalogoPermisos, fn (string $permiso): bool => $permiso !== 'cedulas.firmar'));
        $this->sincronizar($rolesCreados['Administrador General'], $permisosAdmin);

        // 4. Asignacion granular para los 4 roles de Gobernanza (S2-T10 / HU-071)
        // Rol Presidente: maxima autoridad institucional, supervision de torneos y finanzas ejecutivas (sin gestion de cuentas ni canchas operativas)
        $permisosPresidente = [
            'gobernanza.panel',
            'ligas.ver',
            'temporadas.ver',
            'temporadas.crear',
            'temporadas.editar',
            'temporadas.cerrar',
            'convocatorias.ver',
            'convocatorias.crear',
            'convocatorias.editar',
            'reglas_temporada.ver',
            'reglas_temporada.editar',
            'categorias.ver',
            'clubes.ver',
            'equipos.ver',
            'campos.ver',
            'finanzas.reportes',
            // Consulta las asambleas y autoriza que un acuerdo se vuelva regla permanente (RF-14.3; la ERS le asigna la
            // «validación de acuerdos extraordinarios»). Respuesta 33 del Product Owner en la revisión del #73.
            'asambleas.ver',
            'asambleas.acuerdos.autorizar',
            // RF-10.5 / HU-049: segunda instancia institucional (Presidente como rol más cercano de sección 2.3; configurable vía HU-083)
            'disciplina.ver',
            'disciplina.recursos.resolver',
            // HU-068: el Presidente también exporta para difusión (Consejo Directivo); decisión del PO, 30/11/2026
            'difusion.exportar',
        ];
        $this->sincronizar($rolesCreados['Presidente'], $permisosPresidente);

        // Rol Secretario: fe publica, convocatorias, padron y supervision documental etaria (sin registro de clubes ni equipos, facultad de Delegado de Club)
        $permisosSecretario = [
            'gobernanza.panel',
            'ligas.ver',
            'temporadas.ver',
            'convocatorias.ver',
            'convocatorias.crear',
            'convocatorias.editar',
            'reglas_temporada.ver',
            'categorias.ver',
            'clubes.ver',
            'equipos.ver',
            'jugadores.ver',
            'jugadores.validar_edad',
            'jugadores.estado.cambiar',
            // Actor de RF-03 en la matriz de trazabilidad de la ERS (HU-013)
            'personas.ver',
            'personas.crear',
            'personas.editar',
            'campos.ver',
            // Convoca asambleas, registra asistencia, acuerdos y comunicados (HU-053, HU-054); no autoriza reglas permanentes
            'asambleas.ver',
            'asambleas.convocar',
            'asambleas.asistencia',
            'asambleas.acuerdos.registrar',
            // Comunicados por correo a grupos de usuarios (HU-066, decisión 6 de Daniel)
            'comunicados.enviar',
            // Exporta programación, tablas y boletín para la prensa y los portales locales (HU-068)
            'difusion.exportar',
        ];
        $this->sincronizar($rolesCreados['Secretario'], $permisosSecretario);

        // Rol Tesorero: administracion financiera, cargos, pagos y reportes (aislamiento total de disciplina y competicion)
        $permisosTesorero = [
            'gobernanza.panel',
            'finanzas.ver',
            'finanzas.cargos',
            'finanzas.pagos_validar',
            'finanzas.reportes',
        ];
        $this->sincronizar($rolesCreados['Tesorero'], $permisosTesorero);

        // Rol Comision de la Rama Infantil: categorias menores, control estricto de edad y acreditacion infantil (PA-17)
        $permisosComisionInfantil = [
            'gobernanza.panel',
            'temporadas.ver',
            'convocatorias.ver',
            'reglas_temporada.ver',
            'categorias.ver',
            'clubes.ver',
            'equipos.ver',
            'jugadores.ver',
            'jugadores.validar_edad',
            'campos.ver',
        ];
        $this->sincronizar($rolesCreados['Comision de la Rama Infantil'], $permisosComisionInfantil);

        // 5. Asignacion granular para los 5 roles Operativos Deportivos (HU-072 / SCRUM-15 / S2-T16)
        // Rol Programador de Partidos: logistica de campos, bloqueos y programacion de jornadas.
        // HU-040: no valida resultados; solo el Administrador General (decision de Daniel, 23/11), para separar
        // a quien arma las jornadas de quien da por oficiales los resultados
        $permisosProgramador = [
            'temporadas.ver',
            'convocatorias.ver',
            'reglas_temporada.ver',
            'categorias.ver',
            'clubes.ver',
            'equipos.ver',
            'jugadores.ver',
            'campos.ver',
            'campos.crear',
            'campos.editar',
            'campos.bloquear',
            'arbitros.ver',
            'arbitros.asignar',
            'partidos.ver',
            'partidos.programar',
            'partidos.reprogramar',
            'cedulas.ver',
            // HU-068: exporta la programación que arma, y también tablas y boletín (ERS, Tabla 17, RF-16); decisión del PO, 01/12/2026
            'difusion.exportar',
        ];
        $this->sincronizar($rolesCreados['Programador de Partidos'], $permisosProgramador);

        // Rol Capturista: captura de cedulas fisicas y resultados en sede de la liga (sin facultades sancionatorias ni de programacion)
        $permisosCapturista = [
            'temporadas.ver',
            'convocatorias.ver',
            'reglas_temporada.ver',
            'categorias.ver',
            'clubes.ver',
            'equipos.ver',
            'jugadores.ver',
            'campos.ver',
            'partidos.ver',
            'cedulas.ver',
            'cedulas.capturar',
        ];
        $this->sincronizar($rolesCreados['Capturista'], $permisosCapturista);

        // Rol Arbitro en Campo: validacion en terreno, captura y firma de cedula digital (sin acceso al modulo disciplinario)
        $permisosArbitroCampo = [
            'temporadas.ver',
            'convocatorias.ver',
            'categorias.ver',
            'equipos.ver',
            'jugadores.ver',
            'campos.ver',
            'arbitros.ver',
            'partidos.ver',
            'cedulas.ver',
            'cedulas.capturar',
            'cedulas.firmar',
        ];
        $this->sincronizar($rolesCreados['Árbitro en Campo'], $permisosArbitroCampo);

        // Rol Comision Arbitral: administracion del padron de arbitros y colegios, y asignacion de ternas arbitrales
        $permisosComisionArbitral = [
            'temporadas.ver',
            'convocatorias.ver',
            'categorias.ver',
            'equipos.ver',
            'jugadores.ver',
            'campos.ver',
            'arbitros.ver',
            'arbitros.crear',
            'arbitros.editar',
            'arbitros.asignar',
            'partidos.ver',
            'cedulas.ver',
        ];
        $this->sincronizar($rolesCreados['Comisión Arbitral'], $permisosComisionArbitral);

        // Rol Tribunal de Penas: organo sancionador autonomo, resolucion de incidentes, expedientes, sanciones e inconformidades (1a instancia)
        $permisosTribunalPenas = [
            'temporadas.ver',
            'convocatorias.ver',
            'categorias.ver',
            'equipos.ver',
            'jugadores.ver',
            'campos.ver',
            'arbitros.ver',
            'partidos.ver',
            'cedulas.ver',
            'disciplina.ver',
            'disciplina.expedientes',
            'disciplina.sancionar',
            'disciplina.inconformidades.resolver',
        ];
        $this->sincronizar($rolesCreados['Tribunal de Penas'], $permisosTribunalPenas);

        // 6. Asignacion granular para roles de Clubes y Jugadores (HU-073 / SCRUM-16 / S2-T21)
        // Rol Presidente del Club (Directivo de Club): representacion institucional, tarjeton digital, administracion de club y consulta deportiva
        $permisosPresidenteClub = [
            'temporadas.ver',
            'convocatorias.ver',
            'reglas_temporada.ver',
            'categorias.ver',
            'clubes.ver',
            'tarjetones.ver',
            'tarjetones.generar',
            'equipos.ver',
            'jugadores.ver',
            'campos.ver',
            'disciplina.ver',
        ];
        $this->sincronizar($rolesCreados['Presidente del Club'], $permisosPresidenteClub);

        // Rol Delegado del Club (Titular / Suplente): enlace operativo, altas de jugadores, registro de equipos, inconformidades y consulta deportiva
        $permisosDelegadoClub = [
            'temporadas.ver',
            'convocatorias.ver',
            'reglas_temporada.ver',
            'categorias.ver',
            'clubes.ver',
            'tarjetones.ver',
            'tarjetones.generar',
            'equipos.ver',
            'equipos.crear',
            'jugadores.ver',
            'jugadores.crear',
            'jugadores.transferir',
            'campos.ver',
            'disciplina.ver',
            'disciplina.inconformidades.crear',
        ];
        $this->sincronizar($rolesCreados['Delegado del Club'], $permisosDelegadoClub);

        // Rol Jugador: consulta exclusiva de perfil deportivo, credencial digital, partidos y estado disciplinario
        $permisosJugador = [
            'temporadas.ver',
            'convocatorias.ver',
            'categorias.ver',
            'equipos.ver',
            'jugadores.ver',
            'campos.ver',
        ];
        $this->sincronizar($rolesCreados['Jugador'], $permisosJugador);

        // 7. Asignacion automatica de roles a los usuarios iniciales del sistema si existen
        $adminUser = User::where('email', 'admin@ligafutbol.com')->first();
        if ($adminUser && ! $adminUser->hasRole('Administrador General')) {
            $adminUser->assignRole('Administrador General');
        }

        $presidenteUser = User::where('email', 'presidente@ligafutbol.com')->first();
        if ($presidenteUser && ! $presidenteUser->hasRole('Presidente')) {
            $presidenteUser->assignRole('Presidente');
        }

        $secretarioUser = User::where('email', 'secretario@ligafutbol.com')->first();
        if ($secretarioUser && ! $secretarioUser->hasRole('Secretario')) {
            $secretarioUser->assignRole('Secretario');
        }

        $tesoreroUser = User::where('email', 'tesoreria@ligafutbol.com')->first();
        if ($tesoreroUser && ! $tesoreroUser->hasRole('Tesorero')) {
            $tesoreroUser->assignRole('Tesorero');
        }

        $comisionInfantilUser = User::where('email', 'infantil@ligafutbol.com')->first();
        if ($comisionInfantilUser && ! $comisionInfantilUser->hasRole('Comision de la Rama Infantil')) {
            $comisionInfantilUser->assignRole('Comision de la Rama Infantil');
        }

        $directivoUser = User::where('email', 'directivo@moreliafc.com')->first();
        if ($directivoUser && ! $directivoUser->hasRole('Presidente del Club')) {
            $directivoUser->assignRole('Presidente del Club');
        }

        $presidenteClubUser = User::where('email', 'presidente.club@ligafutbol.com')->first();
        if ($presidenteClubUser && ! $presidenteClubUser->hasRole('Presidente del Club')) {
            $presidenteClubUser->assignRole('Presidente del Club');
        }

        $delegadoMoreliaUser = User::where('email', 'delegado@moreliafc.com')->first();
        if ($delegadoMoreliaUser && ! $delegadoMoreliaUser->hasRole('Delegado del Club')) {
            $delegadoMoreliaUser->assignRole('Delegado del Club');
        }

        $delegadoClubUser = User::where('email', 'delegado.club@ligafutbol.com')->first();
        if ($delegadoClubUser && ! $delegadoClubUser->hasRole('Delegado del Club')) {
            $delegadoClubUser->assignRole('Delegado del Club');
        }

        $jugadorUser = User::where('email', 'jugador@ligafutbol.com')->first();
        if ($jugadorUser && ! $jugadorUser->hasRole('Jugador')) {
            $jugadorUser->assignRole('Jugador');
        }

        $arbitroUser = User::where('email', 'arbitro@ligafutbol.com')->first();
        if ($arbitroUser && ! $arbitroUser->hasRole('Árbitro en Campo')) {
            $arbitroUser->assignRole('Árbitro en Campo');
        }

        $programadorUser = User::where('email', 'programador@ligafutbol.com')->first();
        if ($programadorUser && ! $programadorUser->hasRole('Programador de Partidos')) {
            $programadorUser->assignRole('Programador de Partidos');
        }

        $capturistaUser = User::where('email', 'capturista@ligafutbol.com')->first();
        if ($capturistaUser && ! $capturistaUser->hasRole('Capturista')) {
            $capturistaUser->assignRole('Capturista');
        }

        $comisionArbitralUser = User::where('email', 'comision.arbitral@ligafutbol.com')->first();
        if ($comisionArbitralUser && ! $comisionArbitralUser->hasRole('Comisión Arbitral')) {
            $comisionArbitralUser->assignRole('Comisión Arbitral');
        }

        $tribunalUser = User::where('email', 'tribunal@ligafutbol.com')->first();
        if ($tribunalUser && ! $tribunalUser->hasRole('Tribunal de Penas')) {
            $tribunalUser->assignRole('Tribunal de Penas');
        }
    }

    /**
     * Asigna los permisos base del rol, salvo que el Administrador General ya los haya editado (HU-083, CA4):
     * en ese caso se conservan tal como los dejó, aunque se vuelva a ejecutar la carga inicial.
     *
     * @param  list<string>  $permisos
     */
    private function sincronizar(Role $rol, array $permisos): void
    {
        if ($rol->getAttribute('permisos_editados_en') !== null) {
            return;
        }

        $rol->syncPermissions($permisos);
    }
}
