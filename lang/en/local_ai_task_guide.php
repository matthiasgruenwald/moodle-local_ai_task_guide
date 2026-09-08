<?php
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
 * English language strings.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['activitycontext_image_unreadable'] = 'Image could not be read';
$string['activitycontext_image_unsupportedtype'] = 'Image format is not supported';
$string['ai_task_guide:generatesummary'] = 'Generate and update Unterrichts-Zusammenfassung';
$string['ai_task_guide:manageplenumsphase'] = 'Start and end the Plenumsphase (Aufgabenbot lock)';
$string['ai_task_guide:manageprofile'] = 'Manage Aufgabenprofil and context diagnostics';
$string['ai_task_guide:use'] = 'Use the Aufgabenbot on activity pages';
$string['ai_task_guide:viewstudentchats'] = 'View Schülerchats for an activity';
$string['aufgabenbot_actions'] = 'Chat actions';
$string['aufgabenbot_attachment_error_toobig'] = 'The attachment is too large. The maximum allowed size is {$a} MB.';
$string['aufgabenbot_attachment_error_wrongmimetype'] = 'The attachment content does not match the declared attachment type.';
$string['aufgabenbot_attachment_label_image'] = 'Image';
$string['aufgabenbot_attachment_label_pdf'] = 'PDF (as image)';
$string['aufgabenbot_attachment_remove'] = 'Remove attachment';
$string['aufgabenbot_close'] = 'Close';
$string['aufgabenbot_contextlength'] = 'Context length';
$string['aufgabenbot_contextlength_help'] = 'How many previous messages are sent to the AI (default: 8).';
$string['aufgabenbot_contextlength_messages'] = 'messages';
$string['aufgabenbot_copy'] = 'Copy message';
$string['aufgabenbot_defaulthint'] = 'Ask me questions about this task.';
$string['aufgabenbot_defaulttitle'] = 'Aufgabenbot';
$string['aufgabenbot_emptymessage'] = 'Please enter a message.';
$string['aufgabenbot_error_dailylimit'] = 'You have reached today\'s message limit for the Aufgabenbot.';
$string['aufgabenbot_error_generic'] = 'The Aufgabenbot could not respond right now. Please try again later.';
$string['aufgabenbot_error_locked'] = 'The Aufgabenbot is locked during the Plenumsphase.';
$string['aufgabenbot_error_noaccess'] = 'You do not have access to the Aufgabenbot of this activity.';
$string['aufgabenbot_history'] = 'History (available later)';
$string['aufgabenbot_loading'] = 'Aufgabenbot is responding …';
$string['aufgabenbot_locked_message'] = 'Your teacher has temporarily locked the chat.';
$string['aufgabenbot_locked_title'] = 'Plenumsphase active';
$string['aufgabenbot_messageplaceholder'] = 'Your question about the task …';
$string['aufgabenbot_messagetoolong'] = 'The message is too long (maximum {$a} characters).';
$string['aufgabenbot_newchat'] = 'New chat (available later)';
$string['aufgabenbot_opentitle'] = 'Open Aufgabenbot';
$string['aufgabenbot_orphanednote'] = 'AI response missing';
$string['aufgabenbot_send'] = 'Send';
$string['aufgabenbot_systemprompt_description'] = 'Activity description/instruction:
{$a}';
$string['aufgabenbot_systemprompt_intro'] = 'You are the Aufgabenbot for the following Moodle activity. Refer only to this task.';
$string['aufgabenbot_systemprompt_title'] = 'Activity title: {$a}';
$string['aufgabenbot_turnlabel_bot'] = 'Aufgabenbot';
$string['aufgabenbot_turnlabel_student'] = 'Student';
$string['aufgabenbot_turnlabel_system'] = 'System';
$string['aufgabenbot_upload_error_multipage'] = 'Only single-page PDFs can be attached. This file has {$a} pages.';
$string['aufgabenbot_upload_error_pdflibrary'] = 'The PDF library could not be loaded.';
$string['aufgabenbot_upload_error_pdfnotallowed'] = 'PDF attachments are not enabled for this task (images only).';
$string['aufgabenbot_upload_error_processing'] = 'The file could not be processed.';
$string['aufgabenbot_upload_error_unsupportedtype'] = 'Only images and single-page PDFs can be attached.';
$string['aufgabenbot_upload_error_uploadnotallowed'] = 'Attachments are not enabled for this task.';
$string['aufgabenbot_upload_title_files'] = 'Attach image or PDF';
$string['aufgabenbot_upload_title_images'] = 'Attach image';
$string['aufgabenbot_usage_info'] = '{$a->used}/{$a->limit} chat requests per day';
$string['aufgabenbot_view_dockleft'] = 'Dock left';
$string['aufgabenbot_view_dockright'] = 'Dock right';
$string['aufgabenbot_view_openfull'] = 'Fullscreen';
$string['aufgabenbot_view_window'] = 'Chat window';
$string['aufgabenbot_views'] = 'Chat view';
$string['avatar_adminslot'] = 'Administrator avatar slot {$a}';
$string['avatar_fallback1'] = 'Standard (blue)';
$string['avatar_fallback2'] = 'Standard (orange)';
$string['cockpit_col_actions'] = 'Actions';
$string['cockpit_col_module'] = 'Type';
$string['cockpit_col_name'] = 'Activity';
$string['cockpit_col_status'] = 'Profile status';
$string['cockpit_editprofile'] = 'Edit Aufgabenprofil';
$string['cockpit_empty'] = 'No supported activities found in this course.';
$string['cockpit_nav'] = 'Aufgabenhilfe: Cockpit';
$string['cockpit_status_hidden'] = 'Hidden from students';
$string['cockpit_status_noprofile'] = 'No profile';
$string['cockpit_title'] = 'Course Cockpit: {$a}';
$string['coursesetting_enabled'] = 'Use Aufgabenbot for activities in this course';
$string['coursesetting_enabled_help'] = 'When disabled, no Aufgabenbot entries (gear menu, gear icon, Aufgabenbot avatar, course cockpit) appear on activities in this course.';
$string['dashboard_chats_back'] = 'Back to student list';
$string['dashboard_chats_empty'] = 'No Schülerchats for this activity yet.';
$string['dashboard_chats_messagecount'] = '{$a} message(s)';
$string['dashboard_chats_noselection'] = 'Select a student from the list to see their chat.';
$string['dashboard_chats_sortby_firstname'] = 'First name';
$string['dashboard_chats_sortby_lastactivity'] = 'Last activity';
$string['dashboard_chats_sortby_lastname'] = 'Last name';
$string['dashboard_editprofile'] = 'Edit Aufgabenprofil';
$string['dashboard_nav'] = 'Aufgabenhilfe: Overview';
$string['dashboard_plenumsphase'] = 'Plenumsphase';
$string['dashboard_status_noprofile'] = 'No Aufgabenprofil created yet';
$string['dashboard_summary_empty'] = 'No Zusammenfassung yet.';
$string['dashboard_summary_error_generic'] = 'The Zusammenfassung could not be generated right now. Please try again later.';
$string['dashboard_summary_error_nochats'] = 'There are no Schülerchats yet to summarize.';
$string['dashboard_summary_focus'] = 'Summary focus used: {$a}';
$string['dashboard_summary_generate'] = 'Generate Zusammenfassung';
$string['dashboard_summary_generated'] = 'Zusammenfassung updated.';
$string['dashboard_summary_meta'] = 'Created by {$a->creator} on {$a->date}';
$string['dashboard_summary_refresh'] = 'Update Zusammenfassung';
$string['dashboard_tab_chats'] = 'Schülerchats';
$string['dashboard_tab_profile'] = 'Aufgabenprofil';
$string['dashboard_tab_summary'] = 'Zusammenfassung';
$string['dashboard_tasktext_show'] = 'Show task text';
$string['dashboard_title'] = 'Aufgabenhilfe Dashboard: {$a}';
$string['diagnosis_level_green'] = 'Green – context complete';
$string['diagnosis_level_red'] = 'Red – context unusable';
$string['diagnosis_level_yellow'] = 'Yellow – context incomplete';
$string['diagnosis_noidentity'] = 'No display title, icon and opener set – students will not be greeted by the bot and see no name. The bot can currently only respond to questions.';
$string['diagnosis_noinstruction'] = 'No instruction found in the activity';
$string['diagnosis_noprompt'] = 'No Aufgabenprompt set (activation blocked)';
$string['diagnosis_preview_descriptionshow'] = 'Show task description';
$string['diagnosis_preview_images'] = 'Embedded images ({$a})';
$string['diagnosis_preview_nodescription'] = '(no instruction)';
$string['diagnosis_preview_notitle'] = '(no title)';
$string['diagnosis_preview_title'] = 'Context Preview';
$string['diagnosis_title'] = 'Context Diagnosis';
$string['diagnosis_unavailable'] = 'Activity not available (no database record)';
$string['diagnosis_unreadableimage'] = 'At least one embedded image could not be read';
$string['error_activatewithoutprompt'] = 'Activation requires a non-empty Aufgabenprompt.';
$string['error_attachmenttypewithoutattachment'] = 'An attachment type requires an attachment.';
$string['error_attachmentwithouttype'] = 'An attachment requires an attachment type.';
$string['error_emptysummary'] = 'A Unterrichts-Zusammenfassung must not be empty.';
$string['error_invalidattachment'] = 'Invalid attachment data URI.';
$string['error_invalidattachmenttype'] = 'Invalid attachment type. Allowed values are "image" and "pdf".';
$string['error_invalidcmid'] = 'Invalid activity (cmid) for the Aufgabenprofil.';
$string['error_invalidcourseid'] = 'Invalid course for the Aufgabenbot course setting.';
$string['error_invalidsender'] = 'Invalid sender. Allowed values are "student" and "bot".';
$string['error_invalidstatus'] = 'Invalid profile status. Allowed values are "draft" and "active".';
$string['error_invaliduploadmode'] = 'Invalid upload mode. Allowed values are "off", "images" and "files".';
$string['error_noprofile'] = 'No Aufgabenprofil exists for this activity yet.';
$string['imagecheck_apply'] = 'Apply selected suggestions to the prompt';
$string['imagecheck_button'] = 'Run image understanding check';
$string['imagecheck_diagnosis'] = 'Diagnosis';
$string['imagecheck_error_generic'] = 'The image understanding check could not be generated. Please try again later.';
$string['imagecheck_error_nocheck'] = 'There is no image understanding check for this activity yet.';
$string['imagecheck_loading'] = 'Generating image understanding check …';
$string['imagecheck_revalidate'] = 'Mark as still valid';
$string['imagecheck_revalidated'] = 'The image understanding check has been marked as still valid.';
$string['imagecheck_stale_warning'] = 'The activity context has changed since this check. The check may be outdated.';
$string['imagecheck_suggestions'] = 'Suggestions for the task prompt';
$string['imagecheck_title'] = 'Image understanding check';
$string['improve_prompt_accept']          = 'Accept improvement suggestion';
$string['improve_prompt_accepted']        = 'Improvement suggestion accepted.';
$string['improve_prompt_button']          = 'Check & improve prompt';
$string['improve_prompt_cancel']          = 'Keep original version';
$string['improve_prompt_error_generic']   = 'The improvement suggestion could not be generated. Please try again later.';
$string['improve_prompt_error_noprompt']  = 'The prompt tool requires a non-empty Aufgabenprompt.';
$string['improve_prompt_loading']         = 'Generating improvement suggestion …';
$string['improve_prompt_original']        = 'Current prompt';
$string['improve_prompt_suggestion']      = 'Improvement suggestion';
$string['improve_prompt_title']           = 'Prompt improvement suggestion';
$string['plenumsphase_duration_help'] = 'At most {$a} minutes. Leave empty for an unbounded lock that you can end manually at any time.';
$string['plenumsphase_duration_label'] = 'Automatic unlock after (minutes, empty = unbounded)';
$string['plenumsphase_error_invalidduration'] = 'The duration must be a number between 1 and {$a} minutes (or empty for an unbounded lock).';
$string['plenumsphase_lock'] = 'Start Plenumsphase';
$string['plenumsphase_locked_notification'] = 'Plenumsphase started. The Aufgabenbot is now locked for students.';
$string['plenumsphase_shortcut_button'] = 'Plenumsphase';
$string['plenumsphase_status_locked'] = 'Plenumsphase active – the Aufgabenbot is locked for students.';
$string['plenumsphase_status_locked_until'] = 'Plenumsphase active – automatic unlock at {$a}.';
$string['plenumsphase_status_unlocked'] = 'Plenumsphase not active.';
$string['plenumsphase_unlock'] = 'End Plenumsphase';
$string['plenumsphase_unlocked_notification'] = 'Plenumsphase ended. The Aufgabenbot is available for students again.';
$string['pluginname'] = 'AI Task Guide';


$string['privacy:metadata:core_files'] = 'Attachment files (images and PDF pages) that a student sent to the Aufgabenbot are stored in the Moodle file system, linked to the message they belong to.';
$string['privacy:metadata:external_location'] = 'Messages from Aufgabenbot conversations are sent to an external AI service for processing.';
$string['privacy:metadata:external_location:message'] = 'The text content of the message sent to the AI service.';
$string['privacy:metadata:local_ai_task_guide_conv'] = 'Information about a student\'s Aufgabenbot conversation for one activity.';
$string['privacy:metadata:local_ai_task_guide_conv:cmid'] = 'The course module id of the activity the conversation belongs to.';
$string['privacy:metadata:local_ai_task_guide_conv:timecreated'] = 'The time the conversation was created.';
$string['privacy:metadata:local_ai_task_guide_conv:timemodified'] = 'The time the conversation was last modified.';
$string['privacy:metadata:local_ai_task_guide_conv:userid'] = 'The id of the user the conversation belongs to.';
$string['privacy:metadata:local_ai_task_guide_course'] = 'Per-course setting of the KI-Aufgabenhilfe.';
$string['privacy:metadata:local_ai_task_guide_course:usermodified'] = 'The id of the user who last modified the course setting.';
$string['privacy:metadata:local_ai_task_guide_imgcheck'] = 'Information about a Bildverständnis-Check of an activity, including the persons who triggered and revalidated it.';
$string['privacy:metadata:local_ai_task_guide_imgcheck:revalidatedby'] = 'The id of the person who marked a stale check as still valid.';
$string['privacy:metadata:local_ai_task_guide_imgcheck:revalidatedtime'] = 'The time the check was revalidated.';
$string['privacy:metadata:local_ai_task_guide_imgcheck:revalidatenote'] = 'The optional note left when revalidating the check.';
$string['privacy:metadata:local_ai_task_guide_imgcheck:timecreated'] = 'The time the check was created.';
$string['privacy:metadata:local_ai_task_guide_imgcheck:timemodified'] = 'The time the check was last modified.';
$string['privacy:metadata:local_ai_task_guide_imgcheck:userid'] = 'The id of the teacher who triggered the check.';
$string['privacy:metadata:local_ai_task_guide_msg'] = 'A single message exchanged in an Aufgabenbot conversation.';
$string['privacy:metadata:local_ai_task_guide_msg:attachment'] = 'The image/PDF attachment sent with the message, if any.';
$string['privacy:metadata:local_ai_task_guide_msg:attachmenttype'] = 'The original kind of the attachment (image or pdf).';
$string['privacy:metadata:local_ai_task_guide_msg:conversationid'] = 'The conversation this message belongs to.';
$string['privacy:metadata:local_ai_task_guide_msg:message'] = 'The text content of the message.';
$string['privacy:metadata:local_ai_task_guide_msg:sender'] = 'Whether the message was sent by the student or the bot.';
$string['privacy:metadata:local_ai_task_guide_msg:timecreated'] = 'The time the message was sent.';
$string['privacy:metadata:local_ai_task_guide_profile'] = 'Per-activity Aufgabenprofil configuration of the KI-Aufgabenhilfe.';
$string['privacy:metadata:local_ai_task_guide_profile:usermodified'] = 'The id of the user who last modified the Aufgabenprofil.';
$string['privacy:metadata:local_ai_task_guide_summary'] = 'The Unterrichts-Zusammenfassung of an activity.';
$string['privacy:metadata:local_ai_task_guide_summary:usermodified'] = 'The id of the user who last modified the Unterrichts-Zusammenfassung.';
$string['profile_activate'] = 'Activate Aufgabenbot';
$string['profile_activated'] = 'Aufgabenprofil activated. The Aufgabenbot is now visible to students.';
$string['profile_currentstatus'] = 'Profile status: {$a}';
$string['profile_deactivate'] = 'Deactivate Aufgabenbot (back to draft)';
$string['profile_deactivated'] = 'Aufgabenprofil set back to draft. Chats, summaries and profile data are kept.';
$string['profile_editor_shortcut'] = 'Aufgabenhilfe: Settings';
$string['profile_editortitle'] = 'Edit Aufgabenprofil';
$string['profile_icon'] = 'Icon/avatar';
$string['profile_icon_help'] = 'Display symbol shown to students instead of the bot name as the Aufgabenbot\'s avatar.';
$string['profile_inactive_hint'] = 'The Aufgabenbot is invisible to students while this Aufgabenprofil is a draft. Use "Activate Aufgabenbot" below to make it visible.';
$string['profile_nav'] = 'Aufgabenhilfe: Profile';
$string['profile_opener'] = 'Opener';
$string['profile_opener_help'] = 'First message from the Aufgabenbot when it is opened.';
$string['profile_otheroptions'] = 'Other options';
$string['profile_prompt'] = 'Aufgabenprompt';
$string['profile_prompt_help'] = 'Required for activation. Describes subject/topic, role of the bot, learning goal, response style, didactics and prohibitions.';
$string['profile_saved'] = 'Aufgabenprofil saved.';
$string['profile_status_active'] = 'Active';
$string['profile_status_draft'] = 'Draft';
$string['profile_summaryfocus'] = 'Summary focus';
$string['profile_summaryfocus_help'] = 'Optional weighting hint added to the fixed summary instruction (e.g. weigh student statements more heavily) — it does not replace that instruction. Applies to every Unterrichts-Zusammenfassung generation for this activity.';
$string['profile_title'] = 'Bot name';
$string['profile_title_help'] = 'The name under which the Aufgabenbot is shown to students.';
$string['profile_uploadmode'] = 'Upload mode';
$string['profile_uploadmode_files'] = 'Images and single-page PDFs';
$string['profile_uploadmode_help'] = 'Controls which attachments students may add to their messages. "Images and single-page PDFs" converts an attached PDF to an image in the student\'s browser before sending it — only the first page of a PDF is supported as a result; multi-page PDFs are rejected.';
$string['profile_uploadmode_images'] = 'Images only';
$string['profile_uploadmode_off'] = 'No attachments';
$string['purposeplacedescription_aufgabenchat'] = 'Aufgabenchat (student conversation with the Aufgabenbot)';
$string['purposeplacedescription_bildcheck'] = 'Bildverständnis-Check (image diagnosis for an activity)';
$string['purposeplacedescription_singleprompt'] = 'Unterrichts-Zusammenfassung, Bildverständnis-Check without an image and Aufgabenprompt improvement';
$string['settings_attachment_heading'] = 'Aufgabenchat attachments';
$string['settings_attachment_maxsize'] = 'Maximum attachment size (MB)';
$string['settings_attachment_maxsize_help'] = 'Maximum decodable size of an attachment in megabytes. An empty value or 0 resets the limit to the default of {$a} MB.';
$string['settings_avatar_heading'] = 'Administrator avatar library';
$string['settings_avatar_heading_help'] = 'Upload up to eight system-wide avatars. Profiles that reference a removed avatar use the first built-in fallback automatically.';
$string['settings_avatar_slot'] = 'Avatar slot {$a}';
$string['settings_avatar_slot_help'] = 'Optional image used by Aufgabenprofile that select this slot.';
$string['settings_avatar_title'] = 'Aufgabenbot avatars';
$string['settings_daily_limit'] = 'Daily message limit';
$string['settings_daily_limit_heading'] = 'Student message limits';
$string['settings_daily_limit_help'] = 'Maximum number of messages a student may send per day across all activities. Set to 0 for unlimited.';
$string['summary_prompt_activitytitle'] = 'Activity: {$a}';
$string['summary_prompt_attachment'] = 'Attachment';
$string['summary_prompt_focus'] = 'Pay particular attention to: {$a}';
$string['summary_prompt_instruction'] = 'You are supporting a teacher. Summarize the following Schülerchats for the activity thematically: which topics and questions came up most often? Do not quote verbatim, give a content overview that helps prepare a Plenumsphase.';
$string['summary_prompt_nochats'] = 'There are no Schülerchats for this activity yet.';
$string['summary_prompt_studentlabel'] = 'Student {$a}';
