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

namespace qbank_academictoolkit\manager;

use qbank_academictoolkit\local\toolkit;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');

/**
 * Deterministic pre-flight checks for accessibility, item-writing flaws and scoring.
 *
 * The engine only reads question data; it never needs the question type code beyond
 * what question_bank::load_question_data() returns, so it works for any type.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class linter_engine {
    /** @var string Finding blocks a ready status in strict mode. */
    public const SEVERITY_ERROR = 'error';
    /** @var string Finding worth a look. */
    public const SEVERITY_WARNING = 'warning';

    /** @var string Regex for img tags. */
    protected const IMG_PATTERN = '/<img\b[^>]*>/i';
    /** @var string Regex for the alt attribute inside an img tag. */
    protected const ALT_PATTERN = '/\salt\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i';

    /** @var array Thresholds of the bank. */
    protected array $thresholds;

    /** @var string[] Absolute qualifiers to flag. */
    protected array $qualifiers;

    /** @var float Length ratio over the distractor mean that counts as a clue (0.45 = 45 % longer). */
    protected float $lengthratio;

    /**
     * Constructor.
     *
     * @param array|null $thresholds bank thresholds, site defaults when null
     */
    public function __construct(?array $thresholds = null) {
        $this->thresholds = $thresholds ?? profile_manager::site_defaults();
        $qualifiers = (string)(get_config(toolkit::COMPONENT, 'qualifiers') ?: 'always,never,all of the above,none of the above');
        $this->qualifiers = array_values(array_filter(array_map(
            fn($q) => \core_text::strtolower(trim($q)),
            explode(',', $qualifiers)
        )));
        $ratio = get_config(toolkit::COMPONENT, 'lengthcluing');
        $this->lengthratio = ($ratio === false || $ratio === '') ? 0.45 : max(0.05, ((float)$ratio) / 100);
    }

    /**
     * Lint a question.
     *
     * @param \stdClass $question as returned by question_bank::load_question_data()
     * @return array [status, issues]
     */
    public function lint(\stdClass $question): array {
        $issues = [];
        $text = (string)($question->questiontext ?? '');
        $this->check_text($text, $question, $issues);
        $this->check_images($text, $issues);
        $this->check_markup($text, $issues);
        $this->check_mark($question, $issues);
        $this->check_answers($question, $issues);
        return [self::status_for($issues), $issues];
    }

    /**
     * Overall status for a list of findings.
     *
     * @param array $issues
     * @return int one of the toolkit::LINT_* constants
     */
    public static function status_for(array $issues): int {
        $status = toolkit::LINT_PASS;
        foreach ($issues as $issue) {
            if ($issue['severity'] === self::SEVERITY_ERROR) {
                return toolkit::LINT_ERROR;
            }
            $status = toolkit::LINT_WARNING;
        }
        return $status;
    }

    /**
     * Add a finding.
     *
     * @param array $issues list to add to
     * @param string $code rule code, also the language string suffix
     * @param string $severity
     * @param string|null $a string parameter
     * @param array $extra fix data
     */
    protected function add(array &$issues, string $code, string $severity, ?string $a = null, array $extra = []): void {
        $issues[] = [
            'code' => $code,
            'severity' => $severity,
            'a' => $a,
            'fix' => $extra['fix'] ?? '',
            'index' => $extra['index'] ?? -1,
        ];
    }

    /**
     * Empty prompts.
     *
     * @param string $text
     * @param \stdClass $question
     * @param array $issues
     */
    protected function check_text(string $text, \stdClass $question, array &$issues): void {
        $plain = trim(html_to_text($text, 0, false));
        if ($plain === '' && stripos($text, '<img') === false && ($question->qtype ?? '') !== 'random') {
            $this->add($issues, 'emptytext', self::SEVERITY_ERROR);
        }
    }

    /**
     * Images need alternative text. Missing alt is an error, empty alt a warning
     * (fine for decorative images, but worth confirming).
     *
     * @param string $text
     * @param array $issues
     */
    protected function check_images(string $text, array &$issues): void {
        foreach (self::find_images($text) as $index => $img) {
            if ($img['alt'] === null) {
                $this->add($issues, 'imgalt', self::SEVERITY_ERROR, (string)($index + 1), ['fix' => 'alttext', 'index' => $index]);
            } else if (trim($img['alt']) === '' && stripos($img['tag'], 'role="presentation"') === false) {
                $this->add(
                    $issues,
                    'imgaltempty',
                    self::SEVERITY_WARNING,
                    (string)($index + 1),
                    ['fix' => 'alttext', 'index' => $index]
                );
            }
        }
    }

    /**
     * All img tags with their alt value (null when missing).
     *
     * @param string $html
     * @return array list of ['tag' => string, 'alt' => ?string, 'src' => string]
     */
    public static function find_images(string $html): array {
        $images = [];
        if (!preg_match_all(self::IMG_PATTERN, $html, $matches)) {
            return $images;
        }
        foreach ($matches[0] as $tag) {
            $alt = null;
            if (preg_match(self::ALT_PATTERN, $tag, $m)) {
                $alt = html_entity_decode($m[2] ?? '' ?: ($m[3] ?? '' ?: ($m[4] ?? '')), ENT_QUOTES, 'UTF-8');
            }
            $src = preg_match('/\ssrc\s*=\s*["\']([^"\']*)["\']/i', $tag, $s) ? $s[1] : '';
            $images[] = ['tag' => $tag, 'alt' => $alt, 'src' => $src];
        }
        return $images;
    }

    /**
     * Set the alt text of the n-th image in a piece of HTML.
     *
     * Only the img tag itself is rewritten, the rest of the HTML stays byte for byte the same.
     *
     * @param string $html
     * @param int $index zero-based image index
     * @param string $alttext plain text
     * @return string new HTML
     * @throws \moodle_exception when the image does not exist
     */
    public static function set_image_alt(string $html, int $index, string $alttext): string {
        $count = -1;
        $found = false;
        $escaped = s($alttext);
        $result = preg_replace_callback(self::IMG_PATTERN, function (array $m) use (&$count, &$found, $index, $escaped) {
            $count++;
            if ($count !== $index) {
                return $m[0];
            }
            $found = true;
            $tag = preg_replace(self::ALT_PATTERN, '', $m[0]);
            return preg_replace('/^<img\b/i', '<img alt="' . $escaped . '"', $tag, 1);
        }, $html);
        if (!$found) {
            throw new \moodle_exception('errorimagenotfound', toolkit::COMPONENT);
        }
        return $result;
    }

    /**
     * Tables need header cells, iframes need titles, links need meaningful text.
     *
     * @param string $text
     * @param array $issues
     */
    protected function check_markup(string $text, array &$issues): void {
        if (stripos($text, '<table') === false && stripos($text, '<iframe') === false && stripos($text, '<a') === false) {
            return;
        }
        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><div>' . $text . '</div>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        foreach ($doc->getElementsByTagName('table') as $index => $table) {
            if ($table->getElementsByTagName('th')->length === 0) {
                $this->add($issues, 'tableheader', self::SEVERITY_WARNING, (string)($index + 1));
            }
        }
        foreach ($doc->getElementsByTagName('iframe') as $index => $iframe) {
            if (trim($iframe->getAttribute('title')) === '') {
                $this->add($issues, 'iframetitle', self::SEVERITY_WARNING, (string)($index + 1));
            }
        }
        $vague = ['here', 'click here', 'link', 'this link', 'more', 'hier', 'mehr'];
        foreach ($doc->getElementsByTagName('a') as $link) {
            $label = \core_text::strtolower(trim($link->textContent));
            if (in_array($label, $vague, true) && trim($link->getAttribute('aria-label')) === '') {
                $this->add($issues, 'linktext', self::SEVERITY_WARNING, $label);
            }
        }
    }

    /**
     * Gradable questions need a positive default mark.
     *
     * @param \stdClass $question
     * @param array $issues
     */
    protected function check_mark(\stdClass $question, array &$issues): void {
        $qtype = $question->qtype ?? '';
        if (in_array($qtype, ['description', 'random'], true)) {
            return;
        }
        if ((float)($question->defaultmark ?? 0) <= 0) {
            $this->add($issues, 'defaultmark', self::SEVERITY_ERROR);
        }
    }

    /**
     * Answer-level item writing checks for types that store answers in question_answers.
     *
     * @param \stdClass $question
     * @param array $issues
     */
    protected function check_answers(\stdClass $question, array &$issues): void {
        $answers = $question->options->answers ?? [];
        if (
            count($answers) < 2 || !in_array($question->qtype ?? '', ['multichoice', 'truefalse', 'multichoiceset',
                'oumultiresponse', 'shortanswer'], true)
        ) {
            if (count($answers) > 0 && max(array_map(fn($a) => (float)$a->fraction, $answers)) <= 0) {
                $this->add($issues, 'nocorrect', self::SEVERITY_ERROR);
            }
            return;
        }

        $correct = [];
        $distractors = [];
        $seen = [];
        foreach ($answers as $answer) {
            $plain = trim(html_to_text((string)$answer->answer, 0, false));
            $norm = duplicate_detector::normalise($plain);
            if ($norm !== '' && isset($seen[$norm])) {
                $this->add($issues, 'duplicateanswer', self::SEVERITY_ERROR, shorten_text($plain, 40));
            }
            $seen[$norm] = true;
            if ((float)$answer->fraction > 0) {
                $correct[] = ['text' => $plain, 'answer' => $answer];
            } else {
                $distractors[] = ['text' => $plain, 'answer' => $answer];
            }
        }
        if (!$correct) {
            $this->add($issues, 'nocorrect', self::SEVERITY_ERROR);
            return;
        }
        if (($question->qtype ?? '') === 'shortanswer' || ($question->qtype ?? '') === 'truefalse') {
            return;
        }

        // Length cluing: the keyed answer stands out by being much longer than the distractors.
        if (count($distractors) >= 2) {
            $mean = array_sum(array_map(fn($d) => \core_text::strlen($d['text']), $distractors)) / count($distractors);
            foreach ($correct as $item) {
                $len = \core_text::strlen($item['text']);
                if ($mean > 0 && $len > $mean * (1 + $this->lengthratio) && $len - $mean >= 10) {
                    $this->add(
                        $issues,
                        'lengthcluing',
                        self::SEVERITY_WARNING,
                        (string)round(($len / $mean - 1) * 100)
                    );
                    break;
                }
            }
        }

        // Absolute qualifiers in answer options are a classic test-wiseness clue.
        foreach (array_merge($correct, $distractors) as $item) {
            $lower = ' ' . \core_text::strtolower($item['text']) . ' ';
            foreach ($this->qualifiers as $qualifier) {
                if ($qualifier !== '' && preg_match('/\b' . preg_quote($qualifier, '/') . '\b/u', $lower)) {
                    $this->add($issues, 'qualifier', self::SEVERITY_WARNING, $qualifier);
                    break 2;
                }
            }
        }

        // Feedback of a wrong option must not reveal the keyed answer (interactive mode shows it before a retry).
        foreach ($correct as $item) {
            $key = duplicate_detector::normalise($item['text']);
            if (\core_text::strlen($key) < 4) {
                continue;
            }
            foreach ($distractors as $distractor) {
                $feedback = duplicate_detector::normalise(html_to_text((string)($distractor['answer']->feedback ?? ''), 0, false));
                if ($feedback !== '' && str_contains($feedback, $key)) {
                    $this->add($issues, 'feedbackleak', self::SEVERITY_WARNING, shorten_text($item['text'], 40));
                    break 2;
                }
            }
            $prompt = duplicate_detector::normalise(html_to_text((string)$question->questiontext, 0, false));
            if (\core_text::strlen($key) >= 8 && str_contains($prompt, $key)) {
                $this->add($issues, 'promptleak', self::SEVERITY_WARNING, shorten_text($item['text'], 40));
                break;
            }
        }
    }

    /**
     * Lint a question version and store the result on its bank entry.
     *
     * @param int $questionid
     * @return \stdClass the entry meta record
     */
    public static function lint_and_store(int $questionid): \stdClass {
        $question = \question_bank::load_question_data($questionid);
        $context = \context::instance_by_id((int)$question->contextid);
        $bankcontext = profile_manager::bank_context($context);
        $thresholds = $bankcontext ? profile_manager::get_profile($bankcontext)->thresholds : null;
        [$status, $issues] = (new self($thresholds))->lint($question);
        return entry_meta::update((int)$question->questionbankentryid, [
            'lintstatus' => $status,
            'lintissuesjson' => json_encode($issues),
            'lintversion' => $questionid,
            'texthash' => duplicate_detector::hash((string)$question->questiontext),
        ]);
    }

    /**
     * Localised message of a finding.
     *
     * @param array $issue
     * @return string
     */
    public static function message(array $issue): string {
        return get_string('lint_' . $issue['code'], toolkit::COMPONENT, $issue['a']);
    }
}
