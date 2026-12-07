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

namespace local_coursecode\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Suggest a change on an activity: what is wrong, optionally the text now and the proposed text, a screenshot.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class suggest extends \moodleform {
    /**
     * Fields.
     */
    protected function definition(): void {
        $m = $this->_form;
        $s = fn($k) => get_string($k, 'local_coursecode');
        $m->addElement('hidden', 'cmid');
        $m->setType('cmid', PARAM_INT);
        $m->addElement('textarea', 'note', $s('change_note'), ['rows' => 4, 'cols' => 60]);
        $m->setType('note', PARAM_TEXT);
        $m->addRule('note', null, 'required', null, 'client');
        $m->addHelpButton('note', 'change_note', 'local_coursecode');
        $m->addElement('textarea', 'oldtext', $s('change_oldtext'), ['rows' => 4, 'cols' => 60]);
        $m->setType('oldtext', PARAM_RAW);
        $m->addHelpButton('oldtext', 'change_oldtext', 'local_coursecode');
        $m->addElement('textarea', 'newtext', $s('change_newtext'), ['rows' => 4, 'cols' => 60]);
        $m->setType('newtext', PARAM_RAW);
        $m->addHelpButton('newtext', 'change_newtext', 'local_coursecode');
        $m->addElement('filemanager', 'screenshot', $s('change_screenshot'), null, \local_coursecode\change\request::file_options());
        $this->add_action_buttons(true, $s('change_send'));
    }

    /**
     * A proposed text needs the text it replaces.
     *
     * @param array $data form data
     * @param array $files files
     * @return array errors
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (trim((string) $data['note']) === '') {
            $errors['note'] = get_string('required');
        }
        if (trim((string) ($data['newtext'] ?? '')) !== '' && trim((string) ($data['oldtext'] ?? '')) === '') {
            $errors['oldtext'] = get_string('change_needsold', 'local_coursecode');
        }
        return $errors;
    }
}
