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
 * Backup of the progress dashboard format: the tile pictures.
 *
 * The format options themselves are backed up by Moodle. This adds the picture file of each lesson.
 *
 * @package    format_progressdashboard
 * @copyright  2026 Justin Hunt <justin@poodll.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_format_progressdashboard_plugin extends backup_format_plugin {
    /**
     * The tile picture of a lesson, attached to the section in the backup.
     *
     * @return backup_plugin_element
     */
    protected function define_section_plugin_structure() {
        // Only for courses in this format.
        $plugin = $this->get_plugin_element(null, $this->get_format_condition(), 'progressdashboard');

        // The id of the lesson is what the picture file is attached to in the backup, and what the
        // restore maps to the new lesson. Pictures are course files, so they are in the course context.
        $courseid = $this->step->get_task()->get_courseid();
        $coursecontextid = context_course::instance($courseid)->id;

        $picture = new backup_nested_element($this->get_recommended_name(), ['sectionid'], ['filename']);
        $picture->set_source_sql(
            "SELECT DISTINCT f.itemid AS sectionid, f.filename
               FROM {files} f
              WHERE f.contextid = :contextid
                AND f.component = 'format_progressdashboard'
                AND f.filearea = 'scene'
                AND f.filename <> '.'
                AND f.itemid = :sectionid",
            ['contextid' => backup_helper::is_sqlparam($coursecontextid), 'sectionid' => backup::VAR_SECTIONID]
        );
        $picture->annotate_files('format_progressdashboard', 'scene', 'sectionid', $coursecontextid);

        $plugin->add_child($picture);
        return $plugin;
    }
}
