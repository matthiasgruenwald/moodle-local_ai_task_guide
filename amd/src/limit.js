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
 * The Tageslimit rule of the Aufgabenchat widget (Issue #153): defined exactly
 * once here, the reactive initialisation seeds config.limitreached with it and
 * the incrementUsage mutation maintains it as a derived state value; the
 * usage-info and input-gate components only read the value. Lives in its own
 * named-export module because the mutations module's AMD factory returns its
 * default export, which cannot carry named exports (RequireJS semantics).
 *
 * @module     local_ai_task_guide/limit
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Whether the daily message allowance is used up.
 *
 * @param {number} dailyused The number of messages sent today.
 * @param {number} dailylimit The daily message allowance (0 = unlimited).
 * @returns {boolean} Whether the daily allowance is used up.
 */
export const isLimitReached = (dailyused, dailylimit) => dailylimit > 0 && dailyused >= dailylimit;
