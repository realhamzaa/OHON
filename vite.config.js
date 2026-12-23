import { existsSync } from 'node:fs';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        {
            name: 'ohon-optional-fonts',
            enforce: 'pre',
            transform(source, id) {
                if (!id.endsWith('/resources/css/app.css')) return;
                // Licensed fonts are installed locally. Public builds use the system stack.
                return source.replace(/@font-face\s*\{[^}]*\}/g, (rule) => {
                    const file = rule.match(/\.\.\/fonts\/([\w.-]+\.ttf)/)?.[1];
                    return file && !existsSync(new URL('./resources/fonts/' + file, import.meta.url)) ? '' : rule;
                });
            },
        },
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
