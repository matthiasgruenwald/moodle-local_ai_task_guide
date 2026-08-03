/**
 * Bug-Verifikation Issue #92: Double-Send Race + Input-Verlust bei AJAX-Error.
 *
 * Bug 1: _submitForm prueft nie sending.active → zweite Nachricht waehrend
 *         laufendem AJAX-Call wird dispatcht (doppelte Requests).
 * Bug 2: input.value wird vor Dispatch geleert; bei AJAX-Error (non-lock)
 *         wird der Text nie restored → permanenter Datenverlust.
 */
import {expect, test} from '@playwright/test';
import {activityIds, evidenceDir} from '../helpers/env';
import {SEL} from '../helpers/selectors';
import {mockSendMessage, newRoleContext, openChat} from '../helpers/moodle';
import fs from 'fs';
import path from 'path';

const CMID = activityIds()[0];

test.describe('Bug-Jagd #92: Chat-Races @bug92', () => {

    test('BUG1: Double-Send — Input wird waehrend AJAX-Call gesperrt', async ({browser}) => {
        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            let sendRequestCount = 0;
            await page.route('**/lib/ajax/service.php*', async (route) => {
                const body = route.request().postData() ?? '';
                if (body.includes('local_ai_task_guide_send_message')) {
                    sendRequestCount++;
                    await new Promise((r) => setTimeout(r, 2000));
                    await route.fulfill({
                        status: 200,
                        contentType: 'application/json',
                        body: JSON.stringify([{
                            error: false,
                            data: {
                                studentmessage: {id: 900001, sender: 'student', message: '', attachment: '', attachmenttype: '', timecreated: 0},
                                botmessage: {id: 900002, sender: 'bot', message: '<p>Mock</p>', attachment: '', attachmenttype: '', timecreated: 0},
                            },
                        }]),
                    });
                } else {
                    await route.continue();
                }
            });

            await openChat(page, CMID);
            const input = page.locator(SEL.input).first();

            await input.fill('Erste Nachricht');
            await page.keyboard.press('Enter');

            await expect(page.locator(SEL.loading).first()).toBeVisible({timeout: 5000});
            await expect(input).toBeDisabled();

            const shotDir = path.join(evidenceDir(), 'bug92');
            fs.mkdirSync(shotDir, {recursive: true});
            await page.screenshot({path: path.join(shotDir, 'bug1-input-disabled.png')});

            await page.waitForTimeout(3000);
            expect(sendRequestCount).toBe(1);
            await expect(input).toBeEnabled();
        } finally {
            await context.close();
        }
    });

    test('BUG2: Input-Verlust — AJAX-Error loescht User-Text ohne Restore', async ({browser}) => {
        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            await page.route('**/lib/ajax/service.php*', async (route) => {
                const body = route.request().postData() ?? '';
                if (body.includes('local_ai_task_guide_send_message')) {
                    await route.fulfill({
                        status: 200,
                        contentType: 'application/json',
                        body: JSON.stringify([{
                            error: true,
                            exception: {
                                errorcode: 'some_random_error',
                                message: 'Simulierter Serverfehler',
                            },
                        }]),
                    });
                } else {
                    await route.continue();
                }
            });

            await openChat(page, CMID);
            const input = page.locator(SEL.input).first();

            const testText = 'Wichtige Nachricht die verloren geht';
            await input.fill(testText);
            await page.keyboard.press('Enter');
            await page.waitForTimeout(2000);

            const shotDir = path.join(evidenceDir(), 'bug92');
            fs.mkdirSync(shotDir, {recursive: true});
            await page.screenshot({path: path.join(shotDir, 'bug2-input-loss.png')});

            const inputValueAfter = await input.inputValue();
            expect(inputValueAfter).toBe(testText);
        } finally {
            await context.close();
        }
    });
});
