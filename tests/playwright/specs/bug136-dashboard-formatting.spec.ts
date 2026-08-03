/**
 * Issue #136: Im Aufgabenchatbot-Dashboard (Schuelerchats-Tab) muessen
 * Bot-Nachrichten formatiert erscheinen wie im Aufgabenchat-Widget — nicht als
 * rohes Markdown/HTML (`**fett**`, `<p>`, `\(...\)` sichtbar).
 *
 * Deterministisch: keine AI-Calls, nutzt die bestehenden Chats in der
 * Scope-Aktivitaet. Prueft fuer jeden Schuelerchat: Bot-Blobs tragen die
 * MathJax-Container-Klasse, enthalten kein rohes Markdown/HTML mehr,
 * Markdown-Fettdruck kommt als <strong> an und LaTeX wird von MathJax
 * typesetzt (mjx-container).
 */
import fs from 'fs';
import path from 'path';
import {expect, test} from '@playwright/test';
import {activityIds, evidenceDir} from '../helpers/env';
import {newRoleContext} from '../helpers/moodle';

const CMID = activityIds()[0];

test.describe('Dashboard formatiert Bot-Nachrichten (Issue #136) @deterministic', () => {

    test('Bot-Nachrichten formatiert statt rohes Markdown/HTML, inkl. MathJax', async ({browser}) => {
        const context = await newRoleContext(browser, 'teacher');
        const page = await context.newPage();
        try {
            await page.goto(`/local/ai_task_guide/dashboard.php?cmid=${CMID}&tab=chats`);
            const detail = page.locator('[data-region="dashboard-chats-detail"]');
            await expect(detail).toBeVisible({timeout: 20000});

            const sidebarLinks = page.locator('.dashboard-chats-student-link');
            const studentCount = await sidebarLinks.count();
            expect(studentCount).toBeGreaterThan(0);

            let sawStrong = false;
            let sawMathJax = false;
            for (let i = 0; i < studentCount; i++) {
                // Server-Reload pro Klick (ADR 0011): Locators neu Aufloesen lassen.
                await page.locator('.dashboard-chats-student-link').nth(i).click();
                await expect(page.locator('[data-region="dashboard-chats-detail"]')).toBeVisible();

                const botTexts = page.locator('.dashboard-chats-message-bot .dashboard-chats-message-text');
                const botCount = await botTexts.count();
                expect(botCount).toBeGreaterThan(0);

                for (let j = 0; j < botCount; j++) {
                    const el = botTexts.nth(j);
                    // Dieselbe Container-Klasse wie die Aufgabenchat-Widget-Projektion.
                    await expect(el).toHaveClass(/filter_mathjaxloader_equation/);
                    // Kein rohes Markdown und kein rohes HTML darf sichtbar bleiben.
                    const text = await el.innerText();
                    expect(text).not.toContain('**');
                    expect(text).not.toContain('<p>');
                }

                if (await page.locator('.dashboard-chats-message-bot strong').count() > 0) {
                    sawStrong = true;
                }
                if (!sawMathJax) {
                    try {
                        await page.locator('.dashboard-chats-message-bot mjx-container').first()
                            .waitFor({timeout: 15000});
                        sawMathJax = true;
                    } catch {
                        // Formel sitzt evtl. im Chat eines anderen Schuelers — weiter.
                    }
                }
            }

            // Mindestens ein Chat muss ueberhaupt formatiertes Markdown zeigen,
            // sonst waere die Pruefung leer gelaufen.
            expect(sawStrong).toBe(true);
            expect(sawMathJax).toBe(true);

            const shotDir = path.join(evidenceDir(), 'bug136');
            fs.mkdirSync(shotDir, {recursive: true});
            await page.screenshot({path: path.join(shotDir, 'dashboard-chats-formatted.png'), fullPage: true});
        } finally {
            await context.close();
        }
    });
});
