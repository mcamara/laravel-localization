// Opens a page the way a browser does: runs its scripts and evaluates JavaScript on it.
import { readFileSync } from 'node:fs';
import { runInThisContext } from 'node:vm';

const { html, url, module, code } = JSON.parse(readFileSync(0, 'utf8'));
const errors = [];

globalThis.window = globalThis;
globalThis.location = new URL(url);
console.error = (message) => errors.push(message);

const json = html.match(/<script id="ziggy-routes-json"[^>]*>(.*?)<\/script>/s);
globalThis.document = { getElementById: () => json && { textContent: json[1] } };

for (const [, script] of html.matchAll(/<script type="text\/javascript"[^>]*>(.*?)<\/script>/gs)) {
    runInThisContext(script);
}

// Vue and React apps usually import route() instead of using the global one.
if (module) {
    globalThis.route = (await import(module)).route;
}

const results = code.map((line) => {
    try {
        const result = runInThisContext(line);

        return result instanceof String ? String(result) : result ?? null;
    } catch (error) {
        return `Error: ${error.message}`;
    }
});

process.stdout.write(JSON.stringify({ results, errors }));
