import assert from 'node:assert/strict';
import { execFileSync, execSync, spawn } from 'node:child_process';
import { randomUUID, randomBytes } from 'node:crypto';
import { mkdtempSync, rmSync, writeFileSync, existsSync } from 'node:fs';
import { join } from 'node:path';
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

export async function application(t) {
    assert.ok(
        existsSync('public/build/manifest.json'),
        'Ejecuta npm run build antes de probar',
    );
    const php = execSync('php -r "echo PHP_BINARY;"', {
        encoding: 'utf8',
    }).trim();
    const dir = mkdtempSync(join(tmpdir(), 'justfit-browser-'));
    t.after(() => rmSync(dir, { recursive: true, force: true, maxRetries: 3 }));
    const host = '127.0.0.1:' + (await freePort());
    const password = randomUUID();
    const env = {
        ...process.env,
        APP_ENV: 'browser',
        APP_URL: 'http://' + host,
        APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
        APP_CONFIG_CACHE: join(dir, 'config.php'),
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
    for (let i = 0; i < 60; i++) {
        if (server.exitCode !== null)
            throw Error('Servidor de prueba detenido');
        const response = await fetch(env.APP_URL + '/login', {
            signal: AbortSignal.timeout(3000),
        }).catch(() => null);
        if (response?.ok) return { baseURL: env.APP_URL, password };
        await delay(100);
    }
    throw Error('No se pudo iniciar Laravel en el puerto temporal');
}
