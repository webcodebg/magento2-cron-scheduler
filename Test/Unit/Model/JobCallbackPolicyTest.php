<?php
/*
 * @package      Webcode_CronScheduler
 *
 * @author       Kostadin Bashev (bashev@webcode.bg)
 * @copyright Copyright © 2020–2026 Webcode (https://webcode.bg/)
 * @license   https://opensource.org/licenses/OSL-3.0 Open Software License 3.0 (OSL-3.0)
 */

declare(strict_types=1);

namespace Webcode\CronScheduler\Test\Unit\Model;

use Magento\Cron\Model\ConfigInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Webcode\CronScheduler\Cron\LongJobChecker;
use Webcode\CronScheduler\Model\JobCallbackPolicy;

class JobCallbackPolicyTest extends TestCase
{
    #[DataProvider('callbacks')]
    public function testCallback(string $class, string $method, bool $allowed): void
    {
        $config = $this->createStub(ConfigInterface::class);
        $config->method('getJobs')->willReturn([
            'default' => [
                'sitemap_generate' => [
                    'instance' => 'Magento\\Sitemap\\Model\\Observer',
                    'method' => 'scheduledGenerateSitemaps',
                ],
                'virtual' => ['instance' => 'SalesOrderSendEmailsCron', 'method' => 'execute'],
                'broken' => ['name' => 'broken'],
            ],
        ]);

        self::assertSame($allowed, (new JobCallbackPolicy($config))->isAllowed($class, $method));
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function callbacks(): array
    {
        return [
            'any public method of any class' => ['Magento\\Framework\\App\\MaintenanceMode', 'set', false],
            'filesystem driver' => ['Magento\\Framework\\Filesystem\\Driver\\File', 'deleteDirectory', false],
            'class in a cron namespace' => [LongJobChecker::class, 'execute', true],
            'leading backslash' => ['\\' . LongJobChecker::class, 'execute', true],
            'missing method in a cron namespace' => [LongJobChecker::class, 'nope', false],
            'constructor' => [LongJobChecker::class, '__construct', false],
            'missing class in a cron namespace' => ['Vendor\\Module\\Cron\\Nope', 'execute', false],
            'declared outside a cron namespace' => [
                'Magento\\Sitemap\\Model\\Observer',
                'scheduledGenerateSitemaps',
                true,
            ],
            'declared class, another method' => ['Magento\\Sitemap\\Model\\Observer', '__construct', false],
            'declared virtual type' => ['SalesOrderSendEmailsCron', 'execute', true],
            'cron only as part of a name' => ['Vendor\\CronTools\\Runner', 'execute', false],
            'empty' => ['', 'execute', false],
        ];
    }
}
