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

$string['activitycontext_image_unreadable'] = 'Bild konnte nicht gelesen werden';
$string['activitycontext_image_unsupportedtype'] = 'Bildformat wird nicht unterstützt';
$string['ai_task_guide:generatesummary'] = 'Unterrichts-Zusammenfassung erzeugen und aktualisieren';
$string['ai_task_guide:manageplenumsphase'] = 'Plenumsphase (Aufgabenbot-Sperre) aktivieren und beenden';
$string['ai_task_guide:manageprofile'] = 'Aufgabenprofil und Kontextdiagnose verwalten';
$string['ai_task_guide:use'] = 'Den Aufgabenbot auf Aktivitätsseiten nutzen';
$string['ai_task_guide:viewstudentchats'] = 'Schülerchats einer Aktivität einsehen';
$string['aufgabenbot_actions'] = 'Chataktionen';
$string['aufgabenbot_attachment_error_toobig'] = 'Der Anhang ist zu groß. Erlaubt sind höchstens {$a} MB.';
$string['aufgabenbot_attachment_error_wrongmimetype'] = 'Der Inhalt des Anhangs passt nicht zum angegebenen Anhangstyp.';
$string['aufgabenbot_attachment_label_image'] = 'Bild';
$string['aufgabenbot_attachment_label_pdf'] = 'PDF (als Bild)';
$string['aufgabenbot_attachment_remove'] = 'Anhang entfernen';
$string['aufgabenbot_close'] = 'Schließen';
$string['aufgabenbot_contextlength'] = 'Kontextlänge';
$string['aufgabenbot_contextlength_help'] = 'Wie viele vorherige Nachrichten an die KI gesendet werden (Standard: 8).';
$string['aufgabenbot_contextlength_messages'] = 'Nachrichten';
$string['aufgabenbot_copy'] = 'Nachricht kopieren';
$string['aufgabenbot_defaulthint'] = 'Stelle mir Fragen zu dieser Aufgabe.';
$string['aufgabenbot_defaulttitle'] = 'Aufgabenbot';
$string['aufgabenbot_emptymessage'] = 'Bitte gib eine Nachricht ein.';
$string['aufgabenbot_error_dailylimit'] = 'Du hast dein heutiges Nachrichtenlimit für den Aufgabenbot erreicht.';
$string['aufgabenbot_error_generic'] = 'Der Aufgabenbot konnte gerade nicht antworten. Bitte versuche es später erneut.';
$string['aufgabenbot_error_locked'] = 'Der Aufgabenbot ist während der Plenumsphase gesperrt.';
$string['aufgabenbot_error_noaccess'] = 'Du hast keinen Zugriff auf den Aufgabenbot dieser Aktivität.';
$string['aufgabenbot_history'] = 'Verlauf (später verfügbar)';
$string['aufgabenbot_loading'] = 'Aufgabenbot antwortet …';
$string['aufgabenbot_locked_message'] = 'Die Lehrperson hat den Chat vorübergehend gesperrt.';
$string['aufgabenbot_locked_title'] = 'Plenumsphase aktiv';
$string['aufgabenbot_messageplaceholder'] = 'Deine Frage zur Aufgabe …';
$string['aufgabenbot_messagetoolong'] = 'Die Nachricht ist zu lang (maximal {$a} Zeichen).';
$string['aufgabenbot_newchat'] = 'Neuer Chat (später verfügbar)';
$string['aufgabenbot_opentitle'] = 'Aufgabenbot öffnen';
$string['aufgabenbot_orphanednote'] = 'KI-Antwort ausgeblieben';
$string['aufgabenbot_send'] = 'Senden';
$string['aufgabenbot_systemprompt_description'] = 'Beschreibung/Instruktion der Aktivität:
{$a}';
$string['aufgabenbot_systemprompt_intro'] = 'Du bist der Aufgabenbot für die folgende Moodle-Aktivität. Beziehe dich ausschließlich auf diese Aufgabe.';
$string['aufgabenbot_systemprompt_title'] = 'Titel der Aktivität: {$a}';
$string['aufgabenbot_turnlabel_bot'] = 'Aufgabenbot';
$string['aufgabenbot_turnlabel_student'] = 'Schüler:in';
$string['aufgabenbot_turnlabel_system'] = 'System';
$string['aufgabenbot_upload_error_multipage'] = 'Nur einseitige PDFs können angehängt werden. Diese Datei hat {$a} Seiten.';
$string['aufgabenbot_upload_error_pdflibrary'] = 'Die PDF-Bibliothek konnte nicht geladen werden.';
$string['aufgabenbot_upload_error_pdfnotallowed'] = 'PDF-Anhänge sind für diese Aufgabe nicht aktiviert (nur Bilder).';
$string['aufgabenbot_upload_error_processing'] = 'Die Datei konnte nicht verarbeitet werden.';
$string['aufgabenbot_upload_error_unsupportedtype'] = 'Nur Bilder und einseitige PDFs können angehängt werden.';
$string['aufgabenbot_upload_error_uploadnotallowed'] = 'Anhänge sind für diese Aufgabe nicht aktiviert.';
$string['aufgabenbot_upload_title_files'] = 'Bild oder PDF anhängen';
$string['aufgabenbot_upload_title_images'] = 'Bild anhängen';
$string['aufgabenbot_usage_info'] = '{$a->used}/{$a->limit} Chat-Anfragen pro Tag';
$string['aufgabenbot_view_dockleft'] = 'Links andocken';
$string['aufgabenbot_view_dockright'] = 'Rechts andocken';
$string['aufgabenbot_view_openfull'] = 'Vollbild';
$string['aufgabenbot_view_window'] = 'Chatfenster';
$string['aufgabenbot_views'] = 'Chatansicht';
$string['avatar_adminslot'] = 'Administrativer Avatar-Slot {$a}';
$string['avatar_fallback1'] = 'Standard (blau)';
$string['avatar_fallback2'] = 'Standard (orange)';
$string['cockpit_col_actions'] = 'Aktionen';
$string['cockpit_col_module'] = 'Typ';
$string['cockpit_col_name'] = 'Aktivität';
$string['cockpit_col_status'] = 'Profilstatus';
$string['cockpit_editprofile'] = 'Aufgabenprofil bearbeiten';
$string['cockpit_empty'] = 'Keine unterstützten Aktivitäten in diesem Kurs gefunden.';
$string['cockpit_nav'] = 'Aufgabenhilfe: Cockpit';
$string['cockpit_status_hidden'] = 'Für Schüler:innen verborgen';
$string['cockpit_status_noprofile'] = 'Kein Profil';
$string['cockpit_title'] = 'Kurs-Cockpit: {$a}';
$string['coursesetting_enabled'] = 'Aufgabenbot für Aktivitäten in diesem Kurs nutzen';
$string['coursesetting_enabled_help'] = 'Wenn deaktiviert, erscheinen keine Aufgabenbot-Einträge (Zahnrad-Menü, Gear-Icon, Aufgabenbot-Avatar, Kurs-Cockpit) bei Aktivitäten dieses Kurses.';
$string['dashboard_chats_back'] = 'Zurück zur Schülerliste';
$string['dashboard_chats_empty'] = 'Noch keine Schülerchats für diese Aktivität vorhanden.';
$string['dashboard_chats_messagecount'] = '{$a} Nachricht(en)';
$string['dashboard_chats_noselection'] = 'Wähle eine Schülerin oder einen Schüler aus der Liste, um den Chat zu sehen.';
$string['dashboard_chats_sortby_firstname'] = 'Vorname';
$string['dashboard_chats_sortby_lastactivity'] = 'Letzte Aktivität';
$string['dashboard_chats_sortby_lastname'] = 'Nachname';
$string['dashboard_editprofile'] = 'Aufgabenprofil bearbeiten';
$string['dashboard_nav'] = 'Aufgabenhilfe: Übersicht';
$string['dashboard_plenumsphase'] = 'Plenumsphase';
$string['dashboard_status_noprofile'] = 'Noch kein Aufgabenprofil angelegt';
$string['dashboard_summary_empty'] = 'Noch keine Zusammenfassung vorhanden.';
$string['dashboard_summary_error_generic'] = 'Die Zusammenfassung konnte gerade nicht erstellt werden. Bitte versuche es später erneut.';
$string['dashboard_summary_error_nochats'] = 'Es gibt noch keine Schülerchats, die zusammengefasst werden könnten.';
$string['dashboard_summary_focus'] = 'Verwendeter Schwerpunkt: {$a}';
$string['dashboard_summary_generate'] = 'Zusammenfassung erstellen';
$string['dashboard_summary_generated'] = 'Zusammenfassung wurde aktualisiert.';
$string['dashboard_summary_meta'] = 'Erstellt von {$a->creator} am {$a->date}';
$string['dashboard_summary_refresh'] = 'Zusammenfassung aktualisieren';
$string['dashboard_tab_chats'] = 'Schülerchats';
$string['dashboard_tab_profile'] = 'Aufgabenprofil';
$string['dashboard_tab_summary'] = 'Zusammenfassung';
$string['dashboard_tasktext_show'] = 'Aufgabentext anzeigen';
$string['dashboard_title'] = 'Aufgabenhilfe-Dashboard: {$a}';
$string['diagnosis_level_green'] = 'Grün – Kontext vollständig';
$string['diagnosis_level_red'] = 'Rot – Kontext nicht verwendbar';
$string['diagnosis_level_yellow'] = 'Gelb – Kontext unvollständig';
$string['diagnosis_noidentity'] = 'Kein Anzeigetitel, Icon und Opener gesetzt – Schüler:innen werden vom Bot nicht begrüßt und sehen keinen Namen. Der Bot kann aktuell nur auf Fragen antworten.';
$string['diagnosis_noinstruction'] = 'Keine Instruktion in der Aktivität gefunden';
$string['diagnosis_noprompt'] = 'Kein Aufgabenprompt vorhanden (Aktivierung blockiert)';
$string['diagnosis_preview_descriptionshow'] = 'Aufgabentext anzeigen';
$string['diagnosis_preview_images'] = 'Eingebettete Bilder ({$a})';
$string['diagnosis_preview_nodescription'] = '(keine Instruktion)';
$string['diagnosis_preview_notitle'] = '(kein Titel)';
$string['diagnosis_preview_title'] = 'Kontext-Vorschau';
$string['diagnosis_title'] = 'Kontextdiagnose';
$string['diagnosis_unavailable'] = 'Aktivität nicht abrufbar (kein Datenbankrecord)';
$string['diagnosis_unreadableimage'] = 'Mindestens ein eingebettetes Bild konnte nicht gelesen werden';
$string['error_activatewithoutprompt'] = 'Aktivierung ist nur mit nicht-leerem Aufgabenprompt möglich.';
$string['error_attachmenttypewithoutattachment'] = 'Ein Anhangstyp erfordert einen Anhang.';
$string['error_attachmentwithouttype'] = 'Ein Anhang erfordert einen Anhangstyp.';
$string['error_emptysummary'] = 'Eine Unterrichts-Zusammenfassung darf nicht leer sein.';
$string['error_invalidattachment'] = 'Ungültiger Anhang (data-URI).';
$string['error_invalidattachmenttype'] = 'Ungültiger Anhangstyp. Erlaubt sind „image" und „pdf".';
$string['error_invalidcmid'] = 'Ungültige Aktivität (cmid) für das Aufgabenprofil.';
$string['error_invalidcourseid'] = 'Ungültiger Kurs für die Aufgabenbot-Kurseinstellung.';
$string['error_invalidsender'] = 'Ungültiger Absender. Erlaubt sind „student" und „bot".';
$string['error_invalidstatus'] = 'Ungültiger Profilstatus. Erlaubt sind „draft" und „active".';
$string['error_invaliduploadmode'] = 'Ungültiger Upload-Modus. Erlaubt sind „off", „images" und „files".';
$string['error_noprofile'] = 'Für diese Aktivität existiert noch kein Aufgabenprofil.';
$string['imagecheck_apply'] = 'Ausgewählte Vorschläge in den Prompt übernehmen';
$string['imagecheck_button'] = 'Bildverständnis-Check starten';
$string['imagecheck_diagnosis'] = 'Diagnose';
$string['imagecheck_error_generic'] = 'Der Bildverständnis-Check konnte nicht erstellt werden. Bitte versuche es später erneut.';
$string['imagecheck_error_nocheck'] = 'Für diese Aktivität gibt es noch keinen Bildverständnis-Check.';
$string['imagecheck_loading'] = 'Bildverständnis-Check wird erstellt …';
$string['imagecheck_revalidate'] = 'Als weiterhin gültig markieren';
$string['imagecheck_revalidated'] = 'Der Bildverständnis-Check wurde als weiterhin gültig markiert.';
$string['imagecheck_stale_warning'] = 'Der Aktivitätskontext hat sich seit diesem Check geändert. Der Check ist möglicherweise veraltet.';
$string['imagecheck_suggestions'] = 'Vorschläge für den Aufgabenprompt';
$string['imagecheck_title'] = 'Bildverständnis-Check';
$string['improve_prompt_accept']          = 'Verbesserungsvorschlag übernehmen';
$string['improve_prompt_accepted']        = 'Verbesserungsvorschlag übernommen.';
$string['improve_prompt_button']          = 'Prompt prüfen & verbessern';
$string['improve_prompt_cancel']          = 'Ursprüngliche Version übernehmen';
$string['improve_prompt_error_generic']   = 'Der Verbesserungsvorschlag konnte nicht erstellt werden. Bitte versuche es später erneut.';
$string['improve_prompt_error_noprompt']  = 'Prompt-Werkzeug erfordert einen nicht-leeren Aufgabenprompt.';
$string['improve_prompt_loading']         = 'Verbesserungsvorschlag wird erstellt …';
$string['improve_prompt_original']        = 'Aktueller Prompt';
$string['improve_prompt_suggestion']      = 'Verbesserungsvorschlag';
$string['improve_prompt_title']           = 'Prompt-Verbesserungsvorschlag';
$string['plenumsphase_duration_help'] = 'Maximal {$a} Minuten. Leer lassen für eine unbegrenzte Sperre, die du jederzeit manuell beenden kannst.';
$string['plenumsphase_duration_label'] = 'Automatische Entsperrung nach (Minuten, leer = unbegrenzt)';
$string['plenumsphase_error_invalidduration'] = 'Die Dauer muss eine Zahl zwischen 1 und {$a} Minuten sein (oder leer für eine unbegrenzte Sperre).';
$string['plenumsphase_lock'] = 'Plenumsphase starten';
$string['plenumsphase_locked_notification'] = 'Plenumsphase gestartet. Der Aufgabenbot ist für Schüler:innen jetzt gesperrt.';
$string['plenumsphase_shortcut_button'] = 'Plenumsphase';
$string['plenumsphase_status_locked'] = 'Plenumsphase aktiv – der Aufgabenbot ist für Schüler:innen gesperrt.';
$string['plenumsphase_status_locked_until'] = 'Plenumsphase aktiv – automatische Entsperrung um {$a} Uhr.';
$string['plenumsphase_status_unlocked'] = 'Plenumsphase nicht aktiv.';
$string['plenumsphase_unlock'] = 'Plenumsphase beenden';
$string['plenumsphase_unlocked_notification'] = 'Plenumsphase beendet. Der Aufgabenbot ist für Schüler:innen wieder verfügbar.';
$string['pluginname'] = 'KI-Aufgabenbegleiter';


$string['privacy:metadata:core_files'] = 'Anhang-Dateien (Bilder und PDF-Seiten), die ein Schüler/eine Schülerin an den Aufgabenbot gesendet hat, werden im Moodle-Dateisystem gespeichert, verknüpft mit der Nachricht, zu der sie gehören.';
$string['privacy:metadata:external_location'] = 'Nachrichten aus Aufgabenbot-Conversations werden zur Beantwortung an einen externen KI-Dienst übermittelt.';
$string['privacy:metadata:external_location:message'] = 'Der Textinhalt der an den KI-Dienst gesendeten Nachricht.';
$string['privacy:metadata:local_ai_task_guide_conv'] = 'Informationen über die Aufgabenbot-Conversation eines Schülers/einer Schülerin für eine Aktivität.';
$string['privacy:metadata:local_ai_task_guide_conv:cmid'] = 'Die Kursmodul-ID der Aktivität, zu der die Conversation gehört.';
$string['privacy:metadata:local_ai_task_guide_conv:timecreated'] = 'Der Zeitpunkt, zu dem die Conversation erstellt wurde.';
$string['privacy:metadata:local_ai_task_guide_conv:timemodified'] = 'Der Zeitpunkt der letzten Änderung der Conversation.';
$string['privacy:metadata:local_ai_task_guide_conv:userid'] = 'Die ID des Nutzers/der Nutzerin, dem die Conversation gehört.';
$string['privacy:metadata:local_ai_task_guide_course'] = 'Die Kurseinstellung der KI-Aufgabenhilfe.';
$string['privacy:metadata:local_ai_task_guide_course:usermodified'] = 'Die ID der Person, die die Kurseinstellung zuletzt geändert hat.';
$string['privacy:metadata:local_ai_task_guide_imgcheck'] = 'Informationen über einen Bildverständnis-Check einer Aktivität, einschließlich der Personen, die ihn ausgelöst und revalidiert haben.';
$string['privacy:metadata:local_ai_task_guide_imgcheck:revalidatedby'] = 'Die ID der Person, die einen veralteten Check als weiterhin gültig markiert hat.';
$string['privacy:metadata:local_ai_task_guide_imgcheck:revalidatedtime'] = 'Der Zeitpunkt, zu dem der Check revalidiert wurde.';
$string['privacy:metadata:local_ai_task_guide_imgcheck:revalidatenote'] = 'Die optionale Notiz zur Revalidierung des Checks.';
$string['privacy:metadata:local_ai_task_guide_imgcheck:timecreated'] = 'Der Zeitpunkt, zu dem der Check erstellt wurde.';
$string['privacy:metadata:local_ai_task_guide_imgcheck:timemodified'] = 'Der Zeitpunkt der letzten Änderung des Checks.';
$string['privacy:metadata:local_ai_task_guide_imgcheck:userid'] = 'Die ID der Lehrkraft, die den Check ausgelöst hat.';
$string['privacy:metadata:local_ai_task_guide_msg'] = 'Eine einzelne Nachricht innerhalb einer Aufgabenbot-Conversation.';
$string['privacy:metadata:local_ai_task_guide_msg:attachment'] = 'Der mit der Nachricht gesendete Bild-/PDF-Anhang, falls vorhanden.';
$string['privacy:metadata:local_ai_task_guide_msg:attachmenttype'] = 'Der ursprüngliche Typ des Anhangs (Bild oder PDF).';
$string['privacy:metadata:local_ai_task_guide_msg:conversationid'] = 'Die Conversation, zu der diese Nachricht gehört.';
$string['privacy:metadata:local_ai_task_guide_msg:message'] = 'Der Textinhalt der Nachricht.';
$string['privacy:metadata:local_ai_task_guide_msg:sender'] = 'Ob die Nachricht vom Schüler/von der Schülerin oder vom Bot gesendet wurde.';
$string['privacy:metadata:local_ai_task_guide_msg:timecreated'] = 'Der Zeitpunkt, zu dem die Nachricht gesendet wurde.';
$string['privacy:metadata:local_ai_task_guide_profile'] = 'Die Aufgabenprofil-Konfiguration der KI-Aufgabenhilfe pro Aktivität.';
$string['privacy:metadata:local_ai_task_guide_profile:usermodified'] = 'Die ID der Person, die das Aufgabenprofil zuletzt geändert hat.';
$string['privacy:metadata:local_ai_task_guide_summary'] = 'Die Unterrichts-Zusammenfassung einer Aktivität.';
$string['privacy:metadata:local_ai_task_guide_summary:usermodified'] = 'Die ID der Person, die die Unterrichts-Zusammenfassung zuletzt geändert hat.';
$string['profile_activate'] = 'Aufgabenbot aktivieren';
$string['profile_activated'] = 'Aufgabenprofil aktiviert. Der Aufgabenbot ist jetzt für Schüler:innen sichtbar.';
$string['profile_currentstatus'] = 'Profilstatus: {$a}';
$string['profile_deactivate'] = 'Aufgabenbot deaktivieren (zurück zu Entwurf)';
$string['profile_deactivated'] = 'Aufgabenprofil auf Entwurf zurückgestuft. Chats, Zusammenfassungen und Profildaten bleiben erhalten.';
$string['profile_editor_shortcut'] = 'Aufgabenhilfe: Einstellungen';
$string['profile_editortitle'] = 'Aufgabenprofil bearbeiten';
$string['profile_icon'] = 'Icon/Avatar';
$string['profile_icon_help'] = 'Darstellungssymbol, das den Schülerinnen und Schülern anstelle des Botnamens als Avatar des Aufgabenbots angezeigt wird.';
$string['profile_inactive_hint'] = 'Der Aufgabenbot ist für Schüler:innen unsichtbar, solange dieses Aufgabenprofil im Entwurfsstatus ist. Mit „Aufgabenbot aktivieren" weiter unten wird er sichtbar.';
$string['profile_nav'] = 'Aufgabenhilfe: Profil';
$string['profile_opener'] = 'Opener';
$string['profile_opener_help'] = 'Erste Nachricht des Aufgabenbots beim Öffnen.';
$string['profile_otheroptions'] = 'Sonstige Optionen';
$string['profile_prompt'] = 'Aufgabenprompt';
$string['profile_prompt_help'] = 'Pflichtfeld für die Aktivierung. Beschreibt Fach/Thema, Rolle des Bots, Lernziel, Antwortstil, Didaktik und Verbote.';
$string['profile_saved'] = 'Aufgabenprofil gespeichert.';
$string['profile_status_active'] = 'Aktiv';
$string['profile_status_draft'] = 'Entwurf';
$string['profile_summaryfocus'] = 'Zusammenfassungs-Schwerpunkt';
$string['profile_summaryfocus_help'] = 'Optionaler Gewichtungshinweis, der die feste Zusammenfassungs-Instruktion ergänzt (z. B. Schüleräußerungen stärker gewichten) — ersetzt diese Instruktion nicht. Gilt für jede Unterrichts-Zusammenfassung dieser Aktivität.';
$string['profile_title'] = 'Botname';
$string['profile_title_help'] = 'Der Name, unter dem der Aufgabenbot den Schülerinnen und Schülern angezeigt wird.';
$string['profile_uploadmode'] = 'Upload-Modus';
$string['profile_uploadmode_files'] = 'Bilder und einseitige PDFs';
$string['profile_uploadmode_help'] = 'Legt fest, welche Anhänge Schülerinnen und Schüler an ihre Nachrichten anhängen dürfen. "Bilder und einseitige PDFs" wandelt ein angehängtes PDF im Browser der Schülerin/des Schülers in ein Bild um, bevor es gesendet wird — deshalb wird nur die erste Seite eines PDFs unterstützt; mehrseitige PDFs werden abgelehnt.';
$string['profile_uploadmode_images'] = 'Nur Bilder';
$string['profile_uploadmode_off'] = 'Keine Anhänge';
$string['purposeplacedescription_aufgabenchat'] = 'Aufgabenchat (Konversation der Schüler:innen mit dem Aufgabenbot)';
$string['purposeplacedescription_bildcheck'] = 'Bildverständnis-Check (Bild-Diagnose für eine Aktivität)';
$string['purposeplacedescription_singleprompt'] = 'Unterrichts-Zusammenfassung, Bildverständnis-Check ohne Bild und Aufgabenprompt-Verbesserung';
$string['settings_attachment_heading'] = 'Anhänge im Aufgabenchat';
$string['settings_attachment_maxsize'] = 'Maximale Anhanggröße (MB)';
$string['settings_attachment_maxsize_help'] = 'Maximale dekodierbare Größe eines Anhangs in Megabyte. Ein leerer Wert oder 0 setzt das Limit auf den Standard von {$a} MB zurück.';
$string['settings_avatar_heading'] = 'Administrative Avatar-Bibliothek';
$string['settings_avatar_heading_help'] = 'Bis zu acht systemweite Avatare hochladen. Profile mit einem entfernten Avatar verwenden automatisch den ersten mitgelieferten Fallback.';
$string['settings_avatar_slot'] = 'Avatar-Slot {$a}';
$string['settings_avatar_slot_help'] = 'Optionales Bild für Aufgabenprofile, die diesen Slot auswählen.';
$string['settings_avatar_title'] = 'Aufgabenbot-Avatare';
$string['settings_daily_limit'] = 'Tägliches Nachrichtenlimit';
$string['settings_daily_limit_heading'] = 'Nachrichtenlimits für Schüler:innen';
$string['settings_daily_limit_help'] = 'Maximale Anzahl an Nachrichten, die eine Schülerin oder ein Schüler pro Tag über alle Aktivitäten hinweg senden darf. 0 für unbegrenzt.';







$string['summary_prompt_activitytitle'] = 'Aktivität: {$a}';
$string['summary_prompt_attachment'] = 'Anhang';
$string['summary_prompt_focus'] = 'Lege dabei besonderes Gewicht auf: {$a}';
$string['summary_prompt_instruction'] = 'Du unterstützt eine Lehrkraft. Fasse die folgenden Schülerchats zur Aktivität thematisch zusammen: Welche Themen und Fragen kamen am häufigsten vor? Gib keine wörtlichen Zitate wieder, sondern eine inhaltliche Übersicht, die bei der Vorbereitung einer Plenumsphase hilft.';
$string['summary_prompt_nochats'] = 'Es liegen noch keine Schülerchats zu dieser Aktivität vor.';
$string['summary_prompt_studentlabel'] = 'Schüler:in {$a}';
