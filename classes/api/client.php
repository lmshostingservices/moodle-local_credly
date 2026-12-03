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
 * Credly Web Service API client.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_credly\api;

defined('MOODLE_INTERNAL') || die();

require_once($GLOBALS['CFG']->libdir . '/filelib.php');

/**
 * Minimal client for the Credly Web Service API (v1).
 *
 * Authentication uses the organisation authorization token as the HTTP Basic
 * user name with a blank password, as documented at https://www.credly.com/docs/authorization_tokens.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class client {
    /** Production API base URL. */
    public const BASEURL_PRODUCTION = 'https://api.credly.com/v1';
    /** Sandbox API base URL. */
    public const BASEURL_SANDBOX = 'https://sandbox-api.credly.com/v1';
    /** Production public site, used to build badge links. */
    public const SITEURL_PRODUCTION = 'https://www.credly.com';
    /** Sandbox public site. */
    public const SITEURL_SANDBOX = 'https://sandbox.credly.com';

    /** Base URL used in demo mode. Requests never leave Moodle. */
    public const BASEURL_DEMO = 'https://demo.credly.invalid/v1';

    /** Reason: plugin is not configured. */
    public const REASON_NOTCONFIGURED = 'notconfigured';
    /** Reason: credentials rejected (401/403). */
    public const REASON_AUTH = 'auth';
    /** Reason: resource not found (for example a deleted badge template). */
    public const REASON_NOTFOUND = 'notfound';
    /** Reason: Credly rejected the data (400/422). */
    public const REASON_VALIDATION = 'validation';
    /** Reason: Credly reports the badge already exists. */
    public const REASON_DUPLICATE = 'duplicate';
    /** Reason: rate limited (429). */
    public const REASON_RATELIMIT = 'ratelimit';
    /** Reason: Credly server error (5xx). */
    public const REASON_SERVER = 'server';
    /** Reason: network error or timeout. */
    public const REASON_NETWORK = 'network';

    /** @var callable|null Request handler used by unit tests instead of curl. */
    protected static $testhandler = null;

    /** @var string */
    protected $baseurl;
    /** @var string */
    protected $token;
    /** @var string */
    protected $orgid;
    /** @var bool answer requests with the built-in demo service instead of Credly */
    protected $demo = false;
    /** @var int|null Issue id used when logging failures. */
    protected $issueid = null;

    /**
     * Constructor.
     *
     * @param string $baseurl API base URL (must be HTTPS)
     * @param string $token organisation authorization token
     * @param string $orgid organisation id
     */
    public function __construct(string $baseurl, string $token, string $orgid) {
        if (strpos($baseurl, 'https://') !== 0) {
            throw new \coding_exception('The Credly API must be accessed over HTTPS.');
        }
        $this->baseurl = rtrim($baseurl, '/');
        $this->token = trim($token);
        $this->orgid = trim($orgid);
    }

    /**
     * Build a client from the plugin settings.
     *
     * @return client
     * @throws api_exception when the plugin is not configured
     */
    public static function from_config(): client {
        if (self::is_demo()) {
            $client = new static(self::BASEURL_DEMO, 'demo', demo::ORGID);
            $client->demo = true;
            return $client;
        }
        $token = (string) get_config('local_credly', 'apitoken');
        $orgid = (string) get_config('local_credly', 'organisationid');
        if ($token === '' || $orgid === '') {
            throw new api_exception(self::REASON_NOTCONFIGURED, 0, get_string('error:notconfigured', 'local_credly'));
        }
        return new static(self::get_base_url(), $token, $orgid);
    }

    /**
     * The API base URL for the configured environment.
     *
     * A site may override it in config.php with $CFG->local_credly_apibaseurl (HTTPS only), for example for a test server.
     *
     * @return string
     */
    public static function get_base_url(): string {
        global $CFG;
        if (self::is_demo()) {
            return self::BASEURL_DEMO;
        }
        if (!empty($CFG->local_credly_apibaseurl)) {
            return $CFG->local_credly_apibaseurl;
        }
        return get_config('local_credly', 'environment') === 'sandbox' ? self::BASEURL_SANDBOX : self::BASEURL_PRODUCTION;
    }

    /**
     * Is the plugin in demo mode (no connection to Credly)?
     *
     * @return bool
     */
    public static function is_demo(): bool {
        return get_config('local_credly', 'environment') === 'demo';
    }

    /**
     * Public Credly web site for the configured environment.
     *
     * @return string
     */
    public static function get_site_url(): string {
        return get_config('local_credly', 'environment') === 'sandbox' ? self::SITEURL_SANDBOX : self::SITEURL_PRODUCTION;
    }

    /**
     * Use a fake request handler (unit tests only).
     *
     * The callable receives (string $method, string $url, ?array $body) and returns
     * [int $httpcode, string $responsebody] or throws api_exception.
     *
     * @param callable|null $handler
     */
    public static function set_test_handler(?callable $handler): void {
        if (!defined('PHPUNIT_TEST') || !PHPUNIT_TEST) {
            throw new \coding_exception('Test handler can only be used in unit tests.');
        }
        self::$testhandler = $handler;
    }

    /**
     * Set the issue id that failures should be logged against.
     *
     * @param int|null $issueid
     * @return client
     */
    public function set_issue_id(?int $issueid): client {
        $this->issueid = $issueid;
        return $this;
    }

    /**
     * Check the credentials and organisation id by fetching one page of badge templates.
     *
     * @return int total number of badge templates in the organisation
     */
    public function test_connection(): int {
        $response = $this->request('GET', '/organizations/' . rawurlencode($this->orgid) . '/badge_templates', ['page' => 1]);
        return (int) ($response['metadata']['total_count'] ?? count($response['data'] ?? []));
    }

    /**
     * Fetch every active badge template in the organisation.
     *
     * @return array list of template arrays as returned by Credly
     */
    public function get_badge_templates(): array {
        $templates = [];
        $page = 1;
        do {
            $response = $this->request('GET', '/organizations/' . rawurlencode($this->orgid) . '/badge_templates', [
                'filter' => 'state::active',
                'sort' => 'name',
                'page' => $page,
            ]);
            foreach ($response['data'] ?? [] as $template) {
                $templates[] = $template;
            }
            $totalpages = (int) ($response['metadata']['total_pages'] ?? 1);
            $page++;
        } while ($page <= $totalpages && $page <= 200);
        return $templates;
    }

    /**
     * Issue a badge.
     *
     * @param array $data request body (recipient_email, issued_to_first_name, issued_to_last_name, badge_template_id, issued_at...)
     * @return array the issued badge ("data" element of the response)
     */
    public function issue_badge(array $data): array {
        $response = $this->request('POST', '/organizations/' . rawurlencode($this->orgid) . '/badges', [], $data);
        return $response['data'] ?? [];
    }

    /**
     * Fetch one issued badge.
     *
     * @param string $badgeid Credly badge id
     * @return array the badge ("data" element of the response)
     */
    public function get_badge(string $badgeid): array {
        $response = $this->request('GET', '/organizations/' . rawurlencode($this->orgid) . '/badges/' . rawurlencode($badgeid));
        return $response['data'] ?? [];
    }

    /**
     * Find badges already issued for a template to an email address or earner id.
     *
     * Used before retrying a request whose outcome is unknown (for example a timeout).
     *
     * @param string $templateid badge template id
     * @param string $email recipient email
     * @param string|null $earnerid issuer_earner_id sent with the original request
     * @return array list of badges, excluding revoked and rejected ones
     */
    public function find_badges(string $templateid, string $email, ?string $earnerid = null): array {
        $filters = ['badge_template_id::' . $templateid . '|recipient_email_all::' . $email];
        if ($earnerid) {
            $filters[] = 'badge_template_id::' . $templateid . '|issuer_earner_id::' . $earnerid;
        }
        $found = [];
        foreach ($filters as $filter) {
            $response = $this->request('GET', '/organizations/' . rawurlencode($this->orgid) . '/badges', [
                'filter' => $filter,
                'sort' => '-issued_at',
            ]);
            foreach ($response['data'] ?? [] as $badge) {
                if (in_array($badge['state'] ?? '', ['revoked', 'rejected'], true)) {
                    continue;
                }
                $found[$badge['id']] = $badge;
            }
            if ($found) {
                break;
            }
        }
        return array_values($found);
    }

    /**
     * Send a request and decode the JSON response.
     *
     * @param string $method HTTP method
     * @param string $path path below the base URL
     * @param array $query query string parameters
     * @param array|null $body JSON body
     * @return array decoded response
     * @throws api_exception
     */
    protected function request(string $method, string $path, array $query = [], ?array $body = null): array {
        $url = $this->baseurl . $path;
        if ($query) {
            $url .= '?' . http_build_query($query, '', '&');
        }
        try {
            if (self::$testhandler) {
                $handler = self::$testhandler;
                [$httpcode, $raw] = $handler($method, $url, $body);
            } else if ($this->demo) {
                [$httpcode, $raw] = demo::handle($method, $url, $body);
            } else {
                [$httpcode, $raw] = $this->send_with_curl($method, $url, $body);
            }
        } catch (api_exception $e) {
            $this->log_failure($method, $path, $e->httpcode, $e->apimessage);
            throw $e;
        }

        $decoded = json_decode((string) $raw, true);
        if ($httpcode >= 200 && $httpcode < 300) {
            if (!is_array($decoded)) {
                $e = new api_exception(self::REASON_SERVER, $httpcode, 'Invalid JSON response', $method === 'POST');
                $this->log_failure($method, $path, $httpcode, $e->apimessage);
                throw $e;
            }
            return $decoded;
        }

        $message = self::extract_message($decoded, (string) $raw);
        $reason = self::reason_for($httpcode, $message);
        $this->log_failure($method, $path, $httpcode, $message);
        // A 5xx on a POST may or may not have created the badge.
        throw new api_exception($reason, $httpcode, $message, $method === 'POST' && $reason === self::REASON_SERVER);
    }

    /**
     * Perform the HTTP request with Moodle's curl wrapper (honours proxy and security settings).
     *
     * @param string $method
     * @param string $url
     * @param array|null $body
     * @return array [httpcode, body]
     * @throws api_exception on network errors
     */
    protected function send_with_curl(string $method, string $url, ?array $body): array {
        $curl = new \curl(['ignoresecurity' => false]);
        $curl->setHeader([
            'Accept: application/json',
            'Content-Type: application/json',
            'Authorization: Basic ' . base64_encode($this->token . ':'),
        ]);
        $options = [
            'CURLOPT_CONNECTTIMEOUT' => 15,
            'CURLOPT_TIMEOUT' => 45,
            'CURLOPT_PROTOCOLS' => CURLPROTO_HTTPS,
            'CURLOPT_SSL_VERIFYPEER' => true,
            'CURLOPT_SSL_VERIFYHOST' => 2,
        ];
        if ($method === 'POST') {
            $raw = $curl->post($url, json_encode($body ?? []), $options);
        } else {
            $raw = $curl->get($url, [], $options);
        }
        $info = $curl->get_info();
        $errno = $curl->get_errno();
        if ($errno || empty($info['http_code'])) {
            $error = $curl->error ?: ('curl error ' . $errno);
            throw new api_exception(self::REASON_NETWORK, 0, $error, $method === 'POST');
        }
        return [(int) $info['http_code'], (string) $raw];
    }

    /**
     * Pull a readable message out of a Credly error body.
     *
     * @param mixed $decoded decoded JSON
     * @param string $raw raw body
     * @return string
     */
    protected static function extract_message($decoded, string $raw): string {
        if (is_array($decoded)) {
            $candidates = [$decoded['data']['message'] ?? null, $decoded['message'] ?? null, $decoded['error'] ?? null];
            foreach ($candidates as $candidate) {
                if (is_string($candidate) && $candidate !== '') {
                    $message = $candidate;
                    break;
                }
            }
            $errors = $decoded['data']['errors'] ?? $decoded['errors'] ?? [];
            if (is_array($errors)) {
                $details = [];
                foreach ($errors as $error) {
                    if (is_array($error) && isset($error['attribute'])) {
                        $details[] = $error['attribute'] . ': ' . implode(', ', (array) ($error['messages'] ?? []));
                    }
                }
                if ($details) {
                    $message = trim(($message ?? '') . ' (' . implode('; ', $details) . ')');
                }
            }
            if (!empty($message)) {
                return $message;
            }
        }
        return \core_text::substr(trim(strip_tags($raw)), 0, 500) ?: 'No response body';
    }

    /**
     * Classify an error response.
     *
     * @param int $httpcode
     * @param string $message
     * @return string one of the REASON_* constants
     */
    protected static function reason_for(int $httpcode, string $message): string {
        if ($httpcode === 401 || $httpcode === 403) {
            return self::REASON_AUTH;
        }
        if ($httpcode === 404) {
            return self::REASON_NOTFOUND;
        }
        if ($httpcode === 429) {
            return self::REASON_RATELIMIT;
        }
        if ($httpcode >= 500) {
            return self::REASON_SERVER;
        }
        if (preg_match('/duplicate|already (been )?(issued|awarded|exists)|(has|have) already|already (has|have)/i', $message)) {
            return self::REASON_DUPLICATE;
        }
        return self::REASON_VALIDATION;
    }

    /**
     * Record an unsuccessful request. The token and request body are never logged.
     *
     * @param string $method
     * @param string $path
     * @param int $httpcode
     * @param string $message
     */
    protected function log_failure(string $method, string $path, int $httpcode, string $message): void {
        global $DB;
        try {
            $DB->insert_record('local_credly_log', (object) [
                'issueid' => $this->issueid,
                'method' => $method,
                'endpoint' => \core_text::substr($path, 0, 255),
                'httpcode' => $httpcode,
                'message' => \core_text::substr($message, 0, 2000),
                'timecreated' => time(),
            ]);
        } catch (\Throwable $e) {
            debugging('local_credly: could not write API log: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
