<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

// Corrección del Sprint 8 (decisión de Daniel): guardar el perfil (PUT /user/profile-information) validaba el correo
// contra la tabla «users», que no existe; el modelo User guarda en «usuarios» y la ruta daba 500
class PerfilUsuarioTest extends TestCase
{
    use DatabaseTransactions;

    public function test_el_perfil_se_guarda_con_un_correo_nuevo(): void
    {
        $usuario = User::factory()->create(['name' => 'Nombre anterior', 'email' => 'anterior.perfil@liga.test']);

        $this->actingAs($usuario)
            ->from('/panel')
            ->put(route('user-profile-information.update'), ['name' => 'Nombre nuevo', 'email' => 'nuevo.perfil@liga.test'])
            ->assertRedirect('/panel')
            ->assertSessionHasNoErrors();

        $this->assertSame(['Nombre nuevo', 'nuevo.perfil@liga.test'], [$usuario->refresh()->name, $usuario->email]);
    }

    public function test_el_correo_de_otra_cuenta_da_error_en_espanol_sin_500(): void
    {
        User::factory()->create(['email' => 'ocupado.perfil@liga.test']);
        $usuario = User::factory()->create(['name' => 'Sin cambios', 'email' => 'propio.perfil@liga.test']);

        $this->actingAs($usuario)
            ->from('/panel')
            ->put(route('user-profile-information.update'), ['name' => 'Otro nombre', 'email' => 'ocupado.perfil@liga.test'])
            ->assertRedirect('/panel')
            ->assertSessionHasErrorsIn('updateProfileInformation', ['email' => 'Ese correo electrónico ya lo usa otra cuenta.']);

        $this->actingAs($usuario)
            ->putJson(route('user-profile-information.update'), ['name' => 'Otro nombre', 'email' => 'ocupado.perfil@liga.test'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'Ese correo electrónico ya lo usa otra cuenta.']);

        $this->assertSame(['Sin cambios', 'propio.perfil@liga.test'], [$usuario->refresh()->name, $usuario->email]);
    }

    public function test_el_mismo_correo_de_la_propia_cuenta_pasa(): void
    {
        $usuario = User::factory()->create(['name' => 'Nombre anterior', 'email' => 'mismo.perfil@liga.test']);

        $this->actingAs($usuario)
            ->from('/panel')
            ->put(route('user-profile-information.update'), ['name' => 'Solo cambia el nombre', 'email' => 'mismo.perfil@liga.test'])
            ->assertRedirect('/panel')
            ->assertSessionHasNoErrors();

        $this->assertSame('Solo cambia el nombre', $usuario->refresh()->name);
    }

    public function test_los_errores_del_perfil_salen_en_espanol(): void
    {
        $usuario = User::factory()->create();

        $this->actingAs($usuario)
            ->from('/panel')
            ->put(route('user-profile-information.update'), ['name' => '', 'email' => 'no-es-correo'])
            ->assertSessionHasErrorsIn('updateProfileInformation', [
                'name' => 'Escribe tu nombre.',
                'email' => 'Escribe un correo electrónico válido.',
            ]);

        $this->actingAs($usuario)
            ->from('/panel')
            ->put(route('user-profile-information.update'), ['name' => ['x'], 'email' => 'otro.perfil@liga.test'])
            ->assertSessionHasErrorsIn('updateProfileInformation', ['name' => 'El nombre debe ser texto.']);
    }
}
