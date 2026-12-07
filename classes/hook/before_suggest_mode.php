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

namespace local_coursecode\hook;

/**
 * Dispatched before an activity page gets the "Suggest mode" toggle and script: a plugin that shows the page as
 * content only (e.g. a presenter window) calls disable().
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('An activity page is about to get the Suggest mode toggle (page, disable()).')]
#[\core\attribute\tags('output')]
final class before_suggest_mode {
    /** @var bool the toggle and script stay off */
    private bool $disabled = false;

    /**
     * Constructor.
     *
     * @param \moodle_page $page the activity page
     */
    public function __construct(
        /** @var \moodle_page the activity page */
        public readonly \moodle_page $page,
    ) {
    }

    /**
     * No toggle, no script on this page.
     */
    public function disable(): void {
        $this->disabled = true;
    }

    /**
     * Whether a listener disabled the mode.
     *
     * @return bool
     */
    public function is_disabled(): bool {
        return $this->disabled;
    }
}
