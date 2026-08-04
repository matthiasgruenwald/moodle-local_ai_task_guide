/**
 * Slice-E-Abnahme (Issue #141): Ein Owner fuer "Eingabe erlaubt" im Aufgabenchat.
 *
 * Ob Eingabefeld, Senden- und Upload-Button aktiv sind, leitet sich aus genau
 * einer Regel ab: keine Plenumsphase, Nachrichtenlimit nicht erreicht, kein
 * Sendevorgang aktiv — und wird von genau einer Stelle im Frontend gesetzt.
 *
 * Test 1 (ein Owner): instrumentalisiert die disabled-Setter der Bedienelemente
 * und faehrt Sende-, Sperr- und Entsperr-Uebergaenge; jeder Schreibzugriff muss
 * aus dem Inputgate-Modul kommen. Der Ajax-Call wird gemockt (kein AI-Call,
 * nichts persistiert); die Sperre entsteht ueber den Lock-Fehlerpfad der
 * sendMessage-Mutation, die Entsperrung kommt ueber den Plenumsphase-Status-Poll.
 *
 * Test 2 (Registrierungsreihenfolge): registriert die Komponenten in umgekehrter
 * Reihenfolge auf einem Klon des Widgets und geht die Regel einschliesslich der
 * Re-Enable-Races (Sendevorgang-Ende waehrend Sperre bzw. am Limit) durch —
 * das Verhalten darf sich nicht aendern.
 */
import {expect, test} from '@playwright/test';
import {activityIds} from '../helpers/env';
import {SEL} from '../helpers/selectors';
import {
    ensureUnlocked,
    newRoleContext,
    openChat,
    readAllowance,
} from '../helpers/moodle';

const CMID = activityIds()[0];

test.describe('Eingabe-Erlaubnis hat genau einen Owner (Issue #141)', () => {

    test('Genau eine Stelle setzt den Disabled-Zustand der Bedienelemente', async ({browser}) => {
        test.setTimeout(120000);
        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            await openChat(page, CMID);
            const panel = page.locator(SEL.panel).first();
            const overlay = page.locator(SEL.lockOverlay).first();
            const input = page.locator(SEL.input).first();
            const send = page.locator(SEL.send).first();

            // Ausgangszustand normalisieren: Eine Rest-Sperre aus einem
            // Vorlauf wuerde die Mock-Sends blockieren.
            if (await panel.getAttribute('data-locked') === '1') {
                await ensureUnlocked(browser, CMID);
                await expect(overlay).toBeHidden({timeout: 40000});
            }
            await expect(input).toBeEnabled({timeout: 40000});

            // Kontingent-Check (Runbook): zwei Mock-Sends muessen drin sein.
            const usage = page.locator(SEL.usageInfo).first();
            if (await usage.count() > 0) {
                const allowance = await readAllowance(page);
                test.skip(
                    allowance.limit > 0 && allowance.remaining < 2,
                    'Tageskontingent reicht nicht fuer zwei Mock-Sends'
                );
            }

            // Jeder Schreibzugriff auf die disabled-Property wird mit Stack
            // protokolliert — so laesst sich die schreibende Stelle beweisen.
            await page.evaluate(() => {
                (window as any).__issue141Writes = [];
                const instrument = (el: Element | null) => {
                    if (!el) {
                        return;
                    }
                    let proto = Object.getPrototypeOf(el);
                    let desc: PropertyDescriptor | undefined;
                    while (proto) {
                        desc = Object.getOwnPropertyDescriptor(proto, 'disabled');
                        if (desc) {
                            break;
                        }
                        proto = Object.getPrototypeOf(proto);
                    }
                    if (!desc || !desc.set || !desc.get) {
                        return;
                    }
                    const native = desc;
                    Object.defineProperty(el, 'disabled', {
                        get(this: HTMLElement) {
                            return native.get!.call(this);
                        },
                        set(this: HTMLElement, value: boolean) {
                            (window as any).__issue141Writes.push(new Error().stack ?? '');
                            native.set!.call(this, value);
                        },
                        configurable: true,
                    });
                };
                instrument(document.querySelector('[data-region="aufgabenbot-input"]'));
                instrument(document.querySelector('[data-action="aufgabenbot-send"]'));
                instrument(document.querySelector('[data-action="aufgabenbot-upload"]'));
            });

            // Send-Mock: Antwort 1 ist Erfolg, Antwort 2 ist der Plenumsphase-
            // Lock-Fehler — kein Serverkontakt, kein AI-Call.
            let sendCalls = 0;
            await page.route('**/lib/ajax/service.php*', async (route) => {
                const body = route.request().postData() ?? '';
                if (!body.includes('local_ai_task_guide_send_message')) {
                    await route.continue();
                    return;
                }
                sendCalls++;
                if (sendCalls === 1) {
                    await route.fulfill({
                        status: 200,
                        contentType: 'application/json',
                        body: JSON.stringify([{
                            error: false,
                            data: {
                                studentmessage: {
                                    id: 900001, sender: 'student', message: '',
                                    attachment: '', attachmenttype: '', timecreated: 0,
                                },
                                botmessage: {
                                    id: 900002, sender: 'bot', message: '<p>Playwright-Mock-Antwort</p>',
                                    attachment: '', attachmenttype: '', timecreated: 0,
                                },
                            },
                        }]),
                    });
                    return;
                }
                await route.fulfill({
                    status: 200,
                    contentType: 'application/json',
                    body: JSON.stringify([{
                        error: true,
                        exception: {errorcode: 'aufgabenbot_error_locked'},
                    }]),
                });
            });

            // Sendevorgang 1 (Erfolg): sending aktiv -> inaktiv, Zaehler steigt.
            const botBefore = await page.locator(SEL.botMessage).count();
            await input.fill('Owner-Test 1');
            await page.keyboard.press('Enter');
            await expect(page.locator(SEL.botMessage)).toHaveCount(botBefore + 1, {timeout: 10000});
            await expect(input).toBeEnabled();

            // Sendevorgang 2 (Lock-Fehler): Sperre wirkt sofort; waehrend und
            // nach dem Sendevorgang bleibt die Eingabe blockiert.
            await input.fill('Owner-Test 2');
            await page.keyboard.press('Enter');
            await expect(overlay).toBeVisible({timeout: 10000});
            await expect(panel).toHaveAttribute('data-locked', '1');
            await expect(input).toBeDisabled();
            await expect(send).toBeDisabled();

            // Entsperrung: serverseitig besteht keine Sperre, der Status-Poll
            // hebt die clientseitige Sperre zuverlaessig wieder auf.
            await expect(overlay).toBeHidden({timeout: 40000});
            await expect(panel).toHaveAttribute('data-locked', '0');
            await expect(input).toBeEnabled();
            await expect(send).toBeEnabled();
            expect(sendCalls).toBe(2);

            // Alle protokollierten Schreibzugriffe stammen von genau einer
            // Quellstelle (file:line:col des schreibenden Frames). Module
            // laufen hier im RequireJS-Combo-Bundle, daher der Nachweis ueber
            // die Schreibposition statt ueber den Modulnamen.
            const writes: string[] = await page.evaluate(() => (window as any).__issue141Writes);
            expect(writes.length).toBeGreaterThan(0);
            const writerFrames = writes.map((stack) => (stack.split('\n')[2] ?? '').trim());
            const sites = [...new Set(writerFrames.map((frame) => {
                const match = frame.match(/[^\s()]+:\d+:\d+/);
                return match ? match[0] : frame;
            }))];
            expect(sites).toHaveLength(1);

            // Die einzige Schreibstelle liegt im Inputgate-Modul: Im Fenster um
            // die Schreibposition (absolute Offset-Berechnung, da die Combo-Datei
            // mehrzeilige minifierte Module enthaelt) sitzen der Komponentennamen
            // und die disabled-Zuweisung.
            const parsed = sites[0].match(/^(.+):(\d+):(\d+)$/);
            expect(parsed).not.toBeNull();
            const attribution = await page.evaluate(async ([url, lineNo, colNo]) => {
                const text = await (await fetch(url)).text();
                const lines = text.split('\n');
                let offset = 0;
                const line = parseInt(lineNo, 10) - 1;
                for (let i = 0; i < line; i++) {
                    offset += lines[i].length + 1;
                }
                offset += parseInt(colNo, 10);
                return {
                    hasComponentName: text.slice(Math.max(0, offset - 3000), offset + 3000).includes('aufgabenbot_inputgate'),
                    nearWrite: text.slice(Math.max(0, offset - 200), offset + 80).includes('.disabled'),
                };
            }, [parsed![1], parsed![2], parsed![3]]);
            expect(attribution.hasComponentName).toBe(true);
            expect(attribution.nearWrite).toBe(true);
        } finally {
            await ensureUnlocked(browser, CMID).catch(() => undefined);
            await context.close();
        }
    });

    test('Umgekehrte Komponenten-Registrierungsreihenfolge aendert kein Verhalten', async ({browser}) => {
        const context = await newRoleContext(browser, 'student1');
        const page = await context.newPage();
        try {
            await openChat(page, CMID);

            const steps = await page.evaluate(async (cmid) => {
                const w = window as any;
                const mods: any[] = await new Promise((resolve, reject) => {
                    w.require([
                        'core/reactive',
                        'core/event_dispatcher',
                        'local_ai_task_guide/components/chat',
                        'local_ai_task_guide/components/lockoverlay',
                        'local_ai_task_guide/components/inputgate',
                        'local_ai_task_guide/components/usageinfo',
                        'local_ai_task_guide/components/viewmode',
                    ], (...loaded: any[]) => resolve(loaded), reject);
                });
                const [reactiveMod, dispatcher, chatMod, lockMod, gateMod, usageMod, viewMod] = mods;
                // Rollup gibt bei Default-Exports die Klasse selbst als Modulwert
                // zurueck; der ESM-Interop-Fall liefert {default: Klasse}.
                const componentClass = (mod: any) => (typeof mod === 'function' ? mod : mod.default);

                const realRoot = document.querySelector(
                    `[data-region="aufgabenbot"][data-cmid="${cmid}"]`
                ) as HTMLElement;
                const clone = realRoot.cloneNode(true) as HTMLElement;
                clone.removeAttribute('data-reactive-initialised');
                clone.removeAttribute('data-reactive-ready');
                clone.style.cssText = 'position:fixed;left:-9999px;top:0;';
                document.body.appendChild(clone);

                const eventName = 'local_ai_task_guide_issue141_order';
                const reactive = new reactiveMod.Reactive({
                    name: 'issue141_order_probe',
                    eventName,
                    eventDispatch: (detail: object, container: HTMLElement) => {
                        return dispatcher.dispatchEvent(eventName, detail, container);
                    },
                    target: clone,
                    mutations: {
                        refreshLockStatus: () => undefined,
                        set: (stateManager: any, patch: Record<string, any>) => {
                            const state = stateManager.state;
                            stateManager.setReadOnly(false);
                            Object.entries(patch).forEach(([key, value]) => {
                                if (key === 'sending') {
                                    state.sending.active = value;
                                } else {
                                    state.config[key] = value;
                                }
                            });
                            stateManager.setReadOnly(true);
                        },
                    },
                    state: {
                        config: {
                            cmid: 0, locked: false, lockeduntil: 0, uploadmode: 'off',
                            dailylimit: 3, dailyused: 0, limitreached: false, contextlength: 1,
                            viewmode: 'window', panelopen: false,
                        },
                        messages: {},
                        sending: {active: false, lastMessage: ''},
                        attachment: {datauri: '', attachmenttype: ''},
                    },
                });

                // Umgekehrte Reihenfolge (produktion: Chat, LockOverlay,
                // Inputgate, Usageinfo, Viewmode).
                new (componentClass(viewMod))({element: clone, reactive});
                new (componentClass(usageMod))({element: clone, reactive});
                new (componentClass(gateMod))({element: clone, reactive});
                new (componentClass(lockMod))({element: clone, reactive});
                new (componentClass(chatMod))({element: clone, reactive});

                const input = clone.querySelector('[data-region="aufgabenbot-input"]') as HTMLTextAreaElement;
                const send = clone.querySelector('[data-action="aufgabenbot-send"]') as HTMLButtonElement;
                const overlay = clone.querySelector('[data-region="aufgabenbot-lock-overlay"]') as HTMLElement;

                const tick = () => new Promise((resolve) => setTimeout(resolve, 100));
                await tick();
                // Die Limit-Schritte setzen dailyused und den abgeleiteten
                // limitreached-Wert gemeinsam, wie es incrementUsage tut
                // (Issue #153): das Input-Gate liest nur den abgeleiteten Wert.
                const sequence: Array<{label: string; patch: Record<string, any>}> = [
                    {label: 'initial', patch: {}},
                    {label: 'sperre', patch: {locked: true}},
                    {label: 'entsperrt', patch: {locked: false}},
                    {label: 'limit', patch: {dailyused: 3, limitreached: true}},
                    {label: 'unterLimit', patch: {dailyused: 0, limitreached: false}},
                    {label: 'sendenAktiv', patch: {sending: true}},
                    {label: 'sperreWaehrendSenden', patch: {locked: true}},
                    {label: 'sendenEndeGesperrt', patch: {sending: false}},
                    {label: 'entsperrtNachSenden', patch: {locked: false}},
                    {label: 'limitSenden', patch: {dailyused: 3, limitreached: true, sending: true}},
                    {label: 'sendenEndeLimit', patch: {sending: false}},
                    {label: 'limitFrei', patch: {dailyused: 0, limitreached: false}},
                ];
                const results: Array<{label: string; input: boolean; send: boolean; overlay: boolean}> = [];
                for (const {label, patch} of sequence) {
                    await reactive.dispatch('set', patch);
                    await tick();
                    results.push({
                        label,
                        input: input.disabled,
                        send: send.disabled,
                        overlay: !overlay.hasAttribute('hidden'),
                    });
                }
                clone.remove();
                return results;
            }, CMID);

            // [label, input-disabled, send-disabled, overlay-sichtbar]
            const expected: Array<[string, boolean, boolean, boolean]> = [
                ['initial', false, false, false],
                ['sperre', true, true, true],
                ['entsperrt', false, false, false],
                ['limit', true, true, false],
                ['unterLimit', false, false, false],
                ['sendenAktiv', true, true, false],
                ['sperreWaehrendSenden', true, true, true],
                // Re-Enable-Race: Sendevorgang-Ende darf eine bestehende
                // Sperre bzw. ein erreichtes Limit nicht aufheben.
                ['sendenEndeGesperrt', true, true, true],
                ['entsperrtNachSenden', false, false, false],
                ['limitSenden', true, true, false],
                ['sendenEndeLimit', true, true, false],
                ['limitFrei', false, false, false],
            ];
            expect(steps.map((step) => step.label)).toEqual(expected.map(([label]) => label));
            expected.forEach(([label, inputDisabled, sendDisabled, overlayVisible], index) => {
                expect(steps[index].input, `${label}: Eingabe`).toBe(inputDisabled);
                expect(steps[index].send, `${label}: Senden`).toBe(sendDisabled);
                expect(steps[index].overlay, `${label}: Overlay`).toBe(overlayVisible);
            });
        } finally {
            await context.close();
        }
    });
});
