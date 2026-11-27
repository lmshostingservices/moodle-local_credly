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
 * Exception thrown when a Credly API request fails.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_credly\api;

/**
 * Exception thrown when a Credly API request fails.
 *
 * @package    local_credly
 * @copyright  2026 LMS Labs
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api_exception extends \moodle_exception {
    /** @var int HTTP status code, 0 for network errors and timeouts. */
    public $httpcode;

    /** @var string Short machine readable reason. */
    public $reason;

    /** @var string Message returned by Credly, or the network error. */
    public $apimessage;

    /** @var bool Whether the request could have reached Credly (for example a timeout). */
    public $uncertain;

    /**
     * Constructor.
     *
     * @param string $reason one of the REASON_* style strings used by the client
     * @param int $httpcode HTTP status code
     * @param string $apimessage message from Credly or curl
     * @param bool $uncertain true when Credly may have processed the request
     */
    public function __construct(string $reason, int $httpcode, string $apimessage, bool $uncertain = false) {
        $this->reason = $reason;
        $this->httpcode = $httpcode;
        $this->apimessage = $apimessage;
        $this->uncertain = $uncertain;
        parent::__construct('apierror', 'local_credly', '', (object) [
            'code' => $httpcode,
            'reason' => $reason,
            'message' => $apimessage,
        ]);
    }

    /**
     * Whether retrying later may succeed (outages, timeouts, rate limits).
     *
     * @return bool
     */
    public function is_retryable(): bool {
        return in_array($this->reason, [client::REASON_NETWORK, client::REASON_RATELIMIT, client::REASON_SERVER], true);
    }
}
