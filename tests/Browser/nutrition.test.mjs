import assert from 'node:assert/strict';
import { test } from 'node:test';
import { chromium, devices } from 'playwright-core';
import { application } from './application.mjs';

await test(
    'logs food, water and daily goals in the mobile diary',
    { timeout: 90000 },
    async (t) => {
        const { baseURL, password } = await application(t);
        const browser = await chromium.launch({
            channel: 'chrome',
            headless: true,
        });
        t.after(() => browser.close());
        const context = await browser.newContext({
            ...devices['Pixel 5'],
            baseURL,
            locale: 'es-CL',
            timezoneId: 'UTC',
        });
        const page = await context.newPage();
        page.setDefaultTimeout(10000);
        const submit = (name) =>
            page.getByRole('button', { name, exact: true }).click();
        await page.goto('/login');
        await page.locator('#email').fill('test@example.test');
        await page.locator('#password').fill(password);
        await page.locator('[data-test=login-button]').click();
        await page.waitForURL('**/dashboard*');
        await page.goto('/nutrition');
        await page.getByLabel('Nombre del alimento').fill('Avena de prueba');
        await page.getByLabel('Energía (kcal)', { exact: true }).fill('400');
        await page.getByLabel('Proteínas (g)', { exact: true }).fill('12');
        await page.getByLabel('Carbohidratos (g)', { exact: true }).fill('60');
        await page.getByLabel('Grasas (g)', { exact: true }).fill('8');
        await submit('Guardar alimento');
        await page
            .getByLabel('Alimento consumido')
            .selectOption({ label: 'Avena de prueba' });
        await page.getByLabel('Cantidad consumida (g)').fill('50');
        await submit('Registrar consumo');

        const summary = page.locator('dl[aria-live="polite"]');
        await summary.getByText('200 kcal', { exact: true }).waitFor();
        await page.getByLabel('Agua consumida (ml)').fill('350');
        await submit('Registrar agua');
        await summary.getByText('350 ml', { exact: true }).waitFor();
        await page.getByText('Mis metas diarias', { exact: true }).click();
        await page
            .getByLabel('Meta de energía (kcal)', { exact: true })
            .fill('2000');
        await page
            .getByLabel('Meta de agua (ml)', { exact: true })
            .fill('1500');
        await submit('Guardar metas');
        await summary.getByText(/Meta .*kcal/).waitFor();
        assert.ok(
            await page.evaluate(
                () => document.documentElement.scrollWidth <= innerWidth,
            ),
        );

        await page
            .getByRole('link', { name: 'Día anterior', exact: true })
            .click();
        await summary.getByText('0 kcal', { exact: true }).waitFor();
        assert.equal(await summary.getByText(/Meta .*kcal/).count(), 0);
        await page.getByRole('link', { name: 'Hoy', exact: true }).click();
        await summary.getByText('200 kcal', { exact: true }).waitFor();
        await summary.getByText('350 ml', { exact: true }).waitFor();
        await page.getByText('Mis metas diarias', { exact: true }).click();
        await page.getByLabel('Meta de agua (ml)', { exact: true }).fill('250');
        await submit('Guardar metas');
        await summary.getByText('Meta 250 ml', { exact: true }).waitFor();

        await page.goto('/dashboard');
        const cards = page.getByRole('region', { name: 'Metas y rutina' });
        await cards
            .getByRole('heading', { name: 'Rutina planificada' })
            .waitFor();
        await cards.getByText('10%', { exact: true }).waitFor();
        const water = cards.getByRole('link', { name: /Hidratación/ });
        await water.getByText('140%', { exact: true }).waitFor();
        assert.equal(
            await water
                .locator('.goal-ring')
                .evaluate((ring) =>
                    ring.style.getPropertyValue('--jf-goal-fill'),
                ),
            '100%',
        );
        assert.equal(await cards.locator('img').count(), 4);
        await page.waitForFunction(() =>
            [
                ...document.querySelectorAll(
                    'section[aria-labelledby="daily-goals"] img',
                ),
            ].every((img) => img.complete && img.naturalWidth > 0),
        );
        for (const width of [320, 1366]) {
            await page.setViewportSize({ width, height: 844 });
            assert.ok(
                await cards.evaluate((el) => el.scrollWidth <= el.clientWidth),
            );
        }
        await page.locator('html').evaluate((el) => el.classList.add('dark'));
        assert.equal(
            await water.evaluate((el) =>
                getComputedStyle(el).getPropertyValue('--goal-color').trim(),
            ),
            '#57d7ff',
        );
        await water.click();
        await page.waitForURL('**/nutrition*');
    },
);
