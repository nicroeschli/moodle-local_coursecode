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
 * Review a change request: text now and proposed text (the reviewer may correct both), a comment, Accept or Reject.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class review extends \moodleform {
    /**
     * Fields.
     */
    protected function definition(): void {
        $m = $this->_form;
        $s = fn($k) => get_string($k, 'local_coursecode');
        $m->addElement('hidden', 'id');
        $m->setType('id', PARAM_INT);
        $m->addElement('textarea', 'oldtext', $s('change_oldtext'), ['rows' => 4, 'cols' => 60]);
        $m->setType('oldtext', PARAM_RAW);
        $m->addElement('textarea', 'newtext', $s('change_newtext'), ['rows' => 4, 'cols' => 60]);
        $m->setType('newtext', PARAM_RAW);
        $m->addElement('static', 'texthelp', '', $s('change_reviewtexthelp'));
        $m->addElement('textarea', 'comment', $s('change_comment'), ['rows' => 3, 'cols' => 60]);
        $m->setType('comment', PARAM_TEXT);
        $m->addElement('static', 'commenthelp', '', $s('change_commenthelp'));
        if (!empty($this->_customdata['needsedit'])) {
            // The quote is no longer in the file with its context; the reviewer changes the file and records it.
            $m->addElement('advcheckbox', 'byhand', $s('change_byhand'));
            $m->addElement('static', 'byhandhelp', '', $s('change_byhand_help'));
        }
        $buttons = [$m->createElement('submit', 'accept', $s('change_accept')),
            $m->createElement('submit', 'reject', $s('change_reject'))];
        $m->addGroup($buttons, 'buttonar', '', [' '], false);
        $m->closeHeaderBefore('buttonar');
    }

    /**
     * Reject needs a comment; a proposed text needs the text it replaces.
     *
     * @param array $data form data
     * @param array $files files
     * @return array errors
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (!empty($data['reject']) && trim((string) $data['comment']) === '') {
            $errors['comment'] = get_string('change_commentneeded', 'local_coursecode');
        }
        if (!empty($data['accept']) && trim((string) $data['newtext']) !== '' && trim((string) $data['oldtext']) === '') {
            $errors['oldtext'] = get_string('change_needsold', 'local_coursecode');
        }
        return $errors;
    }
}
