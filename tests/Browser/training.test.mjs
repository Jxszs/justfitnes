import { test } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync, execSync, spawn } from 'node:child_process';
import { randomUUID, randomBytes } from 'node:crypto';
import { mkdtempSync, rmSync, writeFileSync, existsSync } from 'node:fs';
import { join } from 'node:path';
import { tmpdir } from 'node:os';
import { createServer } from 'node:net';
import { once } from 'node:events';
import { setTimeout as delay } from 'node:timers/promises';
import { chromium } from 'playwright-core';

async function freePort() {
    const socket = createServer();
    socket.listen(0, '127.0.0.1');
    await once(socket, 'listening');
    const { port } = socket.address();
    socket.close();
    await once(socket, 'close');
    return port;
}

async function application(t) {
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
await test(
    'offline training, concurrent edits, tab recovery, history and calendar',
    { timeout: 90000 },
    async (t) => {
        const { baseURL, password } = await application(t);
        const browser = await chromium.launch({
            channel: 'chrome',
            headless: true,
        });
        t.after(() => browser.close());
        const errors = [];
        const context = await browser.newContext({
            baseURL,
            viewport: { width: 390, height: 844 },
        });
        const open = async (device = context) => {
            const page = await device.newPage();
            page.setDefaultTimeout(10000);
            page.on('pageerror', (e) => errors.push(e.message));
            page.on('response', (r) => {
                if (r.status() >= 500) errors.push(r.status() + ' ' + r.url());
            });
            return page;
        };
        const page = await open();
        const button = (p, name) =>
            p.getByRole('button', { name, exact: true });
        const synced = async (p) =>
            p.getByText(/Guardado en el servidor.*Pendientes: 0/).waitFor();
        await page.goto('/login');
        await page.locator('#email').fill('test@example.test');
        await page.locator('#password').fill(password);
        await page.locator('[data-test=login-button]').click();
        await page.waitForURL('**/dashboard*');
        await page.goto('/exercises');
        await page
            .getByRole('button', { name: /Press de banca/ })
            .first()
            .click();
        await button(page, 'Guardar ejercicio').click();
        await page.locator('dialog[open]').waitFor({ state: 'hidden' });
        await page.goto('/settings/sports');
        await page
            .getByRole('checkbox', { name: /Mostrar segundos/ })
            .uncheck();
        await Promise.all([
            page.waitForResponse(
                (r) =>
                    r.request().method() === 'PUT' &&
                    r.url().includes('/settings/sports'),
            ),
            button(page, 'Guardar cambios').click(),
        ]);
        await page.goto('/dashboard');
        await button(page, 'Entrenamiento libre').click();
        await button(page, '+ Añadir ejercicio').click();
        await page.locator('dialog select').first().selectOption({ index: 1 });
        await button(page, 'Aplicar').click();
        const weight = page.getByLabel('Peso (kg)', { exact: true });
        await weight.waitFor();
        assert.match(
            await page
                .getByLabel('Duración en horas y minutos', { exact: true })
                .innerText(),
            /^\d{2,}:\d{2}$/,
        );
        const path = new URL(page.url()).pathname;
        const second = await browser.newContext({
            baseURL,
            storageState: { cookies: await context.cookies(), origins: [] },
        });
        const other = await open(second);
        await other.goto(path);
        await context.setOffline(true);
        await weight.fill('52.125');
        await page.getByLabel('Repeticiones', { exact: true }).fill('9');
        await button(page, 'Confirmar serie').click();
        await page.getByText(/Guardado local.*Pendientes: 1/).waitFor();
        await other.getByLabel('Notas de serie').fill('Remoto');
        await synced(other);
        await context.setOffline(false);
        await synced(page);
        await page.waitForFunction(
            () =>
                document.querySelector('[aria-label="Notas de serie"]')
                    ?.value === 'Remoto',
        );
        assert.equal(await weight.inputValue(), '52.125');
        await other.reload();
        await context.setOffline(true);
        for (const p of [page, other]) {
            await p
                .getByRole('button', { name: /Confirmada · Editar/ })
                .click();
            await p
                .getByLabel('Peso (kg)', { exact: true })
                .fill(p === page ? '61' : '58');
        }
        await synced(other);
        await context.setOffline(false);
        await page.getByRole('radio', { name: /Este dispositivo.*61/ }).check();
        await button(page, 'Aplicar y sincronizar').click();
        await synced(page);
        await page.reload();
        assert.equal(await weight.inputValue(), '61');
        assert.equal(
            await page.getByLabel('Notas de serie').inputValue(),
            'Remoto',
        );
        assert.equal(
            await page.getByLabel('Repeticiones', { exact: true }).inputValue(),
            '9',
        );
        await context.setOffline(true);
        await button(page, 'Confirmar serie').click();
        page.once('dialog', (d) => d.accept());
        await button(page, 'Parcial').click();
        await page.getByText(/Pendientes: 2/).waitFor();
        await page.close();
        await context.setOffline(false);
        const restored = await open();
        await restored.goto('/dashboard');
        await restored.getByRole('link', { name: /2 pendientes/ }).click();
        await restored.getByText('Revisar y corregir en Historial').waitFor();
        assert.equal(
            await restored.evaluate(
                () =>
                    Object.keys(localStorage).filter((k) =>
                        k.startsWith('justfit:workout:'),
                    ).length,
            ),
            0,
        );
        for (const url of ['/dashboard', '/history']) {
            await restored.goto(url);
            await restored.getByText('549 kg', { exact: true }).waitFor();
        }
        await restored.goto('/calendar?date=2028-02-29');
        const dots = restored.locator('[aria-pressed]');
        await dots.first().waitFor();
        assert.equal(await dots.count(), 366);
        assert.ok(
            await dots.evaluateAll((items) =>
                items.every(
                    (el, i) =>
                        Number(el.style.gridRowStart) ===
                        1 +
                            ((new Date(Date.UTC(2028, 0, 1 + i)).getUTCDay() +
                                6) %
                                7),
                ),
            ),
        );
        await dots.nth(60).click();
        await restored.waitForURL(
            (url) => url.searchParams.get('date') === '2028-03-01',
        );
        await dots.nth(59).click();
        await restored.waitForURL(
            (url) => url.searchParams.get('date') === '2028-02-29',
        );
        await restored
            .getByText(/martes, 29 de febrero de 2028/)
            .first()
            .waitFor();
        for (const width of [390, 1366]) {
            await restored.setViewportSize({ width, height: 844 });
            assert.ok(
                await restored.evaluate(
                    () => document.documentElement.scrollWidth <= innerWidth,
                ),
            );
        }
        for (const width of [320, 768, 1366]) {
            await restored.setViewportSize({ width, height: 844 });
            await restored.evaluate(
                (mode) => localStorage.setItem('appearance', mode),
                width === 768 ? 'light' : 'dark',
            );
            for (const route of [
                '/dashboard',
                '/progress',
                '/routines',
                '/exercises',
                '/history',
                '/calendar',
            ]) {
                await restored.goto(route);
                await restored.locator('main h1').first().waitFor();
                assert.ok(
                    await restored.evaluate(
                        () =>
                            document.documentElement.scrollWidth <= innerWidth,
                    ),
                    route + ' ' + width,
                );
                if (route === '/dashboard') {
                    assert.equal(
                        await restored
                            .locator('[aria-label="Esta semana"] a')
                            .count(),
                        7,
                    );
                    assert.ok(
                        await restored
                            .locator('img[src="/training.svg"]')
                            .evaluate(
                                (el) => el.complete && el.naturalWidth > 0,
                            ),
                    );
                }
                if (route === '/progress') {
                    await button(restored, 'Volumen (kg)').click();
                    await restored
                        .locator('[aria-live="polite"]')
                        .getByText('549', { exact: true })
                        .first()
                        .waitFor();
                }
            }
        }
        // Santiago is still in December when a UTC device reaches New Year.
        await restored.goto('/settings/sports');
        await restored.locator('#timezone').selectOption('America/Santiago');
        await button(restored, 'Guardar cambios').click();
        await restored.getByText('Guardado', { exact: true }).waitFor();
        const utc = await browser.newContext({
            baseURL,
            timezoneId: 'UTC',
            storageState: {
                cookies: await restored.context().cookies(),
                origins: [],
            },
        });
        const boundary = await open(utc);
        await boundary.clock.setFixedTime(new Date('2027-01-01T01:30:00Z'));
        await boundary.goto('/progress');
        await boundary
            .getByRole('button', { name: 'Seis meses anteriores' })
            .locator('..')
            .getByText('2026', { exact: true })
            .waitFor();
        await utc.close();
        assert.deepEqual(errors, []);
    },
);
