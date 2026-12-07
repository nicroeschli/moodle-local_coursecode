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

namespace local_coursecode;

/**
 * Hook callbacks of local_coursecode.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /** Layouts without a page header (popups, frames, secure quiz). */
    const NOACTION_LAYOUTS = ['embedded', 'popup', 'frametop', 'redirect', 'maintenance', 'secure', 'print', 'login'];

    /**
     * Change requests (suggestion mode): a "Suggest mode" toggle in the header actions of an activity's page, for those
     * who may suggest or review changes (local/coursecode:suggestchange / reviewchanges) in a course with a file side.
     * data-stepbar: a course format that hides the page header may repeat the marked actions elsewhere. With the mode on,
     * selected words, a picture, a code box or a table of the page get a suggestion in place, and the open suggestions are
     * marked (amd/src/suggest.js); participants get neither the toggle nor the script.
     *
     * @param \core\hook\output\before_http_headers $hook
     */
    public static function before_http_headers(\core\hook\output\before_http_headers $hook): void {
        global $PAGE, $USER;
        $activitypage = str_starts_with($PAGE->pagetype, 'mod-') && str_ends_with($PAGE->pagetype, '-view');
        $layout = in_array($PAGE->pagelayout, self::NOACTION_LAYOUTS, true);
        if (during_initial_install() || !isloggedin() || isguestuser() || !$PAGE->cm || !$PAGE->has_set_url()) {
            return;
        }
        if ($layout || !$activitypage) {
            return;
        }
        // A content-only view (e.g. a presenter window) opts out: no toggle, no markers.
        $hook = new hook\before_suggest_mode($PAGE);
        \core\di::get(\core\hook\manager::class)->dispatch($hook);
        if ($hook->is_disabled()) {
            return;
        }
        try {
            $suggest = change\request::can_suggest($PAGE->cm, (int) $USER->id);
            if (!$suggest && !change\request::can_review($PAGE->cm, (int) $USER->id)) {
                return;
            }
        } catch (\Throwable $e) {
            return;
        }
        $label = get_string('suggest_mode', 'local_coursecode');
        // Pencil icon + label; aria-label and title keep the name when a theme shows the icon only (narrow screens).
        $pencil = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" '
            . 'stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 20h9"/>'
            . '<path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>';
        $PAGE->add_header_action(\html_writer::tag(
            'button',
            $pencil . \html_writer::span(s($label), 'cc-suggest-label'),
            ['type' => 'button', 'class' => 'btn btn-outline-secondary btn-sm cc-suggest', 'aria-pressed' => 'false',
                'data-cc-suggest-toggle' => '1', 'data-change-suggest-link' => $PAGE->cm->id,
                'aria-label' => $label, 'title' => $label, 'data-stepbar' => '1']
        ));
        $form = $suggest ? (new \moodle_url('/local/coursecode/change.php', ['cmid' => $PAGE->cm->id]))->out(false) : '';
        $PAGE->requires->js_call_amd('local_coursecode/suggest', 'init', [(int) $PAGE->cm->id, $suggest, $form]);
    }

    /**
     * Behat test site only: change requests publish to the local repository the step "... is a local content repository"
     * made, through the PHPUnit test double (tests/fixtures/test_local_repo.php), so the browser's requests run the real
     * branch, commit and push code. Outside a Behat site nothing is registered: the https-only remote check stays.
     *
     * @param \core\hook\di_configuration $hook DI configuration
     */
    public static function di_configuration(\core\hook\di_configuration $hook): void {
        if (!defined('BEHAT_SITE_RUNNING')) {
            return;
        }
        require_once(__DIR__ . '/../tests/fixtures/test_local_repo.php');
        $path = test_local_repo::behat_remote();
        if (is_dir($path)) {
            $hook->add_definition(change\repo_factory::class, fn() => test_local_repo::factory($path));
        }
    }

    /**
     * The providers' extra page/book fields and built activity types, for local_blueprint's course model.
     *
     * @param \local_blueprint\hook\extensions $hook collector
     */
    public static function blueprint_extensions(\local_blueprint\hook\extensions $hook): void {
        foreach (providers::field_owners() as $field => $provider) {
            $hook->add_field($field, $provider);
        }
        foreach (providers::built_types() as $type) {
            $hook->add_builder($type, providers::builder($type));
        }
    }

    /**
     * A course model's meta and layout were saved: tell the providers.
     *
     * @param \local_blueprint\hook\after_meta_saved $hook
     */
    public static function blueprint_meta_saved(\local_blueprint\hook\after_meta_saved $hook): void {
        providers::meta_saved($hook->courseid, $hook->meta, $hook->layout);
    }

    /**
     * A course model was written into a course: tell the providers.
     *
     * @param \local_blueprint\hook\after_apply $hook
     */
    public static function blueprint_after_apply(\local_blueprint\hook\after_apply $hook): void {
        providers::after_apply($hook->course, $hook->managed, $hook->say);
    }
}
