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

namespace format_progressdashboard\output;

use context_course;
use core_courseformat\output\section_renderer;
use format_progressdashboard\local\progress;
use moodle_url;
use stdClass;

/**
 * Renderer for the progress dashboard course format.
 *
 * The embed_* functions can be called from the Generico filter, for example
 * {GENERICO:type="renderedcontent",renderer="format_progressdashboard",function="embed_strip",args="12"}
 *
 * @package    format_progressdashboard
 * @copyright  2026 Justin Hunt <justin@poodll.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renderer extends section_renderer {
    /**
     * The full student dashboard for the course page.
     *
     * @param stdClass $course
     * @return string
     */
    public function render_dashboard(stdClass $course): string {
        global $USER;
        $context = context_course::instance($course->id);
        $data = $this->dashboard_data($course, $USER->id);
        $data->isteacher = has_capability('moodle/course:update', $context);
        return $this->render_from_template('format_progressdashboard/dashboard', $data);
    }

    /**
     * The course content widget. A student opening one lesson (section page) gets the lesson page;
     * everything else, including the editor, is Moodle's standard content.
     *
     * @param \core_courseformat\output\local\content $widget
     * @return string
     */
    public function render_content($widget): string {
        global $USER;
        $format = course_get_format($this->page->course);
        $sectionnum = $format->get_sectionnum();
        if (!$this->page->user_is_editing() && $sectionnum) {
            $data = $this->lesson_data($format->get_course(), $USER->id, $sectionnum);
            if ($data) {
                return $this->render_from_template('format_progressdashboard/lesson', $data);
            }
        }
        return $this->render_from_template($widget->get_template_name($this), $widget->export_for_template($this));
    }

    /**
     * Template context for one lesson's page.
     *
     * @param stdClass $course
     * @param int $userid
     * @param int $sectionnum
     * @return stdClass|null Null when the section is not a lesson the user can open.
     */
    protected function lesson_data(stdClass $course, int $userid, int $sectionnum): ?stdClass {
        $page = progress::lesson($course, $userid, $sectionnum);
        if (!$page) {
            return null;
        }
        $context = context_course::instance($course->id);
        $lesson = $page->lesson;
        $data = new stdClass();
        $data->name = $lesson->name;
        $data->scene = $lesson->scene->out(false);
        $data->backurl = (new moodle_url('/course/view.php', ['id' => $course->id]))->out(false);
        $data->position = get_string(
            'lessonposition',
            'format_progressdashboard',
            (object)['index' => $lesson->index, 'total' => $page->total]
        );
        $data->isdone = $lesson->isdone;
        $a = (object)['done' => $lesson->completed, 'total' => $lesson->activities];
        $data->donetext = get_string('doneof', 'format_progressdashboard', $a);
        $data->segments = [];
        for ($i = 0; $i < $lesson->activities; $i++) {
            $data->segments[] = ['done' => $i < $lesson->completed];
        }
        $summary = trim(strip_tags($page->section->summary ?? '', '<img><iframe><video><audio>'));
        $data->summary = $summary === '' ? '' : format_text(
            file_rewrite_pluginfile_urls(
                $page->section->summary,
                'pluginfile.php',
                $context->id,
                'course',
                'section',
                $page->section->id
            ),
            $page->section->summaryformat,
            ['context' => $context]
        );

        $data->activities = [];
        foreach ($page->activities as $item) {
            $cm = $item->cm;
            if (!$cm->url) {
                // A text and media area or similar: show its content as part of the page.
                $content = $cm->uservisible ? $cm->get_formatted_content(['overflowdiv' => true, 'noclean' => true]) : '';
                if (trim(strip_tags($content, '<img><iframe><video><audio>')) !== '') {
                    $data->activities[] = ['isnote' => true, 'content' => $content];
                }
                continue;
            }
            $activity = [
                'name' => $cm->get_formatted_name(),
                'modname' => $cm->get_module_type_name(),
                'icon' => $cm->get_icon_url()->out(false),
                'url' => $cm->url->out(false),
                'isopen' => $item->isopen,
                'isdone' => $item->isdone,
                'isnext' => $item->isnext,
                'tracked' => $item->tracked,
            ];
            if ($item->isnext) {
                $activity['action'] = get_string($lesson->completed ? 'continue' : 'start', 'format_progressdashboard');
            } else if ($item->isdone) {
                $activity['action'] = get_string('again', 'format_progressdashboard');
            } else if ($item->isopen) {
                $activity['action'] = get_string('open', 'format_progressdashboard');
            }
            if (!$item->isopen && !empty($cm->availableinfo)) {
                $activity['availability'] = \core_availability\info::format_info($cm->availableinfo, $course);
            }
            $data->activities[] = $activity;
        }
        return $data;
    }

    /**
     * One-row progress strip, for any page.
     *
     * @param int|string $courseid
     * @return string
     */
    public function embed_strip($courseid = 0): string {
        return $this->embed('strip', $courseid);
    }

    /**
     * Progress bar only, for any page.
     *
     * @param int|string $courseid
     * @return string
     */
    public function embed_bar($courseid = 0): string {
        return $this->embed('bar', $courseid);
    }

    /**
     * Progress card, for a block.
     *
     * @param int|string $courseid
     * @return string
     */
    public function embed_card($courseid = 0): string {
        return $this->embed('card', $courseid);
    }

    /**
     * Render one of the small forms, if the user may see the course.
     *
     * @param string $template strip, bar or card
     * @param int|string $courseid 0 means the current course.
     * @return string
     */
    protected function embed(string $template, $courseid): string {
        global $DB, $USER;
        $courseid = clean_param($courseid, PARAM_INT);
        if (!$courseid) {
            $courseid = $this->page->course->id ?? 0;
        }
        $course = $DB->get_record('course', ['id' => $courseid, 'format' => 'progressdashboard']);
        if (!$course || !can_access_course($course)) {
            return '';
        }
        $data = $this->dashboard_data($course, $USER->id);
        return $this->render_from_template('format_progressdashboard/' . $template, $data);
    }

    /**
     * Build the template context shared by the dashboard and the small forms.
     *
     * @param stdClass $course
     * @param int $userid
     * @return stdClass
     */
    protected function dashboard_data(stdClass $course, int $userid): stdClass {
        $format = course_get_format($course);
        $options = $format->get_format_options();
        $context = context_course::instance($course->id);
        $progress = progress::get($course, $userid);
        $cols = max(3, min(5, (int)($options['dashcolumns'] ?? 3)));

        $data = new stdClass();
        $data->coursename = format_string($course->fullname, true, ['context' => $context]);
        $data->courseurl = (new moodle_url('/course/view.php', ['id' => $course->id]))->out(false);
        $data->total = $progress->total;
        $data->done = $progress->done;
        $data->haslessons = $progress->total > 0;
        $data->progresspct = $progress->total ? (int)round($progress->done / $progress->total * 100) : 0;
        $data->progressdeg = (int)round($data->progresspct * 3.6);

        $data->haswords = !empty($progress->words);
        if ($data->haswords) {
            $data->learned = $progress->words->learned;
            $data->totalwords = $progress->words->total;
            $data->learnedpct = (int)round($progress->words->learned / $progress->words->total * 100);
        }

        $level = trim($options['levelcontent'] ?? '');
        $data->haslevel = $level !== '';
        $data->levelhtml = $data->haslevel ? format_text($level, FORMAT_HTML, ['context' => $context]) : '';
        $beside = trim($options['besidefreepractice'] ?? '');
        $data->besidehtml = $beside !== '' ? format_text($beside, FORMAT_HTML, ['context' => $context]) : '';
        $data->hasfree = !empty($progress->freepractice);
        $data->freeurl = $data->hasfree ? $progress->freepractice->out(false) : '';
        $data->statcount = 1 + ($data->haswords ? 1 : 0) + ($data->haslevel ? 1 : 0);

        // The next lesson, and the Next button.
        $next = $progress->next;
        $data->hasnext = $next !== null;
        $data->alldone = $progress->alldone;

        // There is nothing to practise freely at the Begin stage: no lesson done and none started.
        $data->freelocked = $data->hasfree && $next !== null && !$progress->done && !$next->completed;
        $data->freelockedhint = $data->freelocked ? get_string('freepracticelocked', 'format_progressdashboard') : '';

        if ($next) {
            $partial = $next->completed > 0;
            $data->nexturl = $next->nexturl->out(false);
            $data->nextname = $next->name;
            $data->nextlabel = get_string($partial ? 'continue' : ($progress->done ? 'next' : 'begin'), 'format_progressdashboard');
            $a = (object)['name' => $next->name, 'done' => $next->completed, 'total' => $next->activities];
            $data->nextsub = get_string($partial ? 'nextsubpartial' : 'nextsub', 'format_progressdashboard', $a);
        }

        // Tiles: done lessons and then the next one, in rows, newest row on top, so the
        // next tile is always top right. Blank cells pad the oldest (bottom) row on the left.
        $items = [];
        foreach ($progress->lessons as $lesson) {
            if ($lesson->isdone) {
                $items[] = ['isdone' => true, 'name' => $lesson->name, 'url' => $lesson->url->out(false),
                    'scene' => $lesson->scene->out(false)];
            }
        }
        if ($next) {
            $segments = [];
            for ($i = 0; $i < $next->activities; $i++) {
                $segments[] = ['done' => $i < $next->completed];
            }
            $a = (object)['done' => $next->completed, 'total' => $next->activities];
            $items[] = ['isnext' => true, 'name' => $next->name, 'url' => $next->url->out(false),
                'scene' => $next->scene->out(false),
                'partial' => $next->completed > 0, 'segments' => $segments,
                'donetext' => get_string('doneof', 'format_progressdashboard', $a),
                'caption' => get_string($next->completed ? 'inprogress' : 'upnext', 'format_progressdashboard', $a)];
        } else if ($progress->alldone) {
            $items[] = ['isalldone' => true];
        }
        $cells = [];
        if ($items) {
            $pad = ($cols - (count($items) % $cols)) % $cols;
            $blank = ['isblank' => true];
            if (count($items) <= $cols) {
                // A single row (no lesson or one lesson done): show the empty places as slots waiting to
                // be filled, so the journey does not look empty. The first one says what they are for.
                $blank = ['isplaceholder' => true];
            }
            $seq = array_merge(array_fill(0, $pad, $blank), $items);
            if ($pad && count($items) <= $cols && !$progress->done) {
                $seq[0]['placeholdertext'] = get_string('journeyplaceholder', 'format_progressdashboard');
            }
            foreach (array_reverse(array_chunk($seq, $cols)) as $row) {
                $cells = array_merge($cells, $row);
            }
        }
        $data->cells = $cells;
        $data->cols = $cols;

        // Locked tiles: every lesson that is not done and is not the current one, in forward order.
        $locked = [];
        if (!empty($options['showlocked'])) {
            foreach ($progress->lessons as $lesson) {
                if (!$lesson->isdone && $lesson !== $next) {
                    $locked[] = ['name' => $lesson->name, 'scene' => $lesson->scene->out(false),
                        'lockedlabel' => get_string('lessonlocked', 'format_progressdashboard', $lesson->name)];
                }
            }
        }
        $data->locked = $locked;
        $data->haslocked = !empty($locked);
        $data->lockedcount = count($locked);
        return $data;
    }
}
