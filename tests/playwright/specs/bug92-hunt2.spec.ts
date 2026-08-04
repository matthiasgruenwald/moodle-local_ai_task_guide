/**
 * Bug-Jagd #92 (zweite Runde): teacher-seitige Oberflaechen — Dashboard
 * (Schuelerchats-Sortierung/Master-Detail, Zusammenfassung), Kurs-Cockpit,
 * Profil-Editor. Deterministisch ohne AI-Kosten, nur Lese-Zugriffe plus
 * Screenshot-Evidenz.
 */
import fs from 'fs';
import path from 'path';
import {expect, test} from '@playwright/test';
import {activityIds, courseId, evidenceDir} from '../helpers/env';
import {newRoleContext} from '../helpers/moodle';

const CMID = activityIds()[0];

const shotDir = () => {
    const dir = path.join(evidenceDir(), 'hunt2');
    fs.mkdirSync(dir, {recursive: true});
    return dir;
};

test.describe('Bug-Jagd #92 Runde 2 @hunt2', () => {

    test('Zusammenfassung: gespeicherter Inhalt wird formatiert gerendert', async ({browser}) => {
        const context = await newRoleContext(browser, 'teacher');
        const page = await context.newPage();
        try {
            await page.goto(
                `/local/ai_task_guide/dashboard.php?cmid=${CMID}&tab=summary`,
                {waitUntil: 'domcontentloaded'}
            );
            const region = page.locator('[data-region="dashboard-summary"]').first();
            await expect(region).toBeVisible({timeout: 20000});

            const content = page.locator('.dashboard-summary-content').first();
            if (await content.count() === 0) {
                test.skip(true, 'keine Zusammenfassung fuer CMID gespeichert');
                return;
            }

            // BUG-VERDACHT: AI-Antwort liegt als HTML im Persistent; das Template
            // escaped es ({{content}}) → Lehrkraft sieht rohe Tags statt Formatierung.
            const raw = await content.innerHTML();
            const showsEscapedTags = (await content.textContent() ?? '').includes('<');
            await page.screenshot({path: path.join(shotDir(), 'summary-tab.png'), fullPage: false});
            expect(showsEscapedTags, `Summary zeigt rohes Markup: ${raw.slice(0, 120)}`).toBe(false);
        } finally {
            await context.close();
        }
    });

    test('Schuelerchats: Sortierung umschaltbar, Master-Detail mit Back-Link', async ({browser}) => {
        const context = await newRoleContext(browser, 'teacher');
        const page = await context.newPage();
        try {
            await page.goto(`/local/ai_task_guide/dashboard.php?cmid=${CMID}`, {waitUntil: 'domcontentloaded'});
            const sidebar = page.locator('[data-region="dashboard-chats-sidebar"]').first();
            await expect(sidebar).toBeVisible({timeout: 20000});

            const names = () => page.locator('.dashboard-chats-student-name').allTextContents();
            const before = await names();
            if (before.length < 2) {
                test.skip(true, 'zu wenige Schuelerchats fuer Sortier-Check');
                return;
            }

            await page.locator('.dashboard-chats-sortcontrol-link', {hasText: /Vorname|First/}).first().click();
            await page.waitForLoadState('domcontentloaded');
            await expect(page.locator('.dashboard-chats-sortcontrol-active').first()).toContainText(/Vorname|First/);
            const byFirstname = await names();
            expect([...byFirstname].sort((a, b) => a.localeCompare(b))).toEqual(byFirstname);

            await page.locator('.dashboard-chats-sortcontrol-link', {hasText: /Vorname|First/}).first().click();
            await page.waitForLoadState('domcontentloaded');
            const byFirstnameDesc = await names();
            expect([...byFirstnameDesc].sort((a, b) => b.localeCompare(a))).toEqual(byFirstnameDesc);

            await page.locator('.dashboard-chats-student-link').nth(1).click();
            await page.waitForLoadState('domcontentloaded');
            const detail = page.locator('[data-region="dashboard-chats-detail"]').first();
            await expect(detail).toBeVisible();
            const back = page.locator('.dashboard-chats-back').first();
            await expect(back).toHaveAttribute('href', /sortby=firstname&sortdir=desc/);

            // Back-Link ist laut CSS nur im schmalen Viewport sichtbar
            // (explizite Selektion → Detail statt Liste).
            await page.setViewportSize({width: 390, height: 844});
            await expect(back).toBeVisible({timeout: 10000});
            await page.screenshot({path: path.join(shotDir(), 'dashboard-chats.png')});
        } finally {
            await context.close();
        }
    });

    test('Cockpit: Status-Badges und Edit-Links', async ({browser}) => {
        const context = await newRoleContext(browser, 'teacher');
        const page = await context.newPage();
        try {
            await page.goto(`/local/ai_task_guide/course_cockpit.php?courseid=${courseId()}`, {
                waitUntil: 'domcontentloaded',
            });
            const table = page.locator('[data-region="course-cockpit"] table').first();
            await expect(table).toBeVisible({timeout: 20000});
            const rows = await page.locator('[data-region="course-cockpit"] tbody tr').count();
            expect(rows).toBeGreaterThan(0);
            const editlinks = page.locator('[data-region="course-cockpit"] a[href*="manage_profile.php?cmid="]');
            expect(await editlinks.count()).toBeGreaterThan(0);
            await page.screenshot({path: path.join(shotDir(), 'cockpit.png')});
        } finally {
            await context.close();
        }
    });

    test('Profil-Editor: Pruefen&verbessern-Button folgt dem Prompt-Feld', async ({browser}) => {
        const context = await newRoleContext(browser, 'teacher');
        const page = await context.newPage();
        try {
            await page.goto(`/local/ai_task_guide/manage_profile.php?cmid=${CMID}`, {
                waitUntil: 'domcontentloaded',
            });
            const prompt = page.locator('#id_prompt').first();
            await expect(prompt).toBeVisible({timeout: 20000});
            // promptimprove.js init laeuft asynchron ueber RequireJS — erst auf
            // den Init-Marker warten, sonst verpuffen die Input-Events (RACE).
            await expect(
                page.locator('.local-ai-task-guide-promptimprove-button[data-promptimprove-initialised="1"]').first()
            ).toBeAttached({timeout: 20000});
            const button = page.locator('.local-ai-task-guide-promptimprove-button [type="submit"]').first();

            const original = await prompt.inputValue();
            await prompt.fill('');
            await prompt.dispatchEvent('input');
            await expect(button).toBeDisabled();

            await prompt.fill('Testprompt fuer Button-State');
            await prompt.dispatchEvent('input');
            await expect(button).toBeEnabled();

            await prompt.fill(original);
            await page.screenshot({path: path.join(shotDir(), 'profile-editor.png')});
        } finally {
            await context.close();
        }
    });
});
