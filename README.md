# Progress dashboard course format for Moodle

**A course format that shows students their progress through a course as a journey of lesson tiles.**

Instead of a long list of sections, students open the course to a dashboard: how many words they
have learned, how many lessons they have done, their level, a Free practice button, a Next button
that takes them straight to their next activity, and a tile for each lesson. The format was made for
language courses built from Poodll Wordcards and MiniLesson activities, but works with any activity
that has completion tracking.

- **Plugin:** `format_progressdashboard` (course format)
- **Maintainer:** Justin Hunt, Poodll
- **Documentation:** https://support.poodll.com
- **License:** GNU GPL v3 or later

---

## Contents

- [Requirements](#requirements)
- [Installation](#installation)
- [How a course is organised](#how-a-course-is-organised)
- [What students see](#what-students-see)
- [What teachers see](#what-teachers-see)
- [Course settings](#course-settings)
- [Lesson settings](#lesson-settings)
- [Showing progress on other pages](#showing-progress-on-other-pages)
- [Levels and XP](#levels-and-xp)
- [Backup and restore](#backup-and-restore)
- [Privacy](#privacy)

---

## Requirements

- Moodle 5.1 or later.
- Completion tracking turned on for the course, and on the activities that make up each lesson.
- Optional:
  - **Poodll Wordcards** (`mod_wordcards`), for the words learned count.
  - **Generico** or **Generico Two** (`filter_generico`, `filter_genericotwo`), for showing progress on
    other pages and for embedding the Wordcards language chooser.
  - **Level Up XP** (`block_xp`) with its shortcodes filter (`filter_shortcodes`), for the level box.

## Installation

Put the plugin in `course/format/progressdashboard` (under `public/` in Moodle 5.1 and later), then
visit *Site administration > Notifications* to install it. Or clone it:

```bash
git clone https://github.com/justinhunt/moodle-format_progressdashboard.git public/course/format/progressdashboard
```

Then choose **Progress dashboard** as the course format in a course's settings.

## How a course is organised

- **Each section is a lesson.** A section counts as a lesson when it holds at least one activity with
  completion tracking. Sections without one (for example a section of resources) are not shown as
  lessons.
- **A lesson is done** when every tracked activity in it is complete. A lesson can hold one activity
  or several, such as three Wordcards activities and a MiniLesson.
- **The General section** (section 0) is not a lesson. Its first visible activity is the target of the
  **Free practice** button, so put the activity for free practice there first.
- **Restrictions are respected.** A lesson or activity that Moodle shows greyed out ("Not available
  unless...") is shown locked. One that is hidden is not shown at all.

## What students see

### The dashboard

- **Stats band:**
  - **Learned:** words learned out of the words in the course's Wordcards activities. Hidden when the
    course has no Wordcards words.
  - **Progress:** lessons done out of the lessons in the course.
  - **Level:** whatever the teacher puts in the level box, for example a Level Up XP badge. Hidden
    when the level box is empty.
- **Buttons:**
  - **Free practice** opens the first activity in the General section. It unlocks once the student
    has finished their first activity.
  - Text the teacher puts beside Free practice, for example a language chooser.
  - **Begin / Next / Continue** goes straight into the next unfinished activity.
- **Your journey:** a tile for each lesson done, and for the next lesson. Tiles are laid out newest
  first, so the student's next lesson is always at the end of the top row and they never need to scroll
  to find it; their most recent lessons are near the top. A done tile has a tick, and the next tile
  has an arrow and, when the lesson is part done, a bar showing how far ("1 of 4").
- **Upcoming lessons:** the lessons after the next one, as locked tiles, so the page does not change
  height as the student progresses. This can be turned off.

Tiles of a lesson with one activity open that activity. Tiles of a lesson with several activities open
the lesson page.

### The lesson page

The lesson page lists a lesson's activities under a banner with the lesson's scene and progress. Each
activity is a card with its icon, name and type. A done activity has a tick and an **Again** button,
the next unfinished one is highlighted with **Start** or **Continue**, and a restricted one is shown
locked with Moodle's reason. The section's description, and any text and media areas in the section,
are shown too.

The lesson page replaces Moodle's single section page for students, so the link to the section in the
breadcrumb inside an activity leads there as well. Activities open on their own page as usual.

## What teachers see

With editing off, teachers see the same dashboard and lesson pages as students, with a note that this
is the student view. With editing on, the course and its section pages use Moodle's standard course
editor, so lessons and activities are managed in the usual way.

## Course settings

In the course's settings, under *Course format*:

| Setting | What it does |
|---|---|
| **Tiles per row** | 3, 4 or 5 tiles in each row of the journey. |
| **Show upcoming lessons** | Show the lessons after the next one as locked tiles. |
| **Level box content** | Text for the level box, run through the course's filters for each student. Leave empty to hide the level box. |
| **Beside Free practice** | Text shown beside the Free practice button, run through the course's filters for each student. |

For example, to show a Level Up XP badge and level name in the level box:

```
[xpbadge]
[xplevelname]
```

And to show the Wordcards language chooser beside Free practice (with Generico Two):

```
{G2:type="renderedcontent",renderer="mod_wordcards",function="embed_nativelangchooser",args="<wordcards cmid>|1"}
```

## Lesson settings

In each section's settings:

| Setting | What it does |
|---|---|
| **Tile scene** | The picture on the lesson's tile, from 12 built-in marine scenes. With *Automatic*, lessons are given the scenes in turn. |
| **Tile picture** | Upload a picture of your own for the tile, used instead of the scene. A landscape picture about 800 by 500 pixels works best. Delete it to go back to the scene. |

## Showing progress on other pages

The format's renderer has three functions that show a student's progress in a course on any page that
runs filters, such as the student's Dashboard (in a Text block) or a course's front page. They are
called through the `renderedcontent` template of Generico or Generico Two, with the course id as the
argument:

| Function | Shows |
|---|---|
| `embed_strip` | One row: level, course name, words and lessons bars, and a Next button. |
| `embed_bar` | Course name and a progress bar. |
| `embed_card` | A card for a block: level, words and lessons figures, a progress bar and a Continue button. |

```
{G2:type="renderedcontent",renderer="format_progressdashboard",function="embed_strip",args="12"}
{GENERICO:type="renderedcontent",renderer="format_progressdashboard",function="embed_card",args="12"}
```

They show nothing to a user who cannot access the course, or when the course does not use this format.
The level shown is the course's level box content.

## Levels and XP

The format does not award points itself. Use Level Up XP and its rules, and show the level with the
shortcodes filter in the level box. Poodll Wordcards logs a *word learned* event the first time a
student learns each word, which Level Up XP counts under its **Produce content** rule, so a course can
give XP for each word learned.

## Backup and restore

The tile scene and uploaded tile pictures of each lesson are included in course backups and restored
with the course.

## Privacy

The format stores no personal data. It reads activity completion and Wordcards progress to show a
student their own progress.
