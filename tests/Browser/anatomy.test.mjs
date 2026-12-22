import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { chromium } from 'playwright-core';
import { application } from './application.mjs';

await test(
    'Mobile atlas shows all muscles and subdivisions on both models',
    { timeout: 90000 },
    async (t) => {
        const { baseURL, password } = await application(t);
        const browser = await chromium.launch({
            channel: 'chrome',
            headless: true,
        });
        t.after(() => browser.close());
        const page = await browser.newPage({
            baseURL,
            viewport: { width: 360, height: 800 },
        });
        const errors = [];
        page.on('pageerror', (e) => errors.push(e.message));
        page.setDefaultTimeout(9000);
        await page.goto('/login');
        await page.locator('#email').fill('test@example.test');
        await page.locator('#password').fill(password);
        await page.locator('[data-test=login-button]').click();
        await page.waitForURL('**/dashboard*');
        await page.goto('/exercises');
        await page
            .getByRole('button', { name: 'Diccionario anatómico' })
            .click();
        const dic = page.getByRole('dialog', { name: 'Diccionario anatómico' });
        await dic.getByRole('searchbox').fill('pecho superior');
        await dic
            .getByRole('button', { name: 'Superior (clavicular)', exact: true })
            .click();
        const atlas = page.getByRole('dialog', { name: 'Atlas muscular' });
        await atlas
            .locator(
                '.zoom [data-role="focus"][data-muscle="Pectoral mayor · Superior (clavicular)"]',
            )
            .waitFor();
        const checked = await atlas.evaluate(
            async (root, data) => {
                const change = async (i, value) => {
                    const target = root.querySelectorAll('select')[i];
                    target.value = value;
                    target.dispatchEvent(
                        new Event('change', { bubbles: true }),
                    );
                    await Promise.resolve();
                };
                let count = 0;
                for (const model of ['male', 'female']) {
                    await change(1, model);
                    for (const g of data) {
                        await change(0, g.name);
                        for (const m of g.muscles) {
                            await change(2, m.name);
                            for (const [i, part] of [
                                '',
                                ...m.parts,
                            ].entries()) {
                                if (m.parts.length) {
                                    root.querySelectorAll(
                                        '[aria-label="Subdivisiones"] button',
                                    )[i].click();
                                    await Promise.resolve();
                                    await Promise.resolve();
                                }
                                const zoom = root.querySelector('.zoom');
                                const focus = zoom.querySelector(
                                    '[data-role="focus"]',
                                );
                                const id = [model, g.name, m.name, part].join(
                                    '/',
                                );
                                if (
                                    !focus ||
                                    !focus.dataset.muscle.startsWith(m.name) ||
                                    (part &&
                                        focus.dataset.muscle !==
                                            m.name + ' · ' + part)
                                )
                                    throw Error('Selection ' + id);
                                const box = focus.getBoundingClientRect(),
                                    frame = zoom.getBoundingClientRect();
                                if (
                                    !box.width ||
                                    !box.height ||
                                    box.left < frame.left - 1 ||
                                    box.top < frame.top - 1 ||
                                    box.right > frame.right + 1 ||
                                    box.bottom > frame.bottom + 1
                                )
                                    throw Error('Zoom ' + id);
                                if (root.scrollWidth > root.clientWidth + 2)
                                    throw Error('Overflow ' + id);
                                count++;
                            }
                        }
                    }
                }
                return count;
            },
            JSON.parse(readFileSync('database/data/anatomy-v1.json', 'utf8')),
        );
        assert.equal(checked, 526);
        await page.keyboard.press('Escape');
        await atlas.waitFor({ state: 'hidden' });
        assert.ok(await dic.isVisible());
        assert.deepEqual(errors, []);
    },
);
