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

namespace format_progressdashboard\local;

use context_course;
use moodle_url;

/**
 * The pictures teachers upload for lesson tiles.
 *
 * A picture is a course file, in the course context, in the "scene" area of this plugin. Its item id is
 * the id of the section (lesson) it belongs to, and there is at most one per lesson.
 *
 * @package    format_progressdashboard
 * @copyright  2026 Justin Hunt <justin@poodll.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scene_picture {
    /** @var string The file API component. */
    public const COMPONENT = 'format_progressdashboard';

    /** @var string The file API area. */
    public const FILEAREA = 'scene';

    /** @var int Largest picture that can be uploaded, in bytes. Tiles are small, so large files only slow the page. */
    public const MAXBYTES = 3145728;

    /**
     * Options for the file manager on the lesson settings form.
     *
     * Raster pictures only. SVG is left out because a file opened directly in the browser can run scripts.
     *
     * @return array
     */
    public static function options(): array {
        return [
            'subdirs' => 0,
            'maxfiles' => 1,
            'maxbytes' => self::MAXBYTES,
            'accepted_types' => ['.png', '.jpg', '.jpeg', '.gif', '.webp'],
        ];
    }

    /**
     * The uploaded pictures of a course, by lesson.
     *
     * @param int $courseid
     * @return moodle_url[] Picture URLs, keyed by section id.
     */
    public static function urls(int $courseid): array {
        $context = context_course::instance($courseid);
        $files = get_file_storage()->get_area_files(
            $context->id,
            self::COMPONENT,
            self::FILEAREA,
            false,
            'itemid, filepath, filename',
            false
        );
        $urls = [];
        foreach ($files as $file) {
            if (isset($urls[$file->get_itemid()])) {
                continue;
            }
            // The modified time is in the path, so a replaced picture is not served from a browser's cache.
            $urls[$file->get_itemid()] = moodle_url::make_pluginfile_url(
                $context->id,
                self::COMPONENT,
                self::FILEAREA,
                $file->get_itemid(),
                '/' . $file->get_timemodified() . '/',
                $file->get_filename()
            );
        }
        return $urls;
    }

    /**
     * Delete the picture of a lesson.
     *
     * @param int $courseid
     * @param int $sectionid
     */
    public static function delete(int $courseid, int $sectionid): void {
        $context = context_course::instance($courseid);
        get_file_storage()->delete_area_files($context->id, self::COMPONENT, self::FILEAREA, $sectionid);
    }
}
