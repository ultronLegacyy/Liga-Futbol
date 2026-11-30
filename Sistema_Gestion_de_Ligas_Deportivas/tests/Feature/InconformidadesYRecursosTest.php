<?php

namespace Tests\Feature;

use App\Exceptions\InconformidadInmutableException;
use App\Http\Requests\StoreApelacionSegundaInstanciaRequest;
use App\Http\Requests\StoreInconformidadRequest;
use App\Models\CatalogoArticulo;
use App\Models\Club;
use App\Models\Equipo;
use App\Models\ExpedienteDisciplinario;
use App\Models\HistorialRecursoInconformidad;
use App\Models\Partido;
use App\Models\Persona;
use App\Models\RecursoInconformidad;
use App\Models\Sancion;
use App\Models\User;
use App\Services\PermisosRolService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\Concerns\CreaPartidoConCedula;
use Tests\TestCase;

/**
 * Pruebas integrales para SCRUM-60 (HU-048: Inconformidades en 1.ª instancia con fianza)
 * y SCRUM-61 (HU-049: Recursos de 2.ª instancia e historial inmutable unificado) (RF-10.5).
 */
class InconformidadesYRecursosTest extends TestCase
{
    use CreaPartidoConCedula;
    use DatabaseTransactions;

    private Partido $partido;

    private Club $clubLocal;

    private Club $clubVisitante;

    private Club $clubAjeno;

    private User $delegadoLocal;

    private User $delegadoVisitante;

    private User $delegadoAjeno;

    private User $tribunalUser;

    private User $presidenteUser;

    private User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seed(RoleAndPermissionSeeder::class);

        $this->partido = $this->partidoConArbitro();
        $this->partido->forceFill([
            'estado' => Partido::ESTADO_FINALIZADO,
            'fecha_partido' => now(RecursoInconformidad::ZONA_HORARIA)->subHours(6)->toDateString(),
            'hora_partido' => now(RecursoInconformidad::ZONA_HORARIA)->subHours(6)->format('H:i:s'),
        ])->save();

        $this->clubLocal = $this->partido->local->club;
        $this->clubVisitante = $this->partido->visitante->club;
        $this->clubAjeno = Club::create([
            'nombre' => 'Club Ajeno Test '.str()->random(5),
            'fecha_afiliacion' => '2026-01-01',
            'estado' => 'activo',
        ]);

        $this->delegadoLocal = $this->crearUsuario('Delegado del Club', $this->clubLocal->id);
        $this->delegadoVisitante = $this->crearUsuario('Delegado del Club', $this->clubVisitante->id);
        $this->delegadoAjeno = $this->crearUsuario('Delegado del Club', $this->clubAjeno->id);
        $this->tribunalUser = $this->crearUsuario('Tribunal de Penas');
        $this->presidenteUser = $this->crearUsuario('Presidente');
        $this->adminUser = $this->crearUsuario('Administrador General');
    }

    /**
     * HU-048 CA1: El Delegado del Club registra una inconformidad por partido con evidencia y fianza.
     */
    public function test_delegado_registra_inconformidad_de_partido_con_evidencia_y_fianza(): void
    {
        $this->actingAs($this->delegadoLocal)
            ->get(route('disciplina.inconformidades.create'))
            ->assertOk()
            ->assertSee('Registrar Inconformidad ante la Comisión Disciplinaria');

        $evidencia = UploadedFile::fake()->create('video_acta.pdf', 120, 'application/pdf');
        $fianza = UploadedFile::fake()->create('comprobante_fianza.png', 80, 'image/png');

        $respuesta = $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.store'), [
                'partido_id' => $this->partido->id,
                'motivo_impugnacion' => 'alineacion_indebida',
                'fundamentos' => 'El equipo visitante alineó a un jugador suspendido en la jornada anterior.',
                'evidencia_pdf' => $evidencia,
                'comprobante_fianza' => $fianza,
                'monto_fianza' => '750.00',
                'referencia_fianza' => 'TRANS-FIANZA-9001',
            ]);

        $recurso = RecursoInconformidad::query()->latest('id')->firstOrFail();

        $respuesta->assertRedirect(route('disciplina.inconformidades.show', $recurso));
        $this->assertSame($this->clubLocal->id, $recurso->club_apelante_id);
        $this->assertSame($this->partido->id, $recurso->partido_id);
        $this->assertSame(RecursoInconformidad::INSTANCIA_PRIMERA, $recurso->instancia);
        $this->assertSame(RecursoInconformidad::ESTADO_PENDIENTE, $recurso->estado);
        $this->assertSame('750.00', $recurso->monto_fianza);
        $this->assertSame('TRANS-FIANZA-9001', $recurso->referencia_fianza);
        $this->assertNotNull($recurso->folio);
        $this->assertStringStartsWith('INC-', (string) $recurso->folio);
        Storage::disk('local')->assertExists((string) $recurso->evidencia_pdf);
        Storage::disk('local')->assertExists((string) $recurso->comprobante_fianza);

        $this->assertDatabaseHas('historial_recursos_inconformidad', [
            'recurso_id' => $recurso->id,
            'recurso_original_id' => $recurso->id,
            'instancia' => RecursoInconformidad::INSTANCIA_PRIMERA,
            'tipo_evento' => 'presentacion_primera_instancia',
            'estado_nuevo' => RecursoInconformidad::ESTADO_PENDIENTE,
        ]);

        // Descarga segura de evidencia y comprobante desde almacenamiento privado
        $this->actingAs($this->delegadoLocal)
            ->get(route('disciplina.inconformidades.evidencia', $recurso))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($this->delegadoLocal)
            ->get(route('disciplina.inconformidades.fianza', $recurso))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    /**
     * HU-048 validaciones: exige evidencia, fianza (configurable), pertenencia al partido y plazo configurable.
     */
    public function test_valida_evidencia_fianza_pertenencia_y_plazo_configurable(): void
    {
        // 1. Falta evidencia y comprobante de fianza
        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.store'), [
                'partido_id' => $this->partido->id,
                'motivo_impugnacion' => 'reporte_arbitral',
                'fundamentos' => 'Impugnación del informe arbitral emitido tras el encuentro.',
            ])
            ->assertSessionHasErrors(['evidencia_pdf', 'comprobante_fianza']);

        // 2. Club ajeno que no participó en el partido no puede impugnarlo
        $this->actingAs($this->delegadoAjeno)
            ->post(route('disciplina.inconformidades.store'), [
                'partido_id' => $this->partido->id,
                'motivo_impugnacion' => 'resultado',
                'fundamentos' => 'Intento de un club externo de impugnar partido ajeno.',
                'evidencia_pdf' => UploadedFile::fake()->create('ev.pdf', 50, 'application/pdf'),
                'comprobante_fianza' => UploadedFile::fake()->create('fz.pdf', 50, 'application/pdf'),
            ])
            ->assertSessionHasErrors(['partido_id']);

        // 3. Plazo configurable vencido (Anexo B / ERS)
        $this->partido->forceFill([
            'fecha_partido' => now(RecursoInconformidad::ZONA_HORARIA)->subHours(80)->toDateString(),
            'hora_partido' => '09:00:00',
        ])->save();

        config()->set('disciplina.plazo_presentacion_inconformidad_horas', 48);

        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.store'), [
                'partido_id' => $this->partido->id,
                'motivo_impugnacion' => 'resultado',
                'fundamentos' => 'Impugnación fuera del plazo reglamentario configurado.',
                'evidencia_pdf' => UploadedFile::fake()->create('ev2.pdf', 50, 'application/pdf'),
                'comprobante_fianza' => UploadedFile::fake()->create('fz2.pdf', 50, 'application/pdf'),
            ])
            ->assertSessionHasErrors(['partido_id']);

        $this->assertDatabaseCount('recursos_inconformidad', 0);

        // Si se configura plazo = 0 (abierto por la Liga), sí se admite
        config()->set('disciplina.plazo_presentacion_inconformidad_horas', 0);

        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.store'), [
                'partido_id' => $this->partido->id,
                'motivo_impugnacion' => 'resultado',
                'fundamentos' => 'Impugnación con plazo abierto configurado por la directiva.',
                'evidencia_pdf' => UploadedFile::fake()->create('ev3.pdf', 50, 'application/pdf'),
                'comprobante_fianza' => UploadedFile::fake()->create('fz3.pdf', 50, 'application/pdf'),
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('recursos_inconformidad', 1);
    }

    /**
     * HU-048 CA2 & HU-049 CA1/CA2: Flujo completo 1.ª instancia (Tribunal) -> rechazo -> 2.ª instancia (Presidente) + historial inmutable conjunto.
     */
    public function test_flujo_completo_primera_y_segunda_instancia_con_historial_inmutable(): void
    {
        $sancion = $this->crearSancionVigenteParaClub($this->partido->local);

        // 1. Delegado presenta inconformidad en primera instancia impugnando la sanción
        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.store'), [
                'partido_id' => $this->partido->id,
                'sancion_id' => $sancion->id,
                'motivo_impugnacion' => 'sancion',
                'fundamentos' => 'Se aporta video oficial que acredita que el jugador no cometió agresión.',
                'evidencia_pdf' => UploadedFile::fake()->create('video_prueba.pdf', 100, 'application/pdf'),
                'comprobante_fianza' => UploadedFile::fake()->create('fianza.pdf', 80, 'application/pdf'),
                'monto_fianza' => '500.00',
            ])
            ->assertRedirect();

        $primera = RecursoInconformidad::query()->where('instancia', RecursoInconformidad::INSTANCIA_PRIMERA)->latest('id')->firstOrFail();

        // 2. Separación de instancias: Presidente NO puede resolver primera instancia (403)
        $this->actingAs($this->presidenteUser)
            ->post(route('disciplina.inconformidades.resolver-primera', $primera), [
                'estado' => RecursoInconformidad::ESTADO_RECHAZADO,
                'resolucion' => 'Intento de resolución por autoridad ajena a primera instancia.',
            ])
            ->assertForbidden();

        // 3. Tribunal de Penas resuelve EN CONTRA (Rechazado)
        $this->actingAs($this->tribunalUser)
            ->post(route('disciplina.inconformidades.resolver-primera', $primera), [
                'estado' => RecursoInconformidad::ESTADO_RECHAZADO,
                'resolucion' => 'El Tribunal de Penas confirma el reporte arbitral tras analizar las pruebas.',
            ])
            ->assertRedirect(route('disciplina.inconformidades.show', $primera));

        $primera->refresh();
        $this->assertSame(RecursoInconformidad::ESTADO_RECHAZADO, $primera->estado);
        $this->assertSame($this->tribunalUser->id, $primera->resuelto_por_usuario_id);

        // Inmutabilidad: una vez resuelta no se puede volver a modificar ni eliminar
        $this->expectExceptionNotThrown(function () use ($primera): void {
            $primera->estado = RecursoInconformidad::ESTADO_ADMITIDO;
            $primera->save();
        }, InconformidadInmutableException::class);

        $this->expectExceptionNotThrown(function () use ($primera): void {
            $primera->delete();
        }, InconformidadInmutableException::class);

        // 4. Delegado apela en segunda instancia (HU-049 CA1)
        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.apelar', $primera), [
                'fundamentos' => 'Solicitamos revisión de segunda instancia por omisión en la valoración de la toma lateral.',
                'evidencia_pdf' => UploadedFile::fake()->create('anexo_apelacion.pdf', 90, 'application/pdf'),
            ])
            ->assertRedirect();

        $segunda = RecursoInconformidad::query()
            ->where('instancia', RecursoInconformidad::INSTANCIA_SEGUNDA)
            ->where('recurso_origen_id', $primera->id)
            ->firstOrFail();

        $this->assertStringStartsWith('REC-', (string) $segunda->folio);
        $this->assertSame(RecursoInconformidad::ESTADO_PENDIENTE, $segunda->estado);
        $this->assertSame($this->clubLocal->id, $segunda->club_apelante_id);

        // No permite duplicar segunda instancia
        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.apelar', $primera), [
                'fundamentos' => 'Segundo intento duplicado de recurso ante segunda instancia.',
            ])
            ->assertSessionHasErrors(['recurso']);

        // 5. Separación de instancias: Tribunal de Penas NO puede resolver su propia apelación (403)
        $this->actingAs($this->tribunalUser)
            ->post(route('disciplina.inconformidades.resolver-segunda', $segunda), [
                'estado' => RecursoInconformidad::ESTADO_RECHAZADO,
                'resolucion' => 'El mismo Tribunal intenta confirmar su fallo en segunda instancia.',
            ])
            ->assertForbidden();

        // 6. Presidente (instancia superior) resuelve segunda instancia a favor y revoca sanción
        $this->actingAs($this->presidenteUser)
            ->post(route('disciplina.inconformidades.resolver-segunda', $segunda), [
                'estado' => RecursoInconformidad::ESTADO_ADMITIDO,
                'resolucion' => 'Se admite el recurso de segunda instancia y se revoca el fallo impugnado por error arbitral manifiesto.',
                'revocar_sancion_vinculada' => '1',
            ])
            ->assertRedirect(route('disciplina.inconformidades.show', $segunda));

        $segunda->refresh();
        $sancion->refresh();
        $this->assertSame(RecursoInconformidad::ESTADO_ADMITIDO, $segunda->estado);
        $this->assertSame($this->presidenteUser->id, $segunda->resuelto_por_usuario_id);
        $this->assertSame(Sancion::ESTADO_CANCELADA, $sancion->estado);

        // 7. Consulta del historial inmutable conjunto (HU-049 CA2)
        $this->actingAs($this->delegadoLocal)
            ->get(route('disciplina.inconformidades.show', $segunda))
            ->assertOk()
            ->assertSee($primera->folio)
            ->assertSee($segunda->folio)
            ->assertSee('El Tribunal de Penas confirma el reporte arbitral tras analizar las pruebas.')
            ->assertSee('Se admite el recurso de segunda instancia y se revoca el fallo impugnado por error arbitral manifiesto.')
            ->assertSee('Historial Inmutable de Actuaciones y Resoluciones');

        $entradas = HistorialRecursoInconformidad::query()
            ->where('recurso_original_id', $primera->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(4, $entradas);
        $this->assertSame([
            'presentacion_primera_instancia',
            'resolucion_primera_instancia',
            'presentacion_segunda_instancia',
            'resolucion_segunda_instancia',
        ], $entradas->pluck('tipo_evento')->all());

        // Inmutabilidad del historial
        $this->expectExceptionNotThrown(function () use ($entradas): void {
            $entradas->first()->update(['detalle' => 'Texto manipulado']);
        }, InconformidadInmutableException::class);
    }

    /**
     * HU-049 regla de negocio: NO procede segunda instancia si la inconformidad fue Admitida o sigue Pendiente.
     */
    public function test_no_procede_segunda_instancia_si_primera_instancia_no_fue_rechazada(): void
    {
        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.store'), [
                'partido_id' => $this->partido->id,
                'motivo_impugnacion' => 'reporte_arbitral',
                'fundamentos' => 'Impugnación de amonestación asentada en el reporte arbitral.',
                'evidencia_pdf' => UploadedFile::fake()->create('ev.pdf', 50, 'application/pdf'),
                'comprobante_fianza' => UploadedFile::fake()->create('fz.pdf', 50, 'application/pdf'),
            ]);

        $recurso = RecursoInconformidad::query()->latest('id')->firstOrFail();

        // Mientras sigue Pendiente -> 403 en Policy
        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.apelar', $recurso), [
                'fundamentos' => 'Apelación prematura sin fallo en contra.',
            ])
            ->assertForbidden();

        // Si el Tribunal la resuelve como Admitida -> tampoco procede apelación
        $this->actingAs($this->tribunalUser)
            ->post(route('disciplina.inconformidades.resolver-primera', $recurso), [
                'estado' => RecursoInconformidad::ESTADO_ADMITIDO,
                'resolucion' => 'Fallo favorable en primera instancia para el club promovente.',
            ]);

        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.apelar', $recurso), [
                'fundamentos' => 'Intento de apelar un fallo que ya fue favorable.',
            ])
            ->assertForbidden();
    }

    /**
     * Aislamiento entre clubes, RBAC y asignación dinámica vía Spatie (HU-083).
     */
    public function test_aislamiento_entre_clubes_rbac_y_permiso_dinamico_segunda_instancia(): void
    {
        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.store'), [
                'partido_id' => $this->partido->id,
                'motivo_impugnacion' => 'alineacion_indebida',
                'fundamentos' => 'Impugnación reservada del club local con comprobante adjunto.',
                'evidencia_pdf' => UploadedFile::fake()->create('ev.pdf', 50, 'application/pdf'),
                'comprobante_fianza' => UploadedFile::fake()->create('fz.pdf', 50, 'application/pdf'),
            ]);

        $recurso = RecursoInconformidad::query()->latest('id')->firstOrFail();

        // Otro club NO puede ver el detalle ni descargar la evidencia o fianza
        $this->actingAs($this->delegadoVisitante)
            ->get(route('disciplina.inconformidades.show', $recurso))
            ->assertForbidden();

        $this->actingAs($this->delegadoVisitante)
            ->get(route('disciplina.inconformidades.evidencia', $recurso))
            ->assertForbidden();

        $this->actingAs($this->delegadoVisitante)
            ->get(route('disciplina.inconformidades.fianza', $recurso))
            ->assertForbidden();

        // Roles sin permisos disciplinarios reciben 403
        $jugador = $this->crearUsuario('Jugador');
        $tesorero = $this->crearUsuario('Tesorero');
        $this->actingAs($jugador)->get(route('disciplina.inconformidades.index'))->assertForbidden();
        $this->actingAs($tesorero)->get(route('disciplina.inconformidades.index'))->assertForbidden();

        // Si el Admin asigna `disciplina.recursos.resolver` a Secretario (HU-083), adquiere acceso sin cambiar código
        $this->actingAs($this->tribunalUser)
            ->post(route('disciplina.inconformidades.resolver-primera', $recurso), [
                'estado' => RecursoInconformidad::ESTADO_RECHAZADO,
                'resolucion' => 'Fallo de primera instancia rechazando la impugnación.',
            ]);

        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.apelar', $recurso), [
                'fundamentos' => 'Recurso de apelación para validar permiso dinámico en segunda instancia.',
            ]);

        $segunda = RecursoInconformidad::query()->where('recurso_origen_id', $recurso->id)->firstOrFail();
        $secretario = $this->crearUsuario('Secretario');

        $this->actingAs($secretario)
            ->post(route('disciplina.inconformidades.resolver-segunda', $segunda), [
                'estado' => RecursoInconformidad::ESTADO_RECHAZADO,
                'resolucion' => 'Intento sin permiso asignado.',
            ])
            ->assertForbidden();

        $rolSecretario = Role::findByName('Secretario', 'web');
        $permisosNuevos = array_merge($rolSecretario->permissions()->pluck('name')->all(), ['disciplina.recursos.resolver']);
        app(PermisosRolService::class)->actualizar($rolSecretario, $permisosNuevos, 'Habilitar mesa directiva ampliada para apelaciones');

        $this->actingAs($secretario->fresh())
            ->post(route('disciplina.inconformidades.resolver-segunda', $segunda), [
                'estado' => RecursoInconformidad::ESTADO_ADMITIDO,
                'resolucion' => 'Resolución válida tras asignar permiso dinámico desde HU-083.',
            ])
            ->assertRedirect(route('disciplina.inconformidades.show', $segunda));
    }

    /**
     * Temporada cerrada bloquea registro y resoluciones (RF-01.4).
     */
    public function test_temporada_cerrada_impide_registrar_o_resolver_inconformidades(): void
    {
        $temporada = $this->partido->jornada->grupo->categoria->temporada;
        $temporada->update(['estado' => 'cerrada']);

        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.store'), [
                'partido_id' => $this->partido->id,
                'motivo_impugnacion' => 'resultado',
                'fundamentos' => 'Intento de inconformidad cuando la temporada ya cerró.',
                'evidencia_pdf' => UploadedFile::fake()->create('ev.pdf', 50, 'application/pdf'),
                'comprobante_fianza' => UploadedFile::fake()->create('fz.pdf', 50, 'application/pdf'),
            ])
            ->assertSessionHasErrors(['partido_id']);
    }

    /**
     * Valida rechazo de archivos no permitidos, inyección de arreglos y soporte al Administrador General.
     */
    public function test_rechaza_archivos_invalidos_y_arreglos_y_permite_admin_especificar_club(): void
    {
        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.store'), [
                'partido_id' => $this->partido->id,
                'motivo_impugnacion' => 'reporte_arbitral',
                'fundamentos' => ['arreglo_malicioso'],
                'evidencia_pdf' => UploadedFile::fake()->create('script.txt', 20, 'text/plain'),
                'comprobante_fianza' => UploadedFile::fake()->create('fianza.exe', 20, 'application/octet-stream'),
            ])
            ->assertSessionHasErrors(['fundamentos', 'evidencia_pdf', 'comprobante_fianza']);

        // Administrador General (sin club_id propio) puede presentar indicando club_apelante_id
        $this->actingAs($this->adminUser)
            ->post(route('disciplina.inconformidades.store'), [
                'club_apelante_id' => $this->clubVisitante->id,
                'partido_id' => $this->partido->id,
                'motivo_impugnacion' => 'reporte_arbitral',
                'fundamentos' => 'Registro administrativo de inconformidad a favor del club visitante.',
                'evidencia_pdf' => UploadedFile::fake()->create('evidencia.jpg', 50, 'image/jpeg'),
                'comprobante_fianza' => UploadedFile::fake()->create('fianza.pdf', 50, 'application/pdf'),
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('recursos_inconformidad', [
            'club_apelante_id' => $this->clubVisitante->id,
            'partido_id' => $this->partido->id,
            'instancia' => RecursoInconformidad::INSTANCIA_PRIMERA,
            'monto_fianza' => null,
        ]);
    }

    /**
     * Obligatorio 1: Permite impugnar dos sanciones distintas del mismo partido e impide duplicar la misma sanción.
     */
    public function test_permite_impugnar_dos_sanciones_distintas_del_mismo_partido(): void
    {
        $sancion1 = $this->crearSancionVigenteParaClub($this->partido->local);
        $sancion2 = $this->crearSancionVigenteParaClub($this->partido->local);

        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.store'), [
                'sancion_id' => $sancion1->id,
                'motivo_impugnacion' => 'sancion',
                'fundamentos' => 'Impugnación de la primera sanción impuesta al club en el encuentro.',
                'evidencia_pdf' => UploadedFile::fake()->create('ev_s1.pdf', 50, 'application/pdf'),
                'comprobante_fianza' => UploadedFile::fake()->create('fz_s1.pdf', 50, 'application/pdf'),
            ])
            ->assertRedirect();

        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.store'), [
                'sancion_id' => $sancion2->id,
                'motivo_impugnacion' => 'sancion',
                'fundamentos' => 'Impugnación de la segunda sanción impuesta a otro jugador en el mismo partido.',
                'evidencia_pdf' => UploadedFile::fake()->create('ev_s2.pdf', 50, 'application/pdf'),
                'comprobante_fianza' => UploadedFile::fake()->create('fz_s2.pdf', 50, 'application/pdf'),
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('recursos_inconformidad', 2);
        $this->assertDatabaseHas('recursos_inconformidad', ['sancion_id' => $sancion1->id]);
        $this->assertDatabaseHas('recursos_inconformidad', ['sancion_id' => $sancion2->id]);

        // Impugnar exactamente la misma sanción pendiente por segunda vez sí se bloquea
        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.store'), [
                'sancion_id' => $sancion1->id,
                'motivo_impugnacion' => 'sancion',
                'fundamentos' => 'Intento duplicado contra la misma sanción todavía pendiente.',
                'evidencia_pdf' => UploadedFile::fake()->create('ev_dup.pdf', 50, 'application/pdf'),
                'comprobante_fianza' => UploadedFile::fake()->create('fz_dup.pdf', 50, 'application/pdf'),
            ])
            ->assertSessionHasErrors(['motivo_impugnacion']);
    }

    /**
     * Obligatorios 2 y 4: Arreglos en formulario/filtros responden 200 sin HTTP 500, monto vacío queda null y monto <= 0 se rechaza.
     */
    public function test_arreglos_en_inputs_no_causan_error_500_y_valida_monto_y_reglas_abiertas(): void
    {
        $this->actingAs($this->delegadoLocal)
            ->from(route('disciplina.inconformidades.create'))
            ->followingRedirects()
            ->post(route('disciplina.inconformidades.store'), [
                'partido_id' => ['1'],
                'sancion_id' => ['2'],
                'club_apelante_id' => ['3'],
                'monto_fianza' => ['100'],
                'motivo_impugnacion' => ['reporte_arbitral'],
                'fundamentos' => ['arreglo'],
                'referencia_fianza' => ['ref'],
            ])
            ->assertOk()
            ->assertSee('Registrar Inconformidad ante la Comisión Disciplinaria');

        $this->actingAs($this->delegadoLocal)
            ->followingRedirects()
            ->get(route('disciplina.inconformidades.index').'?buscar[]=a&instancia[]=primera&estado[]=Pendiente')
            ->assertOk();

        // Monto 0 o negativo rechazado por regla gt:0
        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.store'), [
                'partido_id' => $this->partido->id,
                'motivo_impugnacion' => 'resultado',
                'fundamentos' => 'Intento con monto de fianza igual a cero para probar validación.',
                'evidencia_pdf' => UploadedFile::fake()->create('ev.pdf', 50, 'application/pdf'),
                'comprobante_fianza' => UploadedFile::fake()->create('fz.pdf', 50, 'application/pdf'),
                'monto_fianza' => '0',
            ])
            ->assertSessionHasErrors(['monto_fianza']);

        // Por omisión los plazos están abiertos (0): un partido de hace 10 días se admite
        $this->assertSame(0, (int) config('disciplina.plazo_presentacion_inconformidad_horas'));
        $this->assertSame(0, (int) config('disciplina.plazo_apelacion_segunda_instancia_horas'));

        $this->partido->forceFill([
            'fecha_partido' => now(RecursoInconformidad::ZONA_HORARIA)->subDays(10)->toDateString(),
            'hora_partido' => '11:00:00',
        ])->save();

        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.store'), [
                'partido_id' => $this->partido->id,
                'motivo_impugnacion' => 'resultado',
                'fundamentos' => 'Inconformidad sin monto capturado ni plazo cerrado por omisión.',
                'evidencia_pdf' => UploadedFile::fake()->create('ev_ok.pdf', 50, 'application/pdf'),
                'comprobante_fianza' => UploadedFile::fake()->create('fz_ok.pdf', 50, 'application/pdf'),
            ])
            ->assertRedirect();

        $creada = RecursoInconformidad::query()->latest('id')->firstOrFail();
        $this->assertNull($creada->monto_fianza);
    }

    /**
     * Obligatorio 3: Misma persona (incluso Administrador General o cuenta con ambos roles) NO puede resolver 1.ª y 2.ª instancia,
     * y se asienta el cargo de la instancia correspondiente.
     */
    public function test_impide_que_el_mismo_resolutor_resuelva_ambas_instancias_y_asienta_cargo_correcto(): void
    {
        // Caso A: Administrador General resuelve 1.ª instancia -> no puede resolver la apelación de 2.ª instancia (422)
        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.store'), [
                'partido_id' => $this->partido->id,
                'motivo_impugnacion' => 'reporte_arbitral',
                'fundamentos' => 'Impugnación para probar separación estricta entre instancias con Administrador General.',
                'evidencia_pdf' => UploadedFile::fake()->create('ev_a.pdf', 50, 'application/pdf'),
                'comprobante_fianza' => UploadedFile::fake()->create('fz_a.pdf', 50, 'application/pdf'),
            ])
            ->assertRedirect();

        $primeraA = RecursoInconformidad::query()->latest('id')->firstOrFail();

        $this->actingAs($this->adminUser)
            ->post(route('disciplina.inconformidades.resolver-primera', $primeraA), [
                'estado' => RecursoInconformidad::ESTADO_RECHAZADO,
                'resolucion' => 'Administrador resuelve primera instancia rechazando el recurso.',
            ])
            ->assertRedirect();

        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.apelar', $primeraA), [
                'fundamentos' => 'Apelación contra el fallo de primera instancia del Administrador General.',
            ])
            ->assertRedirect();

        $segundaA = RecursoInconformidad::query()->where('recurso_origen_id', $primeraA->id)->firstOrFail();

        $this->actingAs($this->adminUser)
            ->post(route('disciplina.inconformidades.resolver-segunda', $segundaA), [
                'estado' => RecursoInconformidad::ESTADO_ADMITIDO,
                'resolucion' => 'Intento del mismo Administrador resolviendo segunda instancia.',
            ])
            ->assertSessionHasErrors(['recurso']);

        $this->assertSame(RecursoInconformidad::ESTADO_PENDIENTE, $segundaA->fresh()->estado);

        // Caso B: Cuenta con roles Presidente + Tribunal de Penas resuelve 1.ª -> guarda cargo "Tribunal de Penas" y rechaza su propia 2.ª instancia
        $dualUser = User::query()->create([
            'name' => 'Dual Resolutor',
            'email' => str()->uuid().'@liga.test',
            'password' => Hash::make('Password123!'),
            'rol' => 'Consultor',
            'estatus' => 'activo',
        ]);
        $dualUser->assignRole(['Presidente', 'Tribunal de Penas']);

        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.store'), [
                'partido_id' => $this->partido->id,
                'motivo_impugnacion' => 'alineacion_indebida',
                'fundamentos' => 'Impugnación para validar cargo canónico y bloqueo con cuenta dual.',
                'evidencia_pdf' => UploadedFile::fake()->create('ev_b.pdf', 50, 'application/pdf'),
                'comprobante_fianza' => UploadedFile::fake()->create('fz_b.pdf', 50, 'application/pdf'),
            ])
            ->assertRedirect();

        $primeraB = RecursoInconformidad::query()->latest('id')->firstOrFail();

        $this->actingAs($dualUser)
            ->post(route('disciplina.inconformidades.resolver-primera', $primeraB), [
                'estado' => RecursoInconformidad::ESTADO_RECHAZADO,
                'resolucion' => 'Resolución en primera instancia emitida por cuenta con doble rol.',
            ])
            ->assertRedirect();

        $primeraB->refresh();
        $this->assertSame('Tribunal de Penas', $primeraB->resuelto_por_cargo);

        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.apelar', $primeraB), [
                'fundamentos' => 'Apelación para verificar que el mismo usuario con doble rol no resuelva segunda instancia.',
            ])
            ->assertRedirect();

        $segundaB = RecursoInconformidad::query()->where('recurso_origen_id', $primeraB->id)->firstOrFail();

        $this->actingAs($dualUser)
            ->post(route('disciplina.inconformidades.resolver-segunda', $segundaB), [
                'estado' => RecursoInconformidad::ESTADO_ADMITIDO,
                'resolucion' => 'Intento prohibido de resolver segunda instancia por quien firmó la primera.',
            ])
            ->assertSessionHasErrors(['recurso']);

        // Un Presidente distinto sí puede resolver la apelación y asienta "Presidente"
        $this->actingAs($this->presidenteUser)
            ->post(route('disciplina.inconformidades.resolver-segunda', $segundaB), [
                'estado' => RecursoInconformidad::ESTADO_ADMITIDO,
                'resolucion' => 'Otro integrante superior autorizado resuelve el recurso en segunda instancia.',
            ])
            ->assertRedirect();

        $this->assertSame('Presidente', $segundaB->fresh()->resuelto_por_cargo);
    }

    /**
     * Obligatorio 5 y Recomendados: mensajes `.uploaded` en español, bloqueo a partidos futuros/no celebrados,
     * triggers BD de historial, mutaciones de estado/sanción y 403 en POST para roles no autorizados.
     */
    public function test_mensajes_uploaded_partidos_futuros_triggers_mutaciones_y_403_en_post(): void
    {
        $storeMsgs = (new StoreInconformidadRequest())->messages();
        $apelMsgs = (new StoreApelacionSegundaInstanciaRequest())->messages();
        $this->assertStringContainsString('5 MB', $storeMsgs['evidencia_pdf.uploaded']);
        $this->assertStringContainsString('5 MB', $storeMsgs['comprobante_fianza.uploaded']);
        $this->assertStringContainsString('5 MB', $apelMsgs['evidencia_pdf.uploaded']);
        $this->assertStringNotContainsString('failed to upload', $storeMsgs['evidencia_pdf.uploaded']);

        // Partido futuro / programado se rechaza
        $partidoFuturo = Partido::query()->create([
            'jornada_id' => $this->partido->jornada_id,
            'equipo_local_id' => $this->partido->equipo_local_id,
            'equipo_visitante_id' => $this->partido->equipo_visitante_id,
            'cancha_id' => $this->partido->cancha_id,
            'arbitro_id' => $this->partido->arbitro_id,
            'fecha_partido' => now(RecursoInconformidad::ZONA_HORARIA)->addDays(5)->toDateString(),
            'hora_partido' => '16:00:00',
            'estado' => Partido::ESTADO_PROGRAMADO,
        ]);

        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.store'), [
                'partido_id' => $partidoFuturo->id,
                'motivo_impugnacion' => 'resultado',
                'fundamentos' => 'Intento de impugnar un partido futuro aún sin disputarse.',
                'evidencia_pdf' => UploadedFile::fake()->create('ev_fut.pdf', 50, 'application/pdf'),
                'comprobante_fianza' => UploadedFile::fake()->create('fz_fut.pdf', 50, 'application/pdf'),
            ])
            ->assertSessionHasErrors(['partido_id']);

        $sancion = $this->crearSancionVigenteParaClub($this->partido->local);

        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.store'), [
                'partido_id' => $this->partido->id,
                'sancion_id' => $sancion->id,
                'motivo_impugnacion' => 'sancion',
                'fundamentos' => 'Impugnación válida para verificar rechazo sin cancelar sanción, re-resolución, 403 y triggers.',
                'evidencia_pdf' => UploadedFile::fake()->create('ev_mut.pdf', 50, 'application/pdf'),
                'comprobante_fianza' => UploadedFile::fake()->create('fz_mut.pdf', 50, 'application/pdf'),
            ])
            ->assertRedirect();

        $recurso = RecursoInconformidad::query()->latest('id')->firstOrFail();

        // Roles sin permiso reciben 403 en POST
        $secretario = $this->crearUsuario('Secretario');
        $presidenteClub = $this->crearUsuario('Presidente del Club', $this->clubLocal->id);
        $jugador = $this->crearUsuario('Jugador');

        foreach ([$secretario, $presidenteClub, $jugador] as $usuarioSinPost) {
            $this->actingAs($usuarioSinPost)
                ->post(route('disciplina.inconformidades.store'), ['partido_id' => $this->partido->id])
                ->assertForbidden();

            $this->actingAs($usuarioSinPost)
                ->post(route('disciplina.inconformidades.resolver-primera', $recurso), [
                    'estado' => RecursoInconformidad::ESTADO_RECHAZADO,
                    'resolucion' => 'Intento no autorizado de resolución en primera instancia.',
                ])
                ->assertForbidden();
        }

        // Si se resuelve RECHAZADO aunque venga marcado anular_sancion_vinculada, la sanción sigue vigente
        $this->actingAs($this->tribunalUser)
            ->post(route('disciplina.inconformidades.resolver-primera', $recurso), [
                'estado' => RecursoInconformidad::ESTADO_RECHAZADO,
                'resolucion' => 'Se rechaza la inconformidad y la sanción permanece vigente.',
                'anular_sancion_vinculada' => '1',
            ])
            ->assertRedirect();

        $this->assertSame(Sancion::ESTADO_VIGENTE, $sancion->fresh()->estado);

        // No se puede resolver dos veces (422)
        $this->actingAs($this->tribunalUser)
            ->post(route('disciplina.inconformidades.resolver-primera', $recurso), [
                'estado' => RecursoInconformidad::ESTADO_ADMITIDO,
                'resolucion' => 'Intento de re-resolver inconformidad ya dictaminada.',
            ])
            ->assertSessionHasErrors(['estado']);

        // 403 en /apelar para Presidente del Club, Jugador y Delegado de otro club
        foreach ([$presidenteClub, $jugador, $this->delegadoVisitante] as $sinApelar) {
            $this->actingAs($sinApelar)
                ->post(route('disciplina.inconformidades.apelar', $recurso), [
                    'fundamentos' => 'Intento no autorizado de interponer apelación.',
                ])
                ->assertForbidden();
        }

        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.apelar', $recurso), [
                'fundamentos' => 'Apelación válida para verificar 403 en resolver-segunda y mensaje de ruta en resolver-primera.',
            ])
            ->assertRedirect();

        $segunda = RecursoInconformidad::query()->where('recurso_origen_id', $recurso->id)->firstOrFail();

        // Tribunal enviando a resolver-primera sobre una 2.ª instancia responde mensaje de primera instancia, no el de Presidente
        $respTribunal = $this->actingAs($this->tribunalUser)
            ->post(route('disciplina.inconformidades.resolver-primera', $segunda), [
                'estado' => RecursoInconformidad::ESTADO_RECHAZADO,
                'resolucion' => 'Intento de resolver segunda instancia por la ruta de primera.',
            ]);
        $respTribunal->assertForbidden();
        $this->assertStringContainsString('autoridad de primera instancia', (string) $respTribunal->exception?->getMessage());

        foreach ([$secretario, $presidenteClub, $jugador, $this->delegadoLocal] as $sinSegunda) {
            $this->actingAs($sinSegunda)
                ->post(route('disciplina.inconformidades.resolver-segunda', $segunda), [
                    'estado' => RecursoInconformidad::ESTADO_ADMITIDO,
                    'resolucion' => 'Intento no autorizado de resolver segunda instancia.',
                ])
                ->assertForbidden();
        }

        // Trigger SQL en BD impide UPDATE/DELETE directo sobre historial_recursos_inconformidad
        $histId = (int) HistorialRecursoInconformidad::query()->where('recurso_id', $recurso->id)->value('id');
        $this->expectExceptionNotThrown(function () use ($histId): void {
            DB::table('historial_recursos_inconformidad')->where('id', $histId)->update(['detalle' => 'Alteración directa']);
        }, QueryException::class);
        $this->expectExceptionNotThrown(function () use ($histId): void {
            DB::table('historial_recursos_inconformidad')->where('id', $histId)->delete();
        }, QueryException::class);
    }

    /**
     * Regresión de auditoría PR #122:
     * 1) Impugnar una sanción recién emitida procede aunque el partido ocurriera hace >48h.
     * 2) La revocación de sanción queda asentada explícitamente en el historial inmutable.
     * 3) El vencimiento del plazo de 2.ª instancia se refleja en la vista y bloquea la apelación.
     * 4) Una temporada cerrada vinculada directamente al grupo bloquea nuevas impugnaciones.
     */
    public function test_regresiones_plazo_sancion_temporada_grupo_vencimiento_y_efecto_en_historial(): void
    {
        // Partido disputado hace 5 días, pero sanción emitida y validada hoy
        $this->partido->forceFill([
            'fecha_partido' => now(RecursoInconformidad::ZONA_HORARIA)->subDays(5)->toDateString(),
            'hora_partido' => '10:00:00',
        ])->save();

        $sancionReciente = $this->crearSancionVigenteParaClub($this->partido->local);
        $sancionReciente->forceFill([
            'fecha_validacion' => now()->subHours(2),
            'publicada_en_boletin' => true,
        ])->save();

        config()->set('disciplina.plazo_presentacion_inconformidad_horas', 48);

        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.store'), [
                'sancion_id' => $sancionReciente->id,
                'motivo_impugnacion' => 'sancion',
                'fundamentos' => 'Se impugna la sanción recién emitida aportando evidencia documental en tiempo.',
                'evidencia_pdf' => UploadedFile::fake()->create('ev_sancion.pdf', 60, 'application/pdf'),
                'comprobante_fianza' => UploadedFile::fake()->create('fz_sancion.pdf', 60, 'application/pdf'),
            ])
            ->assertRedirect();

        $inconformidad = RecursoInconformidad::query()->latest('id')->firstOrFail();

        // Resolver primera instancia en contra y verificar UI + bloqueo cuando vence plazo de apelación
        $this->actingAs($this->tribunalUser)
            ->post(route('disciplina.inconformidades.resolver-primera', $inconformidad), [
                'estado' => RecursoInconformidad::ESTADO_RECHAZADO,
                'resolucion' => 'Se confirma la sanción impuesta al jugador en primera instancia.',
            ])
            ->assertRedirect();

        $inconformidad->refresh();
        $inconformidad->newQuery()->whereKey($inconformidad->id)->update([
            'resuelto_en' => now()->subHours(80),
        ]);

        config()->set('disciplina.plazo_apelacion_segunda_instancia_horas', 72);

        $this->actingAs($this->delegadoLocal)
            ->get(route('disciplina.inconformidades.show', $inconformidad))
            ->assertOk()
            ->assertSee('Plazo de Segunda Instancia Vencido');

        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.apelar', $inconformidad), [
                'fundamentos' => 'Intento extemporáneo de recurso de segunda instancia.',
            ])
            ->assertSessionHasErrors(['fundamentos']);

        // Segunda inconformidad admitida en primera instancia con cancelación explícita asentada en historial
        $inconformidad2 = RecursoInconformidad::query()->create([
            'folio' => 'INC-2026-9991',
            'sancion_id' => $sancionReciente->id,
            'partido_id' => $this->partido->id,
            'expediente_id' => $sancionReciente->expediente_id,
            'club_apelante_id' => $this->clubLocal->id,
            'instancia' => RecursoInconformidad::INSTANCIA_PRIMERA,
            'motivo_impugnacion' => 'sancion',
            'fundamentos' => 'Segunda impugnación para comprobar efecto en historial al cancelar sanción.',
            'estado' => RecursoInconformidad::ESTADO_PENDIENTE,
            'presentado_por_usuario_id' => $this->delegadoLocal->id,
            'presentado_en' => now(),
        ]);

        $this->actingAs($this->tribunalUser)
            ->post(route('disciplina.inconformidades.resolver-primera', $inconformidad2), [
                'estado' => RecursoInconformidad::ESTADO_ADMITIDO,
                'resolucion' => 'Procede la inconformidad y queda sin efecto la sanción impugnada.',
                'anular_sancion_vinculada' => '1',
            ])
            ->assertRedirect();

        $sancionReciente->refresh();
        $this->assertSame(Sancion::ESTADO_CANCELADA, $sancionReciente->estado);
        $this->assertFalse((bool) $sancionReciente->publicada_en_boletin);
        $entradaHistorial = HistorialRecursoInconformidad::query()
            ->where('recurso_id', $inconformidad2->id)
            ->where('tipo_evento', 'resolucion_primera_instancia')
            ->firstOrFail();
        $this->assertStringContainsString('[Efecto disciplinario] Sanción #'.$sancionReciente->id, $entradaHistorial->detalle);

        // Temporada directa en grupo cerrada bloquea nuevas impugnaciones aunque categoria sea nula o distinta
        $grupo = $this->partido->jornada->grupo;
        $temporadaDirecta = $grupo->temporada ?? $grupo->categoria->temporada;
        $temporadaDirecta->update(['estado' => 'cerrada']);
        $grupo->update(['temporada_id' => $temporadaDirecta->id]);

        $this->actingAs($this->delegadoLocal)
            ->post(route('disciplina.inconformidades.store'), [
                'sancion_id' => $sancionReciente->id,
                'motivo_impugnacion' => 'sancion',
                'fundamentos' => 'Intento de impugnar cuando la temporada directa del grupo cerró.',
                'evidencia_pdf' => UploadedFile::fake()->create('ev_cerrada.pdf', 50, 'application/pdf'),
                'comprobante_fianza' => UploadedFile::fake()->create('fz_cerrada.pdf', 50, 'application/pdf'),
            ])
            ->assertSessionHasErrors(['partido_id']);
    }

    /**
     * @param  class-string<\Throwable>  $exceptionClass
     */
    private function expectExceptionNotThrown(callable $fn, string $exceptionClass): void
    {
        try {
            $fn();
            $this->fail("Se esperaba excepción {$exceptionClass}, pero la operación concluyó.");
        } catch (\Throwable $e) {
            $this->assertInstanceOf($exceptionClass, $e);
        }
    }

    private function crearSancionVigenteParaClub(Equipo $equipo): Sancion
    {
        $articulo = CatalogoArticulo::firstOrCreate(
            ['codigo' => 'ART-INC-01'],
            ['descripcion' => 'Infracción de prueba para recurso', 'castigo_base_partidos' => 2, 'es_grave' => false]
        );

        $persona = Persona::factory()->create();

        $expediente = ExpedienteDisciplinario::create([
            'folio' => 'EXP-TEST-'.str()->random(6),
            'partido_id' => $this->partido->id,
            'articulo_id' => $articulo->id,
            'titulo' => 'Expediente de prueba',
            'estado' => ExpedienteDisciplinario::ESTADO_RESUELTO,
            'fecha_apertura' => now(),
            'generado_automaticamente' => false,
        ]);

        return Sancion::create([
            'expediente_id' => $expediente->id,
            'persona_id' => $persona->id,
            'equipo_id' => $equipo->id,
            'articulo_id' => $articulo->id,
            'tipo_sancion' => Sancion::TIPO_PARTIDOS,
            'descripcion_sancion' => 'Suspensión de 2 partidos de prueba',
            'partidos_suspendidos' => 2,
            'partidos_cumplidos' => 0,
            'estado' => Sancion::ESTADO_VIGENTE,
        ]);
    }

    private function crearUsuario(string $rol, ?int $clubId = null): User
    {
        $usuario = User::query()->create([
            'name' => $rol.' '.str()->random(4),
            'email' => str()->uuid().'@liga.test',
            'password' => Hash::make('Password123!'),
            'rol' => 'Consultor',
            'club_id' => $clubId,
            'estatus' => 'activo',
        ]);
        $usuario->assignRole($rol);

        return $usuario;
    }
}
