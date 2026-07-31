/**
 * Stabile Selektoren fuer die Playwright-Abnahme.
 *
 * Spiegelt 1:1 die data-region/data-action-Selektoren aus den Reactive-Modulen
 * (amd/src/reactive_init.js, amd/src/components/) und amd/src/plenumsphase_shortcut.js
 * sowie die Klassennamen aus templates/aufgabenbot*.mustache — bewusst ohne neues
 * Markup, die Abnahme nutzt die vorhandene Naht.
 */
export const SEL = {
    root: '[data-region="aufgabenbot"]',
    launcher: '[data-action="aufgabenbot-toggle"]',
    launcherIcon: '.aufgabenbot-launcher .aufgabenbot-icon',
    panel: '[data-region="aufgabenbot-panel"]',
    headerIcon: '.aufgabenbot-header .aufgabenbot-header-icon',
    close: '[data-action="aufgabenbot-close"]',
    hint: '.aufgabenbot-hint',
    messages: '[data-region="aufgabenbot-messages"]',
    messageItem: '.aufgabenbot-message',
    studentMessage: '.aufgabenbot-message-student',
    botMessage: '.aufgabenbot-message-bot',
    messageAttachment: '.aufgabenbot-message-attachment',
    copyButton: '[data-action="copytoclipboard"]',
    form: '[data-region="aufgabenbot-form"]',
    input: '[data-region="aufgabenbot-input"]',
    send: '[data-action="aufgabenbot-send"]',
    loading: '[data-region="aufgabenbot-loading"]',
    lockOverlay: '[data-region="aufgabenbot-lock-overlay"]',
    usageInfo: '[data-region="aufgabenbot-usage-info"]',
    contextLength: '[data-region="aufgabenbot-context-length"]',
    viewsToggle: '.aufgabenbot-header-actions button:has(i.fa-window-restore)',
    uploadButton: '[data-action="aufgabenbot-upload"]',
    uploadInput: '[data-region="aufgabenbot-upload-input"]',
    attachmentPreview: '[data-region="aufgabenbot-attachment-preview"]',
    attachmentThumb: '[data-region="aufgabenbot-attachment-thumb"]',
    attachmentLabel: '[data-region="aufgabenbot-attachment-label"]',
    attachmentRemove: '[data-action="aufgabenbot-attachment-remove"]',
    configIcon: '[data-region="aufgabenbot-config-icon"]',
    plenumsShortcut: '[data-region="plenumsphase-shortcut"]',
    plenumsToggle: '[data-action="plenumsphase-shortcut-toggle"]',
    plenumsPanel: '[data-region="plenumsphase-shortcut-panel"]',
    lockForm: 'form:has(input[name="action"][value="lock"])',
    unlockForm: 'form:has(input[name="action"][value="unlock"])',
} as const;

/**
 * Selector for one view-mode menu item.
 *
 * @param mode One of window/openfull/dockright/dockleft.
 * @returns {string} the selector
 */
export function viewButton(mode: string): string {
    return `[data-action="aufgabenbot-view"][data-view-mode="${mode}"]`;
}

/**
 * Body class the widget sets for a view mode (mirror of VIEW_MODE_BODY_CLASSES).
 *
 * @param mode One of window/openfull/dockright/dockleft.
 * @returns {string} the body class
 */
export function bodyClass(mode: string): string {
    return `local-ai-task-guide-aufgabenbot-${mode}`;
}
