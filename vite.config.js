import { rmSync, writeFileSync } from 'node:fs';
import { defineConfig } from 'vite';

const port = 5173;

/**
 * Connects the PHP app to the dev server. While `npm run dev` is running, its
 * address is in public/hot, which vite_tags() (app/Helpers/app_helper.php)
 * looks for, and saving a view reloads the page.
 */
function codeigniter() {
    const hotFile = 'public/hot';

    return {
        name: 'codeigniter',
        apply: 'serve',
        configureServer(server) {
            server.httpServer?.once('listening', () => writeFileSync(hotFile, `http://localhost:${port}`));
            process.on('exit', () => rmSync(hotFile, { force: true }));
            ['SIGINT', 'SIGTERM', 'SIGHUP'].forEach((signal) => process.on(signal, () => process.exit()));

            server.watcher.add('app/Views');
            server.watcher.on('change', (file) => {
                if (file.endsWith('.php')) server.ws.send({ type: 'full-reload' });
            });
        },
    };
}

export default defineConfig({
    // Relative asset URLs, so the app also works in a subfolder.
    base: './',
    publicDir: false,
    plugins: [codeigniter()],
    server: { port, strictPort: true, origin: `http://localhost:${port}` },
    build: {
        outDir: 'public/build',
        manifest: 'manifest.json',
        rolldownOptions: { input: 'resources/js/app.js' },
    },
});
