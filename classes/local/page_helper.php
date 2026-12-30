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

namespace qbank_academictoolkit\local;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');

/**
 * Common setup of the toolkit pages inside a question bank.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page_helper {
    /**
     * Log in, check access and set up $PAGE for a bank page.
     *
     * @param int $cmid bank course module
     * @param \moodle_url $url page URL
     * @param string $title page title
     * @param string $capability capability required on the bank context
     * @return array [cm, context]
     */
    public static function setup_bank_page(
        int $cmid,
        \moodle_url $url,
        string $title,
        string $capability = 'qbank/academictoolkit:view'
    ): array {
        global $PAGE, $COURSE;
        $cm = get_coursemodule_from_id('', $cmid, 0, false, MUST_EXIST);
        require_login($cm->course, false, $cm);
        \core_question\local\bank\helper::require_plugin_enabled(toolkit::COMPONENT);
        $context = \context_module::instance($cm->id);
        require_capability($capability, $context);

        $PAGE->set_url($url);
        $PAGE->set_context($context);
        $PAGE->set_title($title);
        $PAGE->set_heading($COURSE->fullname);
        $PAGE->activityheader->disable();
        $PAGE->set_secondary_active_tab('questionbank');
        $PAGE->add_body_class('qbat-page');
        return [$cm, $context];
    }

    /**
     * Question bank tertiary navigation (the bank's own tab bar).
     *
     * @param \moodle_url $url
     * @return string
     */
    public static function bank_navigation(\moodle_url $url): string {
        global $PAGE;
        $renderer = $PAGE->get_renderer('core_question', 'bank');
        return $renderer->render(new \core_question\output\qbank_action_menu($url));
    }

    /** @var array toolkit views => [feature the view needs, icon] */
    public const VIEWS = [
        'overview' => [null, 'i/dashboard'],
        'coverage' => ['coverage', 'i/report'],
        'assembler' => ['blueprint', 'i/grades'],
        'import' => ['import', 'i/upload'],
        'settings' => [null, 'i/settings'],
    ];

    /**
     * Views of the toolkit the current user can open in this bank.
     *
     * @param \context $context bank context
     * @return string[]
     */
    public static function available_views(\context $context): array {
        $profile = \qbank_academictoolkit\manager\profile_manager::get_profile($context);
        $caps = [
            'settings' => 'qbank/academictoolkit:configurebank',
            'assembler' => 'qbank/academictoolkit:manageblueprints',
            'import' => 'moodle/question:add',
        ];
        $views = [];
        foreach (self::VIEWS as $view => [$feature]) {
            if ($feature && !in_array($feature, $profile->features, true)) {
                continue;
            }
            if (isset($caps[$view]) && !has_capability($caps[$view], $context)) {
                continue;
            }
            $views[] = $view;
        }
        return $views;
    }

    /**
     * Shared page header of every toolkit page: bank name, purpose, intro text and the toolkit tabs.
     *
     * The header is the same on all toolkit pages so users always see where they are, what the
     * page is for and how to get back to the question list.
     *
     * @param \stdClass|\cm_info $cm bank course module
     * @param \context $context bank context
     * @param string $current current view (one of VIEWS), or another page key when $showtabs is false
     * @param string $title page title
     * @param string $intro one or two sentences on what the page does
     * @param string $icon core pix identifier for the header icon
     * @param bool $showtabs whether to show the toolkit tabs
     * @return string HTML
     */
    public static function page_header(
        $cm,
        \context $context,
        string $current,
        string $title,
        string $intro,
        string $icon,
        bool $showtabs = true
    ): string {
        global $OUTPUT;
        $profile = \qbank_academictoolkit\manager\profile_manager::get_profile($context);
        $cmid = (int)$cm->id;
        $tabs = [];
        if ($showtabs) {
            foreach (self::available_views($context) as $view) {
                $tabs[] = [
                    'key' => $view,
                    'label' => get_string('view' . $view, toolkit::COMPONENT),
                    'description' => get_string('view' . $view . '_short', toolkit::COMPONENT),
                    'icon' => $OUTPUT->pix_icon(self::VIEWS[$view][1], '', 'core', ['class' => 'qbat-tab-icon']),
                    'url' => (new \moodle_url('/question/bank/academictoolkit/toolkit.php', ['cmid' => $cmid, 'view' => $view]))
                        ->out(false),
                    'active' => $view === $current,
                ];
            }
        }
        $lockreason = '';
        if ($profile->locked) {
            $lockreason = $profile->policyname
                ? get_string('lockedbypolicy', toolkit::COMPONENT, $profile->policyname)
                : get_string('lockedbyadmin', toolkit::COMPONENT);
        }
        return $OUTPUT->render_from_template('qbank_academictoolkit/page_header', [
            'title' => $title,
            'intro' => $intro,
            'icon' => $OUTPUT->pix_icon($icon, '', 'core', ['class' => 'qbat-header-icon']),
            'bankname' => format_string($cm->name, true, ['context' => $context, 'escape' => false]),
            'purpose' => get_string('purpose_' . $profile->purpose, toolkit::COMPONENT),
            'purposestyle' => 'qbat-purpose-' . $profile->purpose,
            'locked' => (bool)$profile->locked,
            'lockreason' => $lockreason,
            'backurl' => (new \moodle_url('/question/edit.php', ['cmid' => $cmid]))->out(false),
            'backlabel' => get_string('backtobank', toolkit::COMPONENT),
            'tabs' => $tabs,
            'hastabs' => !empty($tabs),
        ]);
    }

    /**
     * Header in the toolkit style for pages outside one bank (category roll-up, admin policies).
     *
     * @param string $title page title
     * @param string $intro one or two sentences on what the page does
     * @param string $icon core pix identifier
     * @param \moodle_url|null $backurl optional link back
     * @param string $backlabel label of the back link
     * @return string HTML
     */
    public static function plain_header(
        string $title,
        string $intro,
        string $icon,
        ?\moodle_url $backurl = null,
        string $backlabel = ''
    ): string {
        global $OUTPUT;
        return $OUTPUT->render_from_template('qbank_academictoolkit/page_header', [
            'title' => $title,
            'intro' => $intro,
            'icon' => $OUTPUT->pix_icon($icon, '', 'core', ['class' => 'qbat-header-icon']),
            'backurl' => $backurl ? $backurl->out(false) : '',
            'backlabel' => $backlabel,
            'hastabs' => false,
        ]);
    }

    /**
     * Category filter for all questions of a bank, whatever category they are in.
     *
     * @param int $contextid bank context
     * @return array
     */
    public static function whole_bank_filter(int $contextid): array {
        return [
            'name' => 'category',
            'jointype' => \core\output\datafilter::JOINTYPE_ANY,
            'values' => [(int)question_get_top_category($contextid, true)->id],
            'filteroptions' => ['includesubcategories' => true],
        ];
    }

    /**
     * URL of the bank question list with toolkit filters applied.
     *
     * @param int $cmid
     * @param int $contextid bank context
     * @param array $filters condition key => values
     * @return \moodle_url
     */
    public static function filtered_bank_url(int $cmid, int $contextid, array $filters): \moodle_url {
        $filter = ['category' => self::whole_bank_filter($contextid)];
        foreach ($filters as $key => $values) {
            $filter[$key] = ['name' => $key, 'jointype' => \core\output\datafilter::JOINTYPE_ANY,
                'values' => array_values($values), 'filteroptions' => []];
        }
        return new \moodle_url('/question/edit.php', ['cmid' => $cmid, 'filter' => json_encode($filter)]);
    }
}
