/**
 * Lokale Playwright-Konfiguration fuer die Aufgabenchat-Abnahme (Issue #106).
 *
 * - baseURL + Accounts kommen aus der gitignorierten .playwright.env (Loader
 *   gibt keine Werte aus).
 * - Saemtliche Evidenz (Traces, Videos, Failure-Screenshots, HTML-Report,
 *   Auth-States, Viewport-Screenshots) landet unter .playwright/ (gitignored),
 *   nie im Repo.
 * - Ein `setup`-Projekt erzeugt die Login-States; das `chromium`-Projekt haengt
 *   davon ab. Deterministische Specs laufen ohne AI-Kosten (Send-Mock auf
 *   Ajax-Ebene); der echte AI-Check ist mit @live-ai getaggt und budgetiert.
 */
import path from 'path';
import {defineConfig} from '@playwright/test';
import {baseUrl, evidenceDir, loadEnv} from './helpers/env';

loadEnv();

const EVIDENCE = evidenceDir();

export default defineConfig({
    testDir: '.',
    outputDir: path.join(EVIDENCE, 'test-results'),
    fullyParallel: false,
    workers: 1,
    retries: 0,
    timeout: 120000,
    reporter: [
        ['list'],
        ['html', {outputFolder: path.join(EVIDENCE, 'report'), open: 'never'}],
    ],
    use: {
        baseURL: baseUrl(),
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        video: 'retain-on-failure',
        permissions: ['clipboard-read', 'clipboard-write'],
    },
    projects: [
        {
            name: 'setup',
            testMatch: /auth\.setup\.ts/,
        },
        {
            name: 'chromium',
            testMatch: /specs[\/].*\.spec\.ts/,
            dependencies: ['setup'],
            use: {
                browserName: 'chromium',
            },
        },
    ],
});
