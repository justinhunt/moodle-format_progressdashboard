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
 * Restore of the progress dashboard format: the tile pictures.
 *
 * @package    format_progressdashboard
 * @copyright  2026 Justin Hunt <justin@poodll.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_format_progressdashboard_plugin extends restore_format_plugin {
    /**
     * Where the tile picture of a lesson is in the backup.
     *
     * @return restore_path_element[]
     */
    protected function define_section_plugin_structure() {
        return [new restore_path_element('progressdashboard_picture', $this->get_pathfor('/'))];
    }

    /**
     * Restore the tile picture of one lesson. The picture belongs to the new section, not the old one.
     *
     * @param array $data The backed up element: sectionid is the id of the lesson in the old course.
     */
    public function process_progressdashboard_picture($data) {
        $oldsectionid = $data['sectionid'] ?? 0;
        $newsectionid = $this->task->get_sectionid();
        if (!$oldsectionid || !$newsectionid) {
            return;
        }
        $this->set_mapping('progressdashboard_picture', $oldsectionid, $newsectionid, true);
        $this->add_related_files('format_progressdashboard', 'scene', 'progressdashboard_picture');
    }
}
