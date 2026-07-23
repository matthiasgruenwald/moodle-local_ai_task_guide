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
 * German language strings.
 *
 * @package    local_ai_task_guide
 * @copyright  2026 Matthias Grünwald
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'KI-Aufgabenbegleiter';

// Capabilities.
$string['ai_task_guide:manageprofile'] = 'Aufgabenprofil und Kontextdiagnose verwalten';
$string['ai_task_guide:viewstudentchats'] = 'Schülerchats einer Aktivität einsehen';
$string['ai_task_guide:generatesummary'] = 'Unterrichts-Zusammenfassung erzeugen und aktualisieren';
$string['ai_task_guide:manageplenumsphase'] = 'Plenumsphase (Aufgabenbot-Sperre) aktivieren und beenden';
$string['ai_task_guide:use'] = 'Den Aufgabenbot auf Aktivitätsseiten nutzen';

// Aufgabenprofil: Editor und Statuswechsel.
$string['profile_editortitle'] = 'Aufgabenprofil bearbeiten';
$string['profile_title'] = 'Botname';
$string['profile_title_help'] = 'Der Name, unter dem der Aufgabenbot den Schülerinnen und Schülern angezeigt wird.';
$string['profile_prompt'] = 'Aufgabenprompt';
$string['profile_prompt_help'] = 'Pflichtfeld für die Aktivierung. Beschreibt Fach/Thema, Rolle des Bots, Lernziel, Antwortstil, Didaktik und Verbote.';
$string['profile_icon'] = 'Icon/Avatar';
$string['profile_icon_help'] = 'Darstellungssymbol, das den Schülerinnen und Schülern anstelle des Botnamens als Avatar des Aufgabenbots angezeigt wird.';
$string['avatar_fallback1'] = 'Blauer Bot (mitgeliefert)';
$string['avatar_fallback2'] = 'Oranger Bot (mitgeliefert)';
$string['avatar_adminslot'] = 'Administrativer Avatar-Slot {$a}';
$string['settings_avatar_title'] = 'Aufgabenbot-Avatare';
$string['settings_avatar_heading'] = 'Administrative Avatar-Bibliothek';
$string['settings_avatar_heading_help'] = 'Bis zu acht systemweite Avatare hochladen. Profile mit einem entfernten Avatar verwenden automatisch den ersten mitgelieferten Fallback.';
$string['settings_avatar_slot'] = 'Avatar-Slot {$a}';
$string['settings_avatar_slot_help'] = 'Optionales Bild für Aufgabenprofile, die diesen Slot auswählen.';
$string['profile_opener'] = 'Opener';
$string['profile_opener_help'] = 'Erste Nachricht des Aufgabenbots beim Öffnen.';
$string['profile_summaryfocus'] = 'Zusammenfassungs-Schwerpunkt';
$string['profile_summaryfocus_help'] = 'Optionaler Gewichtungshinweis, der die feste Zusammenfassungs-Instruktion ergänzt (z. B. Schüleräußerungen stärker gewichten) — ersetzt diese Instruktion nicht. Gilt für jede Unterrichts-Zusammenfassung dieser Aktivität.';
$string['profile_uploadmode'] = 'Upload-Modus';
$string['profile_uploadmode_help'] = 'Legt fest, welche Anhänge Schülerinnen und Schüler an ihre Nachrichten anhängen dürfen. "Bilder und einseitige PDFs" wandelt ein angehängtes PDF im Browser der Schülerin/des Schülers in ein Bild um, bevor es gesendet wird — deshalb wird nur die erste Seite eines PDFs unterstützt; mehrseitige PDFs werden abgelehnt.';
$string['profile_uploadmode_off'] = 'Keine Anhänge';
$string['profile_uploadmode_images'] = 'Nur Bilder';
$string['profile_uploadmode_files'] = 'Bilder und einseitige PDFs';
$string['profile_otheroptions'] = 'Sonstige Optionen';
$string['profile_mathmode'] = 'Math-Modus (Formeln in LaTeX darstellen)';
$string['profile_mathmode_help'] = 'Stellt mathematische Formeln im Chat als LaTeX dar, statt sie als reinen Text anzuzeigen.';
$string['profile_currentstatus'] = 'Profilstatus: {$a}';
$string['profile_status_draft'] = 'Entwurf';
$string['profile_status_active'] = 'Aktiv';
$string['profile_activate'] = 'Aufgabenbot aktivieren';
$string['profile_activated'] = 'Aufgabenprofil aktiviert. Der Aufgabenbot ist jetzt für Schüler:innen sichtbar.';
$string['profile_deactivate'] = 'Aufgabenbot deaktivieren (zurück zu Entwurf)';
$string['profile_deactivated'] = 'Aufgabenprofil auf Entwurf zurückgestuft. Chats, Zusammenfassungen und Profildaten bleiben erhalten.';
$string['profile_saved'] = 'Aufgabenprofil gespeichert.';
$string['profile_editor_shortcut'] = 'Aufgabenchatbot: Einstellungen';

// Aufgabenprofil: Fehlermeldungen.
$string['error_activatewithoutprompt'] = 'Aktivierung ist nur mit nicht-leerem Aufgabenprompt möglich.';
$string['error_invalidcmid'] = 'Ungültige Aktivität (cmid) für das Aufgabenprofil.';
$string['error_invalidcourseid'] = 'Ungültiger Kurs für die Aufgabenchatbot-Kurseinstellung.';
$string['error_invalidstatus'] = 'Ungültiger Profilstatus. Erlaubt sind „draft" und „active".';
$string['error_invaliduploadmode'] = 'Ungültiger Upload-Modus. Erlaubt sind „off", „images" und „files".';
$string['error_noprofile'] = 'Für diese Aktivität existiert noch kein Aufgabenprofil.';
$string['error_invalidattachmenttype'] = 'Ungültiger Anhangstyp. Erlaubt sind „image" und „pdf".';
$string['error_attachmentwithouttype'] = 'Ein Anhang erfordert einen Anhangstyp.';
$string['error_attachmenttypewithoutattachment'] = 'Ein Anhangstyp erfordert einen Anhang.';
$string['error_emptysummary'] = 'Eine Unterrichts-Zusammenfassung darf nicht leer sein.';

// Aufgabenbot: Anzeige und Chat (#3).
$string['error_invalidsender'] = 'Ungültiger Absender. Erlaubt sind „student" und „bot".';
$string['aufgabenbot_opentitle'] = 'Aufgabenbot öffnen';
$string['aufgabenbot_defaulttitle'] = 'Aufgabenbot';
$string['aufgabenbot_defaulthint'] = 'Stelle mir Fragen zu dieser Aufgabe.';
$string['aufgabenbot_send'] = 'Senden';
$string['aufgabenbot_messageplaceholder'] = 'Deine Frage zur Aufgabe …';
$string['aufgabenbot_close'] = 'Schließen';
$string['aufgabenbot_emptymessage'] = 'Bitte gib eine Nachricht ein.';
$string['aufgabenbot_messagetoolong'] = 'Die Nachricht ist zu lang (maximal {$a} Zeichen).';
$string['aufgabenbot_error_generic'] = 'Der Aufgabenbot konnte gerade nicht antworten. Bitte versuche es später erneut.';
$string['aufgabenbot_error_noaccess'] = 'Du hast keinen Zugriff auf den Aufgabenbot dieser Aktivität.';
$string['aufgabenbot_systemprompt_intro'] = 'Du bist der Aufgabenbot für die folgende Moodle-Aktivität. Beziehe dich ausschließlich auf diese Aufgabe.';
$string['aufgabenbot_systemprompt_title'] = 'Titel der Aktivität: {$a}';
$string['aufgabenbot_systemprompt_description'] = 'Beschreibung/Instruktion der Aktivität:
{$a}';
$string['aufgabenbot_systemprompt_mathmode'] = 'Schreibe mathematische Ausdrücke in LaTeX: inline mit $...$, abgesetzt mit $$...$$.';
$string['aufgabenbot_turnlabel_student'] = 'Schüler:in';
$string['aufgabenbot_turnlabel_bot'] = 'Aufgabenbot';
$string['aufgabenbot_turnlabel_system'] = 'System';
$string['activitycontext_image_unsupportedtype'] = 'Bildformat wird nicht unterstützt';
$string['activitycontext_image_unreadable'] = 'Bild konnte nicht gelesen werden';

// Aufgabenbot: Schüler-Uploads (#5).
$string['aufgabenbot_upload_title_images'] = 'Bild anhängen';
$string['aufgabenbot_upload_title_files'] = 'Bild oder PDF anhängen';
$string['aufgabenbot_attachment_remove'] = 'Anhang entfernen';
$string['aufgabenbot_attachment_label_image'] = 'Bild';
$string['aufgabenbot_attachment_label_pdf'] = 'PDF (als Bild)';
$string['aufgabenbot_upload_error_uploadnotallowed'] = 'Anhänge sind für diese Aufgabe nicht aktiviert.';
$string['aufgabenbot_upload_error_unsupportedtype'] = 'Nur Bilder und einseitige PDFs können angehängt werden.';
$string['aufgabenbot_upload_error_pdfnotallowed'] = 'PDF-Anhänge sind für diese Aufgabe nicht aktiviert (nur Bilder).';
$string['aufgabenbot_upload_error_multipage'] = 'Nur einseitige PDFs können angehängt werden. Diese Datei hat {$a} Seiten.';
$string['aufgabenbot_upload_error_pdflibrary'] = 'Die PDF-Bibliothek konnte nicht geladen werden.';
$string['aufgabenbot_upload_error_processing'] = 'Die Datei konnte nicht verarbeitet werden.';

// Aufgabenchatbot-Dashboard: Header, Tabs, Schülerchats, Zusammenfassung (#6).
$string['dashboard_nav'] = 'Aufgabenchatbot: Dashboard';
$string['dashboard_title'] = 'Aufgabenchatbot-Dashboard: {$a}';
$string['dashboard_tab_profile'] = 'Aufgabenprofil';
$string['dashboard_tab_chats'] = 'Schülerchats';
$string['dashboard_tab_summary'] = 'Zusammenfassung';
$string['dashboard_editprofile'] = 'Aufgabenprofil bearbeiten';
$string['dashboard_status_noprofile'] = 'Noch kein Aufgabenprofil angelegt';
$string['dashboard_tasktext_show'] = 'Aufgabentext anzeigen';
$string['dashboard_plenumsphase'] = 'Plenumsphase';
$string['dashboard_chats_empty'] = 'Noch keine Schülerchats für diese Aktivität vorhanden.';
$string['dashboard_chats_messagecount'] = '{$a} Nachricht(en)';
$string['dashboard_summary_empty'] = 'Noch keine Zusammenfassung vorhanden.';
$string['dashboard_summary_generate'] = 'Zusammenfassung erstellen';
$string['dashboard_summary_refresh'] = 'Zusammenfassung aktualisieren';
$string['dashboard_summary_meta'] = 'Erstellt von {$a->creator} am {$a->date}';
$string['dashboard_summary_focus'] = 'Verwendeter Schwerpunkt: {$a}';
$string['dashboard_summary_generated'] = 'Zusammenfassung wurde aktualisiert.';
$string['dashboard_summary_error_nochats'] = 'Es gibt noch keine Schülerchats, die zusammengefasst werden könnten.';
$string['dashboard_summary_error_generic'] = 'Die Zusammenfassung konnte gerade nicht erstellt werden. Bitte versuche es später erneut.';

// Plenumsphase: Sperre + optionale Auto-Entsperrung, Lehrer-Shortcut + Aufgabenchatbot-Dashboard (#7).
$string['plenumsphase_lock'] = 'Plenumsphase starten';
$string['plenumsphase_unlock'] = 'Plenumsphase beenden';
$string['plenumsphase_status_locked'] = 'Plenumsphase aktiv – der Aufgabenbot ist für Schüler:innen gesperrt.';
$string['plenumsphase_status_locked_until'] = 'Plenumsphase aktiv – automatische Entsperrung um {$a} Uhr.';
$string['plenumsphase_status_unlocked'] = 'Plenumsphase nicht aktiv.';
$string['plenumsphase_duration_label'] = 'Automatische Entsperrung nach (Minuten, leer = unbegrenzt)';
$string['plenumsphase_duration_help'] = 'Maximal {$a} Minuten. Leer lassen für eine unbegrenzte Sperre, die du jederzeit manuell beenden kannst.';
$string['plenumsphase_locked_notification'] = 'Plenumsphase gestartet. Der Aufgabenbot ist für Schüler:innen jetzt gesperrt.';
$string['plenumsphase_unlocked_notification'] = 'Plenumsphase beendet. Der Aufgabenbot ist für Schüler:innen wieder verfügbar.';
$string['plenumsphase_error_invalidduration'] = 'Die Dauer muss eine Zahl zwischen 1 und {$a} Minuten sein (oder leer für eine unbegrenzte Sperre).';
$string['plenumsphase_shortcut_button'] = 'Plenumsphase';

// Aufgabenbot-Widget: Sperr-Overlay waehrend der Plenumsphase (#7).
$string['aufgabenbot_locked_title'] = 'Plenumsphase aktiv';
$string['aufgabenbot_locked_message'] = 'Die Lehrperson hat den Chat vorübergehend gesperrt.';
$string['aufgabenbot_error_locked'] = 'Der Aufgabenbot ist während der Plenumsphase gesperrt.';

// Unterrichts-Zusammenfassung: Prompt-Aufbau (#6).
$string['summary_prompt_instruction'] = 'Du unterstützt eine Lehrkraft. Fasse die folgenden Schülerchats zur Aktivität thematisch zusammen: Welche Themen und Fragen kamen am häufigsten vor? Gib keine wörtlichen Zitate wieder, sondern eine inhaltliche Übersicht, die bei der Vorbereitung einer Plenumsphase hilft.';
$string['summary_prompt_activitytitle'] = 'Aktivität: {$a}';
$string['summary_prompt_studentlabel'] = 'Schüler:in {$a}';
$string['summary_prompt_nochats'] = 'Es liegen noch keine Schülerchats zu dieser Aktivität vor.';
$string['summary_prompt_focus'] = 'Lege dabei besonderes Gewicht auf: {$a}';
$string['summary_prompt_attachment'] = 'Anhang';

// Kontextdiagnose + Kontext-Vorschau (#9).
$string['diagnosis_title'] = 'Kontextdiagnose';
$string['diagnosis_preview_title'] = 'Kontext-Vorschau';
$string['diagnosis_level_green'] = 'Grün – Kontext vollständig';
$string['diagnosis_level_yellow'] = 'Gelb – Kontext unvollständig';
$string['diagnosis_level_red'] = 'Rot – Kontext nicht verwendbar';
$string['diagnosis_noprompt'] = 'Kein Aufgabenprompt vorhanden (Aktivierung blockiert)';
$string['diagnosis_noinstruction'] = 'Keine Instruktion in der Aktivität gefunden';
$string['diagnosis_unreadableimage'] = 'Mindestens ein eingebettetes Bild konnte nicht gelesen werden';
$string['diagnosis_noidentity'] = 'Kein Anzeigetitel, Icon und Opener gesetzt – Schüler:innen werden vom Bot nicht begrüßt und sehen keinen Namen. Der Bot kann aktuell nur auf Fragen antworten.';
$string['diagnosis_unavailable'] = 'Aktivität nicht abrufbar (kein Datenbankrecord)';
$string['diagnosis_preview_notitle'] = '(kein Titel)';
$string['diagnosis_preview_nodescription'] = '(keine Instruktion)';
$string['diagnosis_preview_descriptionshow'] = 'Aufgabentext anzeigen';
$string['diagnosis_preview_images'] = 'Eingebettete Bilder ({$a})';

// Prompt-Werkzeug: Prüfen & verbessern (#10).
$string['improve_prompt_button']          = 'Prompt prüfen & verbessern';
$string['improve_prompt_title']           = 'Prompt-Verbesserungsvorschlag';
$string['improve_prompt_original']        = 'Aktueller Prompt';
$string['improve_prompt_suggestion']      = 'Verbesserungsvorschlag';
$string['improve_prompt_accept']          = 'Verbesserungsvorschlag übernehmen';
$string['improve_prompt_cancel']          = 'Ursprüngliche Version übernehmen';
$string['improve_prompt_accepted']        = 'Verbesserungsvorschlag übernommen.';
$string['improve_prompt_error_noprompt']  = 'Prompt-Werkzeug erfordert einen nicht-leeren Aufgabenprompt.';
$string['improve_prompt_error_generic']   = 'Der Verbesserungsvorschlag konnte nicht erstellt werden. Bitte versuche es später erneut.';

// Kurs-Cockpit: Übersicht aller Aktivitäten und Aufgabenprofile (#8).
$string['cockpit_nav'] = 'Aufgabenchatbot: Cockpit';
$string['cockpit_title'] = 'Kurs-Cockpit: {$a}';
$string['cockpit_empty'] = 'Keine unterstützten Aktivitäten in diesem Kurs gefunden.';
$string['cockpit_status_noprofile'] = 'Kein Profil';
$string['cockpit_col_name'] = 'Aktivität';
$string['cockpit_col_module'] = 'Typ';
$string['cockpit_col_status'] = 'Profilstatus';
$string['cockpit_col_actions'] = 'Aktionen';
$string['cockpit_editprofile'] = 'Aufgabenprofil bearbeiten';

// Kurseinstellung: Aufgabenchatbot pro Kurs aktivieren (#23).
$string['coursesetting_header'] = 'Aufgabenchatbot';
$string['coursesetting_enabled'] = 'Aufgabenchatbot für Aktivitäten in diesem Kurs nutzen';
$string['coursesetting_enabled_help'] = 'Wenn deaktiviert, erscheinen keine Aufgabenchatbot-Einträge (Zahnrad-Menü, Gear-Icon, Aufgabenbot-Avatar, Kurs-Cockpit) bei Aktivitäten dieses Kurses.';

// Privacy-API-Provider (#49).
$string['privacy:metadata:local_ai_task_guide_conv'] = 'Informationen über die Aufgabenbot-Conversation eines Schülers/einer Schülerin für eine Aktivität.';
$string['privacy:metadata:local_ai_task_guide_conv:cmid'] = 'Die Kursmodul-ID der Aktivität, zu der die Conversation gehört.';
$string['privacy:metadata:local_ai_task_guide_conv:userid'] = 'Die ID des Nutzers/der Nutzerin, dem die Conversation gehört.';
$string['privacy:metadata:local_ai_task_guide_conv:timecreated'] = 'Der Zeitpunkt, zu dem die Conversation erstellt wurde.';
$string['privacy:metadata:local_ai_task_guide_conv:timemodified'] = 'Der Zeitpunkt der letzten Änderung der Conversation.';
$string['privacy:metadata:local_ai_task_guide_msg'] = 'Eine einzelne Nachricht innerhalb einer Aufgabenbot-Conversation.';
$string['privacy:metadata:local_ai_task_guide_msg:conversationid'] = 'Die Conversation, zu der diese Nachricht gehört.';
$string['privacy:metadata:local_ai_task_guide_msg:sender'] = 'Ob die Nachricht vom Schüler/von der Schülerin oder vom Bot gesendet wurde.';
$string['privacy:metadata:local_ai_task_guide_msg:message'] = 'Der Textinhalt der Nachricht.';
$string['privacy:metadata:local_ai_task_guide_msg:attachment'] = 'Der mit der Nachricht gesendete Bild-/PDF-Anhang, falls vorhanden.';
$string['privacy:metadata:local_ai_task_guide_msg:attachmenttype'] = 'Der ursprüngliche Typ des Anhangs (Bild oder PDF).';
$string['privacy:metadata:local_ai_task_guide_msg:timecreated'] = 'Der Zeitpunkt, zu dem die Nachricht gesendet wurde.';
