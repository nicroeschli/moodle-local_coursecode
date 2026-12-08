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
 * Strings of local_coursecode (en).
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['change_accept'] = 'Accept';
$string['change_acceptedbranch'] = 'Accepted. The change is on its own branch in the content repository ({$a}); no pull request was opened (no API set).';
$string['change_acceptedby'] = 'Accepted by';
$string['change_acceptedbyhand'] = 'Accepted as changed by hand ({$a}).';
$string['change_acceptedhand'] = 'Accepted. No content repository is set up, so no pull request was made: change {$a} by hand.';
$string['change_acceptednote'] = 'Accepted as a note. There was no text to change, so no pull request was made.';
$string['change_acceptedpr'] = 'Accepted. A pull request with the change of {$a} is open.';
$string['change_activity'] = 'Activity';
$string['change_aftermerge'] = 'After the merge, the blueprint gets the change with the next content sync; runs get it with their next pull (their lock rules apply).';
$string['change_ambiguous'] = 'The text now is in the file {$a} times. Make it longer so it appears only once.';
$string['change_back'] = 'All change requests';
$string['change_badanchor'] = 'The place on the page was not recognised. Select the words again.';
$string['change_badshot'] = 'The screenshot must be one image (PNG, JPEG, GIF or WebP) up to 5 MB.';
$string['change_branch'] = 'Branch';
$string['change_busy'] = 'Another change request is being accepted right now. Try again in a minute.';
$string['change_by'] = 'Suggested by';
$string['change_byhand'] = 'I changed the file by hand';
$string['change_byhand_help'] = 'The words were not found in the file as they were suggested. Change the file yourself, then accept here: the decision is recorded, nothing is committed.';
$string['change_comment'] = 'Comment';
$string['change_commenthelp'] = 'Required to reject; it is shown to the person who suggested the change.';
$string['change_commentneeded'] = 'Say why you reject it.';
$string['change_course'] = 'Course';
$string['change_decide'] = 'Decide';
$string['change_decidedby'] = 'Decided by';
$string['change_empty_accepted'] = 'No accepted change requests.';
$string['change_empty_all'] = 'No change requests yet.';
$string['change_empty_open'] = 'No open change requests.';
$string['change_empty_rejected'] = 'No rejected change requests.';
$string['change_failed'] = 'Not accepted: {$a} The request stays open; accept it again once this is fixed.';
$string['change_file'] = 'File';
$string['change_filter'] = 'Filter by status';
$string['change_forbidden'] = 'You are not allowed to see this page.';
$string['change_git'] = 'Content repository: {$a}';
$string['change_haserror'] = 'Last accept failed';
$string['change_hastext'] = 'With a proposed text';
$string['change_intro_mine'] = 'Your suggestions and what was decided.';
$string['change_intro_review'] = 'Suggestions of trainers and coordinators. Accept creates a branch and a pull request on the course files; reject needs a comment.';
$string['change_lasterror'] = 'Last accept failed:';
$string['change_mine'] = 'My suggestions';
$string['change_needsedit'] = 'Needs manual edit: {$a}';
$string['change_needsedit_ambiguous'] = 'the words with the text around them are in the file more than once.';
$string['change_needsedit_changed'] = 'the selected words are no longer in the file.';
$string['change_needsedit_context'] = 'the words are in the file, but no longer with the text around them.';
$string['change_needsedit_flag'] = 'Needs manual edit';
$string['change_needsedit_markup'] = 'the change crosses formatting (for example a link or bold text); only plain words are changed automatically.';
$string['change_needsold'] = 'Copy the words you want to change into "Text now".';
$string['change_newtext'] = 'Proposed text';
$string['change_newtext_help'] = 'The new words for the text now. Leave it empty to remove the text now.';
$string['change_nofile'] = 'The activity {$a} has no file in the content repository (only pages and steps can be changed this way).';
$string['change_nosource'] = 'This course has no course files (no blueprint).';
$string['change_note'] = 'What is wrong';
$string['change_note_help'] = 'What you noticed, for example a wrong menu path or a step that does not work as described.';
$string['change_noteneeded'] = 'Say what is wrong.';
$string['change_notfound'] = 'The text now is not in the file. Correct it (copy the exact words) or change the file by hand.';
$string['change_nothing'] = 'Change the words or add a note.';
$string['change_notoken'] = 'No token for the pull request is set up.';
$string['change_notopen'] = 'This change request is already decided.';
$string['change_oldtext'] = 'Text now';
$string['change_oldtext_help'] = 'Optional: copy the exact words from the page that should change. Needed for a proposed text.';
$string['change_openactivity'] = 'Open the activity';
$string['change_openpr'] = 'Open the pull request';
$string['change_pr'] = 'Pull request: {$a}';
$string['change_preview'] = 'Preview';
$string['change_prheading'] = 'Change request {$a}';
$string['change_prtitle'] = 'Change request {$a->id}: {$a->name}';
$string['change_reject'] = 'Reject';
$string['change_rejected'] = 'Rejected.';
$string['change_removed'] = 'Remove the text now.';
$string['change_review'] = 'Review';
$string['change_reviewtexthelp'] = 'You can correct both texts before you accept. Accept with a text changes the course file on a new branch and opens a pull request; without a text the request is kept as a note.';
$string['change_saved'] = 'Thanks. Your suggestion is saved; the course stays as it is until a coordinator accepts it.';
$string['change_screenshot'] = 'Screenshot';
$string['change_send'] = 'Send suggestion';
$string['change_shotalt'] = 'Screenshot of {$a}';
$string['change_status_accepted'] = 'Accepted';
$string['change_status_all'] = 'All';
$string['change_status_open'] = 'Open';
$string['change_status_rejected'] = 'Rejected';
$string['change_suggest'] = 'Suggest a change';
$string['change_suggestintro'] = 'The course does not change now. A coordinator reviews your suggestion; once accepted, the change goes into the course files and future runs get it.';
$string['change_title'] = 'Change requests';
$string['change_view'] = 'View';
$string['change_where'] = 'Where on the page';
$string['change_wheregeneral'] = 'General suggestion (no place on the page)';
$string['changeapi'] = 'Change requests: API URL';
$string['changeapi_desc'] = 'Base URL of the GitHub REST API for the pull request (https://api.github.com). Empty = push the branch only.';
$string['changebase'] = 'Change requests: base branch';
$string['changebase_desc'] = 'Branch that change request branches start from and pull requests go to.';
$string['changebranchprefix'] = 'Change requests: branch prefix';
$string['changebranchprefix_desc'] = 'Branch name = prefix + request id + activity name.';
$string['changeghrepo'] = 'Change requests: GitHub repository';
$string['changeghrepo_desc'] = 'owner/name of the repository for the pull request. Empty = no pull request.';
$string['changeheading'] = 'Change requests';
$string['changeheading_desc'] = 'An accepted change request with a proposed text becomes a branch with one commit in the content repository and a pull request. The token comes only from the environment variable below (never stored in the database); it is never shown.';
$string['changepath'] = 'Change requests: course folder in the repository';
$string['changepath_desc'] = 'Folder of the course files inside the repository (like the repo folder setting, relative).';
$string['changepreview'] = 'Change requests: preview line';
$string['changepreview_desc'] = 'Text added to the pull request, e.g. a link to the content preview; {branch}, {branchq} (the branch URL-encoded) and {repo} are replaced. Empty = none.';
$string['changerepo'] = 'Change requests: content repository';
$string['changerepo_desc'] = 'Git remote (https URL) that accepted change requests are pushed to. Empty = accepting only records the decision and names the file.';
$string['changetokenenv'] = 'Change requests: token variable';
$string['changetokenenv_desc'] = 'Name of the environment variable with the token (repository push and pull request); it must start with COURSECODE_. Without it, accepting a change request cannot push.';
$string['coursecode:reviewchanges'] = 'Review change requests (accept creates a pull request on the course files)';
$string['coursecode:suggestchange'] = 'Suggest a change on an activity';
$string['coursecode:viewhealth'] = 'See the content health of a course';
$string['coursenav'] = 'Course navigation links';
$string['coursenav_desc'] = 'Show "Content health" and "Change requests" in the course navigation, for users who may use them.';
$string['coursesdir'] = 'Repo folder';
$string['coursesdir_desc'] = 'Folder of the course repository (units: course.yaml with coursecode: true, or the units of a provider); default of --courses of the CLI.';
$string['health_altmissing'] = 'Image without alt text: {$a}';
$string['health_back'] = 'All courses';
$string['health_clean'] = 'Nothing found';
$string['health_col_course'] = 'Course';
$string['health_col_signals'] = 'What was found';
$string['health_csv'] = 'Download CSV';
$string['health_csv_category'] = 'Category';
$string['health_csv_course'] = 'Course';
$string['health_csv_detail'] = 'Detail';
$string['health_csv_fix'] = 'Fix at';
$string['health_csv_severity'] = 'Severity';
$string['health_csv_shortname'] = 'Short name';
$string['health_csv_signal'] = 'Signal';
$string['health_csv_where'] = 'Where';
$string['health_emptypage'] = 'No text and no image: learners see an empty page.';
$string['health_fix'] = 'Fix';
$string['health_forbidden'] = 'Content health is for course authors and managers. You do not edit any course.';
$string['health_intro'] = 'What is wrong or ageing in the course content, per course and blueprint, worst first. Each count opens the course with links to where it is fixed. Nothing here changes a course.';
$string['health_legend'] = 'Severity';
$string['health_linkbroken'] = '{$a->url} does not open ({$a->code})';
$string['health_linkredirect'] = '{$a->url} now leads to {$a->to}';
$string['health_links_checked'] = 'Links last checked {$a}.';
$string['health_links_never'] = 'Links not checked yet.';
$string['health_links_pending'] = 'Link check queued: results appear after the next cron run.';
$string['health_linkunreachable'] = '{$a->url} did not answer when checked on {$a->date} ({$a->code}): the site may have been down or throttling. Check again later.';
$string['health_none'] = 'Nothing found in this course.';
$string['health_open'] = 'Open';
$string['health_opencourse'] = 'Open the course';
$string['health_refresh'] = 'Check links now';
$string['health_refreshqueued'] = 'Link check queued. It runs in the background; reload this page later.';
$string['health_sev_high'] = 'High';
$string['health_sev_low'] = 'Low';
$string['health_sev_medium'] = 'Medium';
$string['health_sevhelp_high'] = 'Wrong for learners now: fix first.';
$string['health_sevhelp_low'] = 'Ageing or worth a look when the course is next revised.';
$string['health_sevhelp_medium'] = 'Probably wrong or unclear: check it.';
$string['health_sig_altmissing'] = 'Image without alt text';
$string['health_sig_emptypage'] = 'Empty page';
$string['health_sig_headingskip'] = 'Skipped heading level';
$string['health_sig_linkbroken'] = 'Broken link';
$string['health_sig_linkredirect'] = 'Redirecting link';
$string['health_sig_linkunreachable'] = 'Link not reachable';
$string['health_sig_stale'] = 'Not changed for long';
$string['health_site'] = 'Site';
$string['health_stale'] = 'Last changed {$a}';
$string['health_summary'] = '{$a->n} courses, {$a->issues} with something to look at.';
$string['health_task'] = 'Content health: check external links';
$string['health_title'] = 'Content health';
$string['health_totals'] = 'Issues by severity';
$string['healthlinkskip'] = 'Link check: hosts not requested';
$string['healthlinkskip_desc'] = 'Host patterns (* = any characters), one per line, whose links are listed but never requested, e.g. hosts that exist only inside a lab.';
$string['healthstalemonths'] = 'Content health: months until content counts as not changed for long';
$string['healthstalemonths_desc'] = 'A page, chapter or section summary whose last change in Moodle is older than this shows as "Not changed for long". 0 = off.';
$string['pluginname'] = 'Course as code';
$string['privacy:metadata:change'] = 'Change requests: suggested fixes of an activity, their review and the pull request made from them.';
$string['privacy:metadata:change:anchor'] = 'Where on the page the suggestion was made: the selected words with the text around them, or a picture, code box or table.';
$string['privacy:metadata:change:newtext'] = 'The proposed text.';
$string['privacy:metadata:change:note'] = 'What is wrong, in their words.';
$string['privacy:metadata:change:oldtext'] = 'The text to replace.';
$string['privacy:metadata:change:reviewcomment'] = 'The reviewer\'s comment.';
$string['privacy:metadata:change:reviewerid'] = 'Who accepted or rejected it.';
$string['privacy:metadata:change:timecreated'] = 'When it was suggested.';
$string['privacy:metadata:change:timereviewed'] = 'When it was decided.';
$string['privacy:metadata:change:userid'] = 'Who suggested the change.';
$string['privacy:metadata:changeshot'] = 'The screenshot of a change request.';
$string['privacy:metadata:git'] = 'An accepted change request is pushed to the content repository and a pull request is opened: the commit author is the name of who suggested it, the pull request names them and the reviewer.';
$string['privacy:metadata:git:fullname'] = 'Full name of who suggested and who accepted the change.';
$string['privacy:metadata:git:note'] = 'The note and texts of the change request.';
$string['privacy:metadata:state'] = 'Build state per activity (fingerprint and source of an activity built from files). Names no user.';
$string['privacy:metadata:state:userid'] = 'Not used here (always 0).';
$string['suggest_block_code'] = 'Code box';
$string['suggest_block_image'] = 'Picture';
$string['suggest_block_table'] = 'Table';
$string['suggest_blockbtn_code'] = 'Suggest a change to this code box';
$string['suggest_blockbtn_image'] = 'Suggest a change to this picture';
$string['suggest_blockbtn_table'] = 'Suggest a change to this table';
$string['suggest_by'] = 'Suggested by {$a->by}, {$a->when}';
$string['suggest_cancel'] = 'Cancel';
$string['suggest_close'] = 'Close';
$string['suggest_count0'] = 'No open suggestions on this page yet.';
$string['suggest_count1'] = '1 open suggestion on this page is marked.';
$string['suggest_countn'] = '{$a} open suggestions on this page are marked.';
$string['suggest_failed'] = 'Not saved: {$a}';
$string['suggest_general'] = 'General suggestion';
$string['suggest_general_list'] = 'General suggestions:';
$string['suggest_hint'] = 'Select the words to change, or click a picture, code box or table.';
$string['suggest_item'] = 'Suggestion {$a}';
$string['suggest_keys'] = 'Keyboard: after selecting, press Alt+Shift+S.';
$string['suggest_loadfailed'] = 'The suggestions could not be loaded ({$a}). Reload the page and switch Suggest mode on again.';
$string['suggest_marker'] = 'Suggestion {$a->n} ({$a->status}): {$a->what}';
$string['suggest_mode'] = 'Suggest mode';
$string['suggest_note'] = 'Note (optional)';
$string['suggest_off'] = 'Suggest mode is off.';
$string['suggest_on'] = 'Suggest mode is on. Select words on the page, or click a picture, code box or table, to suggest a change. Open suggestions are marked.';
$string['suggest_open'] = 'Open the change request';
$string['suggest_reviewonly'] = 'Open suggestions are marked on the page.';
$string['suggest_save'] = 'Save';
$string['suggest_saved'] = 'Suggestion saved. It is marked on the page.';
$string['suggest_selectfirst'] = 'Select the words to change first.';
$string['suggest_shot'] = 'Screenshot (optional)';
$string['suggest_target'] = 'What you point at';
$string['suggest_toolong'] = 'That is too much text for one suggestion (at most 2000 characters). Select less, or use General suggestion.';
$string['suggest_unplaced'] = 'Not placed on the page (the text changed since):';
$string['suggest_yours'] = 'Your version';
$string['suggest_yourshelp'] = 'Change only what is wrong; the rest stays as it is.';
