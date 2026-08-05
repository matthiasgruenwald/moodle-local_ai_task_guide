// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Attachment component (Issue #166): owns the attachment affordances of the
 * Aufgabenchat — upload button/file input, the remove affordance, paste/drop
 * acceptance and the preview rendered from the pending attachment state.
 * Files go to the uploadAttachment mutation; processing failures surface as
 * a localized notification owned by the upload pipeline itself (Issue #152),
 * so this component stays error-display-free like every other caller.
 *
 * @module     local_ai_task_guide/components/attachment
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {BaseComponent} from 'core/reactive';
import {get_string as getString} from 'core/str';
import {ATTACHMENT_TYPES, SELECTORS} from 'local_ai_task_guide/constants';

/** Maps attachment types to their localized display label string identifiers. */
const ATTACHMENT_LABEL_STRINGKEYS = {
    [ATTACHMENT_TYPES.IMAGE]: 'aufgabenbot_attachment_label_image',
    [ATTACHMENT_TYPES.PDF]: 'aufgabenbot_attachment_label_pdf',
};

export default class extends BaseComponent {

    create() {
        this.name = 'aufgabenbot_attachment';
        this.selectors = SELECTORS;
    }

    getWatchers() {
        return [
            {watch: 'attachment:updated', handler: this._updateAttachment},
        ];
    }

    stateReady() {
        this._wireAffordances();
    }

    /**
     * Wire the attachment affordances: upload button/file input, the remove
     * affordance and the paste/drop acceptance on the whole widget.
     */
    _wireAffordances() {
        const uploadButton = this.getElement(this.selectors.UPLOAD_BUTTON);
        const uploadInput = this.getElement(this.selectors.UPLOAD_INPUT);
        if (uploadButton && uploadInput) {
            this.addEventListener(uploadButton, 'click', () => uploadInput.click());
            this.addEventListener(uploadInput, 'change', () => {
                const file = uploadInput.files[0];
                if (file) {
                    this.reactive.dispatch('uploadAttachment', file);
                }
            });
        }

        const attachmentRemove = this.getElement(this.selectors.ATTACHMENT_REMOVE);
        if (attachmentRemove) {
            this.addEventListener(attachmentRemove, 'click', () => this.reactive.dispatch('clearAttachment'));
        }

        this.addEventListener(this.element, 'dragover', (event) => event.preventDefault());
        this.addEventListener(this.element, 'drop', (event) => {
            event.preventDefault();
            const file = event.dataTransfer?.files?.[0];
            if (file) {
                this.reactive.dispatch('uploadAttachment', file);
            }
        });
        this.addEventListener(this.element, 'paste', (event) => {
            const items = event.clipboardData?.items;
            if (!items) {
                return;
            }
            for (const item of items) {
                if (item.kind === 'file') {
                    const file = item.getAsFile();
                    if (file) {
                        event.preventDefault();
                        this.reactive.dispatch('uploadAttachment', file);
                        break;
                    }
                }
            }
        });
    }

    /**
     * Render or hide the attachment preview from the pending attachment state.
     *
     * @param {object} args The watcher arguments.
     * @param {object} args.element The attachment state ({datauri, attachmenttype}).
     */
    async _updateAttachment({element}) {
        const preview = this.getElement(this.selectors.ATTACHMENT_PREVIEW);
        if (!preview) {
            return;
        }
        const thumb = this.getElement(this.selectors.ATTACHMENT_THUMB);
        const label = this.getElement(this.selectors.ATTACHMENT_LABEL);
        if (element.datauri !== '') {
            thumb.src = element.datauri;
            label.textContent = await getString(ATTACHMENT_LABEL_STRINGKEYS[element.attachmenttype], 'local_ai_task_guide');
            preview.removeAttribute('hidden');
        } else {
            preview.setAttribute('hidden', '');
            thumb.removeAttribute('src');
            label.textContent = '';
            const uploadInput = this.getElement(this.selectors.UPLOAD_INPUT);
            if (uploadInput) {
                uploadInput.value = '';
            }
        }
    }
}
