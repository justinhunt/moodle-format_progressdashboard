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

use completion_info;
use moodle_url;
use stdClass;

/**
 * Works out a student's progress through a progress dashboard course.
 *
 * A lesson is a section (other than section 0) that the student can see and that holds at least one
 * activity with completion tracking. A lesson is done when all of its tracked activities are complete.
 *
 * @package    format_progressdashboard
 * @copyright  2026 Justin Hunt <justin@poodll.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class progress {
    /** @var string[] The scene pictures in pix/scenes, in the order they are given out. */
    public const SCENES = ['lighthouse', 'sailboat', 'kelp', 'reef', 'turtle', 'seahorse',
        'jelly', 'octopus', 'whale', 'wreck', 'treasure', 'angler'];

    /**
     * Compute the progress of one user in one course.
     *
     * @param stdClass $course The course record.
     * @param int $userid
     * @return stdClass {lessons, done, total, next, alldone, words, freepractice}. Each lesson has index,
     *         sectionid, isopen (false when it is shown greyed out), name, scene, activities, completed,
     *         isdone, url and nexturl.
     */
    public static function get(stdClass $course, int $userid): stdClass {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');

        $modinfo = get_fast_modinfo($course, $userid);
        $completion = new completion_info($course);
        $format = course_get_format($course);

        $pictures = scene_picture::urls($course->id);

        $lessons = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            // A section the user cannot open yet still belongs to the course if Moodle shows it greyed out
            // (visible, with a "restricted until..." note). Those become locked lessons. Sections that
            // are hidden outright, or hidden by a restriction that is not shown, do not.
            $open = $section->uservisible;
            if ($section->section == 0 || $section->is_delegated() || !($open || self::is_greyed($section))) {
                continue;
            }
            $tracked = 0;
            $complete = 0;
            $firsturl = null;
            $firstincompleteurl = null;
            foreach ($modinfo->sections[$section->section] ?? [] as $cmid) {
                $cm = $modinfo->cms[$cmid];
                // Likewise an activity that is greyed out (for example until the one before it is complete)
                // counts towards the lesson, but cannot be opened.
                $cmopen = $cm->uservisible;
                if ($cm->deletioninprogress || !($cmopen || (self::is_greyed($cm) && $cm->visibleoncoursepage))) {
                    continue;
                }
                if ($completion->is_enabled($cm) == COMPLETION_TRACKING_NONE) {
                    continue;
                }
                $tracked++;
                $data = $completion->get_data($cm, false, $userid);
                $isdone = in_array($data->completionstate, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS]);
                if ($isdone) {
                    $complete++;
                }
                if ($cm->url && $cmopen) {
                    $firsturl = $firsturl ?? $cm->url;
                    if (!$isdone) {
                        $firstincompleteurl = $firstincompleteurl ?? $cm->url;
                    }
                }
            }
            if (!$tracked) {
                continue;
            }
            $lesson = new stdClass();
            $lesson->index = count($lessons) + 1;
            $lesson->sectionid = $section->id;
            $lesson->isopen = $open;
            $lesson->name = $format->get_section_name($section);
            // An uploaded picture comes first, then the scene chosen for the lesson, then the next in the series.
            $lesson->scene = $pictures[$section->id] ?? self::scene_url($section->scene ?? '', $lesson->index);
            $lesson->activities = $tracked;
            $lesson->completed = $complete;
            $lesson->isdone = ($complete == $tracked);
            // One activity: go straight to it. Several: a done lesson opens its section page.
            if ($tracked == 1 && $firsturl) {
                $lesson->url = $firsturl;
            } else {
                $lesson->url = new moodle_url('/course/section.php', ['id' => $section->id]);
            }
            $lesson->nexturl = $firstincompleteurl ?? $lesson->url;
            $lessons[] = $lesson;
        }

        $result = new stdClass();
        $result->lessons = $lessons;
        $result->total = count($lessons);
        $result->done = count(array_filter($lessons, fn($l) => $l->isdone));
        // The current lesson is the first one not done that can be opened. Every other lesson that is
        // not done is still locked.
        $result->next = null;
        foreach ($lessons as $lesson) {
            if (!$lesson->isdone && $lesson->isopen) {
                $result->next = $lesson;
                break;
            }
        }
        $result->alldone = $result->total > 0 && $result->done == $result->total;
        $result->words = self::words($course->id, $userid);
        $result->freepractice = self::free_practice_url($modinfo);
        return $result;
    }

    /**
     * One lesson's page: the lesson from get() and every activity in its section, in course order.
     *
     * @param stdClass $course The course record.
     * @param int $userid
     * @param int $sectionnum The section number.
     * @return stdClass|null {lesson, total, section, activities}, or null when the section is not a lesson
     *         (section 0, a section with no tracked activity, or one the user cannot open). Each activity
     *         has name, modname, icon, url, isopen, availability, tracked, isdone and isnext; an activity
     *         with no page of its own (a text and media area) has content instead.
     */
    public static function lesson(stdClass $course, int $userid, int $sectionnum): ?stdClass {
        $progress = self::get($course, $userid);
        $modinfo = get_fast_modinfo($course, $userid);
        $section = $modinfo->get_section_info($sectionnum);
        $lesson = null;
        foreach ($progress->lessons as $candidate) {
            if ($section && $candidate->sectionid == $section->id) {
                $lesson = $candidate;
            }
        }
        if (!$lesson || !$lesson->isopen) {
            return null;
        }
        $completion = new completion_info($course);
        $activities = [];
        $nextfound = false;
        foreach ($modinfo->sections[$sectionnum] ?? [] as $cmid) {
            $cm = $modinfo->cms[$cmid];
            if ($cm->deletioninprogress || $cm->get_delegated_section_info()) {
                continue;
            }
            $greyed = self::is_greyed($cm) && $cm->visibleoncoursepage;
            if (!$cm->uservisible && !$greyed) {
                continue;
            }
            if ($cm->uservisible && !$cm->visibleoncoursepage) {
                continue;
            }
            $item = new stdClass();
            $item->cm = $cm;
            $item->isopen = $cm->uservisible;
            $item->tracked = $completion->is_enabled($cm) != COMPLETION_TRACKING_NONE;
            $item->isdone = false;
            if ($item->tracked) {
                $state = $completion->get_data($cm, false, $userid)->completionstate;
                $item->isdone = in_array($state, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS]);
            }
            $item->isnext = false;
            if (!$nextfound && $item->tracked && !$item->isdone && $item->isopen && $cm->url) {
                $item->isnext = true;
                $nextfound = true;
            }
            $activities[] = $item;
        }
        return (object)[
            'lesson' => $lesson,
            'total' => $progress->total,
            'section' => $section,
            'activities' => $activities,
        ];
    }

    /**
     * Whether Moodle shows a section or activity greyed out for this user: it is visible, but a
     * restriction stops them opening it yet and says why.
     *
     * @param \section_info|\cm_info $item
     * @return bool
     */
    protected static function is_greyed($item): bool {
        return !empty($item->visible) && !empty($item->availableinfo);
    }

    /**
     * The picture for a lesson tile. With no scene chosen, scenes are given out in order.
     *
     * @param string $scene The section's scene option.
     * @param int $index The lesson number, from 1.
     * @return moodle_url
     */
    public static function scene_url(string $scene, int $index): moodle_url {
        global $OUTPUT;
        if (!in_array($scene, self::SCENES)) {
            $scene = self::SCENES[($index - 1) % count(self::SCENES)];
        }
        return $OUTPUT->image_url('scenes/' . $scene, 'format_progressdashboard');
    }

    /**
     * Words learned and total words, from the course's wordcards activities.
     *
     * @param int $courseid
     * @param int $userid
     * @return stdClass|null {learned, total}, or null when the course has no wordcards words.
     */
    public static function words(int $courseid, int $userid): ?stdClass {
        global $DB;
        if (!\core_component::get_component_directory('mod_wordcards')) {
            return null;
        }
        $total = $DB->count_records_sql(
            "SELECT COUNT(t.id)
               FROM {wordcards_terms} t
               JOIN {wordcards} w ON w.id = t.modid
              WHERE w.course = :courseid AND t.deleted = 0",
            ['courseid' => $courseid]
        );
        if (!$total) {
            return null;
        }
        $learned = $DB->count_records_sql(
            "SELECT COUNT(a.id)
               FROM {wordcards_associations} a
               JOIN {wordcards_terms} t ON t.id = a.termid
               JOIN {wordcards} w ON w.id = t.modid
              WHERE w.course = :courseid AND t.deleted = 0
                AND a.userid = :userid AND a.successcount >= w.learnpoint",
            ['courseid' => $courseid, 'userid' => $userid]
        );
        return (object)['learned' => $learned, 'total' => $total];
    }

    /**
     * Free practice is the first activity the user can see in section 0.
     *
     * @param \course_modinfo $modinfo
     * @return moodle_url|null
     */
    protected static function free_practice_url(\course_modinfo $modinfo): ?moodle_url {
        foreach ($modinfo->sections[0] ?? [] as $cmid) {
            $cm = $modinfo->cms[$cmid];
            if ($cm->uservisible && !$cm->deletioninprogress && $cm->url) {
                return $cm->url;
            }
        }
        return null;
    }
}
