<?php
/*
 * @package      Webcode_CronScheduler
 *
 * @author       Kostadin Bashev (bashev@webcode.bg)
 * @copyright Copyright © 2020–2026 Webcode (https://webcode.bg/)
 * @license   https://opensource.org/licenses/OSL-3.0 Open Software License 3.0 (OSL-3.0)
 */

declare(strict_types=1);

namespace Webcode\CronScheduler\Model;

/**
 * The process calls LongJobChecker makes, behind a seam so a test never signals a real pid.
 */
class ProcessControl
{
    /**
     * Why the last kill() failed; empty after a successful one.
     *
     * @var string
     */
    private string $lastError = '';

    /**
     * @param int $pid
     *
     * @return bool
     */
    public function isAlive(int $pid): bool
    {
        return !function_exists('posix_getsid') || posix_getsid($pid) !== false;
    }

    /**
     * Sends SIGKILL; false when the signal was not delivered (see CLAUDE.md), the reason in getLastError().
     *
     * @param int $pid
     *
     * @return bool
     */
    public function kill(int $pid): bool
    {
        $this->lastError = '';

        // pid 0 or below would signal this process's own group (or every process we may signal).
        if ($pid <= 0) {
            $this->lastError = 'no process id';

            return false;
        }

        if (!function_exists('posix_kill')) {
            $this->lastError = 'posix_kill() is not available';

            return false;
        }

        if (posix_kill($pid, 9)) {
            return true;
        }

        $this->lastError = function_exists('posix_get_last_error') && function_exists('posix_strerror')
            ? posix_strerror(posix_get_last_error())
            : 'posix_kill() failed';

        return false;
    }

    /**
     * @return string
     */
    public function getLastError(): string
    {
        return $this->lastError;
    }
}
