<?php

declare(strict_types=1);

namespace yii2\extensions\rapira\tests\support;

use HttpSoft\Message\{ResponseFactory, ServerRequestFactory, StreamFactory, UploadedFileFactory};
use Psr\Http\Message\{
    ResponseFactoryInterface,
    ServerRequestFactoryInterface,
    StreamFactoryInterface,
    UploadedFileFactoryInterface,
};
use Rapira\Mode;
use Rapira\Sdk\Testing\Double\FakeRuntime;
use Rapira\Sdk\Testing\Double\Http\{FakeExchange, FakeHttpDispatcher};
use Testo\Lifecycle\{AfterTest, BeforeTest};
use Xepozz\InternalMocker\MockerState;
use Yii;
use yii\base\Event;
use yii\di\Container;
use yii\helpers\ArrayHelper;
use yii\log\Logger;
use yii\web\JsonParser;
use yii2\extensions\rapira\Rapira;
use yii2\extensions\rapira\tests\support\stub\{HTTPFunctions, ProbeApplication, StrictErrorHandler};

use function dirname;

use const PHP_INT_MAX;

/**
 * Base class for package integration tests.
 *
 * Runs the real bridge application against the scripted Rapira runtime of `rapira/testing`. Testo shares one instance
 * among the tests of a class and restores no global state, so the hooks isolate each test.
 */
abstract class TestCase
{
    /**
     * Applications created by the test, whose error handlers have to be removed.
     *
     * @var list<ProbeApplication>
     */
    private array $applications = [];

    /**
     * Creates an application with the PSR-7 factory bindings that never asks for a recycle.
     *
     * @param array<string, mixed> $config Application configuration overrides.
     */
    protected function application(array $config = []): ProbeApplication
    {
        /**
         * @phpstan-var array<string, mixed> $configApplication
         */
        $configApplication = ArrayHelper::merge(
            [
                'id' => 'rapira-tests',
                'basePath' => dirname(__DIR__, 2),
                'components' => [
                    'errorHandler' => [
                        'class' => StrictErrorHandler::class,
                    ],
                    'request' => [
                        'cookieValidationKey' => 'test-rapira',
                        'parsers' => [
                            'application/json' => JsonParser::class,
                        ],
                        'scriptFile' => __DIR__ . '/index.php',
                    ],
                    'urlManager' => [
                        'enablePrettyUrl' => true,
                        'showScriptName' => false,
                    ],
                ],
                'container' => [
                    'definitions' => [
                        ResponseFactoryInterface::class => ResponseFactory::class,
                        ServerRequestFactoryInterface::class => ServerRequestFactory::class,
                        StreamFactoryInterface::class => StreamFactory::class,
                        UploadedFileFactoryInterface::class => UploadedFileFactory::class,
                    ],
                ],
            ],
            $config,
        );

        $app = new ProbeApplication($configApplication);

        $app->setMemoryLimit(PHP_INT_MAX);

        return $this->applications[] = $app;
    }

    /**
     * Runs the application in `dispatcher` mode until the exchanges are served.
     *
     * @param ProbeApplication $app Application under test.
     * @param FakeExchange ...$exchanges Exchanges to serve in order.
     *
     * @return FakeRuntime Runtime with the recorded logs.
     */
    protected function dispatch(ProbeApplication $app, FakeExchange ...$exchanges): FakeRuntime
    {
        $runtime = $this->runtime(Mode::Dispatcher);

        $runtime->dispatcher = new FakeHttpDispatcher(...$exchanges);

        new Rapira($app)->run();

        return $runtime;
    }

    /**
     * Restores the SAPI state that the function mocks report.
     */
    #[BeforeTest]
    protected function resetFunctionMocks(): void
    {
        MockerState::resetState();
        HTTPFunctions::reset();
    }

    /**
     * Removes the error handlers of the test applications and the process-wide state that a test leaves.
     */
    #[AfterTest]
    protected function restoreGlobalState(): void
    {
        foreach ($this->applications as $app) {
            if ($app->has('errorHandler', true)) {
                $app->getErrorHandler()->unregister();
            }
        }

        $this->applications = [];

        FakeRuntime::reset();

        Event::offAll();

        Yii::$container = new Container();

        Yii::setLogger(new Logger());
    }

    /**
     * Installs a scripted runtime that the Rapira functions answer through until the test ends.
     *
     * @param Mode $mode Mode reported by the runtime.
     */
    protected function runtime(Mode $mode): FakeRuntime
    {
        return new FakeRuntime($mode, captureOutput: true)->install();
    }
}
