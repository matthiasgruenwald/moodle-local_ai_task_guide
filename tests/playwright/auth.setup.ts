/**
 * Auth-Setup: loggt die drei konfigurierten Accounts einmalig ein und speichert
 * die Session-States unter .playwright/auth/ (gitignored), damit die Specs sie
 * ohne erneuten Login nutzen koennen.
 */
import fs from 'fs';
import path from 'path';
import {expect, test as setup} from '@playwright/test';
import {authStatePath, roles} from './helpers/env';
import {login} from './helpers/moodle';

for (const account of roles()) {
    setup(`login ${account.name}`, async ({browser}) => {
        const context = await browser.newContext();
        const page = await context.newPage();

        await login(page, account);

        // Sanity: nicht mehr auf dem Login-Formular (Credentials akzeptiert).
        await expect(page.locator('#loginbtn')).toHaveCount(0);

        const statePath = authStatePath(account.name);
        fs.mkdirSync(path.dirname(statePath), {recursive: true});
        await context.storageState({path: statePath});
        await context.close();
    });
}
