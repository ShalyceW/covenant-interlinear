/**
 * After `vp build --config vite.static.config.ts`, give every reader route its
 * own index.html so GitHub Pages serves deep links (and refreshes) with a 200
 * status. Unknown paths fall back to 404.html, which boots the same app.
 */
import {
    copyFileSync,
    existsSync,
    mkdirSync,
    readFileSync,
    writeFileSync,
} from 'node:fs';
import { dirname, join } from 'node:path';

const dist = new URL('../dist-static/', import.meta.url).pathname;
const index = join(dist, 'index.html');
const manifestPath = join(dist, 'data', 'manifest.json');

if (!existsSync(manifestPath)) {
    console.error(
        'dist-static/data/manifest.json is missing. Run `php artisan reader:export-static` first.',
    );
    process.exit(1);
}

const manifest = JSON.parse(readFileSync(manifestPath, 'utf8'));
const routes = ['concordance', 'read'];
for (const book of manifest.books) {
    for (const chapter of book.chapters) {
        routes.push(
            `library/${book.slug}/${chapter.number}`,
            `library/${book.slug}/${chapter.number}/print`,
        );
    }
}

for (const route of routes) {
    const target = join(dist, route, 'index.html');
    mkdirSync(dirname(target), { recursive: true });
    copyFileSync(index, target);
}
copyFileSync(index, join(dist, '404.html'));
writeFileSync(join(dist, '.nojekyll'), '');

console.log(
    `Static reader: ${routes.length} route pages written (data version ${manifest.version}).`,
);
