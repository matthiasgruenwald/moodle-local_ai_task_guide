/**
 * Budgetierter Live-AI-Check (Issue #106, Runbook "AI-call budget").
 *
 * - Prueft VORHER das angezeigte Tageskontingent des aktiven Schuelers und
 *   ueberspringt den Test sauber, wenn kein Rest mehr da ist.
 * - Sendet genau EINE kurze Nachricht (<= 10 Nachrichten, keine Summary).
 * - Kontextlaenge: die Schuelerrolle kann sie serverseitig nicht senken
 *   (send_message erzwingt das Default fuer Rollen ohne manageprofile); die
 *   kleinste praktische Last entsteht hier durch eine einzelne Kurzfrage.
 * - Kein Send-Mock: der Request geht real durch local_ai_manager.
 */
import {expect, test} from '@playwright/test';
import {activityIds} from '../helpers/env';
import {SEL} from '../helpers/selectors';
import {ensureUnlocked, newRoleContext, openChat, readAllowance} from '../helpers/moodle';

const CMID = activityIds()[0];

test.describe('Aufgabenchat live-AI', () => {

    test('echte Bot-Antwort round-trip @live-ai', async ({browser}) => {
        test.setTimeout(180000);

        // Safety: Der Scope muss fuer den Schueler entsperrt sein.
        await ensureUnlocked(browser, CMID).catch(() => undefined);

        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            await openChat(page, CMID);

            const allowance = await readAllowance(page);
            test.skip(
                allowance.remaining < 1,
                `Tageskontingent erschoepft: ${allowance.used}/${allowance.limit} verbraucht`
            );

            const botBefore = await page.locator(SEL.botMessage).count();
            const input = page.locator(SEL.input).first();
            await input.fill('Wie lautet 2+2? Antworte nur mit der Zahl.');
            await page.keyboard.press('Enter');

            // Eine Bot-Bubble erscheint (echte Antwort), Ladezustand verschwindet.
            await expect(page.locator(SEL.botMessage)).toHaveCount(botBefore + 1, {timeout: 120000});
            await expect(page.locator(SEL.loading)).toHaveCount(0);

            // Erfolgs-Nachweis: Der Usage-Zaehler inkrementiert nur bei echter Antwort.
            await expect(page.locator(SEL.usageInfo).first()).toHaveAttribute(
                'data-used',
                String(allowance.used + 1),
                {timeout: 10000}
            );
        } finally {
            await context.close();
        }
    });
});
