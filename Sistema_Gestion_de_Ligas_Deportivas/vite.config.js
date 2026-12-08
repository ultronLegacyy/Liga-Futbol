import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        // Al correr `composer dev` abre el navegador en la programación (servidor de `php artisan serve`, no el de Vite)
        open: 'http://localhost:8000/programacion',
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
