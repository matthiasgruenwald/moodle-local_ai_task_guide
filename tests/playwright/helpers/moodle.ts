/**
 * Moodle-Interaktionshelfer fuer die Playwright-Abnahme: Login, Oeffnen des
 * Aufgabenchat, ein budgetfreier Send-Mock auf Ajax-Ebene, Auslesen des
 * angezeigten Tageskontingents und der lehrergesteuerte Plenumsphase-Lock.
 */
import {Browser, BrowserContext, Page, expect} from '@playwright/test';
import {SEL} from './selectors';
import {Role, authStatePath, baseUrl} from './env';

/**
 * Log a role in through the standard Moodle login form.
 *
 * @param page The page.
 * @param role The account to log in.
 */
export async function login(page: Page, role: Role): Promise<void> {
    await page.goto('/login/index.php');
    await page.fill('#username', role.username);
    await page.fill('#password', role.password);
    await Promise.all([
        page.waitForURL((url) => !url.pathname.includes('/login/index.php'), {
            waitUntil: 'domcontentloaded',
            timeout: 30000,
        }),
        page.click('#loginbtn'),
    ]);
}

/**
 * Create a fresh browser context for a role from its stored auth state,
 * inheriting base URL and clipboard permissions.
 *
 * @param browser The browser.
 * @param roleName teacher / student1 / student2.
 * @param extra Extra context options (e.g. viewport).
 * @returns {Promise<BrowserContext>} the context
 */
export async function newRoleContext(
    browser: Browser,
    roleName: 'teacher' | 'student1' | 'student2',
    extra: object = {}
): Promise<BrowserContext> {
    return browser.newContext({
        baseURL: baseUrl(),
        storageState: authStatePath(roleName),
        permissions: ['clipboard-read', 'clipboard-write'],
        ...extra,
    });
}

/**
 * The scoped assignment activity page URL.
 *
 * @param cmid The course module id.
 * @returns {string} the path
 */
export function activityUrl(cmid: number): string {
    return `/mod/assign/view.php?id=${cmid}`;
}

/**
 * Open the activity page.
 *
 * @param page The page.
 * @param cmid The course module id.
 */
export async function openActivity(page: Page, cmid: number): Promise<void> {
    await page.goto(activityUrl(cmid), {waitUntil: 'domcontentloaded'});
}

/**
 * Wait until the Aufgabenbot AMD module has initialised (it attaches the click
 * listeners). The launcher button is server-rendered and visible immediately,
 * but the widget behaviour only exists once `init()` ran — in this environment
 * the combined RequireJS bundle needs a while to load, so we wait for the
 * explicit init marker instead of mere DOM visibility.
 *
 * @param page The page (activity page must be loaded).
 */
export async function waitForAufgabenbotReady(page: Page): Promise<void> {
    await expect(
        page.locator('[data-region="aufgabenbot"][data-aufgabenbot-initialised="1"]').first()
    ).toHaveCount(1, {timeout: 60000});
    // Send/upload loop is owned by the Reactive widget (#121); wait until it is wired,
    // otherwise the legacy handlers are already gated but the Reactive ones are not yet.
    await expect(
        page.locator('[data-region="aufgabenbot"][data-reactive-ready="1"]').first()
    ).toHaveCount(1, {timeout: 60000});
}

/**
 * Wait until the Plenumsphase-shortcut AMD module has initialised (attaches the
 * panel toggle listener) — same rationale as {@see waitForAufgabenbotReady}.
 *
 * @param page The page (activity page must be loaded).
 */
export async function waitForPlenumsphaseReady(page: Page): Promise<void> {
    await expect(
        page.locator('[data-region="plenumsphase-shortcut"][data-plenumsphase-shortcut-initialised="1"]').first()
    ).toHaveCount(1, {timeout: 60000});
}

/**
 * Open the activity page and expand the Aufgabenchat panel.
 *
 * @param page The page.
 * @param cmid The course module id.
 */
export async function openChat(page: Page, cmid: number): Promise<void> {
    await openActivity(page, cmid);
    await waitForAufgabenbotReady(page);
    const launcher = page.locator(SEL.launcher).first();
    await expect(launcher).toBeVisible({timeout: 20000});
    await launcher.click();
    await expect(page.locator(SEL.panel).first()).toBeVisible();
}

/** Options for the deterministic send mock. */
export interface MockOptions {
    /** Display HTML the mocked bot reply carries. */
    botHtml?: string;
    /** Artificial response delay (ms) so the loading state stays observable. */
    delayMs?: number;
}

/**
 * Intercept the Moodle ajax service so `local_ai_task_guide_send_message`
 * answers with a canned bot reply WITHOUT reaching the server — zero AI cost
 * and nothing persisted. All other ajax calls (e.g. the Plenumsphase poll)
 * pass through untouched.
 *
 * @param page The page.
 * @param opts Mock options.
 */
export async function mockSendMessage(page: Page, opts: MockOptions = {}): Promise<void> {
    const botHtml = opts.botHtml ?? '<p>Playwright-Mock-Antwort</p>';
    await page.route('**/lib/ajax/service.php*', async (route) => {
        const body = route.request().postData() ?? '';
        if (!body.includes('local_ai_task_guide_send_message')) {
            await route.continue();
            return;
        }
        if (opts.delayMs) {
            await new Promise((resolve) => setTimeout(resolve, opts.delayMs));
        }
        await route.fulfill({
            status: 200,
            contentType: 'application/json',
            body: JSON.stringify([{
                error: false,
                data: {
                    studentmessage: {
                        id: 900001,
                        sender: 'student',
                        message: '',
                        attachment: '',
                        attachmenttype: '',
                        timecreated: 0,
                    },
                    botmessage: {
                        id: 900002,
                        sender: 'bot',
                        message: botHtml,
                        attachment: '',
                        attachmenttype: '',
                        timecreated: 0,
                    },
                },
            }]),
        });
    });
}

/** The displayed daily allowance. */
export interface Allowance {
    used: number;
    limit: number;
    remaining: number;
}

/**
 * Read the student's DISPLAYED daily allowance from the usage counter.
 *
 * @param page The page (chat panel must be present in the DOM).
 * @returns {Promise<Allowance>} used / limit / remaining
 */
export async function readAllowance(page: Page): Promise<Allowance> {
    const info = page.locator(SEL.usageInfo).first();
    await expect(info).toBeVisible({timeout: 10000});
    const used = parseInt((await info.getAttribute('data-used')) ?? '0', 10);
    const limit = parseInt((await info.getAttribute('data-limit')) ?? '0', 10);
    return {used, limit, remaining: limit - used};
}

/**
 * Teacher-controlled Plenumsphase lock/unlock through the activity-page
 * shortcut form (scoped to one cmid). Idempotent per call. Uses the configured
 * teacher account from .playwright.env.
 *
 * @param browser The browser.
 * @param cmid The course module id.
 * @param lock True to start, false to end the Plenumsphase.
 */
export async function teacherSetLocked(
    browser: Browser,
    cmid: number,
    lock: boolean
): Promise<void> {
    const context = await newRoleContext(browser, 'teacher');
    const page = await context.newPage();
    try {
        await openActivity(page, cmid);
        if (await page.locator(SEL.plenumsToggle).count() === 0) {
            return;
        }
        await waitForPlenumsphaseReady(page);
        await page.locator(SEL.plenumsToggle).first().click();
        await expect(page.locator(SEL.plenumsPanel).first()).toBeVisible();
        const form = lock ? SEL.lockForm : SEL.unlockForm;
        const submit = page.locator(`${form} button[type="submit"]`).first();
        if (await submit.count() === 0) {
            // Already in the desired state (idempotent safety net).
            return;
        }
        await submit.click();
        await page.waitForLoadState('domcontentloaded');
    } finally {
        await context.close();
    }
}

/**
 * Ensure the activity is unlocked (safety net so a failed run never leaves
 * the scoped activity locked).
 *
 * @param browser The browser.
 * @param cmid The course module id.
 */
export async function ensureUnlocked(browser: Browser, cmid: number): Promise<void> {
    await teacherSetLocked(browser, cmid, false);
}
