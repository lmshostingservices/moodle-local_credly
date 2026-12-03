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
 * Built-in demo Credly service.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_credly\api;

/**
 * Pretend Credly organisation used when the environment is set to Demo.
 *
 * It answers the same requests as the Credly API from inside Moodle. Nothing leaves the
 * site, no email is sent and no real badge is created. Issued demo badges are kept in the
 * plugin configuration so they can be viewed and reset on the demo page. Only a hash of the
 * recipient email and the non-personal earner id are kept, never names.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class demo {
    /** Organisation id used in demo mode. */
    public const ORGID = 'demo-organisation';
    /** Email that gets three simulated Credly outages before the badge is issued. */
    public const OUTAGE_EMAIL = 'outage@example.com';
    /** Number of simulated outages for OUTAGE_EMAIL. */
    public const OUTAGES = 3;

    /**
     * Demo badge templates.
     *
     * @return array id => [name, state]
     */
    public static function templates(): array {
        return [
            'demo-0000-4000-8000-000000000001' => ['name' => 'Demo: First Aid Workshop Graduate', 'state' => 'active'],
            'demo-0000-4000-8000-000000000002' => ['name' => 'Demo: Workplace Safety Practitioner', 'state' => 'active'],
            'demo-0000-4000-8000-000000000003' => ['name' => 'Demo: Course Completion', 'state' => 'active'],
            'demo-0000-4000-8000-000000000009' => ['name' => 'Demo: Legacy Badge (archived)', 'state' => 'archived'],
        ];
    }

    /**
     * Current demo state.
     *
     * @return array ['badges' => [], 'fail' => [email => remaining outages]]
     */
    public static function get_state(): array {
        $state = json_decode((string) get_config('local_credly', 'demostate'), true);
        if (!is_array($state)) {
            $state = [];
        }
        return $state + ['badges' => [], 'fail' => [self::OUTAGE_EMAIL => self::OUTAGES]];
    }

    /**
     * Save the demo state.
     *
     * @param array $state
     */
    protected static function save_state(array $state): void {
        set_config('demostate', json_encode($state), 'local_credly');
    }

    /**
     * Forget every demo badge and restore the simulated outages.
     */
    public static function reset(): void {
        unset_config('demostate', 'local_credly');
    }

    /**
     * Link to a demo badge.
     *
     * @param string $badgeid
     * @return string
     */
    public static function badge_url(string $badgeid): string {
        return (new \moodle_url('/local/credly/demo.php', ['badge' => $badgeid]))->out(false);
    }

    /**
     * Answer one request the way Credly would.
     *
     * @param string $method HTTP method
     * @param string $url full request URL
     * @param array|null $body JSON body
     * @return array [httpcode, raw JSON body]
     */
    public static function handle(string $method, string $url, ?array $body): array {
        $parts = parse_url($url);
        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);
        $prefix = '/v1/organizations/' . self::ORGID;

        if ($method === 'GET' && $path === $prefix . '/badge_templates') {
            $states = null;
            if (!empty($query['filter']) && strpos($query['filter'], 'state::') === 0) {
                $states = explode(',', substr($query['filter'], 7));
            }
            $data = [];
            foreach (self::templates() as $id => $template) {
                if ($states === null || in_array($template['state'], $states, true)) {
                    $data[] = ['id' => $id, 'name' => $template['name'], 'state' => $template['state'], 'image_url' => null];
                }
            }
            return self::reply(200, ['data' => $data, 'metadata' => [
                'count' => count($data), 'current_page' => 1, 'total_count' => count($data), 'total_pages' => 1, 'per' => 50,
            ]]);
        }

        $state = self::get_state();

        if ($method === 'GET' && $path === $prefix . '/badges') {
            $filter = [];
            foreach (explode('|', (string) ($query['filter'] ?? '')) as $part) {
                if (strpos($part, '::') !== false) {
                    [$key, $value] = explode('::', $part, 2);
                    if ($key === 'recipient_email_all') {
                        [$key, $value] = ['recipient_hash', self::hash_email($value)];
                    }
                    $filter[$key] = $value;
                }
            }
            $found = [];
            foreach ($state['badges'] as $badge) {
                $match = true;
                foreach ($filter as $key => $value) {
                    if (($badge[$key] ?? null) !== $value) {
                        $match = false;
                    }
                }
                if ($match) {
                    $found[] = $badge;
                }
            }
            return self::reply(200, ['data' => $found, 'metadata' => ['total_count' => count($found), 'total_pages' => 1]]);
        }

        if ($method === 'GET' && strpos($path, $prefix . '/badges/') === 0) {
            $id = rawurldecode(substr($path, strlen($prefix . '/badges/')));
            foreach ($state['badges'] as $badge) {
                if ($badge['id'] === $id) {
                    return self::reply(200, ['data' => $badge]);
                }
            }
            return self::reply(404, ['message' => 'Resource not found.']);
        }

        if ($method === 'POST' && $path === $prefix . '/badges') {
            $body = $body ?? [];
            $required = ['recipient_email', 'issued_to_first_name', 'issued_to_last_name', 'badge_template_id', 'issued_at'];
            foreach ($required as $field) {
                if (empty($body[$field])) {
                    return self::reply(422, ['data' => ['message' => 'Validation failed: ' . $field . ' is required']]);
                }
            }
            $email = (string) $body['recipient_email'];
            $hash = self::hash_email($email);
            if (($state['fail'][$email] ?? 0) > 0) {
                $state['fail'][$email]--;
                self::save_state($state);
                return self::reply(503, ['message' => 'Service Unavailable (simulated demo outage)']);
            }
            $templates = self::templates();
            $template = $templates[$body['badge_template_id']] ?? null;
            if (!$template) {
                return self::reply(404, ['message' => 'Resource not found.']);
            }
            if ($template['state'] !== 'active') {
                return self::reply(422, ['data' => ['message' => 'Validation failed: Badge template is archived']]);
            }
            foreach ($state['badges'] as $badge) {
                if ($badge['badge_template_id'] === $body['badge_template_id'] && $badge['recipient_hash'] === $hash) {
                    return self::reply(422, ['data' => ['message' =>
                        'Validation failed: User already has this badge, duplicate badges are not allowed']]);
                }
            }
            $id = 'demo-' . random_string(8) . '-' . random_string(12);
            $badge = [
                'id' => $id,
                'state' => 'pending',
                'recipient_hash' => $hash,
                'badge_template_id' => $body['badge_template_id'],
                'issued_at' => $body['issued_at'],
                'issuer_earner_id' => $body['issuer_earner_id'] ?? null,
                'accept_badge_url' => self::badge_url($id),
                'badge_template' => ['id' => $body['badge_template_id'], 'name' => $template['name']],
            ];
            $state['badges'][] = $badge;
            self::save_state($state);
            return self::reply(201, ['data' => $badge, 'metadata' => []]);
        }

        return self::reply(404, ['message' => 'Resource not found.']);
    }

    /**
     * Mark a demo badge as accepted, as the earner would on Credly.
     *
     * @param string $badgeid
     * @return bool true when the badge was pending and is now accepted
     */
    public static function accept(string $badgeid): bool {
        $state = self::get_state();
        foreach ($state['badges'] as $i => $badge) {
            if ($badge['id'] === $badgeid && ($badge['state'] ?? '') === 'pending') {
                $state['badges'][$i]['state'] = 'accepted';
                $state['badges'][$i]['accepted_at'] = date('c');
                self::save_state($state);
                return true;
            }
        }
        return false;
    }

    /**
     * Remove the demo badges of the given users (privacy requests).
     *
     * @param int[] $userids
     */
    public static function forget_users(array $userids): void {
        if (get_config('local_credly', 'demostate') === false) {
            return;
        }
        $earners = array_map([\local_credly\manager::class, 'earner_id'], $userids);
        $state = self::get_state();
        $state['badges'] = array_values(array_filter($state['badges'], function ($badge) use ($earners) {
            return !in_array($badge['issuer_earner_id'] ?? null, $earners, true);
        }));
        self::save_state($state);
    }

    /**
     * Hash an email address so the demo state holds no readable personal data.
     *
     * @param string $email
     * @return string
     */
    protected static function hash_email(string $email): string {
        return sha1(\core_text::strtolower(trim($email)));
    }

    /**
     * Encode a reply.
     *
     * @param int $code
     * @param array $data
     * @return array
     */
    protected static function reply(int $code, array $data): array {
        return [$code, json_encode($data)];
    }
}
