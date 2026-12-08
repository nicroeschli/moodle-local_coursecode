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
 * Hook callbacks of local_coursecode.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$callbacks = [
    // The providers' fields, built types and notifications for local_blueprint's course model.
    ['hook' => \local_blueprint\hook\extensions::class,
     'callback' => [\local_coursecode\hook_callbacks::class, 'blueprint_extensions']],
    ['hook' => \local_blueprint\hook\after_meta_saved::class,
     'callback' => [\local_coursecode\hook_callbacks::class, 'blueprint_meta_saved']],
    ['hook' => \local_blueprint\hook\after_apply::class,
     'callback' => [\local_coursecode\hook_callbacks::class, 'blueprint_after_apply']],
    // Change requests: "Suggest a change" in the header actions of an activity page.
    ['hook' => \core\hook\output\before_http_headers::class,
     'callback' => [\local_coursecode\hook_callbacks::class, 'before_http_headers']],
    // Behat test site only: change requests publish to the step's local repository (no-op elsewhere).
    ['hook' => \core\hook\di_configuration::class,
     'callback' => [\local_coursecode\hook_callbacks::class, 'di_configuration']],
];
