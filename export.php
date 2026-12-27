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

/**
 * Accreditation audit export of a question bank (CSV or PDF).
 *
 * @package    qbank_academictoolkit
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.RequireLogin.Missing -- page_helper::setup_bank_page() calls require_login() with the bank module.
require_once(__DIR__ . '/../../../config.php');

use qbank_academictoolkit\event\coverage_exported;
use qbank_academictoolkit\local\page_helper;
use qbank_academictoolkit\local\toolkit;
use qbank_academictoolkit\manager\coverage_manager;

$cmid = required_param('cmid', PARAM_INT);
$format = required_param('format', PARAM_ALPHA);
if (!in_array($format, ['csv', 'pdf'], true)) {
    throw new moodle_exception('errorformat', 'qbank_academictoolkit');
}
$url = new moodle_url('/question/bank/academictoolkit/export.php', ['cmid' => $cmid, 'format' => $format]);
[$cm, $context] = page_helper::setup_bank_page($cmid, $url, get_string('exportaudit', 'qbank_academictoolkit'));

$matrix = coverage_manager::matrix($context);
$blooms = array_map(fn($l) => toolkit::bloom_name($l), toolkit::BLOOM_LEVELS);
$filename = clean_filename('coverage-' . $cm->name . '-' . userdate(time(), '%Y%m%d', 99, false, false));
coverage_exported::fire(['context' => $context, 'other' => ['format' => $format]]);

if ($format === 'csv') {
    require_once($CFG->libdir . '/csvlib.class.php');
    $csv = new csv_export_writer();
    $csv->set_filename($filename);
    $csv->add_data(array_merge(
        [get_string('outcome', 'qbank_academictoolkit'), get_string('description')],
        $blooms,
        [get_string('bloomnone', 'qbank_academictoolkit'), get_string('total')]
    ));
    foreach ($matrix['rows'] as $row) {
        $csv->add_data(array_merge(
            [toolkit::csv_safe($row['code']), toolkit::csv_safe($row['description'])],
            array_map(fn($c) => $c['count'], $row['cells']),
            [$row['nobloom'], $row['rowtotal']]
        ));
    }
    $rs = coverage_manager::audit_recordset($context);
    if ($rs) {
        $csv->add_data([]);
        $csv->add_data([get_string('questionname', 'question'), get_string('category', 'question'), 'ID number',
            get_string('outcome', 'qbank_academictoolkit'), get_string('bloomlevel', 'qbank_academictoolkit'),
            get_string('version'), get_string('status')]);
        foreach ($rs as $row) {
            $csv->add_data([toolkit::csv_safe(format_string($row->name, true, ['escape' => false])),
                toolkit::csv_safe(format_string($row->category, true, ['escape' => false])),
                toolkit::csv_safe((string)$row->idnumber), toolkit::csv_safe($row->outcomecode),
                toolkit::bloom_name($row->bloomlevel === null ? null : (int)$row->bloomlevel), $row->version, $row->status]);
        }
        $rs->close();
    }
    $csv->download_file();
    die();
}

require_once($CFG->libdir . '/pdflib.php');
$pdf = new pdf();
$pdf->SetTitle(get_string('exportaudit', 'qbank_academictoolkit'));
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(true);
$pdf->SetMargins(12, 12, 12);
$pdf->AddPage('L');
$pdf->SetFont('freesans', '', 9);

$html = html_writer::tag('h2', s(get_string('exportaudit', 'qbank_academictoolkit')));
$html .= html_writer::tag('p', format_string($COURSE->fullname) . ' · ' . format_string($cm->name) . ' · ' .
    s(userdate(time(), get_string('strftimedatetime', 'langconfig'))));
$html .= html_writer::tag('p', s(get_string('coveragesummary', 'qbank_academictoolkit', (object)[
    'covered' => format_float($matrix['covered'], 1), 'target' => $matrix['target'], 'untagged' => $matrix['untagged'],
    'total' => $matrix['total']])));
$head = '<tr><th><b>' . s(get_string('outcome', 'qbank_academictoolkit')) . '</b></th>';
foreach ($blooms as $bloom) {
    $head .= '<th align="center"><b>' . s($bloom) . '</b></th>';
}
$head .= '<th align="center"><b>' . s(get_string('total')) . '</b></th></tr>';
$body = '';
$colours = ['empty' => '#f8d7da', 'low' => '#fff3cd', 'met' => '#d1e7dd'];
foreach ($matrix['rows'] as $row) {
    $body .= '<tr><td>' . s($row['code']) . ($row['description'] !== '' ? '<br><small>' . s($row['description']) .
        '</small>' : '') . '</td>';
    foreach ($row['cells'] as $cell) {
        $body .= '<td align="center" bgcolor="' . $colours[$cell['state']] . '">' . $cell['count'] . ' / ' . $cell['target'] .
            '</td>';
    }
    $body .= '<td align="center">' . $row['rowtotal'] . '</td></tr>';
}
$html .= '<table border="0.5" cellpadding="4">' . $head . $body . '</table>';
$pdf->writeHTML($html);
$pdf->Output($filename . '.pdf', 'D');
