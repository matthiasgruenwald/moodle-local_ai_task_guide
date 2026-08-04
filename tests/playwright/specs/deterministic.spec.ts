/**
 * Deterministische Aufgabenchat-Abnahme (Issue #106).
 *
 * Deckt alle Interaktionen OHNE echte AI-Kosten ab: Der Ajax-Call
 * `local_ai_task_guide_send_message` wird auf Netzwerkebene gemockt, bevor er
 * den Server erreicht — kein AI-Call, nichts wird persistiert. Der echte
 * AI-Check liegt getrennt in live-ai.spec.ts (@live-ai, budgetiert).
 *
 * Scope: nur die in .playwright.env konfigurierte Aktivitaet; bestehende Daten
 * bleiben erhalten (gemockte Sends schreiben nichts).
 */
import fs from 'fs';
import path from 'path';
import {expect, test} from '@playwright/test';
import {activityIds, courseId, evidenceDir} from '../helpers/env';
import {minimalSinglePagePdf, pixelPng} from '../helpers/files';
import {
    SEL,
    bodyClass,
    viewButton,
} from '../helpers/selectors';
import {
    mockSendMessage,
    newRoleContext,
    openActivity,
    openChat,
    readAllowance,
    teacherSetLocked,
    ensureUnlocked,
    waitForAufgabenbotReady,
    waitForPlenumsphaseReady,
} from '../helpers/moodle';

const CMID = activityIds()[0];

test.describe('Aufgabenchat deterministisch @deterministic', () => {

    test('Launcher und Aufgabenprofil-Avatar in Launcher und Header', async ({browser}) => {
        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            await openActivity(page, CMID);
            await waitForAufgabenbotReady(page);

            const launcher = page.locator(SEL.launcher).first();
            await expect(launcher).toBeVisible({timeout: 20000});

            const launcherIcon = page.locator(SEL.launcherIcon).first();
            await expect(launcherIcon).toBeVisible();
            await expect(launcherIcon).toHaveAttribute('src', /.+/);

            await launcher.click();
            await expect(page.locator(SEL.panel).first()).toBeVisible();

            const headerIcon = page.locator(SEL.headerIcon).first();
            await expect(headerIcon).toBeVisible();
            await expect(headerIcon).toHaveAttribute('src', /.+/);
        } finally {
            await context.close();
        }
    });

    test('Bestehender Chat uebersteht Reload; Opener sichtbar', async ({browser}) => {
        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            await openChat(page, CMID);

            // Opener/Hinweiszeile ist immer sichtbar (bei leerem Chat das einzige Element).
            await expect(page.locator(SEL.hint).first()).toBeVisible();
            const before = await page.locator(SEL.messageItem).count();

            await page.reload({waitUntil: 'domcontentloaded'});
            await waitForAufgabenbotReady(page);
            await page.locator(SEL.launcher).first().click();
            await expect(page.locator(SEL.panel).first()).toBeVisible();

            await expect(page.locator(SEL.hint).first()).toBeVisible();
            const after = await page.locator(SEL.messageItem).count();
            expect(after).toBe(before);
        } finally {
            await context.close();
        }
    });

    test('Enter sendet, Shift+Enter Fuegt Zeilenumbruch ein', async ({browser}) => {
        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            await mockSendMessage(page);
            await openChat(page, CMID);
            const input = page.locator(SEL.input).first();

            // Shift+Enter: Zeilenumbruch, kein Versand.
            await input.click();
            await page.keyboard.type('Zeile1');
            await page.keyboard.press('Shift+Enter');
            await page.keyboard.type('Zeile2');
            await expect(input).toHaveValue('Zeile1\nZeile2');
            const idleCount = await page.locator(SEL.messageItem).count();

            // Enter auf leerem Input tut nichts.
            await input.fill('');
            await page.keyboard.press('Enter');
            await page.waitForTimeout(300);
            await expect(page.locator(SEL.messageItem)).toHaveCount(idleCount);

            // Enter sendet: Schueler-Bubble + (gemockte) Bot-Antwort.
            const studentBefore = await page.locator(SEL.studentMessage).count();
            const botBefore = await page.locator(SEL.botMessage).count();
            await input.fill('Hallo Mock');
            await page.keyboard.press('Enter');
            await expect(page.locator(SEL.studentMessage)).toHaveCount(studentBefore + 1);
            await expect(page.locator(SEL.botMessage)).toHaveCount(botBefore + 1, {timeout: 10000});
        } finally {
            await context.close();
        }
    });

    test('Textarea waechst mit und ist gedeckelt', async ({browser}) => {
        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            await openChat(page, CMID);
            const input = page.locator(SEL.input).first();
            await input.click();

            const before = (await input.boundingBox())?.height ?? 0;
            await input.fill(['1', '2', '3', '4', '5', '6', '7', '8', '9', '10'].join('\n'));
            const after = (await input.boundingBox())?.height ?? 0;

            expect(after).toBeGreaterThan(before);
            // Deckelung: Inhalt scrollt, statt unbegrenzt zu wachsen (max. 4 Zeilen).
            const capped = await input.evaluate((el) => el.scrollHeight > el.clientHeight);
            expect(capped).toBe(true);
        } finally {
            await context.close();
        }
    });

    test('Ladezustand zwischen Frage und Antwort', async ({browser}) => {
        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            await mockSendMessage(page, {delayMs: 1000});
            await openChat(page, CMID);
            const input = page.locator(SEL.input).first();

            await input.fill('Lade-Test');
            await page.keyboard.press('Enter');

            await expect(page.locator(SEL.loading).first()).toBeVisible();
            await expect(page.locator(SEL.loading).first()).toBeHidden({timeout: 10000});
            await expect(page.locator(SEL.botMessage).first()).toBeVisible();
        } finally {
            await context.close();
        }
    });

    test('Kopieren-Button uebernimmt Bot-Text in die Zwischenablage', async ({browser}) => {
        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            await mockSendMessage(page);
            await openChat(page, CMID);

            const botBefore = await page.locator(SEL.botMessage).count();
            const input = page.locator(SEL.input).first();
            await input.fill('Copy-Test');
            await page.keyboard.press('Enter');

            await expect(page.locator(SEL.botMessage)).toHaveCount(botBefore + 1, {timeout: 10000});
            const bot = page.locator(SEL.botMessage).last();

            const copyBtn = bot.locator(SEL.copyButton);
            const targetSelector = await copyBtn.getAttribute('data-clipboard-target');
            expect(targetSelector).toMatch(/aufgabenbot-message-content-/);

            const targetEl = page.locator(targetSelector!);
            const targetText = await targetEl.textContent();
            expect(targetText).toContain('Playwright-Mock-Antwort');

            await bot.hover();
            await expect(copyBtn).toBeVisible();
            await copyBtn.click();

            // Issue #139: Der Klick muss den Antworttext tatsaechlich in die
            // Zwischenablage legen (core/copy_to_clipboard, frische Antwort).
            const clipboard = await page.evaluate(() => navigator.clipboard.readText());
            expect(clipboard).toContain('Playwright-Mock-Antwort');
        } finally {
            await context.close();
        }
    });

    test('Kopieren-Button funktioniert nach Reload mit persistierten Antworten', async ({browser}) => {
        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            await openChat(page, CMID);
            test.skip(
                await page.locator(SEL.botMessage).count() === 0,
                'Konfigurierter Aufgabenchat enthaelt keine persistierte Bot-Antwort'
            );

            await page.reload({waitUntil: 'domcontentloaded'});
            await waitForAufgabenbotReady(page);
            await page.locator(SEL.launcher).first().click();
            await expect(page.locator(SEL.panel).first()).toBeVisible();

            const bot = page.locator(SEL.botMessage).last();
            const expected = await bot.locator('.aufgabenbot-message-text').innerText();
            const copyBtn = bot.locator(SEL.copyButton);
            await bot.hover();
            await expect(copyBtn).toBeVisible();
            await copyBtn.click();

            // Issue #139: identisches Copy-Verhalten nach Reload (persistierte Antwort).
            const clipboard = await page.evaluate(() => navigator.clipboard.readText());
            expect(clipboard).toBe(expected);
        } finally {
            await context.close();
        }
    });

    test('Bild-Anhang: Vorschau, Entfernen und Versand', async ({browser}) => {
        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            await mockSendMessage(page);
            await openChat(page, CMID);
            test.skip(
                await page.locator(SEL.uploadInput).count() === 0,
                'Aufgabenprofil-Upload-Modus ist im Scope off'
            );

            const preview = page.locator(SEL.attachmentPreview).first();
            await page.locator(SEL.uploadInput).first().setInputFiles({
                name: 'pixel.png',
                mimeType: 'image/png',
                buffer: pixelPng(),
            });

            await expect(preview).toBeVisible();
            await expect(page.locator(SEL.attachmentThumb).first()).toHaveAttribute('src', /^data:image\/jpeg/);
            await expect(page.locator(SEL.attachmentLabel).first()).not.toHaveText('');

            // Versand zeigt den Anhang in der Schueler-Bubble.
            const input = page.locator(SEL.input).first();
            await input.fill('Mit Anhang');
            await page.keyboard.press('Enter');
            await expect(
                page.locator(`${SEL.studentMessage} ${SEL.messageAttachment}`).first()
            ).toBeVisible({timeout: 10000});

            // Entfernen blendet die Vorschau wieder aus (neuer Kontext davor).
            await page.reload({waitUntil: 'domcontentloaded'});
            await waitForAufgabenbotReady(page);
            await page.locator(SEL.launcher).first().click();
            await page.locator(SEL.uploadInput).first().setInputFiles({
                name: 'pixel.png',
                mimeType: 'image/png',
                buffer: pixelPng(),
            });
            await expect(page.locator(SEL.attachmentPreview).first()).toBeVisible();
            await page.locator(SEL.attachmentRemove).first().click();
            await expect(page.locator(SEL.attachmentPreview).first()).toBeHidden();
        } finally {
            await context.close();
        }
    });

    test('PDF-Anhang: Vorschau rendert erste Seite', async ({browser}) => {
        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            await openChat(page, CMID);
            const uploadButton = page.locator(SEL.uploadButton).first();
            test.skip(
                await uploadButton.count() === 0
                    || (await uploadButton.getAttribute('data-allows-pdf')) !== '1',
                'PDF-Anhaenge sind im Scope nicht erlaubt'
            );

            await page.locator(SEL.uploadInput).first().setInputFiles({
                name: 'seite.pdf',
                mimeType: 'application/pdf',
                buffer: minimalSinglePagePdf(),
            });

            await expect(page.locator(SEL.attachmentPreview).first()).toBeVisible({timeout: 20000});
            await expect(page.locator(SEL.attachmentThumb).first()).toHaveAttribute('src', /^data:image\/jpeg/);
        } finally {
            await context.close();
        }
    });

    test('Ein-Anhang-Grenze: zweite Auswahl ersetzt den Anhang statt zu stapeln', async ({browser}) => {
        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            await mockSendMessage(page);
            await openChat(page, CMID);
            test.skip(
                await page.locator(SEL.uploadInput).count() === 0,
                'Aufgabenprofil-Upload-Modus ist im Scope off'
            );

            const preview = page.locator(SEL.attachmentPreview).first();
            await page.locator(SEL.uploadInput).first().setInputFiles({
                name: 'pixel.png',
                mimeType: 'image/png',
                buffer: pixelPng(),
            });
            await expect(preview).toBeVisible();

            // V1: max. ein Anhang pro Nachricht — eine zweite Auswahl ersetzt den
            // einen Anhang (single pending + einzelne Vorschau-Region), statt einen
            // zweiten Anhang zu stapeln.
            await page.locator(SEL.uploadInput).first().setInputFiles({
                name: 'pixel2.png',
                mimeType: 'image/png',
                buffer: pixelPng(),
            });
            await expect(preview).toBeVisible();
            await expect(page.locator(SEL.attachmentPreview)).toHaveCount(1);
            await expect(page.locator(SEL.attachmentThumb)).toHaveCount(1);
            await expect(page.locator(SEL.attachmentThumb).first()).toHaveAttribute('src', /^data:image\/jpeg/);
        } finally {
            await context.close();
        }
    });

    test('Auswahl, Einfuegen und Drag-and-drop loesen die Vorschau unveraendert aus', async ({browser}) => {
        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            await openChat(page, CMID);
            test.skip(
                await page.locator(SEL.uploadInput).count() === 0,
                'Aufgabenprofil-Upload-Modus ist im Scope off'
            );

            const base64 = pixelPng().toString('base64');
            const root = page.locator(SEL.root).first();
            const preview = page.locator(SEL.attachmentPreview).first();

            // Auswahl ueber den Datei-Dialog (bestehender Pfad).
            await page.locator(SEL.uploadInput).first().setInputFiles({
                name: 'pixel.png',
                mimeType: 'image/png',
                buffer: pixelPng(),
            });
            await expect(preview).toBeVisible();
            await page.locator(SEL.attachmentRemove).first().click();
            await expect(preview).toBeHidden();

            // Drag-and-drop: synthetisches drop-Event mit einer Datei auf dem Widget.
            await root.evaluate(async (el, b64) => {
                const bytes = Uint8Array.from(atob(b64), (c) => c.charCodeAt(0));
                const file = new File([bytes], 'pixel.png', {type: 'image/png'});
                const dt = new DataTransfer();
                dt.items.add(file);
                el.dispatchEvent(new DragEvent('drop', {bubbles: true, cancelable: true, dataTransfer: dt}));
            }, base64);
            await expect(preview).toBeVisible({timeout: 20000});
            await page.locator(SEL.attachmentRemove).first().click();
            await expect(preview).toBeHidden();

            // Einfuegen: synthetisches paste-Event mit einer Datei auf dem Widget.
            await root.evaluate(async (el, b64) => {
                const bytes = Uint8Array.from(atob(b64), (c) => c.charCodeAt(0));
                const file = new File([bytes], 'pixel.png', {type: 'image/png'});
                const dt = new DataTransfer();
                dt.items.add(file);
                el.dispatchEvent(new ClipboardEvent('paste', {bubbles: true, cancelable: true, clipboardData: dt}));
            }, base64);
            await expect(preview).toBeVisible({timeout: 20000});
        } finally {
            await context.close();
        }
    });

    test('Bestandsanhang ist nach der Migration unveraendert sichtbar (Issue #115)', async ({browser}) => {
        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            await openChat(page, CMID);

            // Sichtbares Ergebnis der Bestandsmigration (Issue #115): ein vor dem
            // Upgrade hochgeladener Anhang wird unveraendert aus der Anhangablage
            // gerendert. Der Upgrade-Schritt selbst ist PHPUnit-Sache; hier wird nur
            // das sichtbare Resultat geprueft. Gibt es im konfigurierten Aufgabenchat
            // keine Nachricht mit Anhang, ueberspringt der Check sauber statt zu
            // scheitern.
            const attachments = page.locator(`${SEL.messageItem} ${SEL.messageAttachment}`);
            test.skip(
                await attachments.count() === 0,
                'Konfigurierter Aufgabenchat enthaelt keine Nachricht mit Anhang'
            );

            const count = await attachments.count();
            for (let i = 0; i < count; i++) {
                const img = attachments.nth(i);
                await expect(img).toBeVisible();
                await expect(img).toHaveAttribute('src', /^data:/);
            }
        } finally {
            await context.close();
        }
    });

    test('Alle Ansichtsmodi werden angewandt', async ({browser}) => {
        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            await openChat(page, CMID);
            const root = page.locator(SEL.root).first();

            for (const mode of ['openfull', 'dockright', 'dockleft', 'window']) {
                await page.evaluate(() => {
                    const toggles = document.querySelectorAll('.aufgabenbot-header-actions button[data-bs-toggle="dropdown"]');
                    (toggles[1] as HTMLElement)?.click();
                });
                await page.waitForTimeout(300);
                await page.evaluate((m) => {
                    const btn = document.querySelector(`[data-action="aufgabenbot-view"][data-view-mode="${m}"]`);
                    (btn as HTMLElement)?.click();
                }, mode);
                await expect(root).toHaveAttribute('data-view-mode', mode);
                await expect(page.locator('body')).toHaveClass(new RegExp(bodyClass(mode)));
                // Dock-Modi verbergen den eigenen Menüeintrag (bestehendes Verhalten, jetzt reaktiv).
                if (mode === 'dockright' || mode === 'dockleft') {
                    await expect(page.locator(viewButton(mode))).toHaveAttribute('hidden', '');
                }
            }
            // Im Fenstermodus sind alle Einträge wieder sichtbar.
            await expect(page.locator(viewButton('dockright'))).not.toHaveAttribute('hidden', '');
            await expect(page.locator(viewButton('dockleft'))).not.toHaveAttribute('hidden', '');
        } finally {
            await context.close();
        }
    });

    test('Window-Modus: Fenster waechst mit Nachrichten bis zum Viewport-Deckel (Issue #133)', async ({browser}) => {
        // Festes Viewport: Deckel ist calc(100vh - 8rem) = 900 - 128 = 772px.
        const context = await newRoleContext(browser, 'student1', {viewport: {width: 1280, height: 900}});
        const page = await context.newPage();
        try {
            await openChat(page, CMID);
            const root = page.locator(SEL.root).first();
            if (await root.getAttribute('data-view-mode') !== 'window') {
                await page.evaluate(() => {
                    const toggles = document.querySelectorAll('.aufgabenbot-header-actions button[data-bs-toggle="dropdown"]');
                    (toggles[1] as HTMLElement)?.click();
                });
                await page.waitForTimeout(300);
                await page.evaluate(() => {
                    const btn = document.querySelector('[data-action="aufgabenbot-view"][data-view-mode="window"]');
                    (btn as HTMLElement)?.click();
                });
            }
            await expect(root).toHaveAttribute('data-view-mode', 'window');

            // Reines CSS-Layout: Nachrichtenliste leeren und Zaehlungen injizieren
            // (kein AI-Call, nichts persistiert — DOM-Mutation genuegt).
            const setMessages = (count: number) => page.evaluate((n) => {
                const list = document.querySelector('[data-region="aufgabenbot-messages"]')!;
                list.innerHTML = '';
                for (let i = 0; i < n; i++) {
                    const li = document.createElement('li');
                    li.className = 'aufgabenbot-message aufgabenbot-message-student';
                    const content = document.createElement('div');
                    content.className = 'aufgabenbot-message-content';
                    const body = document.createElement('div');
                    body.className = 'aufgabenbot-message-body';
                    const text = document.createElement('div');
                    text.className = 'aufgabenbot-message-text';
                    text.textContent = `Playwright-Nachricht ${i + 1} fuer den Hoehen-Test.`;
                    body.appendChild(text);
                    content.appendChild(body);
                    li.appendChild(content);
                    list.appendChild(li);
                }
            }, count);
            const measure = () => page.evaluate(() => {
                const panel = document.querySelector('[data-region="aufgabenbot-panel"]')!;
                const messages = document.querySelector('[data-region="aufgabenbot-messages"]')!;
                const header = document.querySelector('.aufgabenbot-header')!;
                const form = document.querySelector('[data-region="aufgabenbot-form"]')!;
                const box = (el: Element) => el.getBoundingClientRect();
                return {
                    panel: box(panel).height,
                    panelTop: box(panel).top,
                    panelBottom: box(panel).bottom,
                    scrolls: messages.scrollHeight > messages.clientHeight + 1,
                    headerTop: box(header).top,
                    formBottom: box(form).bottom,
                };
            });

            // Boden: wenige Nachrichten halten das Fenster auf min-height 500px.
            await setMessages(2);
            let sizes = await measure();
            expect(Math.abs(sizes.panel - 500)).toBeLessThanOrEqual(2);
            expect(sizes.scrolls).toBe(false);

            // Wachstum: mehr Nachrichten machen das Fenster hoeher, unter dem Deckel.
            await setMessages(12);
            sizes = await measure();
            expect(sizes.panel).toBeGreaterThan(500);
            expect(sizes.panel).toBeLessThan(772);
            expect(sizes.scrolls).toBe(false);

            // Deckel: sehr viele Nachrichten enden bei calc(100vh - 8rem); die
            // Liste scrollt, Header und Formular bleiben sichtbar.
            await setMessages(40);
            sizes = await measure();
            expect(Math.abs(sizes.panel - 772)).toBeLessThanOrEqual(2);
            expect(sizes.scrolls).toBe(true);
            expect(sizes.headerTop).toBeGreaterThanOrEqual(sizes.panelTop - 1);
            expect(sizes.formBottom).toBeLessThanOrEqual(sizes.panelBottom + 1);

            // Regression: dockright bleibt inset-bestimmt (top: 56px, bottom: 0),
            // gedeckelt vom basisseitigen max-height calc(100vh - 10rem) — beides
            // bestehendes Verhalten, vom Window-Fix unberuehrt.
            await page.evaluate(() => {
                const toggles = document.querySelectorAll('.aufgabenbot-header-actions button[data-bs-toggle="dropdown"]');
                (toggles[1] as HTMLElement)?.click();
            });
            await page.waitForTimeout(300);
            await page.evaluate(() => {
                const btn = document.querySelector('[data-action="aufgabenbot-view"][data-view-mode="dockright"]');
                (btn as HTMLElement)?.click();
            });
            await expect(root).toHaveAttribute('data-view-mode', 'dockright');
            sizes = await measure();
            const dockExpected = Math.min(900 - 56, 900 - 160);
            expect(Math.abs(sizes.panel - dockExpected)).toBeLessThanOrEqual(2);
            expect(sizes.scrolls).toBe(true);
        } finally {
            await context.close();
        }
    });

    test('Tageslimit erreicht sperrt Input und Send', async ({browser}) => {
        test.setTimeout(120000);
        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            await mockSendMessage(page);
            await openChat(page, CMID);

            const usage = page.locator(SEL.usageInfo).first();
            test.skip(await usage.count() === 0, 'Tageszähler ist für diese Rolle ausgeblendet');

            const {used, limit} = await readAllowance(page);
            test.skip(limit <= 0, 'Kein Tageslimit konfiguriert');

            const input = page.locator(SEL.input).first();
            const send = page.locator(SEL.send).first();

            if (used >= limit) {
                await expect(input).toBeDisabled();
                await expect(send).toBeDisabled();
                return;
            }

            // Mit gemockten Sends (kein AI-Call, nichts persistiert) bis an das Limit
            // senden — der Zähler steigt nach jeder Nachricht über incrementUsage.
            for (let next = used + 1; next <= limit; next++) {
                await input.fill(`Limit-Test ${next}`);
                await page.keyboard.press('Enter');
                await expect(usage).toHaveAttribute('data-used', String(next), {timeout: 10000});
            }

            await expect(usage).toHaveClass(/text-danger/);
            await expect(input).toBeDisabled();
            await expect(send).toBeDisabled();

            // Issue #141: kein verzoegertes Re-Enable nach dem letzten
            // Sendevorgang — die Sperre durch das Limit bleibt stabil.
            await page.waitForTimeout(500);
            await expect(input).toBeDisabled();
            await expect(send).toBeDisabled();
        } finally {
            await context.close();
        }
    });

    test('Plenumsphase verdeckt den Chat und stellt ihn wieder her', async ({browser}) => {
        test.setTimeout(120000);
        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            await openChat(page, CMID);
            const panel = page.locator(SEL.panel).first();
            const overlay = page.locator(SEL.lockOverlay).first();

            await expect(panel).toHaveAttribute('data-locked', '0');
            await expect(overlay).toBeHidden();
            const messagesBefore = await page.locator(SEL.messageItem).count();

            // Lehrperson sperrt; das 5s-Polling des Widgets blendet das Overlay ein.
            await teacherSetLocked(browser, CMID, true);
            await expect(overlay).toBeVisible({timeout: 30000});
            await expect(panel).toHaveAttribute('data-locked', '1', {timeout: 30000});
            await expect(page.locator(SEL.input).first()).toBeDisabled();
            await expect(page.locator(SEL.send).first()).toBeDisabled();
            // Verlauf bleibt im DOM, ist aber vollstaendig verdeckt.
            await expect(page.locator(SEL.messageItem)).toHaveCount(messagesBefore);

            // Lehrperson entsperrt; der Chat wird wieder freigegeben.
            await teacherSetLocked(browser, CMID, false);
            await expect(overlay).toBeHidden({timeout: 30000});
            await expect(panel).toHaveAttribute('data-locked', '0', {timeout: 30000});
            await expect(page.locator(SEL.input).first()).toBeEnabled();
            await expect(page.locator(SEL.send).first()).toBeEnabled();
        } finally {
            await ensureUnlocked(browser, CMID).catch(() => undefined);
            await context.close();
        }
    });

    test('Launcher, Zahnrad und Plenumsphase-Shortcut sind Nachfahren von #page (Issue #110)', async ({browser}) => {
        const context = await newRoleContext(browser, 'teacher');
        const page = await context.newPage();
        try {
            await openActivity(page, CMID);
            await waitForAufgabenbotReady(page);

            const launcher = page.locator(SEL.launcher).first();
            await expect(launcher).toBeVisible({timeout: 20000});

            const isLauncherInPage = await launcher.evaluate(
                (el) => !!el.closest('#page')
            );
            expect(isLauncherInPage).toBe(true);

            const configIcon = page.locator(SEL.configIcon).first();
            if (await configIcon.count() > 0) {
                const isConfigInPage = await configIcon.evaluate(
                    (el) => !!el.closest('#page')
                );
                expect(isConfigInPage).toBe(true);
            }

            const plenums = page.locator(SEL.plenumsShortcut).first();
            if (await plenums.count() > 0) {
                const isPlenumsInPage = await plenums.evaluate(
                    (el) => !!el.closest('#page')
                );
                expect(isPlenumsInPage).toBe(true);
            }

            const isBodySibling = await page.evaluate(() => {
                const widgets = document.querySelectorAll('.local-ai-task-guide-aufgabenbot');
                for (const w of widgets) {
                    if (w.parentElement === document.body) {
                        return true;
                    }
                }
                return false;
            });
            expect(isBodySibling).toBe(false);
        } finally {
            await context.close();
        }
    });

    test('Plenumsphase-Shortcut oeffnet und schliesst das Panel (Issue #144)', async ({browser}) => {
        const context = await newRoleContext(browser, 'teacher');
        const page = await context.newPage();
        try {
            await openActivity(page, CMID);
            const toggle = page.locator(SEL.plenumsToggle).first();
            test.skip(
                await toggle.count() === 0,
                'Plenumsphase-Shortcut ist auf dieser Seite nicht sichtbar'
            );
            await waitForPlenumsphaseReady(page);

            const panel = page.locator(SEL.plenumsPanel).first();
            await expect(panel).toBeHidden();
            await expect(toggle).toHaveAttribute('aria-expanded', 'false');

            // Erster Klick oeffnet, zweiter schliesst — ohne das Lock-Formular
            // abzuschicken (keine Zustandsaenderung, kein AI-Call).
            await toggle.click();
            await expect(panel).toBeVisible();
            await expect(toggle).toHaveAttribute('aria-expanded', 'true');

            await toggle.click();
            await expect(panel).toBeHidden();
            await expect(toggle).toHaveAttribute('aria-expanded', 'false');
        } finally {
            await context.close();
        }
    });

    test('Drawer-Zustaende sitzen ohne :has()-Regeln (Issue #110)', async ({browser}) => {
        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            await openActivity(page, CMID);
            await waitForAufgabenbotReady(page);

            const launcher = page.locator(SEL.launcher).first();
            await expect(launcher).toBeVisible({timeout: 20000});

            // Ausgangszustand erzwingen (Drawer zu): Ohne diese Normalisierung
            // haengt das Ergebnis vom gespeicherten Drawer-Zustand des Nutzers
            // ab — die Blockleiste kann beim Laden bereits offen sein, dann waere
            // der Basiswert schon der Drawer-Wert und der Vergleich nichtssagend.
            await page.evaluate(() => {
                document.querySelector('#page')?.classList.remove('show-drawer-right');
            });

            const baseRight = await launcher.evaluate((el) => {
                return window.getComputedStyle(el.closest('.local-ai-task-guide-aufgabenbot')!).right;
            });

            await page.evaluate(() => {
                document.querySelector('#page')?.classList.add('show-drawer-right');
            });

            const drawerRight = await launcher.evaluate((el) => {
                return window.getComputedStyle(el.closest('.local-ai-task-guide-aufgabenbot')!).right;
            });

            expect(drawerRight).not.toBe(baseRight);

            await page.evaluate(() => {
                document.querySelector('#page')?.classList.remove('show-drawer-right');
            });
        } finally {
            await context.close();
        }
    });

    test('Desktop- und Mobile-Viewport-Screenshots', async ({browser}) => {
        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            await openChat(page, CMID);
            const panel = page.locator(SEL.panel).first();
            const shotDir = path.join(evidenceDir(), 'screenshots');
            fs.mkdirSync(shotDir, {recursive: true});

            await page.setViewportSize({width: 1280, height: 800});
            await panel.screenshot({path: path.join(shotDir, 'aufgabenchat-desktop.png')});

            await page.setViewportSize({width: 390, height: 844});
            await page.waitForTimeout(300);
            await panel.screenshot({path: path.join(shotDir, 'aufgabenchat-mobile.png')});

            expect(fs.existsSync(path.join(shotDir, 'aufgabenchat-desktop.png'))).toBe(true);
            expect(fs.existsSync(path.join(shotDir, 'aufgabenchat-mobile.png'))).toBe(true);
        } finally {
            await context.close();
        }
    });

    test('Kursformular: Haekchen unter KI-Funktionalitaeten, kein eigener Abschnitt (Issue #111)', async ({browser}) => {
        const context = await newRoleContext(browser, 'teacher');
        const page = await context.newPage();
        try {
            await page.goto(`/course/edit.php?id=${courseId()}`, {waitUntil: 'domcontentloaded'});

            const sharedSection = page.locator('#id_aitoolsheader');
            await expect(sharedSection).toBeAttached();

            // Der gemeinsame Abschnitt "KI-Funktionalitaeten" (idempotenter Helfer
            // von local_ai_manager, geteilt mit block_ai_chat) ist als spaete
            // Sektion im Kursformular standardmaessig eingeklappt — wie die anderen
            // Sektionen auch. Erst aufklappen, dann Sichtbarkeit pruefen.
            //
            // Die Collapse-Daten-API (data-bs-toggle) registriert theme_boost/loader
            // asynchron ueber RequireJS. Ohne diese Bereitschaft verpufft der Klick
            // auf den Sektions-Toggle (RACE), daher erst den Loader erwarten.
            await page.evaluate(() => new Promise((resolve) => {
                const req = (window as unknown as {
                    require?: (deps: string[], ok: () => void, err: () => void) => void;
                }).require;
                if (!req) {
                    resolve(false);
                    return;
                }
                req(['theme_boost/loader'], () => resolve(true), () => resolve(false));
            }));

            const toggle = sharedSection.getByRole('button').first();
            if (await toggle.count() > 0) {
                await toggle.click();
            }

            await expect(page.locator('#id_aitoolsheadercontainer')).toHaveClass(/show/);

            const checkbox = page.locator('#id_local_ai_task_guide_enabled');
            await expect(checkbox).toBeVisible({timeout: 20000});

            const isInSharedSection = await checkbox.evaluate(
                (el) => !!el.closest('#id_aitoolsheader')
            );
            expect(isInSharedSection).toBe(true);

            await expect(page.locator('#id_local_ai_task_guide_header')).toHaveCount(0);
        } finally {
            await context.close();
        }
    });
});
