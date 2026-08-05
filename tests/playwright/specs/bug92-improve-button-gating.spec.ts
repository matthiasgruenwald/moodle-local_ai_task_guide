/**
 * Bug-Verifikation Issue #92: improve_button_gating Loading-Stuck.
 *
 * Bug 3: improve_button_gating.js addiert 'is-loading' auf Click, entfernt es aber nie.
 *         Blockiert Moodle die Formular-Validierung (Pflichtfeld leer), bleibt
 *         der Button permanent im Lade-Zustand.
 */
import {expect, test} from '@playwright/test';
import {activityIds, evidenceDir} from '../helpers/env';
import {newRoleContext} from '../helpers/moodle';
import fs from 'fs';
import path from 'path';

const CMID = activityIds()[0];

test.describe('Bug-Jagd #92: Improve-Button-Gating @bug92', () => {

    test('BUG3: is-loading bleibt nach Form-Validation-Block stehen', async ({browser}) => {
        const context = await newRoleContext(browser, 'teacher');
        const page = await context.newPage();
        try {
            await page.goto(`/local/ai_task_guide/manage_profile.php?cmid=${CMID}`, {waitUntil: 'domcontentloaded'});
            await page.waitForTimeout(2000);

            const wrapper = page.locator('.local-ai-task-guide-improve-button').first();
            test.skip(await wrapper.count() === 0, 'Improve-Button nicht auf der Seite');

            const button = wrapper.locator('input[type="submit"], button[type="submit"]').first();
            const prompt = page.locator('#id_prompt').first();

            if (await prompt.count() > 0) {
                await prompt.fill('Test-Prompt fuer Validierung');
            }

            const requiredField = page.locator('input[required], select[required], textarea[required]').first();
            if (await requiredField.count() > 0) {
                await requiredField.fill('');
            }

            await button.click();
            await page.waitForTimeout(500);

            const shotDir = path.join(evidenceDir(), 'bug92');
            fs.mkdirSync(shotDir, {recursive: true});
            await page.screenshot({path: path.join(shotDir, 'bug3-loading-stuck.png')});

            const hasLoading = await wrapper.evaluate((el) => el.classList.contains('is-loading'));

            await page.waitForTimeout(3000);
            const stillLoading = await wrapper.evaluate((el) => el.classList.contains('is-loading'));

            expect(stillLoading).toBe(false);
        } finally {
            await context.close();
        }
    });
});
