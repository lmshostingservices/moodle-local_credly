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
 * Fake Credly API used by the unit tests.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_credly;

use local_credly\api\api_exception;
use local_credly\api\client;

/**
 * In-memory fake of the Credly endpoints the plugin uses.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fake_credly {
    /** @var array requests received: [method, url, body] */
    public $requests = [];
    /** @var array badges held by the fake Credly, keyed by id */
    public $badges = [];
    /** @var array templates offered by the fake Credly */
    public $templates = [];
    /** @var array queued forced responses for POST: each [httpcode, body] or 'timeout' or 'timeout-after-create' */
    public $postqueue = [];
    /** @var array|null forced response for every GET */
    public $getresponse = null;
    /** @var bool reject duplicate template + email like Credly does by default */
    public $rejectduplicates = true;

    /**
     * Handle one request.
     *
     * @param string $method
     * @param string $url
     * @param array|null $body
     * @return array [httpcode, body]
     */
    public function __invoke(string $method, string $url, ?array $body): array {
        $this->requests[] = [$method, $url, $body];
        $parts = parse_url($url);
        parse_str($parts['query'] ?? '', $query);
        $path = $parts['path'];

        if ($method === 'GET' && $this->getresponse) {
            return $this->getresponse;
        }
        if ($method === 'GET' && preg_match('#/badge_templates$#', $path)) {
            return [200, json_encode(['data' => array_values($this->templates),
                'metadata' => ['total_count' => count($this->templates), 'total_pages' => 1, 'current_page' => 1]])];
        }
        if ($method === 'GET' && preg_match('#/badges$#', $path)) {
            $filters = [];
            foreach (explode('|', $query['filter'] ?? '') as $f) {
                [$k, $v] = array_pad(explode('::', $f, 2), 2, '');
                $filters[$k] = $v;
            }
            $found = array_filter($this->badges, function ($b) use ($filters) {
                foreach ($filters as $k => $v) {
                    $field = $k === 'recipient_email_all' ? 'recipient_email' : $k;
                    if (($b[$field] ?? null) !== $v) {
                        return false;
                    }
                }
                return true;
            });
            return [200, json_encode(['data' => array_values($found), 'metadata' => ['total_count' => count($found)]])];
        }
        if ($method === 'GET' && preg_match('#/badges/([^/]+)$#', $path, $m)) {
            $id = rawurldecode($m[1]);
            if (!isset($this->badges[$id])) {
                return [404, json_encode(['message' => 'Resource not found.'])];
            }
            return [200, json_encode(['data' => $this->badges[$id]])];
        }
        if ($method === 'POST' && preg_match('#/badges$#', $path)) {
            $forced = array_shift($this->postqueue);
            if ($forced === 'timeout') {
                throw new api_exception(client::REASON_NETWORK, 0, 'Operation timed out', true);
            }
            if ($forced === 'timeout-after-create') {
                $this->create_badge($body);
                throw new api_exception(client::REASON_NETWORK, 0, 'Operation timed out after 45000 milliseconds', true);
            }
            if (is_array($forced)) {
                return $forced;
            }
            if (!isset($this->templates[$body['badge_template_id']])) {
                return [404, json_encode(['message' => 'Resource not found.'])];
            }
            if (!filter_var($body['recipient_email'], FILTER_VALIDATE_EMAIL)) {
                return [422, json_encode(['data' => ['message' => 'Email address is invalid']])];
            }
            if ($this->rejectduplicates) {
                foreach ($this->badges as $b) {
                    if (
                        $b['badge_template_id'] === $body['badge_template_id'] &&
                            $b['recipient_email'] === $body['recipient_email']
                    ) {
                        return [422, json_encode(['data' => ['message' =>
                            'Validation failed: User already has this badge, duplicate badges are not allowed']])];
                    }
                }
            }
            $badge = $this->create_badge($body);
            return [201, json_encode(['data' => $badge, 'metadata' => []])];
        }
        return [404, json_encode(['message' => 'Resource not found.'])];
    }

    /**
     * Store a badge.
     *
     * @param array $body
     * @return array
     */
    protected function create_badge(array $body): array {
        $id = sprintf('%08x-0000-4000-8000-%012x', count($this->badges) + 1, random_int(1, 999999));
        $badge = [
            'id' => $id,
            'state' => 'pending',
            'recipient_email' => $body['recipient_email'],
            'badge_template_id' => $body['badge_template_id'],
            'issuer_earner_id' => $body['issuer_earner_id'] ?? null,
            'accept_badge_url' => 'https://www.credly.com/badges/' . $id . '/accept',
            'badge_template' => ['id' => $body['badge_template_id'],
                'name' => $this->templates[$body['badge_template_id']]['name'] ?? 'Badge'],
        ];
        $this->badges[$id] = $badge;
        return $badge;
    }

    /**
     * Number of POST requests made.
     *
     * @return int
     */
    public function post_count(): int {
        return count(array_filter($this->requests, function ($r) {
            return $r[0] === 'POST';
        }));
    }
}
