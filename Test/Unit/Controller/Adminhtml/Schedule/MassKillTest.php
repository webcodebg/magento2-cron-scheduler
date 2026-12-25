<?php
/*
 * @package      Webcode_CronScheduler
 *
 * @author       Kostadin Bashev (bashev@webcode.bg)
 * @copyright Copyright © 2020–2026 Webcode (https://webcode.bg/)
 * @license   https://opensource.org/licenses/OSL-3.0 Open Software License 3.0 (OSL-3.0)
 */

declare(strict_types=1);

namespace Webcode\CronScheduler\Test\Unit\Controller\Adminhtml\Schedule;

use ArrayIterator;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Helper\Data;
use Magento\Backend\Model\Session;
use Magento\Cron\Model\Schedule;
use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\Http as ResponseHttp;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Ui\Component\MassAction\Filter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Webcode\CronScheduler\Controller\Adminhtml\Schedule\MassKill;
use Webcode\CronScheduler\Model\ProcessControl;
use Webcode\CronScheduler\Model\ResourceModel\Schedule\Collection;
use Webcode\CronScheduler\Model\ResourceModel\Schedule\CollectionFactory;

/**
 * A job is marked killed only after the signal was delivered.
 */
class MassKillTest extends TestCase
{
    private const string NOW = '2026-12-03 16:00:00';

    /**
     * @var int[]
     */
    private array $killed = [];

    /**
     * @var string[]
     */
    private array $errors = [];

    /**
     * @var string[]
     */
    private array $successes = [];

    /**
     * @param Schedule[] $jobs
     * @param array<int, bool> $alive
     * @param array<int, string> $killFails
     */
    private function massKill(array $jobs, array $alive = [], array $killFails = []): void
    {
        $request = $this->createStub(Http::class);
        $request->method('getPostValue')->willReturn([
            'selected' => array_map(fn (Schedule $job) => $job->getData('schedule_id'), $jobs),
        ]);

        $messages = $this->createStub(ManagerInterface::class);
        $messages->method('addErrorMessage')->willReturnCallback(function ($message) use ($messages) {
            $this->errors[] = (string)$message;

            return $messages;
        });
        $messages->method('addSuccessMessage')->willReturnCallback(function ($message) use ($messages) {
            $this->successes[] = (string)$message;

            return $messages;
        });

        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($request);
        $context->method('getMessageManager')->willReturn($messages);
        // What the backend _redirect() touches.
        $context->method('getSession')->willReturn($this->createStub(Session::class));
        $context->method('getActionFlag')->willReturn($this->createStub(ActionFlag::class));
        $context->method('getResponse')->willReturn($this->createStub(ResponseHttp::class));
        $context->method('getHelper')->willReturn($this->createStub(Data::class));

        $collection = $this->createStub(Collection::class);
        $collection->method('addFieldToFilter')->willReturnSelf();
        $collection->method('addFieldToSelect')->willReturnSelf();
        $collection->method('load')->willReturnSelf();
        $collection->method('getData')->willReturn(
            array_map(fn (Schedule $job) => ['schedule_id' => $job->getData('schedule_id')], $jobs)
        );
        $collection->method('getIterator')->willReturn(new ArrayIterator($jobs));

        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        $dateTime = $this->createStub(DateTime::class);
        $dateTime->method('gmtDate')->willReturn(self::NOW);

        $process = $this->createStub(ProcessControl::class);
        $process->method('isAlive')->willReturnCallback(fn (int $pid): bool => $alive[$pid] ?? true);
        $process->method('kill')->willReturnCallback(function (int $pid) use ($killFails): bool {
            if (isset($killFails[$pid])) {
                return false;
            }
            $this->killed[] = $pid;

            return true;
        });
        $process->method('getLastError')->willReturnCallback(fn (): string => (string)reset($killFails));

        (new MassKill($context, $factory, $dateTime, $this->createStub(Filter::class), $process))->execute();
    }

    private function job(string $scheduleId, ?string $pid): Schedule
    {
        $job = new class extends Schedule {
            /**
             * @var int
             */
            public int $saves = 0;

            public function __construct()
            {
            }

            public function save()
            {
                $this->saves++;

                return $this;
            }
        };
        $job->setData(['schedule_id' => $scheduleId, 'pid' => $pid, 'status' => Schedule::STATUS_RUNNING]);

        return $job;
    }

    public function testASignalledJobIsMarkedKilled(): void
    {
        $job = $this->job('7', '4242');

        $this->massKill([$job]);

        $this->assertSame([4242], $this->killed);
        $this->assertSame('killed', $job->getData('status'));
        $this->assertSame(self::NOW, $job->getData('finished_at'));
        $this->assertSame([], $this->errors);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function killFailures(): array
    {
        return [
            'process of another user' => ['Operation not permitted'],
            'posix extension missing' => ['posix_kill() is not available'],
        ];
    }

    #[DataProvider('killFailures')]
    public function testAJobThatCouldNotBeKilledIsLeftRunning(string $reason): void
    {
        $job = $this->job('7', '4242');

        $this->massKill([$job], [], [4242 => $reason]);

        $this->assertSame(Schedule::STATUS_RUNNING, $job->getData('status'));
        $this->assertNull($job->getData('finished_at'));
        $this->assertSame(0, $job->saves);
        $this->assertContains('Could not kill process 4242: ' . $reason, $this->errors);
        $this->assertSame([], $this->successes);
    }

    /**
     * @return array<string, array{?string}>
     */
    public static function missingPids(): array
    {
        return [
            'null' => [null],
            'empty' => [''],
            'zero' => ['0'],
        ];
    }

    /**
     * posix_kill(0) from the admin would signal the PHP-FPM worker's own process group.
     */
    #[DataProvider('missingPids')]
    public function testARowWithoutAPidIsNeverSignalled(?string $pid): void
    {
        $job = $this->job('7', $pid);

        $this->massKill([$job]);

        $this->assertSame([], $this->killed);
        $this->assertSame(Schedule::STATUS_RUNNING, $job->getData('status'));
        $this->assertSame(0, $job->saves);
    }

    public function testADeadProcessIsReportedAndNotSignalled(): void
    {
        $job = $this->job('7', '4242');

        $this->massKill([$job], [4242 => false]);

        $this->assertSame([], $this->killed);
        $this->assertSame(0, $job->saves);
        $this->assertNotSame([], $this->errors);
    }
}
