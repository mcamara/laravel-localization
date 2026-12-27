// Runs JavaScript with the TypeScript files of `wayfinder:generate`, the way Vite would import them.
import { existsSync, readFileSync } from 'node:fs';
import { registerHooks } from 'node:module';
import { fileURLToPath, pathToFileURL } from 'node:url';

const { path, lang, code } = JSON.parse(readFileSync(0, 'utf8'));

registerHooks({
    resolve(specifier, context, next) {
        if (specifier.startsWith('.')) {
            const file = fileURLToPath(new URL(specifier, context.parentURL));
            specifier = pathToFileURL([`${file}.ts`, `${file}/index.ts`].find(existsSync)).href;
        }

        return next(specifier, context);
    },
});

const page = (globalThis.document = { documentElement: { lang } }).documentElement;
const { localized, setLocale } = await import(pathToFileURL(`${path}/wayfinder/localized.ts`).href);
const routes = async (name) => (await import(pathToFileURL(`${path}/routes/${name}/index.ts`).href)).default;
const AsyncFunction = (async () => {}).constructor;
const results = [];

for (const line of code) {
    try {
        results.push((await new AsyncFunction('localized', 'setLocale', 'routes', 'page', `return ${line}`)(localized, setLocale, routes, page)) ?? null);
    } catch (error) {
        results.push(`Error: ${error.message}`);
    }
}

process.stdout.write(JSON.stringify(results));
