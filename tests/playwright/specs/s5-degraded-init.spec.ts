/**
 * S5-Degraded-Path: Webservice-Fehler beim Initial-State.
 *
 * Seit dem Reactive-Refactor (#153) wurden die Launcher-Handler erst nach
 * erfolgreichem Initial-State-Webservice registriert — bei einem Fehler war
 * der Launcher tot. Verifiziert das wiederhergestellte alte Verhalten:
 * Der Launcher öffnet das (leere) Panel auch ohne Reactive-Instanz rein
 * per DOM, Schließen funktioniert, Body-Klassen werden gesetzt/entfernt,
 * das Input-Feld wird nicht fokussiert und die Konsole bleibt sauber.
 * Kein AI-Call: Der Initial-State wird auf Ajax-Ebene blockiert.
 */
import {expect, test} from '@playwright/test';
import {activityIds, evidenceDir} from '../helpers/env';
import {SEL} from '../helpers/selectors';
import {newRoleContext, openActivity} from '../helpers/moodle';
import fs from 'fs';
import path from 'path';

const CMID = activityIds()[0];

const BODY_CLASS_OPEN = 'local-ai-task-guide-aufgabenbot-open';
const BODY_CLASS_WINDOW = 'local-ai-task-guide-aufgabenbot-window';

test.describe('S5-Degraded-Path: Initial-State-Fehler @s5degraded', () => {

    test('Launcher öffnet leeres Panel, Schließen geht, keine Console-Errors', async ({browser}) => {
        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            const consoleErrors: string[] = [];
            page.on('console', (msg) => {
                if (msg.type() === 'error') {
                    consoleErrors.push(msg.text());
                }
            });
            page.on('pageerror', (error) => consoleErrors.push(String(error)));

            // Fehlerpfad provozieren: der Initial-State-Webservice antwortet
            // mit einem simulierten Serverfehler, alle anderen Ajax-Calls
            // laufen unverändert durch.
            await page.route('**/lib/ajax/service.php*', async (route) => {
                const body = route.request().postData() ?? '';
                if (body.includes('local_ai_task_guide_get_initial_state')) {
                    await route.fulfill({
                        status: 200,
                        contentType: 'application/json',
                        body: JSON.stringify([{
                            error: true,
                            exception: {
                                errorcode: 'simulated_initial_state_failure',
                                message: 'Simulierter Initial-State-Fehler (S5-Degraded-Test)',
                            },
                        }]),
                    });
                } else {
                    await route.continue();
                }
            });

            const initialStateAnswered = page.waitForResponse(
                (resp) => resp.url().includes('lib/ajax/service.php')
                    && (resp.request().postData() ?? '').includes('local_ai_task_guide_get_initial_state'),
                {timeout: 60000}
            );
            await openActivity(page, CMID);
            await initialStateAnswered;

            // Widget-Init läuft vor dem State-Call an; danach registriert der
            // Degraded-Path die Handler — kurz setzen lassen.
            await expect(
                page.locator('[data-region="aufgabenbot"][data-reactive-initialised="1"]').first()
            ).toHaveCount(1, {timeout: 60000});
            await page.waitForTimeout(1000);

            const launcher = page.locator(SEL.launcher).first();
            const panel = page.locator(SEL.panel).first();
            await expect(launcher).toBeVisible({timeout: 20000});

            // Panel ist initial hidden, noch ohne Reactive-Ready-Marker.
            await expect(panel).toBeHidden();
            await expect(page.locator('[data-region="aufgabenbot"][data-reactive-ready="1"]')).toHaveCount(0);

            // Launcher öffnet das leere Panel im Window-Modus.
            await launcher.click();
            await expect(panel).toBeVisible();
            await expect(panel.locator(SEL.messageItem)).toHaveCount(0);
            expect(await page.evaluate(
                (cls) => document.body.classList.contains(cls), BODY_CLASS_OPEN
            )).toBe(true);
            expect(await page.evaluate(
                (cls) => document.body.classList.contains(cls), BODY_CLASS_WINDOW
            )).toBe(true);

            // Panel ist sauber positioniert (Window-Modus statt kollabiert).
            const box = await panel.boundingBox();
            expect(box).not.toBeNull();
            expect(box!.height).toBeGreaterThanOrEqual(400);

            // Ohne State kein Input-Gate: das Input-Feld wird nicht fokussiert.
            const activeTag = await page.evaluate(() => document.activeElement?.tagName ?? '');
            expect(activeTag).not.toBe('TEXTAREA');

            const shotDir = path.join(evidenceDir(), 's5-degraded');
            fs.mkdirSync(shotDir, {recursive: true});
            await page.screenshot({path: path.join(shotDir, 'degraded-panel-open.png')});

            // Close-Button schließt das Panel und räumt die Body-Klassen ab.
            await page.locator(SEL.close).first().click();
            await expect(panel).toBeHidden();
            expect(await page.evaluate(
                (cls) => document.body.classList.contains(cls), BODY_CLASS_OPEN
            )).toBe(false);
            expect(await page.evaluate(
                (cls) => document.body.classList.contains(cls), BODY_CLASS_WINDOW
            )).toBe(false);

            // Launcher öffnet erneut, aria-expanded bleibt synchron.
            await expect(launcher).toHaveAttribute('aria-expanded', 'false');
            await launcher.click();
            await expect(panel).toBeVisible();
            await expect(launcher).toHaveAttribute('aria-expanded', 'true');

            await page.screenshot({path: path.join(shotDir, 'degraded-panel-reopen.png')});
            expect(consoleErrors).toEqual([]);
        } finally {
            await context.close();
        }
    });
});
