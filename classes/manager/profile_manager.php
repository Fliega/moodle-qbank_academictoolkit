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

use qbank_academictoolkit\event\bank_purpose_updated;
use qbank_academictoolkit\event\bank_settings_updated;
use qbank_academictoolkit\local\toolkit;

/**
 * Resolves the purpose profile and thresholds of a question bank.
 *
 * Precedence, from weakest to strongest: site defaults, the nearest category policy,
 * the bank's own settings. A locked category policy (or a bank locked by an
 * administrator) wins over the bank's own settings.
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class profile_manager {
    /** @var string Everyday formative banks. */
    public const PURPOSE_GENERAL = 'general';
    /** @var string Outcome and accreditation banks. */
    public const PURPOSE_OUTCOME = 'outcome_accreditation';
    /** @var string High-stakes exam banks. */
    public const PURPOSE_HIGHSTAKES = 'highstakes_exam';
    /** @var string Everything enabled. */
    public const PURPOSE_FULL = 'full_suite';

    /** @var string[] All purposes in display order. */
    public const PURPOSES = [
        self::PURPOSE_GENERAL,
        self::PURPOSE_OUTCOME,
        self::PURPOSE_HIGHSTAKES,
        self::PURPOSE_FULL,
    ];

    /** @var string[] Features available in every purpose. */
    public const BASE_FEATURES = ['linter', 'xray', 'usage', 'review', 'import', 'duplicates'];

    /** @var array Extra features per purpose. */
    public const PURPOSE_FEATURES = [
        self::PURPOSE_GENERAL => [],
        self::PURPOSE_OUTCOME => ['outcomes', 'coverage'],
        self::PURPOSE_HIGHSTAKES => ['psychometrics', 'cooldown', 'variants', 'blueprint'],
        self::PURPOSE_FULL => ['outcomes', 'coverage', 'psychometrics', 'cooldown', 'variants', 'blueprint'],
    ];

    /** @var array Threshold keys with their PARAM type. */
    public const THRESHOLDS = [
        'min_discrimination' => PARAM_FLOAT,
        'critical_discrimination' => PARAM_FLOAT,
        'facility_low' => PARAM_FLOAT,
        'facility_high' => PARAM_FLOAT,
        'cooldown_days' => PARAM_INT,
        'max_exposure' => PARAM_INT,
        'lo_target' => PARAM_INT,
        'block_ready_on_lint_error' => PARAM_BOOL,
    ];

    /**
     * Site defaults for every threshold, from the admin settings.
     *
     * @return array
     */
    public static function site_defaults(): array {
        $config = get_config(toolkit::COMPONENT);
        $fallback = [
            'min_discrimination' => 0.15,
            'critical_discrimination' => 0.05,
            'facility_low' => 20.0,
            'facility_high' => 95.0,
            'cooldown_days' => 180,
            'max_exposure' => 6,
            'lo_target' => 3,
            'block_ready_on_lint_error' => false,
        ];
        $result = [];
        foreach (self::THRESHOLDS as $key => $type) {
            $value = $config->$key ?? $fallback[$key];
            $result[$key] = self::cast($value, $type);
        }
        return $result;
    }

    /**
     * Cast a configuration value to its PARAM type.
     *
     * @param mixed $value
     * @param string $type
     * @return int|float|bool
     */
    protected static function cast($value, string $type) {
        return match ($type) {
            PARAM_INT => (int)$value,
            PARAM_BOOL => (bool)$value,
            default => (float)$value,
        };
    }

    /**
     * Keep only known threshold keys, cast to their types.
     *
     * @param array $config
     * @return array
     */
    public static function clean_thresholds(array $config): array {
        $clean = [];
        foreach (self::THRESHOLDS as $key => $type) {
            if (array_key_exists($key, $config) && $config[$key] !== null && $config[$key] !== '') {
                $clean[$key] = self::cast($config[$key], $type);
            }
        }
        return $clean;
    }

    /**
     * Problems of threshold values that somebody has typed.
     *
     * @param array $data form data
     * @return array key => message
     */
    public static function threshold_errors(array $data): array {
        $errors = [];
        $ranges = ['min_discrimination' => [-1, 1], 'critical_discrimination' => [-1, 1], 'facility_low' => [0, 100],
            'facility_high' => [0, 100], 'cooldown_days' => [0, 3650], 'max_exposure' => [0, 1000], 'lo_target' => [0, 1000]];
        foreach ($ranges as $key => [$min, $max]) {
            if (isset($data[$key]) && ($data[$key] < $min || $data[$key] > $max)) {
                $errors[$key] = get_string('errorrange', toolkit::COMPONENT, ['min' => $min, 'max' => $max]);
            }
        }
        if (isset($data['facility_low'], $data['facility_high']) && $data['facility_low'] >= $data['facility_high']) {
            $errors['facility_high'] = get_string('errorfacilityorder', toolkit::COMPONENT);
        }
        if (
            isset($data['critical_discrimination'], $data['min_discrimination'])
                && $data['critical_discrimination'] > $data['min_discrimination']
        ) {
            $errors['critical_discrimination'] = get_string('errorcriticalorder', toolkit::COMPONENT);
        }
        return $errors;
    }

    /**
     * Features enabled by a purpose.
     *
     * @param string $purpose
     * @return string[]
     */
    public static function features_for(string $purpose): array {
        $extra = self::PURPOSE_FEATURES[$purpose] ?? [];
        return array_values(array_unique(array_merge(self::BASE_FEATURES, $extra)));
    }

    /**
     * All features any purpose can enable.
     *
     * @return string[]
     */
    public static function all_features(): array {
        return self::features_for(self::PURPOSE_FULL);
    }

    /**
     * The module context that owns the bank, if any.
     *
     * @param \context $context any context inside or equal to the bank
     * @return \context_module|null
     */
    public static function bank_context(\context $context): ?\context_module {
        if ($context instanceof \context_module) {
            return $context;
        }
        return null;
    }

    /**
     * Resolved profile of a bank.
     *
     * The returned object has purpose, features, thresholds, locked, policyname,
     * outcomes (list of code => description) and the raw bank row id.
     *
     * @param \context $context bank (module) context
     * @return \stdClass
     */
    public static function get_profile(\context $context): \stdClass {
        $cache = \cache::make(toolkit::COMPONENT, 'profiles');
        $cached = $cache->get($context->id);
        if ($cached !== false) {
            return $cached;
        }
        $profile = self::build_profile($context);
        $cache->set($context->id, $profile);
        return $profile;
    }

    /**
     * Build the profile without the cache.
     *
     * @param \context $context
     * @return \stdClass
     */
    protected static function build_profile(\context $context): \stdClass {
        global $DB;

        $row = $DB->get_record('qbank_academictoolkit_bank_profile', ['contextid' => $context->id]);
        $bankconfig = $row && $row->configjson ? (array)json_decode($row->configjson, true) : [];
        $policy = policy_manager::policy_for_context($context);

        $thresholds = self::site_defaults();
        $purpose = (string)(get_config(toolkit::COMPONENT, 'defaultpurpose') ?: self::PURPOSE_GENERAL);
        $locked = $row && !empty($row->lockedbyadmin);
        $policyname = null;

        if ($policy) {
            $policyname = $policy->name;
            $thresholds = array_merge($thresholds, self::clean_thresholds($policy->config));
            if (!empty($policy->locked)) {
                $locked = true;
            }
        }
        if ($row) {
            $purpose = $row->purpose;
        }
        if (!$locked) {
            $thresholds = array_merge($thresholds, self::clean_thresholds($bankconfig['thresholds'] ?? []));
        }
        if ($policy && !empty($policy->purpose) && !empty($policy->locked)) {
            // A locked policy with a purpose forces it on every bank below the category.
            $purpose = $policy->purpose;
        }
        if (!in_array($purpose, self::PURPOSES, true)) {
            $purpose = self::PURPOSE_GENERAL;
        }

        $outcomes = [];
        foreach ($bankconfig['outcomes'] ?? [] as $code => $description) {
            $code = toolkit::clean_outcome_code((string)$code);
            if ($code !== '') {
                $outcomes[$code] = (string)$description;
            }
        }

        return (object)[
            'contextid' => (int)$context->id,
            'rowid' => $row ? (int)$row->id : 0,
            'purpose' => $purpose,
            'features' => self::features_for($purpose),
            'thresholds' => $thresholds,
            'locked' => $locked,
            'policyname' => $policyname,
            'outcomes' => $outcomes,
        ];
    }

    /**
     * Whether a feature is active for the bank.
     *
     * @param \context $context
     * @param string $feature
     * @return bool
     */
    public static function feature_enabled(\context $context, string $feature): bool {
        return in_array($feature, self::get_profile($context)->features, true);
    }

    /**
     * Change the purpose of a bank.
     *
     * @param \context $context bank context
     * @param string $purpose new purpose
     * @return \stdClass the new profile
     * @throws \moodle_exception when the purpose is unknown or locked
     */
    public static function set_purpose(\context $context, string $purpose): \stdClass {
        if (!in_array($purpose, self::PURPOSES, true)) {
            throw new \moodle_exception('errorunknownpurpose', toolkit::COMPONENT, '', s($purpose));
        }
        if (self::get_profile($context)->locked) {
            throw new \moodle_exception('errorprofilelocked', toolkit::COMPONENT);
        }
        $rowid = self::upsert($context, ['purpose' => $purpose]);
        self::purge($context->id);
        bank_purpose_updated::fire([
            'context' => $context,
            'objectid' => $rowid,
            'other' => ['purpose' => $purpose],
        ]);
        $profile = self::get_profile($context);
        // Feature changes mean different lint rules may apply; refresh results in the background.
        \qbank_academictoolkit\task\lint_bank_task::queue((int)$context->id);
        return $profile;
    }

    /**
     * Save the bank's own settings: purpose, thresholds and outcome list.
     *
     * @param \context $context
     * @param string $purpose
     * @param array $thresholds raw threshold values
     * @param array $outcomes code => description
     * @return \stdClass new profile
     */
    public static function save_bank_settings(\context $context, string $purpose, array $thresholds, array $outcomes): \stdClass {
        $profile = self::get_profile($context);
        $fields = [];
        $cleanoutcomes = [];
        foreach ($outcomes as $code => $description) {
            $code = toolkit::clean_outcome_code((string)$code);
            if ($code !== '') {
                $cleanoutcomes[$code] = toolkit::keep_less_than(
                    (string)$description,
                    fn(string $text): string => clean_param($text, PARAM_TEXT)
                );
            }
        }
        $config = ['outcomes' => $cleanoutcomes];
        if (!$profile->locked) {
            if (!in_array($purpose, self::PURPOSES, true)) {
                throw new \moodle_exception('errorunknownpurpose', toolkit::COMPONENT, '', s($purpose));
            }
            $fields['purpose'] = $purpose;
            $config['thresholds'] = self::clean_thresholds($thresholds);
        } else {
            // Keep stored thresholds untouched while locked; they apply again after unlocking.
            $config['thresholds'] = self::stored_config($context)['thresholds'] ?? [];
        }
        $fields['configjson'] = json_encode($config);
        $rowid = self::upsert($context, $fields);
        self::purge($context->id);
        coverage_manager::purge($context->id);
        bank_settings_updated::fire(['context' => $context, 'objectid' => $rowid]);
        return self::get_profile($context);
    }

    /**
     * Lock or unlock a single bank (administrators only; checked by the caller).
     *
     * @param \context $context
     * @param bool $locked
     */
    public static function set_admin_lock(\context $context, bool $locked): void {
        $rowid = self::upsert($context, ['lockedbyadmin' => (int)$locked]);
        self::purge($context->id);
        bank_settings_updated::fire(['context' => $context, 'objectid' => $rowid]);
    }

    /**
     * Raw stored configuration of the bank.
     *
     * @param \context $context
     * @return array
     */
    public static function stored_config(\context $context): array {
        global $DB;
        $json = $DB->get_field('qbank_academictoolkit_bank_profile', 'configjson', ['contextid' => $context->id]);
        return $json ? (array)json_decode($json, true) : [];
    }

    /**
     * Insert or update the bank row.
     *
     * @param \context $context
     * @param array $fields
     * @return int row id
     */
    protected static function upsert(\context $context, array $fields): int {
        global $DB;
        $row = $DB->get_record('qbank_academictoolkit_bank_profile', ['contextid' => $context->id]);
        $fields['usermodified'] = toolkit::actor();
        $fields['timemodified'] = time();
        if ($row) {
            $DB->update_record('qbank_academictoolkit_bank_profile', (object)(['id' => $row->id] + $fields));
            return (int)$row->id;
        }
        $record = (object)($fields + [
            'contextid' => $context->id,
            'purpose' => get_config(toolkit::COMPONENT, 'defaultpurpose') ?: self::PURPOSE_GENERAL,
            'configjson' => null,
            'lockedbyadmin' => 0,
        ]);
        return (int)$DB->insert_record('qbank_academictoolkit_bank_profile', $record);
    }

    /**
     * Drop the cached profile of one bank.
     *
     * @param int $contextid
     */
    public static function purge(int $contextid): void {
        \cache::make(toolkit::COMPONENT, 'profiles')->delete($contextid);
    }

    /**
     * Drop every cached profile, e.g. after a policy change.
     */
    public static function purge_all(): void {
        \cache::make(toolkit::COMPONENT, 'profiles')->purge();
    }
}
