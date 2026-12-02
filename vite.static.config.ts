/**
 * Static build of the public reader for GitHub Pages (npm run build:static).
 * The Laravel/Inertia build in vite.config.ts is unaffected.
 *
 * Data comes from static-reader/public/data, written by
 * `php artisan reader:export-static`.
 */
import { fileURLToPath } from 'node:url';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vite-plus';

const path = (relative: string) =>
    fileURLToPath(new URL(relative, import.meta.url));

export default defineConfig({
    root: path('./static-reader'),
    base: process.env.STATIC_READER_BASE ?? '/covenant-interlinear/',
    envDir: path('./static-reader'),
    define: {
        'import.meta.env.VITE_STATIC_READER': JSON.stringify('true'),
        'import.meta.env.VITE_APP_NAME': JSON.stringify(
            'Covenant of Christ Interlinear',
        ),
    },
    resolve: {
        alias: [
            {
                find: /^@inertiajs\/vue3$/,
                replacement: path('./resources/js/static/inertia.ts'),
            },
            { find: /^@\//, replacement: `${path('./resources/js')}/` },
        ],
    },
    plugins: [
        tailwindcss(),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
    ],
    build: {
        outDir: path('./dist-static'),
        emptyOutDir: true,
    },
    server: {
        fs: { allow: [path('.')] },
    },
});
