<?php

declare(strict_types=1);

namespace yii2\extensions\rapira\tests;

use Rapira\Mode;
use Testo\Assert;
use Testo\Data\DataSet;
use Testo\Filter\Group;
use Testo\Test;
use yii2\extensions\rapira\{Rapira, Runtime};
use yii2\extensions\rapira\tests\support\stub\CountingDispatcher;
use yii2\extensions\rapira\tests\support\TestCase;

use function dirname;
use function file_get_contents;
use function ob_end_clean;
use function ob_start;

/**
 * Unit tests for the {@see Runtime} description that the runner registers in the application.
 */
#[Test]
#[Group('rapira')]
final class RuntimeTest extends TestCase
{
    /**
     * @param array<string, array<string, array<string, int|string>>> $expected
     */
    #[DataSet([Mode::Classic, false, []], 'classic')]
    #[DataSet(
        [
            Mode::Dispatcher,
            true,
            [
                'sections' => [
                    'Rapira' => [
                        'Pool mode' => 'dispatcher',
                        'Requests waiting for a worker' => 3,
                    ],
                ],
            ],
        ],
        'dispatcher',
    )]
    #[DataSet([Mode::Worker, true, []], 'worker')]
    public function testDescribesEachMode(Mode $mode, bool $worker, array $expected): void
    {
        $server = $this->runtime($mode);

        $server->dispatcher = new CountingDispatcher(3);
        $server->version = '0.12.0';

        $runtime = new Runtime($this->application());

        Assert::same(
            [
                $runtime->getName(),
                $runtime->getVersion(),
                $runtime->isWorker(),
            ],
            [
                'Rapira',
                '0.12.0',
                $worker,
            ],
            'Only the classic mode must not be a worker.',
        );
        Assert::same(
            $runtime->getDetails(),
            $expected,
            'Only the dispatcher adds a section: the panel names the other two modes itself.',
        );
    }

    public function testProvidesTheLogo(): void
    {
        Assert::same(
            new Runtime($this->application())->getLogo(),
            file_get_contents(dirname(__DIR__) . '/resources/logo.svg'),
            'The debugger must get the packaged file.',
        );
    }

    #[DataSet([Mode::Classic, null], 'classic')]
    #[DataSet([Mode::Worker, 1], 'worker')]
    public function testRunnerRegistersRuntime(Mode $mode, int|null $requests): void
    {
        $server = $this->runtime($mode);

        $server->queue('GET', '/probe');

        $app = $this->application();

        ob_start();

        try {
            new Rapira($app)->run();
        } finally {
            ob_end_clean();
        }

        $runtime = $app->get('runtime');

        Assert::instanceOf(
            $runtime,
            Runtime::class,
            'Debugger must find the runtime.',
        );
        Assert::same(
            $runtime->getWorkerStats()['requests'] ?? null,
            $requests,
            'Only a worker must report handled requests.',
        );
    }
}
