/**
 * Bug-Verifikation Issue #92 (Bug 3): Improve-Button-Gating / is-loading.
 * Drei deterministische Checks, komplett ohne AI-Kosten:
 *
 * 1. BUG3: 'is-loading' darf nach einem von Moodle clientseitig blockierten
 *    Submit nicht stecken bleiben. Der Block wird deterministisch ueber die
 *    Client-Regel maxlength=255 des title-Felds erzwungen (title mit mehr
 *    als 255 Zeichen fuellen, Improve-Button klicken). Erwartet: keine
 *    Navigation zu improve_prompt.php (page.url() bleibt manage_profile.php)
 *    und kein is-loading auf dem Wrapper — weder sofort noch nach weiteren
 *    2 Sekunden. Blockt die Client-Validierung wider Erwarten nicht, greift
 *    der Fallback aus Check 3: Der Ajax-Abruf von
 *    local_ai_task_guide_generate_prompt_improvement wird per route.abort()
 *    verhindert (weiterhin 0 AI-Kosten), die Navigation wird als Beleg
 *    gewertet, dass der Button bis zum Seitenwechsel laedt, und das Profil
 *    wird anschliessend wiederhergestellt.
 * 2. Gating: #id_prompt leer => Improve-Button disabled; Text eingefuellt
 *    => enabled (amd/src/improve_button_gating.js).
 * 3. Navigation: Der Ajax-Endpunkt der Prompt-Verbesserung (der Function-Name
 *    steht im POST-Body von /lib/ajax/service.php, nicht in der URL) wird per
 *    route.abort() blockiert, dann Submit — die Seite muss zu
 *    improve_prompt.php wechseln; der dort verschwundene Wrapper belegt, dass
 *    der Lade-Zustand nicht stecken bleibt.
 *
 * Screenshots landen nur unter evidenceDir()/bug92/.
 */
import fs from 'fs';
import path from 'path';
import {expect, test, Page} from '@playwright/test';
import {activityIds, evidenceDir} from '../helpers/env';
import {newRoleContext} from '../helpers/moodle';

const CMID = activityIds()[0];
const WRAPPER = '.local-ai-task-guide-improve-button';
const BUTTON = 'input[type="submit"], button[type="submit"]';

const shotDir = () => {
    const dir = path.join(evidenceDir(), 'bug92');
    fs.mkdirSync(dir, {recursive: true});
    return dir;
};

const abortPromptImprovementAjax = async (page: Page) => {
    await page.route('**/lib/ajax/service.php*', async (route) => {
        const request = route.request();
        if (
            request.url().includes('generate_prompt_improvement')
            || (request.postData() ?? '').includes('local_ai_task_guide_generate_prompt_improvement')
        ) {
            await route.abort();
            return;
        }
        await route.continue();
    });
};

const openProfileEditor = async (page: Page) => {
    await page.goto(`/local/ai_task_guide/manage_profile.php?cmid=${CMID}`, {waitUntil: 'domcontentloaded'});
    const wrapper = page.locator(WRAPPER).first();
    test.skip(await wrapper.count() === 0, 'Improve-Button nicht auf der Seite');
    await expect(page.locator('#id_prompt').first()).toBeVisible({timeout: 20000});
    await expect(
        page.locator(`${WRAPPER}[data-improve-button-initialised="1"]`).first()
    ).toBeAttached({timeout: 60000});
    return wrapper;
};

const restoreProfile = async (page: Page, title: string, prompt: string) => {
    await page.goto(`/local/ai_task_guide/manage_profile.php?cmid=${CMID}`, {waitUntil: 'domcontentloaded'});
    await expect(page.locator('#id_prompt').first()).toBeVisible({timeout: 20000});
    await page.locator('#id_title').first().fill(title);
    await page.locator('#id_prompt').first().fill(prompt);
    await page.locator('#id_submitbutton').first().click();
    await page.waitForLoadState('domcontentloaded');
};

test.describe('Bug-Jagd #92: Improve-Button-Gating @bug92', () => {

    test('BUG3: is-loading bleibt nach clientseitig blockiertem Submit nicht stehen', async ({browser}) => {
        const context = await newRoleContext(browser, 'teacher');
        const page = await context.newPage();
        try {
            const wrapper = await openProfileEditor(page);
            const button = wrapper.locator(BUTTON).first();
            const title = page.locator('#id_title').first();
            const prompt = page.locator('#id_prompt').first();
            const originalTitle = await title.inputValue();
            const originalPrompt = await prompt.inputValue();

            await abortPromptImprovementAjax(page);

            await title.fill('A'.repeat(260));
            await prompt.fill('Test-Prompt fuer clientseitig blockierten Submit');
            await button.click();

            let navigated = true;
            await page.waitForURL(/improve_prompt/, {timeout: 10000}).catch(() => {
                navigated = false;
            });

            if (!navigated) {
                expect(page.url()).toContain('manage_profile.php');
                if (await wrapper.count() === 0) {
                    await restoreProfile(page, originalTitle, originalPrompt);
                    throw new Error(
                        'Submit weder clientseitig blockiert noch zu improve_prompt.php navigiert (Serverfehler-Seite?)'
                    );
                }
                await page.screenshot({path: path.join(shotDir(), 'bug3-blocked-submit.png')});
                await page.waitForTimeout(1000);
                expect(await wrapper.evaluate((el) => el.classList.contains('is-loading'))).toBe(false);
                await page.waitForTimeout(2000);
                expect(await wrapper.evaluate((el) => el.classList.contains('is-loading'))).toBe(false);
            } else {
                expect(await page.locator(WRAPPER).count()).toBe(0);
                await page.screenshot({path: path.join(shotDir(), 'bug3-navigated-fallback.png')});
                await restoreProfile(page, originalTitle, originalPrompt);
            }
        } finally {
            await context.close();
        }
    });

    test('Gating: Improve-Button folgt dem Prompt-Feld (disabled/enabled)', async ({browser}) => {
        const context = await newRoleContext(browser, 'teacher');
        const page = await context.newPage();
        try {
            const wrapper = await openProfileEditor(page);
            const button = wrapper.locator(BUTTON).first();
            const prompt = page.locator('#id_prompt').first();
            const original = await prompt.inputValue();

            await prompt.fill('');
            await prompt.dispatchEvent('input');
            await expect(button).toBeDisabled();

            await prompt.fill('Testprompt fuer Button-Gating');
            await prompt.dispatchEvent('input');
            await expect(button).toBeEnabled();

            await page.screenshot({path: path.join(shotDir(), 'gating-button-state.png')});
            await prompt.fill(original);
        } finally {
            await context.close();
        }
    });

    test('Navigation: Klick leitet zu improve_prompt.php, Ajax-Abort verhindert AI-Kosten', async ({browser}) => {
        const context = await newRoleContext(browser, 'teacher');
        const page = await context.newPage();
        try {
            const wrapper = await openProfileEditor(page);
            const prompt = page.locator('#id_prompt').first();
            const originalTitle = await page.locator('#id_title').first().inputValue();
            const originalPrompt = await prompt.inputValue();
            const promptChanged = originalPrompt.trim() === '';
            if (promptChanged) {
                await prompt.fill('Testprompt fuer Navigations-Check');
            }

            await abortPromptImprovementAjax(page);
            await wrapper.locator(BUTTON).first().click();
            await page.waitForURL(/improve_prompt/, {timeout: 30000});

            expect(await page.locator(WRAPPER).count()).toBe(0);
            await page.screenshot({path: path.join(shotDir(), 'navigation-ohne-ai.png')});

            if (promptChanged) {
                await restoreProfile(page, originalTitle, originalPrompt);
            }
        } finally {
            await context.close();
        }
    });
});
