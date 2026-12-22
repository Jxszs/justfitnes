import { test } from 'node:test';
import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';
import { application } from './application.mjs';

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
        await button(page, 'Diccionario anatómico').click();
        const dictionary = page.getByRole('dialog', {
            name: 'Diccionario anatómico',
        });
        await dictionary.getByRole('searchbox').fill('pecho superior');
        await dictionary
            .getByText('Superior (clavicular)', { exact: true })
            .waitFor();
        await button(page, 'Cerrar diccionario').click();
        await page
            .getByRole('button', { name: /Press de banca/ })
            .first()
            .click();
        await button(page, 'Guardar ejercicio').click();
        await page.locator('dialog[open]').waitFor({ state: 'hidden' });
        const press = page
            .locator('article')
            .getByRole('button', { name: /Press de banca/ });
        await press.click();
        const muscleMap = page.getByRole('figure', {
            name: 'Músculos del ejercicio',
        });
        await muscleMap
            .locator('[data-group="pecho"][data-role="primary"]')
            .first()
            .waitFor();
        assert.equal(await muscleMap.locator('svg').count(), 2);
        await button(page, 'Editar').click();
        await button(page, 'Opciones avanzadas').click();
        const editor = page.locator('dialog[open]');
        await editor
            .locator('summary')
            .filter({ hasText: 'Músculos y subdivisiones' })
            .click();
        await button(editor, 'Pectoral mayor · Superior (clavicular)').click();
        await editor
            .getByText('Pectoral mayor · Superior (clavicular)', {
                exact: true,
            })
            .waitFor();
        await editor.getByText(/Secundarios .opcional/).click();
        await editor
            .getByRole('button', { name: 'Tríceps', exact: true })
            .click();
        await editor.getByText(/^Estabilizadores ·/).click();
        await editor
            .locator('details')
            .filter({ hasText: 'Estabilizadores' })
            .getByRole('button', { name: 'Abdomen', exact: true })
            .click();
        const preview = editor.getByRole('figure', { name: 'Vista previa' });
        await preview.getByLabel('Modelo anatómico').selectOption('female');
        await preview
            .locator('[data-role="secondary"][data-group="triceps"]')
            .first()
            .waitFor();
        await preview
            .locator('[data-role="stabilizer"][data-group="abdomen"]')
            .first()
            .waitFor();
        const upper = preview.locator(
            '[data-muscle="Pectoral mayor · Superior (clavicular)"][data-role="primary"]',
        );
        await upper.first().waitFor();
        await button(preview, 'Ver grupos').click();
        assert.equal(await upper.count(), 0);
        await button(preview, 'Ver subdivisiones').click();
        await upper.locator('path').first().click();
        const atlas = page.getByRole('dialog', { name: 'Atlas muscular' });
        await atlas
            .locator(
                '.zoom [data-role="focus"][data-muscle="Pectoral mayor · Superior (clavicular)"]',
            )
            .waitFor();
        await button(atlas, 'Cerrar atlas').click();
        await preview.getByLabel('Modelo anatómico').selectOption('male');
        await button(page, 'Cerrar').click();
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
        await restored.setViewportSize({ width: 390, height: 844 });
        await restored.goto('/progress');
        await restored
            .getByRole('link', { name: 'Rendimiento por ejercicio' })
            .click();
        await restored.getByRole('heading', { name: 'Evolución' }).waitFor();
        await restored.getByText('Récords personales', { exact: true }).click();
        await restored
            .getByText('Detección de estancamiento', { exact: true })
            .click();
        await restored
            .getByText('Datos insuficientes', { exact: true })
            .waitFor();
        await restored.getByText('Series evaluadas · 1 día').click();
        await button(restored, 'Volumen (kg)').click();
        await restored
            .locator('[aria-live="polite"]')
            .getByText('549', { exact: true })
            .waitFor();
        assert.ok(
            await restored.evaluate(
                () => document.documentElement.scrollWidth <= innerWidth,
            ),
        );
        await restored
            .getByRole('link', { name: /Ver sesión del/ })
            .first()
            .click();
        await restored.waitForURL(
            (url) =>
                url.pathname === '/history' && url.searchParams.has('workout'),
        );

        await restored.goto('/coaching');
        assert.match(
            await restored
                .getByRole('textbox', { name: 'Mi ID de JustFit' })
                .inputValue(),
            /^[0-9A-HJKMNP-TV-Z]{26}$/,
        );
        await restored.getByLabel('Tipo de invitación').selectOption('email');
        await restored
            .getByLabel('Correo del futuro deportista')
            .fill('futuro@example.test');
        await button(restored, 'Crear invitación').click();
        await restored
            .getByText('futuro@example.test · Pendiente', { exact: true })
            .waitFor();

        await restored.goto('/routines');
        await button(restored, '+ Nueva rutina').click();
        await restored
            .getByLabel('División de la plantilla')
            .selectOption('Arnold Split');
        await restored.getByLabel('Contenido').selectOption('suggested');
        await button(restored, 'Cargar plantilla').click();
        await restored
            .getByLabel('Nombre', { exact: true })
            .fill('Arnold de prueba');
        await restored.waitForFunction(() =>
            [...document.querySelectorAll('input')].some(
                (input) => input.value === 'Hombros y brazos',
            ),
        );
        await button(restored, 'Guardar rutina').click();
        await restored
            .getByRole('heading', { name: 'Arnold de prueba' })
            .waitFor();
        await restored.setViewportSize({ width: 390, height: 844 });
        await restored
            .getByRole('button', { name: /Hombros y brazos/ })
            .click();
        const session = restored.getByRole('region', {
            name: 'Hombros y brazos',
        });
        await session
            .getByText('Elevaciones laterales', { exact: true })
            .waitFor();
        const sessionMap = session.getByRole('figure', {
            name: 'Músculos de la sesión',
        });
        await sessionMap
            .locator('[data-group="hombros"][data-role="primary"]')
            .first()
            .waitFor();
        const disclosure = session
            .getByRole('button', { name: /Elevaciones laterales/ })
            .first();
        if ((await disclosure.getAttribute('aria-expanded')) === 'true')
            await disclosure.click();
        await disclosure.click();
        await session
            .getByRole('figure', { name: 'Músculos del ejercicio' })
            .locator('[data-group="hombros"][data-role="primary"]')
            .first()
            .waitFor();
        await session.getByText(/Sin cargas confirmadas/).waitFor();
        await session
            .getByRole('link', { name: 'Ver progreso', exact: true })
            .first()
            .click();
        await restored.waitForURL(
            (url) =>
                url.pathname === '/progress/exercises' &&
                url.searchParams.has('series'),
        );
        await restored
            .getByText(/Aún no hay series de trabajo confirmadas/)
            .waitFor();
        await restored.goto('/routines');
        await restored
            .getByText('Continuidad de la rutina', { exact: true })
            .click();
        await button(restored, 'Repetir rutina').click();
        await restored
            .getByRole('heading', { name: 'Repetir rutina' })
            .waitFor();
        assert.equal(
            await restored.getByLabel('Nombre', { exact: true }).inputValue(),
            'Arnold de prueba (repetición)',
        );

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
