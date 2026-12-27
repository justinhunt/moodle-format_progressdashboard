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

namespace format_progressdashboard\form;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/editsection_form.php');
require_once($CFG->libdir . '/filelib.php');

use context_course;
use format_progressdashboard\local\scene_picture;

/**
 * The lesson (section) settings form, with the tile picture file manager added.
 *
 * The file manager element itself is added by format_progressdashboard::create_edit_form_elements(),
 * so that it sits with the other lesson options. This class prepares and saves its files.
 *
 * @package    format_progressdashboard
 * @copyright  2026 Justin Hunt <justin@poodll.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class editsection_form extends \editsection_form {
    /**
     * Load the lesson's current picture into the file manager.
     *
     * @param \stdClass|array $defaultvalues
     */
    public function set_data($defaultvalues) {
        $defaultvalues = (object)$defaultvalues;
        $context = context_course::instance($this->_customdata['course']->id);
        $defaultvalues = file_prepare_standard_filemanager(
            $defaultvalues,
            'scenepicture',
            scene_picture::options(),
            $context,
            scene_picture::COMPONENT,
            scene_picture::FILEAREA,
            $defaultvalues->id
        );
        parent::set_data($defaultvalues);
    }

    /**
     * Save the uploaded picture along with the submitted settings.
     *
     * @return \stdClass|null The submitted data, or null if the form was not submitted or is not valid.
     */
    public function get_data() {
        $data = parent::get_data();
        if ($data !== null) {
            $context = context_course::instance($this->_customdata['course']->id);
            $data = file_postupdate_standard_filemanager(
                $data,
                'scenepicture',
                scene_picture::options(),
                $context,
                scene_picture::COMPONENT,
                scene_picture::FILEAREA,
                $data->id
            );
        }
        return $data;
    }
}
