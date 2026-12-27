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
 * Progress dashboard course format.
 *
 * @package    format_progressdashboard
 * @copyright  2026 Justin Hunt <justin@poodll.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/format/lib.php');

use core\output\inplace_editable;
use format_progressdashboard\local\progress;
use format_progressdashboard\local\scene_picture;

/**
 * Course format class: lessons are sections, students see a progress dashboard.
 */
class format_progressdashboard extends core_courseformat\base {
    /**
     * This format uses sections: one section is one lesson.
     *
     * @return bool
     */
    public function uses_sections() {
        return true;
    }

    /**
     * Only show the course index while editing. Students navigate with the dashboard.
     *
     * @return bool
     */
    public function uses_course_index() {
        global $PAGE;
        return $PAGE->user_is_editing();
    }

    /**
     * Returns the display name of the given section.
     *
     * @param int|stdClass|section_info $section
     * @return string
     */
    public function get_section_name($section) {
        $section = $this->get_section($section);
        if ((string)$section->name !== '') {
            return format_string(
                $section->name,
                true,
                ['context' => context_course::instance($this->courseid)]
            );
        }
        return $this->get_default_section_name($section);
    }

    /**
     * Default section name: "General" for section 0, "Lesson N" otherwise.
     *
     * @param int|stdClass|section_info $section
     * @return string
     */
    public function get_default_section_name($section) {
        $section = $this->get_section($section);
        if ($section->sectionnum == 0) {
            return get_string('section0name', 'format_progressdashboard');
        }
        return get_string('lessonname', 'format_progressdashboard', $section->sectionnum);
    }

    /**
     * The URL to use for the specified course (with section).
     *
     * @param int|stdClass $section
     * @param array $options
     * @return moodle_url
     */
    public function get_view_url($section, $options = []) {
        $options['expanded'] = false;
        return parent::get_view_url($section, $options);
    }

    /**
     * Ajax support for the editing page.
     *
     * @return stdClass
     */
    public function supports_ajax() {
        $ajaxsupport = new stdClass();
        $ajaxsupport->capable = true;
        return $ajaxsupport;
    }

    /**
     * Use the reactive course editor.
     *
     * @return bool
     */
    public function supports_components() {
        return true;
    }

    /**
     * No news forum by default.
     *
     * @return bool
     */
    public function supports_news() {
        return false;
    }

    /**
     * Course format options.
     *
     * Not cached in a static: lang strings are built per call, which is cheap.
     *
     * @param bool $foreditform
     * @return array
     */
    public function course_format_options($foreditform = false) {
        $options = [
            'dashcolumns' => ['default' => 3, 'type' => PARAM_INT],
            'showlocked' => ['default' => 1, 'type' => PARAM_INT],
            'levelcontent' => ['default' => '', 'type' => PARAM_RAW],
            'besidefreepractice' => ['default' => '', 'type' => PARAM_RAW],
        ];
        if ($foreditform) {
            $options['dashcolumns'] += [
                'label' => new lang_string('dashcolumns', 'format_progressdashboard'),
                'element_type' => 'select',
                'element_attributes' => [[3 => '3', 4 => '4', 5 => '5']],
            ];
            $options['showlocked'] += [
                'label' => new lang_string('showlocked', 'format_progressdashboard'),
                'element_type' => 'selectyesno',
                'help' => 'showlocked',
                'help_component' => 'format_progressdashboard',
            ];
            $options['levelcontent'] += [
                'label' => new lang_string('levelcontent', 'format_progressdashboard'),
                'element_type' => 'textarea',
                'element_attributes' => [['rows' => 2, 'cols' => 60]],
                'help' => 'levelcontent',
                'help_component' => 'format_progressdashboard',
            ];
            $options['besidefreepractice'] += [
                'label' => new lang_string('besidefreepractice', 'format_progressdashboard'),
                'element_type' => 'textarea',
                'element_attributes' => [['rows' => 2, 'cols' => 60]],
                'help' => 'besidefreepractice',
                'help_component' => 'format_progressdashboard',
            ];
        }
        return $options;
    }

    /**
     * Section format options: the scene shown on the lesson's tile.
     *
     * @param bool $foreditform
     * @return array
     */
    public function section_format_options($foreditform = false) {
        $options = [
            'scene' => ['default' => '', 'type' => PARAM_ALPHANUMEXT],
        ];
        if ($foreditform) {
            $choices = ['' => get_string('sceneauto', 'format_progressdashboard')];
            foreach (progress::SCENES as $scene) {
                $choices[$scene] = get_string('scene_' . $scene, 'format_progressdashboard');
            }
            $options['scene'] += [
                'label' => new lang_string('scene', 'format_progressdashboard'),
                'element_type' => 'select',
                'element_attributes' => [$choices],
                'help' => 'scene',
                'help_component' => 'format_progressdashboard',
            ];
        }
        return $options;
    }

    /**
     * Adds the format options to the course and lesson settings forms.
     *
     * The lesson form also gets the tile picture file manager. Its files are saved by
     * format_progressdashboard\form\editsection_form, not as a format option.
     *
     * @param MoodleQuickForm $mform
     * @param bool $forsection True for the lesson (section) form, false for the course form.
     * @return array
     */
    public function create_edit_form_elements(&$mform, $forsection = false) {
        $elements = parent::create_edit_form_elements($mform, $forsection);
        if ($forsection) {
            $elements[] = $mform->addElement(
                'filemanager',
                'scenepicture_filemanager',
                get_string('scenepicture', 'format_progressdashboard'),
                null,
                scene_picture::options()
            );
            $mform->addHelpButton('scenepicture_filemanager', 'scenepicture', 'format_progressdashboard');
        }
        return $elements;
    }

    /**
     * The lesson settings form, which also saves the tile picture.
     *
     * @param mixed $action
     * @param array $customdata
     * @return moodleform
     */
    public function editsection_form($action, $customdata = []) {
        if (!array_key_exists('course', $customdata)) {
            $customdata['course'] = $this->get_course();
        }
        return new \format_progressdashboard\form\editsection_form($action, $customdata);
    }

    /**
     * Delete a lesson, and its tile picture with it.
     *
     * @param int|stdClass|section_info $sectionornum
     * @param bool $forcedeleteifnotempty
     * @return bool Whether the lesson was deleted.
     */
    public function delete_section($sectionornum, $forcedeleteifnotempty = false) {
        global $DB;
        $sectionid = null;
        if (is_object($sectionornum)) {
            $sectionid = $sectionornum->id ?? null;
        } else {
            $sectionid = $DB->get_field(
                'course_sections',
                'id',
                ['course' => $this->get_courseid(), 'section' => $sectionornum]
            ) ?: null;
        }
        $deleted = parent::delete_section($sectionornum, $forcedeleteifnotempty);
        if ($deleted && $sectionid) {
            scene_picture::delete($this->get_courseid(), $sectionid);
        }
        return $deleted;
    }

    /**
     * Configuration for the external (mobile app) API.
     *
     * @return array
     */
    public function get_config_for_external() {
        return $this->get_format_options();
    }
}

/**
 * Implements callback inplace_editable() allowing to edit section names in place.
 *
 * @param string $itemtype
 * @param int $itemid
 * @param mixed $newvalue
 * @return inplace_editable|null
 */
function format_progressdashboard_inplace_editable($itemtype, $itemid, $newvalue) {
    global $DB, $CFG;
    require_once($CFG->dirroot . '/course/lib.php');
    if ($itemtype === 'sectionname' || $itemtype === 'sectionnamenl') {
        $section = $DB->get_record_sql(
            'SELECT s.* FROM {course_sections} s JOIN {course} c ON s.course = c.id WHERE s.id = ? AND c.format = ?',
            [$itemid, 'progressdashboard'],
            MUST_EXIST
        );
        return course_get_format($section->course)->inplace_editable_update_section_name($section, $itemtype, $newvalue);
    }
    return null;
}

/**
 * Serves the tile pictures that teachers have uploaded.
 *
 * The path is the section id, a revision (the time the picture was saved, only there so a changed picture
 * is not served from a cache) and the file name.
 *
 * @param stdClass $course
 * @param stdClass|null $cm
 * @param context $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 * @return bool False if the file cannot be served. Otherwise this does not return.
 */
function format_progressdashboard_pluginfile(
    $course,
    $cm,
    $context,
    $filearea,
    $args,
    $forcedownload,
    array $options = []
) {
    if ($context->contextlevel != CONTEXT_COURSE || $filearea !== scene_picture::FILEAREA || count($args) < 3) {
        return false;
    }
    require_login($course);

    $sectionid = (int)array_shift($args);
    $filename = array_pop($args);

    // A lesson that is hidden from this user does not give up its picture either.
    $section = get_fast_modinfo($course)->get_section_info_by_id($sectionid);
    if (!$section || (!$section->visible && !has_capability('moodle/course:viewhiddensections', $context))) {
        return false;
    }

    $file = get_file_storage()->get_file(
        $context->id,
        scene_picture::COMPONENT,
        scene_picture::FILEAREA,
        $sectionid,
        '/',
        $filename
    );
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, 30 * DAYSECS, 0, false, $options);
}
