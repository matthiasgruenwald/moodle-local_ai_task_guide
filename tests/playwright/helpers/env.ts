/**
 * Env-Loader fuer die lokale Playwright-Abnahme.
 *
 * Liest die gitignorierte `.playwright.env` am Plugin-Root und befuellt
 * `process.env`, ohne Werte je zu loggen/auszugeben (Runbook: Credentials
 * duerfen nie gedruckt, committet oder in ein Issue kopiert werden).
 */
import fs from 'fs';
import path from 'path';

const ENV_PATH = path.resolve(__dirname, '..', '..', '..', '.playwright.env');
const EVIDENCE_DIR = path.resolve(__dirname, '..', '..', '..', '.playwright');

let loaded = false;

/**
 * Parse `.playwright.env` (KEY=VALUE, #-Kommentare) into process.env, idempotent.
 */
export function loadEnv(): void {
    if (loaded) {
        return;
    }
    loaded = true;

    const raw = fs.readFileSync(ENV_PATH, 'utf8');
    for (const line of raw.split('\n')) {
        const trimmed = line.trim();
        if (trimmed === '' || trimmed.startsWith('#')) {
            continue;
        }
        const idx = trimmed.indexOf('=');
        if (idx === -1) {
            continue;
        }
        const key = trimmed.slice(0, idx).trim();
        let value = trimmed.slice(idx + 1).trim();
        if (
            (value.startsWith('"') && value.endsWith('"'))
            || (value.startsWith("'") && value.endsWith("'"))
        ) {
            value = value.slice(1, -1);
        }
        if (process.env[key] === undefined) {
            process.env[key] = value;
        }
    }
}

/**
 * Read a required env var or throw (never prints the value).
 *
 * @param key The env var name.
 * @returns {string} the value
 */
function requireVar(key: string): string {
    const value = process.env[key];
    if (value === undefined || value === '') {
        throw new Error(`Pflicht-Env-Var ${key} fehlt in .playwright.env`);
    }
    return value;
}

/** @returns {string} the configured Moodle base URL (ohne trailing slash). */
export function baseUrl(): string {
    return requireVar('BASE_URL').replace(/\/+$/, '');
}

/** @returns {number} the scoped course id. */
export function courseId(): number {
    return parseInt(requireVar('PLAYWRIGHT_COURSE_ID'), 10);
}

/** @returns {number[]} the two scoped assignment activity cmids. */
export function activityIds(): number[] {
    return requireVar('PLAYWRIGHT_ACTIVITY_IDS')
        .split(',')
        .map((part) => parseInt(part.trim(), 10))
        .filter((num) => !Number.isNaN(num));
}

/** @returns {string} the gitignored evidence dir (.playwright/). */
export function evidenceDir(): string {
    return EVIDENCE_DIR;
}

/**
 * Storage-state path for a role (gitignored under .playwright/auth/).
 *
 * @param roleName The role name.
 * @returns {string} absolute path
 */
export function authStatePath(roleName: string): string {
    return path.join(EVIDENCE_DIR, 'auth', `${roleName}.json`);
}

/** A configured Moodle account. */
export interface Role {
    name: string;
    username: string;
    password: string;
}

/**
 * Resolve one configured account (teacher / student1 / student2).
 *
 * @param name The role name.
 * @returns {Role} the account
 */
export function role(name: 'teacher' | 'student1' | 'student2'): Role {
    const upper = name.toUpperCase();
    return {
        name,
        username: requireVar(`PLAYWRIGHT_${upper}_USERNAME`),
        password: requireVar(`PLAYWRIGHT_${upper}_PASSWORD`),
    };
}

/** @returns {Role[]} all three configured accounts. */
export function roles(): Role[] {
    return [role('teacher'), role('student1'), role('student2')];
}
