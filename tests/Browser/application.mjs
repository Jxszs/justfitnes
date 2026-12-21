import assert from 'node:assert/strict';
import { execFileSync, execSync, spawn } from 'node:child_process';
import { randomUUID, randomBytes } from 'node:crypto';
import {
    mkdirSync,
    mkdtempSync,
    rmSync,
    writeFileSync,
    existsSync,
} from 'node:fs';
import { join, relative } from 'node:path';
import { tmpdir } from 'node:os';
import { createServer } from 'node:net';
import { once } from 'node:events';
import { setTimeout as delay } from 'node:timers/promises';

async function freePort() {
    const socket = createServer();
    socket.listen(0, '127.0.0.1');
    await once(socket, 'listening');
    const { port } = socket.address();
    socket.close();
    await once(socket, 'close');
    return port;
}

export async function application(t, { production = false } = {}) {
    assert.ok(
        existsSync('public/build/manifest.json'),
        'Ejecuta npm run build antes de probar',
    );
    const php = execSync('php -r "echo PHP_BINARY;"', {
        encoding: 'utf8',
    }).trim();
    const dir = mkdtempSync(join(tmpdir(), 'justfit-browser-'));
    t.after(() => rmSync(dir, { recursive: true, force: true, maxRetries: 3 }));
    mkdirSync(join(dir, 'views'));
    const host = '127.0.0.1:' + (await freePort());
    const password = randomUUID();
    // Laravel resolves cache paths relative to the project unless they start with a slash.
    const cachePath = (name) =>
        process.platform === 'win32'
            ? relative(process.cwd(), join(dir, name))
            : join(dir, name);
    const env = {
        ...process.env,
        APP_ENV: production ? 'production' : 'browser',
        APP_DEBUG: 'false',
        APP_URL: 'http://' + host,
        APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
        APP_CONFIG_CACHE: cachePath('config.php'),
        DB_CONNECTION: 'sqlite',
        DB_DATABASE: join(dir, 'test.sqlite'),
        DB_URL: '',
        SESSION_DRIVER: 'cookie',
        SESSION_DOMAIN: 'null',
        SESSION_SECURE_COOKIE: 'false',
        CACHE_STORE: 'array',
        MAIL_MAILER: 'array',
        QUEUE_CONNECTION: 'sync',
        LOG_CHANNEL: 'stderr',
        ...(production
            ? {
                  JUSTFIT_RELEASE_TEST: '1',
                  APP_URL: 'https://justfit.example.test',
                  INERTIA_SSR_ENABLED: 'false',
                  MAIL_HOST: 'smtp.example.test',
                  APP_ROUTES_CACHE: cachePath('routes.php'),
                  VIEW_COMPILED_PATH: join(dir, 'views'),
                  SESSION_DRIVER: 'database',
                  SESSION_COOKIE: 'justfit-release-session',
                  SESSION_SECURE_COOKIE: 'true',
                  SESSION_HTTP_ONLY: 'true',
                  SESSION_SAME_SITE: 'lax',
                  MAIL_MAILER: 'smtp',
                  MAIL_FROM_ADDRESS: 'justfit@example.test',
              }
            : {}),
    };
    writeFileSync(env.DB_DATABASE, '');
    execFileSync(php, ['artisan', 'migrate', '--force', '--no-interaction'], {
        env,
    });
    execFileSync(
        php,
        [
            '-r',
            String.raw`
 require 'vendor/autoload.php';
 $app=require 'bootstrap/app.php';
 $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
 App\Models\User::factory()->create(['email'=>'test@example.test','password'=>stream_get_contents(STDIN)]);
 `,
        ],
        { env, input: password },
    );
    const server = spawn(
        php,
        ['-S', host, '-t', 'public', 'tests/Browser/router.php'],
        { env, windowsHide: true, stdio: 'ignore' },
    );
    const stopped = once(server, 'exit');
    t.after(async () => {
        server.kill();
        await stopped;
    });
    const baseURL = 'http://' + host;
    for (let i = 0; i < 60; i++) {
        if (server.exitCode !== null)
            throw Error('Servidor de prueba detenido');
        const response = await fetch(baseURL + '/login', {
            signal: AbortSignal.timeout(3000),
        }).catch(() => null);
        if (response?.ok) return { baseURL, password, env, php, dir };
        await delay(100);
    }
    throw Error('No se pudo iniciar Laravel en el puerto temporal');
}
