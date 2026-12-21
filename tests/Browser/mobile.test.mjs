import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { test } from 'node:test';
import { chromium, devices, _android as android } from 'playwright-core';
import { application } from './application.mjs';

async function mobile(t, baseURL) {
    const serial = process.env.JF_ANDROID_EMULATOR;
    if (!serial) {
        const browser = await chromium.launch({ channel: 'chrome' });
        t.after(() => browser.close());
        return browser.newContext({
            ...devices['Pixel 5'],
            baseURL,
            locale: 'es-CL',
        });
    }
    // launchBrowser restarts Chrome. Restrict it to a dedicated emulator.
    assert.match(serial, /^emulator-\d+$/);
    const adb = (...args) =>
        execFileSync(process.env.ADB_PATH || 'adb', ['-s', serial, ...args], {
            encoding: 'utf8',
        });
    assert.equal(adb('shell', 'getprop', 'ro.kernel.qemu').trim(), '1');
    const port = 'tcp:' + new URL(baseURL).port;
    adb('reverse', '--no-rebind', port, port);
    t.after(() => adb('reverse', '--remove', port));
    const connected = await android.devices({ omitDriverInstall: true });
    const device = connected.find((d) => d.serial() === serial);
    let context;
    t.after(async () => {
        try {
            await context?.close();
        } finally {
            await Promise.all(connected.map((d) => d.close()));
        }
    });
    assert.ok(device, 'Emulador no disponible');
    context = await device.launchBrowser({ baseURL, hasTouch: true });
    return context;
}

await test(
    'touch workout: pause, offline set, resume after closing tab, history and calendar',
    { timeout: 150000 },
    async (t) => {
        const { baseURL, password } = await application(t);
        const context = await mobile(t, baseURL);
        const errors = [];
        const open = async () => {
            const p = await context.newPage();
            p.setDefaultTimeout(15000);
            p.on('pageerror', (e) => errors.push(e.message));
            p.on('response', (r) => {
                if (r.status() >= 500) errors.push(r.status() + ' ' + r.url());
            });
            return p;
        };
        const fits = async (p) =>
            assert.ok(
                await p.evaluate(
                    () =>
                        document.documentElement.scrollWidth <=
                        window.innerWidth + 1,
                ),
                p.url(),
            );
        const p = await open();
        const tap = (name) =>
            p.getByRole('button', { name, exact: true }).tap();
        await p.goto('/login');
        t.diagnostic(
            await p.evaluate(
                () =>
                    navigator.userAgent + ' ' + innerWidth + 'x' + innerHeight,
            ),
        );
        assert.ok(await p.evaluate(() => navigator.maxTouchPoints > 0));
        await p.locator('#email').fill('test@example.test');
        await p.locator('#password').fill(password);
        await p.locator('#password').blur();
        await p.waitForFunction(
            () =>
                !window.visualViewport ||
                window.visualViewport.height >= innerHeight - 2,
        );
        await p.locator('[data-test=login-button]').click();
        await p.waitForURL('**/dashboard*');
        await fits(p);
        await p.goto('/exercises');
        await p
            .getByRole('button', { name: /Press de banca/ })
            .first()
            .tap();
        await p.locator('dialog[open] input[autofocus]').press('Enter');
        await p.locator('dialog[open]').waitFor({ state: 'hidden' });
        await p.goto('/dashboard');
        await tap('Entrenamiento libre');
        await tap('Pausar');
        await tap('Continuar');
        await p.getByRole('button', { name: 'Pausar', exact: true }).waitFor();
        await tap('+ Añadir ejercicio');
        await p.locator('dialog select').first().selectOption({ index: 1 });
        await tap('Aplicar');
        const weight = p.getByLabel('Peso (kg)', { exact: true });
        await weight.waitFor();
        await fits(p);
        await context.setOffline(true);
        await p.waitForFunction(() => !navigator.onLine);
        await weight.tap();
        await weight.fill('42.5');
        await p.getByLabel('Repeticiones', { exact: true }).fill('8');
        await p.getByLabel('Repeticiones', { exact: true }).blur();
        await p.waitForFunction(
            () =>
                !window.visualViewport ||
                window.visualViewport.height >= innerHeight - 2,
        );
        await tap('Confirmar serie');
        await p.getByRole('button', { name: /Confirmada · Editar/ }).waitFor();
        await p.getByText(/Guardado local.*Pendientes: 1/).waitFor();
        const second = await open();
        await p.close();
        await context.setOffline(false);
        await second.goto('/dashboard');
        await second.getByRole('link', { name: /1 pendiente/ }).tap();
        await second
            .getByText(/Guardado en el servidor.*Pendientes: 0/)
            .waitFor();
        await second.reload();
        assert.equal(
            await second.getByLabel('Peso (kg)', { exact: true }).inputValue(),
            '42.5',
        );
        assert.equal(
            await second
                .getByLabel('Repeticiones', { exact: true })
                .inputValue(),
            '8',
        );
        await second
            .getByRole('button', { name: /Confirmada · Editar/ })
            .waitFor();
        second.once('dialog', (d) => d.accept());
        await second
            .getByRole('button', { name: 'Parcial', exact: true })
            .tap();
        await second.getByText('Revisar y corregir en Historial').waitFor();
        for (const path of ['/history', '/dashboard']) {
            await second.goto(path);
            await second.getByText('340 kg', { exact: true }).waitFor();
            await fits(second);
        }
        await second.goto('/calendar?date=2028-02-29');
        const dots = second.locator('[aria-pressed]');
        await dots.nth(60).tap();
        await second.waitForURL(
            (url) => url.searchParams.get('date') === '2028-03-01',
        );
        await fits(second);
        assert.deepEqual(errors, []);
    },
);
