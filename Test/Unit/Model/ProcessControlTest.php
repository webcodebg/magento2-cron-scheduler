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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Webcode\CronScheduler\Model\ProcessControl;

/**
 * kill() reports whether the signal was delivered (see CLAUDE.md). No test signals a live pid.
 */
class ProcessControlTest extends TestCase
{
    /**
     * @return array<string, array{int}>
     */
    public static function pidsWithoutAProcess(): array
    {
        return [
            'zero' => [0],
            'negative' => [-1],
        ];
    }

    /**
     * posix_kill(0) / posix_kill(-1) would signal our own group or every process we may signal.
     */
    #[DataProvider('pidsWithoutAProcess')]
    public function testAPidOfZeroOrBelowIsRefusedWithoutASignal(int $pid): void
    {
        $control = new ProcessControl();

        $this->assertFalse($control->kill($pid));
        $this->assertSame('no process id', $control->getLastError());
    }

    public function testAFailedSignalIsReportedWithItsReason(): void
    {
        if (!function_exists('posix_kill')) {
            $this->markTestSkipped('posix extension not available');
        }
        $control = new ProcessControl();

        // Above the Linux pid limit (4194304), so no process can have it: ESRCH.
        $this->assertFalse($control->kill(2147483647));
        $this->assertNotSame('', $control->getLastError());
    }
}
