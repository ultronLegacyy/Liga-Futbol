<?php

namespace App\Providers;

use App\Models\Arbitro;
use App\Models\Asamblea;
use App\Models\AudienciaDisciplinaria;
use App\Models\BloqueoCancha;
use App\Models\Cancha;
use App\Models\CargoFinanciero;
use App\Models\CedulaArbitral;
use App\Models\Categoria;
use App\Models\Club;
use App\Models\DirectivoClub;
use App\Models\Equipo;
use App\Models\ExpedienteDisciplinario;
use App\Models\Grupo;
use App\Models\Jornada;
use App\Models\Jugador;
use App\Models\Pago;
use App\Models\Partido;
use App\Models\Persona;
use App\Models\RecursoInconformidad;
use App\Models\Sancion;
use App\Models\TarjetonDigital;
use App\Models\Temporada;
use App\Models\User;
use App\Observers\ClubObserver;
use App\Observers\DirectivoClubObserver;
use App\Observers\EquipoObserver;
use App\Policies\ArbitroPolicy;
use App\Policies\AsambleaPolicy;
use App\Policies\AudienciaDisciplinariaPolicy;
use App\Policies\BloqueoCanchaPolicy;
use App\Policies\CanchaPolicy;
use App\Policies\CargoFinancieroPolicy;
use App\Policies\CedulaArbitralPolicy;
use App\Policies\CategoriaPolicy;
use App\Policies\ClubPolicy;
use App\Policies\EquipoPolicy;
use App\Policies\ExpedienteDisciplinarioPolicy;
use App\Policies\GrupoPolicy;
use App\Policies\JornadaPolicy;
use App\Policies\JugadorPolicy;
use App\Policies\PagoPolicy;
use App\Policies\PartidoPolicy;
use App\Policies\PersonaPolicy;
use App\Policies\RecursoInconformidadPolicy;
use App\Policies\SancionPolicy;
use App\Policies\TarjetonDigitalPolicy;
use App\Policies\TemporadaPolicy;
use App\Policies\UserPolicy;
use App\Services\AuditService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Una instancia por petición: el motivo de la auditoría no se comparte entre peticiones
        $this->app->scoped(AuditService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Detrás del túnel, sin esto se generan enlaces http:// y el CSS y los formularios fallan por contenido mixto.
        // Va aquí y no en bootstrap/app.php porque allí todavía no se carga el .env (TRUSTED_PROXIES, RNF-42)
        TrustProxies::at(config('app.proxies_confianza'));

        // Registro explicito de politicas de autorizacion para el dominio del sistema
        Gate::policy(Temporada::class, TemporadaPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Club::class, ClubPolicy::class);
        Gate::policy(Equipo::class, EquipoPolicy::class);
        Gate::policy(Cancha::class, CanchaPolicy::class);
        Gate::policy(BloqueoCancha::class, BloqueoCanchaPolicy::class);
        Gate::policy(Categoria::class, CategoriaPolicy::class);
        Gate::policy(Grupo::class, GrupoPolicy::class);
        Gate::policy(Jornada::class, JornadaPolicy::class);
        Gate::policy(Persona::class, PersonaPolicy::class);
        Gate::policy(Arbitro::class, ArbitroPolicy::class);
        Gate::policy(TarjetonDigital::class, TarjetonDigitalPolicy::class);
        Gate::policy(Jugador::class, JugadorPolicy::class);
        Gate::policy(Partido::class, PartidoPolicy::class);
        Gate::policy(CedulaArbitral::class, CedulaArbitralPolicy::class);
        Gate::policy(CargoFinanciero::class, CargoFinancieroPolicy::class);
        Gate::policy(Pago::class, PagoPolicy::class);
        Gate::policy(Asamblea::class, AsambleaPolicy::class);
        Gate::policy(ExpedienteDisciplinario::class, ExpedienteDisciplinarioPolicy::class);
        Gate::policy(AudienciaDisciplinaria::class, AudienciaDisciplinariaPolicy::class);
        Gate::policy(Sancion::class, SancionPolicy::class);
        Gate::policy(RecursoInconformidad::class, RecursoInconformidadPolicy::class);

        RateLimiter::for('jugador-vinculacion', fn (Request $request): Limit => Limit::perMinute(5)
            ->by(($request->user()?->getAuthIdentifier() ?? 'anonimo').'|'.$request->ip())
            ->response(fn (Request $request, array $headers) => response()->json([
                'mensaje' => 'Si los datos corresponden a un registro elegible, la cuenta quedará vinculada.',
            ], 200, $headers)));

        Club::observe(ClubObserver::class);
        DirectivoClub::observe(DirectivoClubObserver::class);
        Equipo::observe(EquipoObserver::class);
    }
}
