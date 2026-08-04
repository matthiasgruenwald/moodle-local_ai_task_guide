/**
 * Bug-Jagd #92 (dritte Runde): Prompt-Werkzeug (Pruefen & verbessern →
 * Vergleich, Discard, Accept mit Wiederherstellung) und Chat-Detailchecks
 * (Kontextlaenge nur fuer manageprofile, Actions-Menue). Budget: 2 AI-Calls
 * (je eine generate_prompt_improvement pro Werkzeug-Oeffnung).
 */
import fs from 'fs';
import path from 'path';
import {expect, test} from '@playwright/test';
import {activityIds, evidenceDir} from '../helpers/env';
import {SEL} from '../helpers/selectors';
import {newRoleContext, openChat} from '../helpers/moodle';

const CMID = activityIds()[0];

const shotDir = () => {
    const dir = path.join(evidenceDir(), 'hunt3');
    fs.mkdirSync(dir, {recursive: true});
    return dir;
};

test.describe('Bug-Jagd #92 Runde 3 @hunt3', () => {

    test('Prompt-Werkzeug: Vergleich rendert, Discard aendert nichts', async ({browser}) => {
        const context = await newRoleContext(browser, 'teacher');
        const page = await context.newPage();
        try {
            await page.goto(`/local/ai_task_guide/manage_profile.php?cmid=${CMID}`, {
                waitUntil: 'domcontentloaded',
            });
            const prompt = page.locator('#id_prompt').first();
            await expect(prompt).toBeVisible({timeout: 20000});
            await expect(
                page.locator('.local-ai-task-guide-promptimprove-button[data-promptimprove-initialised="1"]').first()
            ).toBeAttached({timeout: 60000});
            const original = await prompt.inputValue();
            expect(original.trim()).not.toBe('');

            await page.locator('#id_improveprompt').click();
            await page.waitForLoadState('domcontentloaded');

            const comparison = page.locator('[data-region="prompt-improvement"]').first();
            await expect(comparison).toBeVisible({timeout: 60000});
            await expect(page.locator('.prompt-improvement-text').nth(1)).not.toHaveText('', {timeout: 60000});
            await page.screenshot({path: path.join(shotDir(), 'prompt-tool-comparison.png')});

            await page.locator('a.btn-secondary', {hasText: 'Ursprüngliche Version übernehmen'}).click();
            await page.waitForLoadState('domcontentloaded');
            await expect(page.locator('#id_prompt')).toHaveValue(original, {timeout: 20000});
        } finally {
            await context.close();
        }
    });

    test('Prompt-Werkzeug: Accept uebernimmt Vorschlag, Wiederherstellung', async ({browser}) => {
        const context = await newRoleContext(browser, 'teacher');
        const page = await context.newPage();
        try {
            await page.goto(`/local/ai_task_guide/manage_profile.php?cmid=${CMID}`, {
                waitUntil: 'domcontentloaded',
            });
            const prompt = page.locator('#id_prompt').first();
            await expect(prompt).toBeVisible({timeout: 20000});
            const original = await prompt.inputValue();

            await page.locator('#id_improveprompt').click();
            await page.waitForLoadState('domcontentloaded');
            const improvedEl = page.locator('.prompt-improvement-text').nth(1);
            await expect(improvedEl).not.toHaveText('', {timeout: 60000});
            const improved = (await improvedEl.textContent() ?? '').trim();
            expect(improved).not.toBe('');

            await page.locator('button[type="submit"]', {hasText: 'Verbesserungsvorschlag übernehmen'}).click();
            await page.waitForLoadState('domcontentloaded');
            await expect(page.locator('#id_prompt')).toHaveValue(improved, {timeout: 20000});

            await prompt.fill(original);
            await page.locator('#id_submitbutton').click();
            await page.waitForLoadState('domcontentloaded');
            await expect(page.locator('#id_prompt')).toHaveValue(original, {timeout: 20000});
        } finally {
            await context.close();
        }
    });

    test('Chat: Kontextlaenge nur fuer manageprofile, Actions-Menue mit-disabled', async ({browser}) => {
        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            await openChat(page, CMID);
            await expect(page.locator(SEL.panel).first()).toBeVisible();

            expect(await page.locator('[data-region="aufgabenbot-context-length"]').count()).toBe(0);

            await page.locator(`${SEL.panel} [data-bs-toggle="dropdown"]`).first().click();
            const items = page.locator(`${SEL.panel} .dropdown-item`);
            expect(await items.count()).toBeGreaterThanOrEqual(2);
            await expect(items.nth(0)).toBeDisabled();
            await expect(items.nth(1)).toBeDisabled();
            await page.screenshot({path: path.join(shotDir(), 'student-actions-menu.png')});
        } finally {
            await context.close();
        }
    });
});
