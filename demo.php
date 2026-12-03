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
 * Demo badges issued while the plugin is in Demo mode.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_credly\api\client;
use local_credly\api\demo;
use local_credly\manager;

$badgeid = optional_param('badge', '', PARAM_ALPHANUMEXT);
$reset = optional_param('reset', 0, PARAM_BOOL);

require_login(null, false);
$context = context_system::instance();
$isadmin = has_capability('moodle/site:config', $context);
$url = new moodle_url('/local/credly/demo.php', $badgeid ? ['badge' => $badgeid] : []);
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('demobadges', 'local_credly'));
$PAGE->set_heading(get_string('demobadges', 'local_credly'));

if (!$badgeid) {
    require_capability('moodle/site:config', $context);
}

if ($reset && $isadmin && confirm_sesskey()) {
    demo::reset();
    redirect(new moodle_url('/local/credly/demo.php'), get_string('demoresetdone', 'local_credly'));
}

$state = demo::get_state();
$templates = demo::templates();
$users = [];
$describe = function (array $badge) use (&$users, $DB): array {
    $userid = 0;
    if (preg_match('/-(\d+)$/', (string) ($badge['issuer_earner_id'] ?? ''), $m)) {
        $userid = (int) $m[1];
    }
    if ($userid && !array_key_exists($userid, $users)) {
        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0]);
        $users[$userid] = $user ? fullname($user) : null;
    }
    return [$userid, $userid ? ($users[$userid] ?? '-') : '-'];
};

echo $OUTPUT->header();
echo $OUTPUT->notification(get_string('demonotice', 'local_credly'), \core\output\notification::NOTIFY_INFO);

if ($badgeid) {
    $found = null;
    foreach ($state['badges'] as $badge) {
        if ($badge['id'] === $badgeid) {
            $found = $badge;
        }
    }
    [$userid, $name] = $found ? $describe($found) : [0, ''];
    if ($found && $userid === (int) $USER->id && ($found['state'] ?? '') === 'pending') {
        // In demo mode, opening your own badge stands in for accepting it on Credly.
        demo::accept($found['id']);
    }
    if (!$found || (!$isadmin && $userid !== (int) $USER->id)) {
        echo $OUTPUT->notification(get_string('demobadgenotfound', 'local_credly'), \core\output\notification::NOTIFY_WARNING);
    } else {
        echo html_writer::start_div('card mx-auto my-4 text-center', ['style' => 'max-width: 28rem']);
        echo html_writer::start_div('card-body');
        echo html_writer::div('&#127941;', 'display-3', ['aria-hidden' => 'true']);
        echo $OUTPUT->heading(s($found['badge_template']['name']), 3, 'mt-2');
        echo html_writer::tag('p', get_string('demobadgeearnedby', 'local_credly', s($name)), ['class' => 'lead']);
        echo html_writer::tag(
            'p',
            userdate(strtotime($found['issued_at']), get_string('strftimedate', 'langconfig')),
            ['class' => 'text-muted']
        );
        echo html_writer::end_div();
        echo html_writer::end_div();
    }
    if (!$isadmin) {
        echo $OUTPUT->footer();
        exit;
    }
}

if (!client::is_demo()) {
    echo $OUTPUT->notification(get_string('demonotactive', 'local_credly'), \core\output\notification::NOTIFY_WARNING);
}

echo $OUTPUT->heading(get_string('demobadgesissued', 'local_credly', count($state['badges'])), 3);
if ($state['badges']) {
    $table = new html_table();
    $table->head = [get_string('dateissued', 'local_credly'), get_string('user'), get_string('demotemplate', 'local_credly'), ''];
    foreach (array_reverse($state['badges']) as $badge) {
        [, $name] = $describe($badge);
        $table->data[] = [
            userdate(strtotime($badge['issued_at'])),
            s($name),
            s($badge['badge_template']['name']),
            html_writer::link(demo::badge_url($badge['id']), get_string('demoview', 'local_credly')),
        ];
    }
    echo html_writer::table($table);
}

$outages = (int) ($state['fail'][demo::OUTAGE_EMAIL] ?? 0);
echo html_writer::tag('p', get_string('demooutagehelp', 'local_credly', (object) [
    'email' => demo::OUTAGE_EMAIL, 'count' => $outages,
]));
echo $OUTPUT->single_button(
    new moodle_url('/local/credly/demo.php', ['reset' => 1, 'sesskey' => sesskey()]),
    get_string('demoreset', 'local_credly'),
    'post'
);
echo $OUTPUT->footer();
