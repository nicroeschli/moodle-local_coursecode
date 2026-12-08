<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Strings of local_coursecode (de).
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['change_accept'] = 'Annehmen';
$string['change_acceptedbranch'] = 'Angenommen. Die Änderung liegt auf einem eigenen Branch im Inhalts-Repository ({$a}); ein Pull Request wurde nicht eröffnet (keine API eingerichtet).';
$string['change_acceptedby'] = 'Angenommen von';
$string['change_acceptedbyhand'] = 'Als von Hand geändert angenommen ({$a}).';
$string['change_acceptedhand'] = 'Angenommen. Es ist kein Inhalts-Repository eingerichtet, darum gibt es keinen Pull Request: {$a} von Hand ändern.';
$string['change_acceptednote'] = 'Als Hinweis angenommen. Es gab keinen Text zu ändern, darum gibt es keinen Pull Request.';
$string['change_acceptedpr'] = 'Angenommen. Ein Pull Request mit der Änderung von {$a} ist offen.';
$string['change_activity'] = 'Aktivität';
$string['change_aftermerge'] = 'Nach dem Merge bekommt die Vorlage die Änderung mit dem nächsten Inhalts-Sync; Durchführungen bekommen sie mit ihrem nächsten Pull (ihre Sperrregeln gelten).';
$string['change_ambiguous'] = 'Der bisherige Text kommt {$a}-mal in der Datei vor. Länger fassen, damit er nur einmal vorkommt.';
$string['change_back'] = 'Alle Änderungsvorschläge';
$string['change_badanchor'] = 'Die Stelle auf der Seite wurde nicht erkannt. Wählen Sie die Wörter noch einmal aus.';
$string['change_badshot'] = 'Der Screenshot muss ein Bild sein (PNG, JPEG, GIF oder WebP), höchstens 5 MB.';
$string['change_branch'] = 'Branch';
$string['change_busy'] = 'Gerade wird ein anderer Änderungsvorschlag angenommen. In einer Minute nochmals versuchen.';
$string['change_by'] = 'Vorgeschlagen von';
$string['change_byhand'] = 'Ich habe die Datei von Hand geändert';
$string['change_byhand_help'] = 'Die Wörter wurden in der Datei nicht so gefunden, wie sie vorgeschlagen wurden. Ändern Sie die Datei selbst und nehmen Sie den Vorschlag hier an: Der Entscheid wird festgehalten, es wird nichts committet.';
$string['change_comment'] = 'Kommentar';
$string['change_commenthelp'] = 'Zum Ablehnen nötig; die vorschlagende Person sieht ihn.';
$string['change_commentneeded'] = 'Bitte begründen, warum abgelehnt wird.';
$string['change_course'] = 'Kurs';
$string['change_decide'] = 'Entscheiden';
$string['change_decidedby'] = 'Entschieden von';
$string['change_empty_accepted'] = 'Keine angenommenen Änderungsvorschläge.';
$string['change_empty_all'] = 'Noch keine Änderungsvorschläge.';
$string['change_empty_open'] = 'Keine offenen Änderungsvorschläge.';
$string['change_empty_rejected'] = 'Keine abgelehnten Änderungsvorschläge.';
$string['change_failed'] = 'Nicht angenommen: {$a} Der Vorschlag bleibt offen; nach der Behebung nochmals annehmen.';
$string['change_file'] = 'Datei';
$string['change_filter'] = 'Nach Status filtern';
$string['change_forbidden'] = 'Sie dürfen diese Seite nicht sehen.';
$string['change_git'] = 'Inhalts-Repository: {$a}';
$string['change_haserror'] = 'Letztes Annehmen fehlgeschlagen';
$string['change_hastext'] = 'Mit Textvorschlag';
$string['change_intro_mine'] = 'Ihre Vorschläge und was entschieden wurde.';
$string['change_intro_review'] = 'Vorschläge von Trainern und Koordinatoren. Annehmen erstellt einen Branch und einen Pull Request auf den Kursdateien; Ablehnen braucht einen Kommentar.';
$string['change_lasterror'] = 'Letztes Annehmen fehlgeschlagen:';
$string['change_mine'] = 'Meine Vorschläge';
$string['change_needsedit'] = 'Von Hand ändern: {$a}';
$string['change_needsedit_ambiguous'] = 'Die Wörter stehen mit dem Text darum herum mehr als einmal in der Datei.';
$string['change_needsedit_changed'] = 'Die ausgewählten Wörter stehen nicht mehr in der Datei.';
$string['change_needsedit_context'] = 'Die Wörter stehen in der Datei, aber nicht mehr mit dem Text darum herum.';
$string['change_needsedit_flag'] = 'Von Hand ändern';
$string['change_needsedit_markup'] = 'Die Änderung geht über eine Formatierung hinweg (zum Beispiel einen Link oder fetten Text). Automatisch geändert werden nur einfache Wörter.';
$string['change_needsold'] = 'Die Wörter, die sich ändern sollen, in "Bisheriger Text" kopieren.';
$string['change_newtext'] = 'Vorgeschlagener Text';
$string['change_newtext_help'] = 'Die neuen Wörter für den bisherigen Text. Leer lassen, um den bisherigen Text zu entfernen.';
$string['change_nofile'] = 'Die Aktivität {$a} hat keine Datei im Inhalts-Repository (so lassen sich nur Seiten und Schritte ändern).';
$string['change_nosource'] = 'Dieser Kurs hat keine Kursdateien (keine Vorlage).';
$string['change_note'] = 'Was ist falsch';
$string['change_note_help'] = 'Was Ihnen aufgefallen ist, zum Beispiel ein falscher Menüpfad oder ein Schritt, der nicht wie beschrieben funktioniert.';
$string['change_noteneeded'] = 'Sagen Sie, was falsch ist.';
$string['change_notfound'] = 'Der bisherige Text steht nicht in der Datei. Korrigieren (genaue Wörter kopieren) oder die Datei von Hand ändern.';
$string['change_nothing'] = 'Ändern Sie die Wörter oder schreiben Sie eine Notiz.';
$string['change_notoken'] = 'Es ist kein Token für den Pull Request eingerichtet.';
$string['change_notopen'] = 'Über diesen Änderungsvorschlag ist schon entschieden.';
$string['change_oldtext'] = 'Bisheriger Text';
$string['change_oldtext_help'] = 'Optional: die genauen Wörter von der Seite kopieren, die sich ändern sollen. Für einen Textvorschlag nötig.';
$string['change_openactivity'] = 'Aktivität öffnen';
$string['change_openpr'] = 'Pull Request öffnen';
$string['change_pr'] = 'Pull Request: {$a}';
$string['change_preview'] = 'Vorschau';
$string['change_prheading'] = 'Änderungsvorschlag {$a}';
$string['change_prtitle'] = 'Änderungsvorschlag {$a->id}: {$a->name}';
$string['change_reject'] = 'Ablehnen';
$string['change_rejected'] = 'Abgelehnt.';
$string['change_removed'] = 'Bisherigen Text entfernen.';
$string['change_review'] = 'Prüfen';
$string['change_reviewtexthelp'] = 'Beide Texte lassen sich vor dem Annehmen korrigieren. Annehmen mit Text ändert die Kursdatei auf einem neuen Branch und eröffnet einen Pull Request; ohne Text bleibt der Vorschlag ein Hinweis.';
$string['change_saved'] = 'Danke. Ihr Vorschlag ist gespeichert; der Kurs bleibt, wie er ist, bis eine Koordinatorin oder ein Koordinator ihn annimmt.';
$string['change_screenshot'] = 'Screenshot';
$string['change_send'] = 'Vorschlag senden';
$string['change_shotalt'] = 'Screenshot von {$a}';
$string['change_status_accepted'] = 'Angenommen';
$string['change_status_all'] = 'Alle';
$string['change_status_open'] = 'Offen';
$string['change_status_rejected'] = 'Abgelehnt';
$string['change_suggest'] = 'Änderung vorschlagen';
$string['change_suggestintro'] = 'Der Kurs ändert sich jetzt nicht. Eine Koordinatorin oder ein Koordinator prüft Ihren Vorschlag; angenommen kommt die Änderung in die Kursdateien und künftige Durchführungen bekommen sie.';
$string['change_title'] = 'Änderungsvorschläge';
$string['change_view'] = 'Ansehen';
$string['change_where'] = 'Stelle auf der Seite';
$string['change_wheregeneral'] = 'Allgemeiner Vorschlag (ohne Stelle auf der Seite)';
$string['changeapi'] = 'Änderungsvorschläge: API-URL';
$string['changeapi_desc'] = 'Basis-URL der GitHub-REST-API für den Pull Request (https://api.github.com). Leer = nur den Branch pushen.';
$string['changebase'] = 'Änderungsvorschläge: Basis-Branch';
$string['changebase_desc'] = 'Branch, von dem die Branches der Änderungsvorschläge ausgehen und in den die Pull Requests gehen.';
$string['changebranchprefix'] = 'Änderungsvorschläge: Branch-Präfix';
$string['changebranchprefix_desc'] = 'Branch-Name = Präfix + Nummer des Vorschlags + Name der Aktivität.';
$string['changeghrepo'] = 'Änderungsvorschläge: GitHub-Repository';
$string['changeghrepo_desc'] = 'owner/name des Repositorys für den Pull Request. Leer = kein Pull Request.';
$string['changeheading'] = 'Änderungsvorschläge';
$string['changeheading_desc'] = 'Ein angenommener Änderungsvorschlag mit Textvorschlag wird zu einem Branch mit einem Commit im Inhalts-Repository und einem Pull Request. Das Token kommt nur aus der Umgebungsvariable unten (nie in der Datenbank gespeichert); es wird nie angezeigt.';
$string['changepath'] = 'Änderungsvorschläge: Kursordner im Repository';
$string['changepath_desc'] = 'Ordner der Kursdateien im Repository (wie die Einstellung Repo-Ordner, relativ).';
$string['changepreview'] = 'Änderungsvorschläge: Vorschauzeile';
$string['changepreview_desc'] = 'Text im Pull Request, z. B. ein Link zur Inhaltsvorschau; {branch}, {branchq} (der Branch URL-kodiert) und {repo} werden ersetzt. Leer = keiner.';
$string['changerepo'] = 'Änderungsvorschläge: Inhalts-Repository';
$string['changerepo_desc'] = 'Git-Remote (https-URL), in das angenommene Änderungsvorschläge gepusht werden. Leer = Annehmen hält nur den Entscheid fest und nennt die Datei.';
$string['changetokenenv'] = 'Änderungsvorschläge: Token-Variable';
$string['changetokenenv_desc'] = 'Name der Umgebungsvariable mit dem Token (Push ins Repository und Pull Request); er muss mit COURSECODE_ beginnen. Ohne sie kann das Annehmen eines Änderungsvorschlags nicht pushen.';
$string['coursecode:reviewchanges'] = 'Änderungsvorschläge prüfen (Annehmen erstellt einen Pull Request auf den Kursdateien)';
$string['coursecode:suggestchange'] = 'Eine Änderung an einer Aktivität vorschlagen';
$string['coursecode:viewhealth'] = 'Inhaltszustand eines Kurses sehen';
$string['coursenav'] = 'Links in der Kursnavigation';
$string['coursenav_desc'] = '«Inhaltszustand» und «Änderungsvorschläge» in der Kursnavigation anzeigen, für Personen, die sie nutzen dürfen.';
$string['coursesdir'] = 'Repo-Ordner';
$string['coursesdir_desc'] = 'Ordner des Kurs-Repositorys (Units: course.yaml mit coursecode: true oder die Units eines Providers); Standard für --courses der CLI.';
$string['health_altmissing'] = 'Bild ohne Alternativtext: {$a}';
$string['health_back'] = 'Alle Kurse';
$string['health_clean'] = 'Nichts gefunden';
$string['health_col_course'] = 'Kurs';
$string['health_col_signals'] = 'Gefunden';
$string['health_csv'] = 'CSV herunterladen';
$string['health_csv_category'] = 'Kategorie';
$string['health_csv_course'] = 'Kurs';
$string['health_csv_detail'] = 'Detail';
$string['health_csv_fix'] = 'Beheben unter';
$string['health_csv_severity'] = 'Schweregrad';
$string['health_csv_shortname'] = 'Kurzname';
$string['health_csv_signal'] = 'Signal';
$string['health_csv_where'] = 'Wo';
$string['health_emptypage'] = 'Kein Text und kein Bild: Lernende sehen eine leere Seite.';
$string['health_fix'] = 'Beheben';
$string['health_forbidden'] = 'Der Inhaltszustand ist für Kursautorinnen, Kursautoren und Manager. Sie bearbeiten keinen Kurs.';
$string['health_intro'] = 'Was im Kursinhalt falsch ist oder veraltet, pro Kurs und Vorlage, das Dringendste zuerst. Jeder Kurs öffnet seine Liste mit Links dorthin, wo es behoben wird. Diese Seite ändert keinen Kurs.';
$string['health_legend'] = 'Schweregrad';
$string['health_linkbroken'] = '{$a->url} öffnet nicht ({$a->code})';
$string['health_linkredirect'] = '{$a->url} führt jetzt zu {$a->to}';
$string['health_links_checked'] = 'Links zuletzt geprüft am {$a}.';
$string['health_links_never'] = 'Links noch nicht geprüft.';
$string['health_links_pending'] = 'Linkprüfung eingeplant: Die Ergebnisse erscheinen nach dem nächsten Cron-Lauf.';
$string['health_linkunreachable'] = '{$a->url} hat bei der Prüfung am {$a->date} nicht geantwortet ({$a->code}): Die Website war vielleicht nicht erreichbar oder hat gedrosselt. Später erneut prüfen.';
$string['health_none'] = 'In diesem Kurs wurde nichts gefunden.';
$string['health_open'] = 'Öffnen';
$string['health_opencourse'] = 'Kurs öffnen';
$string['health_refresh'] = 'Links jetzt prüfen';
$string['health_refreshqueued'] = 'Linkprüfung eingeplant. Sie läuft im Hintergrund. Laden Sie diese Seite später neu.';
$string['health_sev_high'] = 'Hoch';
$string['health_sev_low'] = 'Tief';
$string['health_sev_medium'] = 'Mittel';
$string['health_sevhelp_high'] = 'Jetzt falsch für Lernende: zuerst beheben.';
$string['health_sevhelp_low'] = 'Veraltet oder einen Blick wert, wenn der Kurs das nächste Mal überarbeitet wird.';
$string['health_sevhelp_medium'] = 'Wahrscheinlich falsch oder unklar: prüfen.';
$string['health_sig_altmissing'] = 'Bild ohne Alternativtext';
$string['health_sig_emptypage'] = 'Leere Seite';
$string['health_sig_headingskip'] = 'Übersprungene Überschriftenebene';
$string['health_sig_linkbroken'] = 'Defekter Link';
$string['health_sig_linkredirect'] = 'Umgeleiteter Link';
$string['health_sig_linkunreachable'] = 'Link nicht erreichbar';
$string['health_sig_stale'] = 'Lange nicht geändert';
$string['health_site'] = 'Website';
$string['health_stale'] = 'Zuletzt geändert am {$a}';
$string['health_summary'] = '{$a->n} Kurse, {$a->issues} davon mit etwas zum Anschauen.';
$string['health_task'] = 'Inhaltszustand: externe Links prüfen';
$string['health_title'] = 'Inhaltszustand';
$string['health_totals'] = 'Befunde nach Schweregrad';
$string['healthlinkskip'] = 'Linkprüfung: Hosts, die nicht abgefragt werden';
$string['healthlinkskip_desc'] = 'Host-Muster (* = beliebige Zeichen), eines pro Zeile, deren Links aufgeführt, aber nie abgefragt werden, z. B. Hosts, die es nur in einem Lab gibt.';
$string['healthstalemonths'] = 'Inhaltszustand: Monate, bis Inhalt als lange nicht geändert gilt';
$string['healthstalemonths_desc'] = 'Eine Seite, ein Kapitel oder eine Abschnittsbeschreibung, deren letzte Änderung in Moodle älter ist, erscheint als «Lange nicht geändert». 0 = aus.';
$string['pluginname'] = 'Kurs als Code';
$string['privacy:metadata:change'] = 'Änderungsvorschläge: vorgeschlagene Korrekturen einer Aktivität, ihre Prüfung und der daraus erstellte Pull Request.';
$string['privacy:metadata:change:anchor'] = 'Wo auf der Seite der Vorschlag gemacht wurde: die ausgewählten Wörter mit dem Text darum herum oder ein Bild, eine Codebox oder eine Tabelle.';
$string['privacy:metadata:change:newtext'] = 'Der vorgeschlagene Text.';
$string['privacy:metadata:change:note'] = 'Was falsch ist, in ihren Worten.';
$string['privacy:metadata:change:oldtext'] = 'Der zu ersetzende Text.';
$string['privacy:metadata:change:reviewcomment'] = 'Der Kommentar der prüfenden Person.';
$string['privacy:metadata:change:reviewerid'] = 'Wer angenommen oder abgelehnt hat.';
$string['privacy:metadata:change:timecreated'] = 'Wann vorgeschlagen wurde.';
$string['privacy:metadata:change:timereviewed'] = 'Wann entschieden wurde.';
$string['privacy:metadata:change:userid'] = 'Wer die Änderung vorgeschlagen hat.';
$string['privacy:metadata:changeshot'] = 'Der Screenshot eines Änderungsvorschlags.';
$string['privacy:metadata:git'] = 'Ein angenommener Änderungsvorschlag wird ins Inhalts-Repository gepusht und ein Pull Request eröffnet: Autor des Commits ist der Name der vorschlagenden Person, der Pull Request nennt sie und die prüfende Person.';
$string['privacy:metadata:git:fullname'] = 'Vollständiger Name der vorschlagenden und der annehmenden Person.';
$string['privacy:metadata:git:note'] = 'Hinweis und Texte des Änderungsvorschlags.';
$string['privacy:metadata:state'] = 'Build-Stand pro Aktivität (Fingerabdruck und Quelle einer aus Dateien gebauten Aktivität). Nennt keine Person.';
$string['privacy:metadata:state:userid'] = 'Hier nicht verwendet (immer 0).';
$string['suggest_block_code'] = 'Codebox';
$string['suggest_block_image'] = 'Bild';
$string['suggest_block_table'] = 'Tabelle';
$string['suggest_blockbtn_code'] = 'Änderung an dieser Codebox vorschlagen';
$string['suggest_blockbtn_image'] = 'Änderung an diesem Bild vorschlagen';
$string['suggest_blockbtn_table'] = 'Änderung an dieser Tabelle vorschlagen';
$string['suggest_by'] = 'Vorgeschlagen von {$a->by}, {$a->when}';
$string['suggest_cancel'] = 'Abbrechen';
$string['suggest_close'] = 'Schliessen';
$string['suggest_count0'] = 'Noch keine offenen Vorschläge auf dieser Seite.';
$string['suggest_count1'] = '1 offener Vorschlag auf dieser Seite ist markiert.';
$string['suggest_countn'] = '{$a} offene Vorschläge auf dieser Seite sind markiert.';
$string['suggest_failed'] = 'Nicht gespeichert: {$a}';
$string['suggest_general'] = 'Allgemeiner Vorschlag';
$string['suggest_general_list'] = 'Allgemeine Vorschläge:';
$string['suggest_hint'] = 'Wählen Sie die Wörter aus, die sich ändern sollen, oder klicken Sie auf ein Bild, eine Codebox oder eine Tabelle.';
$string['suggest_item'] = 'Vorschlag {$a}';
$string['suggest_keys'] = 'Tastatur: nach dem Auswählen Alt+Umschalt+S drücken.';
$string['suggest_loadfailed'] = 'Die Vorschläge konnten nicht geladen werden ({$a}). Laden Sie die Seite neu und schalten Sie den Vorschlagsmodus wieder ein.';
$string['suggest_marker'] = 'Vorschlag {$a->n} ({$a->status}): {$a->what}';
$string['suggest_mode'] = 'Vorschlagsmodus';
$string['suggest_note'] = 'Notiz (optional)';
$string['suggest_off'] = 'Der Vorschlagsmodus ist aus.';
$string['suggest_on'] = 'Der Vorschlagsmodus ist an. Wählen Sie Wörter auf der Seite aus oder klicken Sie auf ein Bild, eine Codebox oder eine Tabelle, um eine Änderung vorzuschlagen. Offene Vorschläge sind markiert.';
$string['suggest_open'] = 'Änderungsantrag öffnen';
$string['suggest_reviewonly'] = 'Offene Vorschläge sind auf der Seite markiert.';
$string['suggest_save'] = 'Speichern';
$string['suggest_saved'] = 'Vorschlag gespeichert. Er ist auf der Seite markiert.';
$string['suggest_selectfirst'] = 'Wählen Sie zuerst die Wörter aus, die sich ändern sollen.';
$string['suggest_shot'] = 'Screenshot (optional)';
$string['suggest_target'] = 'Worauf Sie zeigen';
$string['suggest_toolong'] = 'Das ist zu viel Text für einen Vorschlag (höchstens 2000 Zeichen). Wählen Sie weniger aus oder nutzen Sie den allgemeinen Vorschlag.';
$string['suggest_unplaced'] = 'Nicht auf der Seite platziert (der Text hat sich seither geändert):';
$string['suggest_yours'] = 'Ihre Fassung';
$string['suggest_yourshelp'] = 'Ändern Sie nur, was falsch ist. Der Rest bleibt, wie er ist.';
