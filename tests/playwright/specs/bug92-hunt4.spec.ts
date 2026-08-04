/**
 * Bug-Jagd #92 (vierte Runde): Bildverstaendnis-Check — Run (1 AI-Call),
 * Vorschlags-Apply in das Aufgabenprompt-Feld (nur client-seitig, kein Save),
 * Stale-Revalidate-Flow ohne AI-Kosten. Regression: Diagnose und Vorschlaege
 * zeigen kein rohes Markdown (**-Marker) mehr — frisch und gespeichert.
 */
import fs from 'fs';
import path from 'path';
import {expect, test} from '@playwright/test';
import {activityIds, evidenceDir} from '../helpers/env';
import {newRoleContext} from '../helpers/moodle';

const CMID = activityIds()[0];

const shotDir = () => {
    const dir = path.join(evidenceDir(), 'hunt4');
    fs.mkdirSync(dir, {recursive: true});
    return dir;
};

test.describe('Bug-Jagd #92 Runde 4 @hunt4', () => {

    test('Bildverstaendnis-Check: Run rendert sauber, Apply erweitert Prompt-Feld', async ({browser}) => {
        const context = await newRoleContext(browser, 'teacher');
        const page = await context.newPage();
        try {
            await page.goto(`/local/ai_task_guide/manage_profile.php?cmid=${CMID}`, {
                waitUntil: 'domcontentloaded',
            });
            const root = page.locator('[data-region="imagecheck"]').first();
            await expect(root).toBeVisible({timeout: 30000});

            // Stale-Warnung falls vorhanden: Revalidate ohne AI-Kosten.
            const stale = page.locator('[data-region="imagecheck-stale"]').first();
            if (await stale.isVisible().catch(() => false)) {
                await page.locator('[data-action="imagecheck-revalidate"]').first().click();
                await page.waitForLoadState('domcontentloaded');
                await expect(page.locator('.alert-success')).toBeVisible({timeout: 20000});
                await expect(page.locator('[data-region="imagecheck-stale"]')).toHaveCount(0);
            }

            const prompt = page.locator('#id_prompt').first();
            await expect(prompt).toBeVisible({timeout: 20000});
            const before = await prompt.inputValue();

            // image_check.js init laeuft asynchron ueber RequireJS — erst auf den
            // Init-Marker warten, sonst verpufft der Run-Klick (RACE, vgl. #111-Fix).
            await expect(
                page.locator('[data-region="imagecheck"][data-imagecheck-initialised="1"]').first()
            ).toBeAttached({timeout: 60000});

            await page.locator('[data-action="imagecheck-run"]').first().click();
            const result = page.locator('[data-region="imagecheck-result"]').first();
            await expect(result.locator('.alert').first()).toBeVisible({timeout: 120000});
            const freshText = await result.textContent();
            expect(freshText).not.toContain('**');
            await page.screenshot({path: path.join(shotDir(), 'imagecheck-result.png')});

            // Nur die frischen Vorschlaege aus der Result-Region pruefen — der
            // gespeicherte Panel-Teil rendert dieselben data-regions ebenfalls.
            const suggestions = result.locator('[data-region="imagecheck-suggestion"]');
            if (await suggestions.count() > 0) {
                const value = await suggestions.first().getAttribute('value');
                expect(value).not.toContain('**');
                await suggestions.first().check();
                await result.locator('[data-action="imagecheck-apply"]').first().click();
                const after = await prompt.inputValue();
                expect(after).toContain('- ' + (value ?? ''));
                expect(after.startsWith(before.trimEnd())).toBe(true);
                await page.screenshot({path: path.join(shotDir(), 'imagecheck-applied.png')});
            }

            // Gespeicherter Check (der Run hat persistiert): nach Reload keine
            // rohen Markdown-Marker in Diagnose und Vorschlaegen.
            await page.reload({waitUntil: 'domcontentloaded'});
            const storedDiagnosis = page.locator('.imagecheck-diagnosis').first();
            await expect(storedDiagnosis).toBeVisible({timeout: 30000});
            expect(await storedDiagnosis.textContent()).not.toContain('**');
            for (const checkbox of await page.locator('[data-region="imagecheck-suggestion"]').all()) {
                expect(await checkbox.getAttribute('value')).not.toContain('**');
            }
            await page.screenshot({path: path.join(shotDir(), 'imagecheck-stored.png')});
        } finally {
            await context.close();
        }
    });
});
