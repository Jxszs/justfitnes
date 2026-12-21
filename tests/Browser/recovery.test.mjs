import assert from 'node:assert/strict';
import { test } from 'node:test';
import { chromium, devices } from 'playwright-core';
import { application } from './application.mjs';

await test(
    'records and corrects a recovery day on a mobile viewport',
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
        await page.goto('/login');
        await page.locator('#email').fill('test@example.test');
        await page.locator('#password').fill(password);
        await page.locator('[data-test=login-button]').click();
        await page.waitForURL('**/dashboard*');
        await page.goto('/recovery');
        await page.getByLabel(/^Horas dormidas/).fill('7,25');
        await page
            .getByLabel('Calidad del sueño', { exact: true })
            .selectOption('4');
        await page.getByLabel('Energía', { exact: true }).selectOption('3');
        await page.getByLabel('Fatiga', { exact: true }).selectOption('2');
        await page
            .getByLabel('Nota opcional', { exact: true })
            .fill('Día de prueba');
        await page
            .getByRole('button', { name: 'Guardar recuperación' })
            .click();
        await page.getByText('Registro guardado.', { exact: true }).waitFor();

        const summary = page.locator('section').filter({
            has: page.getByRole('heading', { name: 'Resumen de 7 días' }),
        });
        await summary.getByText('7,25 h', { exact: true }).first().waitFor();
        await summary.getByText('3 / 5', { exact: true }).first().waitFor();
        await page.getByLabel('Energía', { exact: true }).selectOption('5');
        await page
            .getByRole('button', { name: 'Guardar recuperación' })
            .click();
        await summary.getByText('5 / 5', { exact: true }).first().waitFor();
        assert.ok(
            await page.evaluate(
                () => document.documentElement.scrollWidth <= innerWidth,
            ),
        );

        await page
            .getByRole('link', { name: 'Día anterior', exact: true })
            .click();
        await summary
            .getByText('No hay registros en este período.', { exact: true })
            .waitFor();
        await page.getByRole('link', { name: 'Hoy', exact: true }).click();
        await summary.getByText('5 / 5', { exact: true }).first().waitFor();
        assert.equal(
            await page.getByLabel('Nota opcional').inputValue(),
            'Día de prueba',
        );
    },
);
