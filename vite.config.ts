import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';
import { copyFileSync, mkdirSync } from 'node:fs';
import { fileURLToPath, URL } from 'node:url';

// MapLibre resolves its web worker at runtime from an unhashed URL next to its
// own module (`maplibre-gl-worker.mjs`), which the bundler cannot see, so the
// production build never emitted it and the map logged "Worker failed to load".
// Emit the shipped worker into the assets directory at the exact expected name.
function maplibreWorker(): { name: string; apply: 'build'; closeBundle: () => void } {
    return {
        name: 'maplibre-worker',
        apply: 'build',
        closeBundle() {
            const assets = fileURLToPath(new URL('./public/build/assets', import.meta.url));
            mkdirSync(assets, { recursive: true });
            copyFileSync(
                fileURLToPath(new URL('./node_modules/maplibre-gl/dist/maplibre-gl-worker.mjs', import.meta.url)),
                assets + '/maplibre-gl-worker.mjs',
            );
        },
    };
}

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: true,
        }),
        react(),
        tailwindcss(),
        maplibreWorker(),
    ],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
