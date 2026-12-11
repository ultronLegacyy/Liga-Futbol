<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

// Componente x-portal.escudo del rediseño del portal: decorativo, estable y seguro con cualquier nombre
class PortalEscudoTest extends TestCase
{
    public function test_un_nombre_nulo_o_vacio_no_falla(): void
    {
        foreach ([null, '', '   '] as $nombre) {
            $svg = Blade::render('<x-portal.escudo :nombre="$n" />', ['n' => $nombre]);

            $this->assertStringContainsString('<svg', $svg);
            $this->assertStringContainsString('aria-hidden="true"', $svg);
        }
    }

    public function test_el_mismo_nombre_da_el_mismo_escudo_y_no_imprime_el_nombre(): void
    {
        $nombre = 'Club <script>alert(1)</script> Ixtlán';

        $primero = Blade::render('<x-portal.escudo :nombre="$n" :tamano="40" />', ['n' => $nombre]);
        $segundo = Blade::render('<x-portal.escudo :nombre="$n" :tamano="40" />', ['n' => $nombre]);

        $this->assertSame($primero, $segundo);
        $this->assertStringNotContainsString('script', $primero);
        $this->assertStringNotContainsString('Ixtlán', $primero);
        $this->assertStringContainsString('width="40" height="40"', $primero);
    }
}
