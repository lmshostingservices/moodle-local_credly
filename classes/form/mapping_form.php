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
 * Form to map a graded activity to a Credly badge template.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_credly\form;

use local_credly\manager;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');
require_once($CFG->libdir . '/gradelib.php');

/**
 * Form to map a graded activity to a Credly badge template.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mapping_form extends \moodleform {
    /**
     * Graded activities in the course that can trigger a badge.
     *
     * @param int $courseid
     * @return \grade_item[] keyed by id
     */
    public static function get_grade_items(int $courseid): array {
        $items = \grade_item::fetch_all(['courseid' => $courseid, 'itemtype' => 'mod']) ?: [];
        $usable = [];
        foreach ($items as $item) {
            if (in_array((int) $item->gradetype, [GRADE_TYPE_VALUE, GRADE_TYPE_SCALE])) {
                $usable[$item->id] = $item;
            }
        }
        uasort($usable, function ($a, $b) {
            return strcmp($a->sortorder, $b->sortorder);
        });
        return $usable;
    }

    /**
     * Label for a grade item in the dropdown.
     *
     * @param \grade_item $item
     * @return string
     */
    public static function item_label(\grade_item $item): string {
        $modname = get_string('pluginname', 'mod_' . $item->itemmodule);
        if (get_string_manager()->string_exists('modulename', 'mod_' . $item->itemmodule)) {
            $modname = get_string('modulename', 'mod_' . $item->itemmodule);
        }
        $label = $modname . ': ' . $item->get_name(true);
        if ((float) $item->gradepass > 0) {
            $label .= ' (' . get_string('gradepasslabel', 'local_credly', format_float($item->gradepass, 2) . ' / ' .
                format_float($item->grademax, 2)) . ')';
        }
        return $label;
    }

    /**
     * Form definition.
     */
    protected function definition() {
        global $DB;
        $mform = $this->_form;
        $courseid = $this->_customdata['courseid'];
        $current = $this->_customdata['current'] ?? null;

        $mform->addElement('hidden', 'courseid', $courseid);
        $mform->setType('courseid', PARAM_INT);
        $mform->addElement('hidden', 'id', 0);
        $mform->setType('id', PARAM_INT);

        $items = [];
        foreach (self::get_grade_items($courseid) as $item) {
            $items[$item->id] = self::item_label($item);
        }
        $mform->addElement(
            'select',
            'gradeitemid',
            get_string('assessment', 'local_credly'),
            ['' => get_string('choosedots')] + $items
        );
        $mform->addRule('gradeitemid', null, 'required', null, 'client');
        $mform->addHelpButton('gradeitemid', 'assessment', 'local_credly');

        $templates = [];
        foreach ($DB->get_records('local_credly_templates', ['available' => 1], 'name') as $t) {
            $templates[$t->templateid] = format_string($t->name);
        }
        if ($current && !isset($templates[$current->templateid])) {
            $name = $DB->get_field('local_credly_templates', 'name', ['templateid' => $current->templateid]);
            $templates[$current->templateid] = get_string(
                'templateunavailablelabel',
                'local_credly',
                format_string($name ?: $current->templateid)
            );
        }
        $mform->addElement(
            'select',
            'templateid',
            get_string('badgetemplate', 'local_credly'),
            ['' => get_string('choosedots')] + $templates
        );
        $mform->addRule('templateid', null, 'required', null, 'client');
        $mform->addHelpButton('templateid', 'badgetemplate', 'local_credly');

        $mform->addElement('select', 'passmode', get_string('passmode', 'local_credly'), [
            manager::PASSMODE_ACTIVITY => get_string('passmode:activity', 'local_credly'),
            manager::PASSMODE_CUSTOM => get_string('passmode:custom', 'local_credly'),
        ]);
        $mform->setDefault('passmode', manager::PASSMODE_CUSTOM);
        $mform->addHelpButton('passmode', 'passmode', 'local_credly');

        $mform->addElement('float', 'passpercent', get_string('passpercent', 'local_credly'));
        $default = get_config('local_credly', 'defaultpasspercent');
        $mform->setDefault('passpercent', $default === false || $default === '' ? 80 : (float) $default);
        $mform->hideIf('passpercent', 'passmode', 'eq', manager::PASSMODE_ACTIVITY);
        $mform->addHelpButton('passpercent', 'passpercent', 'local_credly');

        $mform->addElement(
            'advcheckbox',
            'autoissue',
            get_string('autoissue', 'local_credly'),
            get_string('autoissue_desc', 'local_credly')
        );
        $mform->setDefault('autoissue', 1);

        $mform->addElement(
            'advcheckbox',
            'notify',
            get_string('notifymapping', 'local_credly'),
            get_string('notifymapping_desc', 'local_credly')
        );
        $mform->setDefault('notify', 1);

        $this->add_action_buttons();
    }

    /**
     * Validation.
     *
     * @param array $data
     * @param array $files
     * @return array errors
     */
    public function validation($data, $files) {
        global $DB;
        $errors = parent::validation($data, $files);
        $items = self::get_grade_items((int) $data['courseid']);
        if (empty($data['gradeitemid']) || !isset($items[$data['gradeitemid']])) {
            $errors['gradeitemid'] = get_string('required');
        } else if ((int) $data['passmode'] === manager::PASSMODE_ACTIVITY && (float) $items[$data['gradeitemid']]->gradepass <= 0) {
            $errors['passmode'] = get_string('error:nogradepass', 'local_credly');
        }
        if (empty($data['templateid']) || !$DB->record_exists('local_credly_templates', ['templateid' => $data['templateid']])) {
            $errors['templateid'] = get_string('required');
        }
        if ((int) $data['passmode'] === manager::PASSMODE_CUSTOM) {
            $percent = (float) $data['passpercent'];
            if ($percent <= 0 || $percent > 100) {
                $errors['passpercent'] = get_string('error:passpercent', 'local_credly');
            }
        }
        if (!empty($data['gradeitemid']) && !empty($data['templateid'])) {
            $select = 'gradeitemid = :gradeitemid AND templateid = :templateid AND id <> :id';
            if (
                $DB->record_exists_select('local_credly_mappings', $select, [
                    'gradeitemid' => $data['gradeitemid'], 'templateid' => $data['templateid'], 'id' => (int) $data['id']])
            ) {
                $errors['templateid'] = get_string('error:duplicatemapping', 'local_credly');
            }
        }
        return $errors;
    }
}
