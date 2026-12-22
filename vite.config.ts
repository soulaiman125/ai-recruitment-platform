import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { readFileSync } from 'node:fs';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [
        {
            name: 'coach-local-ocr',
            apply: 'build',
            generateBundle() {
                for (const [name, path] of Object.entries({
                    'worker.min.js': 'tesseract.js/dist/worker.min.js',
                    'core.wasm.js':
                        'tesseract.js-core/tesseract-core-lstm.wasm.js',
                    'eng.traineddata.gz':
                        '@tesseract.js-data/eng/4.0.0_best_int/eng.traineddata.gz',
                })) {
                    this.emitFile({
                        type: 'asset',
                        fileName: 'ocr/' + name,
                        source: readFileSync('node_modules/' + path),
                    });
                }
            },
        },
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        inertia(),
        react({
            babel: {
                plugins: ['babel-plugin-react-compiler'],
            },
        }),
        tailwindcss(),
        wayfinder({
            formVariants: true,
        }),
    ],
});
