import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

// Only the Filament panel theme is compiled (fonts bundled locally: the CSP
// allows font-src 'self' only). Built in a throwaway Node container, never on
// the servers: see docs/interface.md.
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/filament/app/theme.css'],
            refresh: false,
        }),
        tailwindcss(),
    ],
});
