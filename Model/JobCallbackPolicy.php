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

use Magento\Cron\Model\ConfigInterface;
use ReflectionException;
use ReflectionMethod;

/**
 * Decides which class::method the "add / edit job" form may hand to cron.
 *
 * Cron calls whatever is saved with the schedule row as its only argument. "The class
 * and the method exist" therefore let an admin with only the "Add New Job" permission
 * schedule any public method of any class: MaintenanceMode::set, File::deleteDirectory…
 *
 * A callback is accepted when cron already runs it (declared in a crontab.xml or saved
 * earlier), or when the class sits in a cron namespace (…\Cron\…, …\CronJob\…), which
 * is where a module keeps the code it wrote to be run by cron.
 */
class JobCallbackPolicy
{
    private const CRON_NAMESPACE = '/\\\\(Cron|CronJob|Cronjob|Crontab)(\\\\|$)/';

    /**
     * @param ConfigInterface $cronConfig
     */
    public function __construct(
        private readonly ConfigInterface $cronConfig
    ) {
    }

    /**
     * May this callback be saved as a cron job?
     *
     * @param string $class
     * @param string $method
     *
     * @return bool
     */
    public function isAllowed(string $class, string $method): bool
    {
        $class = ltrim(trim($class), '\\');
        $method = trim($method);
        if ($class === '' || $method === '') {
            return false;
        }

        if ($this->isKnownToCron($class, $method)) {
            return true;
        }

        if (preg_match(self::CRON_NAMESPACE, $class) !== 1 || !class_exists($class)) {
            return false;
        }

        try {
            $reflection = new ReflectionMethod($class, $method);
        } catch (ReflectionException) {
            return false;
        }

        // Cron passes one argument, the schedule row; anything else cannot be a cron entry point.
        return $reflection->isPublic()
            && !$reflection->isStatic()
            && !$reflection->isConstructor()
            && $reflection->getNumberOfRequiredParameters() <= 1;
    }

    /**
     * Is the callback one cron already runs under some job code?
     *
     * @param string $class
     * @param string $method
     *
     * @return bool
     */
    private function isKnownToCron(string $class, string $method): bool
    {
        foreach ($this->cronConfig->getJobs() as $jobs) {
            foreach ($jobs as $job) {
                if (ltrim((string)($job['instance'] ?? ''), '\\') === $class
                    && (string)($job['method'] ?? '') === $method
                ) {
                    return true;
                }
            }
        }

        return false;
    }
}
