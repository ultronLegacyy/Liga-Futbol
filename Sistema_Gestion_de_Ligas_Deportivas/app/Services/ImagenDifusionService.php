<?php

namespace App\Services;

use App\Models\Sancion;
use Carbon\CarbonImmutable;
use GdImage;
use RuntimeException;

/**
 * Imágenes de 1080 × 1350 px (formato vertical de redes sociales) para HU-068. Se dibujan con GD y las fuentes
 * DejaVu de resources/fonts, sin servicios externos ni navegador. Si el documento no cabe en una imagen se reparte
 * en varias («1 de 3»); una sección larga se continúa en la siguiente imagen repitiendo su encabezado.
 *
 * @phpstan-import-type Documento from DifusionService
 * @phpstan-import-type Seccion from DifusionService
 */
class ImagenDifusionService
{
    public const ANCHO = 1080;

    public const ALTO = 1350;

    private const MARGEN = 60;

    private const ALTO_ENCABEZADO = 300;

    private const ALTO_PIE = 96;

    private const ALTO_TITULO_SECCION = 66;

    private const ALTO_COLUMNAS = 44;

    private const ALTO_FILA = 58;

    // Filas de dos renglones (hora y estado) y de tres (local, visitante, y cancha con categoría)
    private const ALTO_FILA_DOBLE = 80;

    private const ALTO_FILA_TRIPLE = 108;

    // Tamaño mínimo al que se reduce un texto para que quepa completo antes de recortarlo
    private const TAMANO_MINIMO = 14;

    /** @var list<string> Textos dibujados en la última imagen (para comprobar que nada se recorta) */
    private array $textos = [];

    // Paleta «Azul eléctrico» del portal (HAB-S7)
    private const MARINO = [8, 42, 134];

    private const REAL = [22, 86, 230];

    private const CELESTE = [124, 198, 255];

    private const TINTA = [13, 18, 32];

    private const GRIS = [75, 85, 99];

    private const FONDO = [243, 245, 251];

    private const LINEA = [221, 227, 240];

    // Rojo oscuro para «Cancelado» o «Suspendido» (7:1 sobre blanco)
    private const ALERTA = [176, 22, 30];

    public static function disponible(): bool
    {
        return function_exists('imagettftext') && function_exists('imagepng');
    }

    /**
     * Reparte el documento en imágenes. Cada imagen es una lista de bloques: secciones con las filas que caben.
     *
     * @param  Documento  $documento
     * @return list<list<array{seccion: Seccion, filas: list<list<string>>, continua: bool}>>
     */
    public function paginas(array $documento): array
    {
        $disponible = self::ALTO - self::ALTO_ENCABEZADO - self::ALTO_PIE - 40;
        $paginas = [];
        $actual = [];
        $usado = 0;

        foreach ($documento['secciones'] as $seccion) {
            // La imagen puede tener su propio acomodo de columnas (más angosto que el PDF carta)
            $seccion = $seccion['imagen'] ?? $seccion;
            $filas = $seccion['filas'];
            $altoFila = $this->altoFila($seccion);
            $continua = false;

            while ($filas !== []) {
                $cabecera = self::ALTO_TITULO_SECCION + self::ALTO_COLUMNAS;
                // Sin espacio para la cabecera y al menos una fila: la sección empieza en la siguiente imagen
                if ($usado + $cabecera + $altoFila > $disponible && $actual !== []) {
                    $paginas[] = $actual;
                    $actual = [];
                    $usado = 0;
                }

                $caben = max(1, intdiv($disponible - $usado - $cabecera, $altoFila));
                $tomadas = array_slice($filas, 0, $caben);
                $filas = array_slice($filas, $caben);

                $actual[] = ['seccion' => $seccion, 'filas' => $tomadas, 'continua' => $continua];
                $usado += $cabecera + count($tomadas) * $altoFila + 18;
                $continua = true;
            }
        }

        if ($actual !== [] || $paginas === []) {
            $paginas[] = $actual;
        }

        return $paginas;
    }

    /**
     * PNG de la página $numero (desde 1).
     *
     * @param  Documento  $documento
     */
    public function png(array $documento, int $numero): string
    {
        if (! self::disponible()) {
            throw new RuntimeException('El servidor no tiene la extensión GD de PHP con FreeType; actívala en php.ini (extension=gd) para generar imágenes.');
        }

        $paginas = $this->paginas($documento);
        $bloques = $paginas[$numero - 1] ?? throw new RuntimeException('Esa imagen no existe.');

        $this->textos = [];
        $imagen = imagecreatetruecolor(self::ANCHO, self::ALTO);
        if ($imagen === false) {
            throw new RuntimeException('No se pudo crear la imagen.');
        }
        imagefill($imagen, 0, 0, $this->color($imagen, self::FONDO));

        $this->encabezado($imagen, $documento, $numero, count($paginas));

        $y = self::ALTO_ENCABEZADO + 30;
        if ($bloques === []) {
            $this->texto($imagen, $documento['vacio'], 'normal', 30, self::MARGEN, $y + 60, self::GRIS);
        }
        foreach ($bloques as $bloque) {
            $y = $this->seccion($imagen, $bloque['seccion'], $bloque['filas'], $bloque['continua'], $y) + 18;
        }

        $this->pie($imagen);

        ob_start();
        imagepng($imagen, null, 6);
        $png = (string) ob_get_clean();
        // Sin imagedestroy(): desde PHP 8 no hace nada y PHP 8.5 lo marca como obsoleto

        return $png;
    }

    /** @param  Documento  $documento */
    private function encabezado(GdImage $imagen, array $documento, int $numero, int $total): void
    {
        // Degradado marino → azul real, como la portada del portal
        for ($fila = 0; $fila < self::ALTO_ENCABEZADO; $fila++) {
            $t = $fila / self::ALTO_ENCABEZADO;
            $mezcla = array_map(fn (int $a, int $b): int => (int) round($a + ($b - $a) * $t), self::MARINO, self::REAL);
            imageline($imagen, 0, $fila, self::ANCHO, $fila, $this->color($imagen, $mezcla));
        }
        imagefilledrectangle($imagen, 0, self::ALTO_ENCABEZADO - 8, self::ANCHO, self::ALTO_ENCABEZADO, $this->color($imagen, self::CELESTE));

        $util = self::ANCHO - 2 * self::MARGEN;
        $this->texto($imagen, 'SGLD · LIGA MUNICIPAL DE FÚTBOL AMATEUR DE MORELIA', 'negrita', 18, self::MARGEN, 80, self::CELESTE, $util - ($total > 1 ? 150 : 0));
        // El título baja el tamaño hasta caber completo en una línea
        $titulo = mb_strtoupper($documento['titulo']);
        $tamano = 60;
        while ($tamano > 36 && $this->anchoTexto($titulo, 'display', $tamano) > $util) {
            $tamano -= 2;
        }
        $this->texto($imagen, $titulo, 'display', $tamano, self::MARGEN, 172, [255, 255, 255], $util);
        $subtamano = 24;
        while ($subtamano > 17 && $this->anchoTexto($documento['subtitulo'], 'normal', $subtamano) > $util) {
            $subtamano--;
        }
        $this->texto($imagen, $documento['subtitulo'], 'normal', $subtamano, self::MARGEN, 232, [255, 255, 255], $util);

        if ($total > 1) {
            $etiqueta = $numero.' de '.$total;
            $ancho = $this->anchoTexto($etiqueta, 'negrita', 20) + 32;
            $x = self::ANCHO - self::MARGEN - $ancho;
            imagefilledrectangle($imagen, $x, 52, $x + $ancho, 92, $this->color($imagen, self::CELESTE));
            $this->texto($imagen, $etiqueta, 'negrita', 20, $x + 16, 80, self::MARINO);
        }
    }

    /**
     * @param  Seccion  $seccion
     * @param  list<list<string>>  $filas
     */
    private function seccion(GdImage $imagen, array $seccion, array $filas, bool $continua, int $y): int
    {
        $ancho = self::ANCHO - 2 * self::MARGEN;
        $titulo = $seccion['titulo'].($continua ? ' (continúa)' : '');
        $this->texto($imagen, mb_strtoupper($titulo), 'display', 30, self::MARGEN, $y + 44, self::MARINO, $ancho);
        $y += self::ALTO_TITULO_SECCION;

        // Anchos de columna proporcionales a la suma de «ancho»
        $suma = array_sum(array_column($seccion['columnas'], 'ancho')) ?: 1;
        $xs = [];
        $x = self::MARGEN;
        foreach ($seccion['columnas'] as $columna) {
            $w = (int) round($ancho * $columna['ancho'] / $suma);
            $xs[] = [$x, $w, $columna['numero'] ?? false, $columna['negrita'] ?? false];
            $x += $w;
        }

        imagefilledrectangle($imagen, self::MARGEN, $y, self::MARGEN + $ancho, $y + self::ALTO_COLUMNAS, $this->color($imagen, self::MARINO));
        foreach ($seccion['columnas'] as $i => $columna) {
            $this->celda($imagen, mb_strtoupper($columna['titulo']), 'negrita', 17, $xs[$i], $y + 29, [255, 255, 255]);
        }
        $y += self::ALTO_COLUMNAS;

        $altoFila = $this->altoFila($seccion);
        foreach ($filas as $indice => $fila) {
            $fondo = $indice % 2 === 0 ? [255, 255, 255] : [248, 250, 255];
            imagefilledrectangle($imagen, self::MARGEN, $y, self::MARGEN + $ancho, $y + $altoFila, $this->color($imagen, $fondo));
            imageline($imagen, self::MARGEN, $y + $altoFila, self::MARGEN + $ancho, $y + $altoFila, $this->color($imagen, self::LINEA));
            foreach ($fila as $i => $valor) {
                if (! isset($xs[$i])) {
                    continue;
                }
                // La columna principal (equipo, partido o sancionado) va en negritas
                $estilo = $xs[$i][3] ? 'negrita' : 'normal';
                // Renglones de la celda: con tres, los dos primeros son principales (local y visitante) y el tercero va
                // chico y gris (cancha y categoría); con dos, el segundo es el secundario (estado bajo la hora)
                $renglones = explode("\n", $valor);
                $principales = count($renglones) >= 3 ? 2 : 1;
                foreach ($renglones as $r => $renglon) {
                    if ($renglon === '') {
                        continue;
                    }
                    $base = $y + match (count($renglones)) {
                        1 => 38,
                        2 => [34, 63][$r],
                        default => [34, 62, 92][$r] ?? 92,
                    };
                    if ($r < $principales) {
                        $this->celda($imagen, $renglon, $estilo, 22, $xs[$i], $base, self::TINTA);
                    } else {
                        $alerta = $this->esEstado($renglon);
                        $this->celda($imagen, $renglon, $alerta ? 'negrita' : 'normal', 17, $xs[$i], $base, $alerta ? self::ALERTA : self::GRIS);
                    }
                }
            }
            $y += $altoFila;
        }

        return $y;
    }

    /** @param  Seccion  $seccion */
    private function altoFila(array $seccion): int
    {
        $renglones = 1;
        foreach ($seccion['filas'] as $fila) {
            foreach ($fila as $valor) {
                $renglones = max($renglones, substr_count($valor, "\n") + 1);
            }
        }

        return match (true) {
            $renglones >= 3 => self::ALTO_FILA_TRIPLE,
            $renglones === 2 => self::ALTO_FILA_DOBLE,
            default => self::ALTO_FILA,
        };
    }

    /**
     * Textos que se dibujaron en la última imagen generada, tal como quedaron (con «…» si alguno se recortó).
     *
     * @return list<string>
     */
    public function textosDibujados(): array
    {
        return $this->textos;
    }

    private function esEstado(string $texto): bool
    {
        return in_array($texto, ['Cancelado', 'Suspendido', 'Reprogramado'], true);
    }

    private function pie(GdImage $imagen): void
    {
        $y = self::ALTO - self::ALTO_PIE;
        imagefilledrectangle($imagen, 0, $y, self::ANCHO, self::ALTO, $this->color($imagen, self::MARINO));
        $this->texto($imagen, 'Información oficial de la Liga · consulta el portal público del SGLD', 'normal', 19, self::MARGEN, $y + 44, [255, 255, 255]);
        $this->texto($imagen, 'Generado el '.CarbonImmutable::now(Sancion::ZONA_HORARIA)->format('d/m/Y H:i').' h (hora de México)', 'normal', 16, self::MARGEN, $y + 74, self::CELESTE);
    }

    /** @param  array{0: int, 1: int, 2: bool, 3: bool}  $columna */
    private function celda(GdImage $imagen, string $texto, string $estilo, int $tamano, array $columna, int $base, array $rgb): void
    {
        [$x, $ancho, $numero] = $columna;
        // Primero se reduce la letra hasta que el texto quepa completo; solo si ni así cabe, se recorta con «…»
        while ($tamano > self::TAMANO_MINIMO && $this->anchoTexto($texto, $estilo, $tamano) > $ancho - 24) {
            $tamano--;
        }
        $texto = $this->recortar($texto, $estilo, $tamano, $ancho - 24);
        $x = $numero ? $x + $ancho - 12 - $this->anchoTexto($texto, $estilo, $tamano) : $x + 12;
        $this->texto($imagen, $texto, $estilo, $tamano, $x, $base, $rgb);
    }

    /** @param  array{0: int, 1: int, 2: int}|list<int>  $rgb */
    private function texto(GdImage $imagen, string $texto, string $estilo, int $tamano, int $x, int $base, array $rgb, ?int $maximo = null): void
    {
        if ($maximo !== null) {
            $texto = $this->recortar($texto, $estilo, $tamano, $maximo);
        }
        imagettftext($imagen, $tamano, 0, $x, $base, $this->color($imagen, $rgb), $this->fuente($estilo), $texto);
        $this->textos[] = $texto;
    }

    // Recorta con «…» para que el texto quepa en el ancho dado
    private function recortar(string $texto, string $estilo, int $tamano, int $ancho): string
    {
        if ($this->anchoTexto($texto, $estilo, $tamano) <= $ancho) {
            return $texto;
        }
        while (mb_strlen($texto) > 1 && $this->anchoTexto($texto.'…', $estilo, $tamano) > $ancho) {
            $texto = mb_substr($texto, 0, -1);
        }

        return rtrim($texto).'…';
    }

    private function anchoTexto(string $texto, string $estilo, int $tamano): int
    {
        $caja = imagettfbbox($tamano, 0, $this->fuente($estilo), $texto);

        return $caja === false ? 0 : abs($caja[2] - $caja[0]);
    }

    private function fuente(string $estilo): string
    {
        return resource_path('fonts/'.match ($estilo) {
            'negrita' => 'DejaVuSans-Bold.ttf',
            'display' => 'DejaVuSansCondensed-BoldOblique.ttf',
            default => 'DejaVuSans.ttf',
        });
    }

    /** @param  array{0: int, 1: int, 2: int}|list<int>  $rgb */
    private function color(GdImage $imagen, array $rgb): int
    {
        return (int) imagecolorallocate($imagen, $rgb[0], $rgb[1], $rgb[2]);
    }
}
