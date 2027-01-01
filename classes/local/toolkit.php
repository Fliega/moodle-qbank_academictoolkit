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

/**
 * Shared constants and small helpers.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class toolkit {
    /** @var string Frankenstyle component. */
    public const COMPONENT = 'qbank_academictoolkit';

    /** @var int Lint result not computed yet. */
    public const LINT_UNCHECKED = 0;
    /** @var int No findings. */
    public const LINT_PASS = 1;
    /** @var int Only warnings. */
    public const LINT_WARNING = 2;
    /** @var int At least one error. */
    public const LINT_ERROR = 3;

    /** @var int[] Bloom levels 1 to 6. */
    public const BLOOM_LEVELS = [1, 2, 3, 4, 5, 6];

    /** @var string Tag prefix for variant groups. */
    public const VARIANT_TAG_PREFIX = 'variant-grp-';

    /** @var string Tag prefix for Bloom levels mirrored to core tags. */
    public const BLOOM_TAG_PREFIX = 'bloom-';

    /**
     * "Used in n quizzes" with the right singular.
     *
     * @param int $count
     * @return string
     */
    public static function usage_label(int $count): string {
        return get_string($count === 1 ? 'usedinonequiz' : 'usedinquizzes', self::COMPONENT, $count);
    }

    /**
     * Whether the plugin is enabled on the manage question banks page.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return \core\plugininfo\qbank::is_plugin_enabled(self::COMPONENT);
    }

    /**
     * User id to record as author of a change.
     *
     * Cron, ad hoc tasks and CLI scripts run as the admin account; recording that id
     * would attribute automatic changes to a person, so they record 0 instead.
     * PHPUnit runs as CLI too, but tests need real user ids.
     *
     * @return int
     */
    public static function actor(): int {
        global $USER;
        $cli = CLI_SCRIPT && !(defined('PHPUNIT_TEST') && PHPUNIT_TEST);
        if ($cli || !isloggedin() || isguestuser()) {
            return 0;
        }
        return (int)$USER->id;
    }

    /**
     * Event data for an automatic action (no person behind it).
     *
     * @param array $other extra event data
     * @return array
     */
    public static function automatic_event_data(array $other): array {
        return [
            'context' => \context_system::instance(),
            'userid' => 0,
            'other' => $other + ['automatic' => true],
        ];
    }

    /**
     * Localised name of a Bloom level.
     *
     * @param int|null $level
     * @return string
     */
    public static function bloom_name(?int $level): string {
        if (!$level || !in_array($level, self::BLOOM_LEVELS, true)) {
            return get_string('bloomnone', self::COMPONENT);
        }
        return get_string('bloom' . $level, self::COMPONENT);
    }

    /**
     * Menu of Bloom levels for forms.
     *
     * @param bool $withnone include an empty choice
     * @return array
     */
    public static function bloom_menu(bool $withnone = true): array {
        $menu = $withnone ? [0 => get_string('bloomnone', self::COMPONENT)] : [];
        foreach (self::BLOOM_LEVELS as $level) {
            $menu[$level] = self::bloom_name($level);
        }
        return $menu;
    }

    /**
     * Apply a function that removes tags to a line of text and keep the "<" of texts such as "p<0.05".
     *
     * A "<" without a complete tag after it is an ordinary sign, but strip_tags() cuts the text there.
     *
     * @param string $text
     * @param callable $clean gets and returns the text
     * @return string
     */
    public static function keep_less_than(string $text, callable $clean): string {
        $mark = "\u{E000}";
        $text = preg_replace('~<(?!/?[a-z][^<>]*>)~iu', $mark, str_replace($mark, '', fix_utf8($text)));
        $result = str_replace($mark, '<', $clean($text));
        // Removing one tag can leave another one, as in "<<b>i>".
        return preg_match('~<[/!?]?[a-z][^<>]*>~i', $result) ? $clean($result) : $result;
    }

    /**
     * Clean the name of a blueprint, a rule or a policy.
     *
     * @param string $name
     * @param int $length longest name
     * @return string
     */
    public static function clean_name(string $name, int $length = 255): string {
        $name = self::keep_less_than($name, fn(string $text): string => clean_param($text, PARAM_TEXT));
        return \core_text::substr(trim($name), 0, $length);
    }

    /**
     * Name of a blueprint or a policy as plain text, with the filters of the site.
     *
     * @param string $name
     * @return string
     */
    public static function plain_name(string $name): string {
        return self::keep_less_than($name, fn(string $text): string => format_string($text, true, ['escape' => false]));
    }

    /**
     * A message with a number, which has a text of its own for one.
     *
     * @param string $key text for several; the text for one has the same key with a "1" at the end
     * @param int $count
     * @return string
     */
    public static function count_string(string $key, int $count): string {
        return get_string($count === 1 ? $key . '1' : $key, self::COMPONENT, $count);
    }

    /**
     * Normalise an outcome code: trimmed, upper case, limited character set.
     *
     * @param string $code
     * @return string empty when nothing valid remains
     */
    public static function clean_outcome_code(string $code): string {
        $code = \core_text::strtoupper(trim($code));
        $code = preg_replace('/[^A-Z0-9._\-]/', '', $code);
        return \core_text::substr($code, 0, 64);
    }

    /**
     * Quote a CSV cell so spreadsheet programs do not run it as a formula.
     *
     * @param string|null $value
     * @return string
     */
    public static function csv_safe(?string $value): string {
        $value = (string)$value;
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }
        return $value;
    }
}
