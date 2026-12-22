import { readFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';

const required = new Set(['/register', '/login', '/forgot-password']);

for (const dir of ['resources/js/routes', 'resources/js/actions']) {
    for (const path of readdirSync(dir, { recursive: true })) {
        if (!path.endsWith('.ts')) {
continue;
}

        const source = readFileSync(join(dir, path), 'utf8');

        for (const [, url] of source.matchAll(/\burl:\s*['"]([^'"]+)['"]/g)) {
            if (!/^\/(?!\/)/.test(url)) {
                throw new Error('Expected same-origin route in ' + path);
            }

            required.delete(url);
        }
    }
}

if (required.size) {
throw new Error('Missing routes: ' + [...required].join(', '));
}

console.log('Generated application URLs are relative to the current site.');
