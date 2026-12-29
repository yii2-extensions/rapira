<?php

declare(strict_types=1);

namespace yii2\extensions\rapira\tests;

use Exception;
use Fiber;
use Psr\Http\Message\StreamFactoryInterface;
use Rapira\Internal\Double;
use Rapira\{LogLevel, Mode};
use Rapira\Sdk\Testing\Double\Http\{FakeExchange, FakeHttpDispatcher};
use RuntimeException;
use Testo\Assert;
use Testo\Data\DataSet;
use Testo\Expect;
use Testo\Filter\Group;
use Testo\Test;
use WeakReference;
use Xepozz\InternalMocker\MockerState;
use Yii;
use yii\base\{Event, InvalidArgumentException, InvalidConfigException};
use yii\web\{Cookie, Response};
use yii2\extensions\psrbridge\exception\HeadersAlreadySentException;
use yii2\extensions\psrbridge\http\ServerExitCode;
use yii2\extensions\rapira\Rapira;
use yii2\extensions\rapira\tests\support\stub\{
    ExitingRuntime,
    FailingStream,
    GrpcDispatcher,
    HTTPFunctions,
    ProbeApplication,
    RecordingTarget,
    ResourceStreamFactory,
};
use yii2\extensions\rapira\tests\support\TestCase;

use function array_column;
use function array_fill;
use function array_map;
use function count;
use function fopen;
use function ob_clean;
use function ob_end_clean;
use function ob_get_clean;
use function ob_get_level;
use function ob_start;
use function range;
use function restore_exception_handler;
use function set_exception_handler;

/**
 * Unit tests for the {@see Rapira} runtime integration in every mode of the HTTP pool.
 */
#[Test]
#[Group('rapira')]
final class RapiraTest extends TestCase
{
    public function testClassicModeServesOneRequest(): void
    {
        $runtime = $this->runtime(Mode::Classic);

        $app = $this->application();

        ob_start();

        try {
            $exitCode = new Rapira($app)->run();
        } finally {
            $output = ob_get_clean();
        }

        Assert::same(
            $output,
            'probe',
            'Response must be written to the output.',
        );
        Assert::same(
            $exitCode,
            ServerExitCode::OK->value,
            'Exit code must report success.',
        );
        Assert::same(
            $app->finalizations,
            [true],
            'Request must be finalized once.',
        );
        Assert::same(
            $runtime->finishedRequests,
            1,
            'Response must be completed before the script ends.',
        );
    }

    public function testDispatcherModeAnswersActionFailureThroughYii(): void
    {
        $app = $this->application();

        $app->action = static fn(): never => throw new RuntimeException('Action failed.');

        $exchange = new FakeExchange();

        $runtime = $this->dispatch($app, $exchange);

        Assert::same(
            $exchange->status,
            500,
            'Yii must render the error.',
        );
        Assert::string($exchange->getBody())
            ->contains(
                'Action failed.',
                'Error page must describe the failure.',
            );
        Assert::same(
            $app->finalizations,
            [true],
            'An error page is a successful emission.',
        );
        Assert::same(
            $runtime->logs,
            [],
            'A rendered error must not be reported as a failed request.',
        );
    }

    public function testDispatcherModeClearsNativeHeadersOfThePreviousRequest(): void
    {
        $app = $this->application();

        $app->action = static function (): string {
            HTTPFunctions::$headers[] = 'X-Visitor: ' . count(HTTPFunctions::$headers);

            return 'probe';
        };

        HTTPFunctions::$headers = ['X-Powered-By: PHP'];

        $first = new FakeExchange();
        $second = new FakeExchange();

        $this->dispatch($app, $first, $second);

        Assert::null(
            $first->header('X-Powered-By'),
            'Headers set before the request must be dropped.',
        );
        Assert::same(
            $second->header('X-Visitor'),
            '0',
            'Headers of the first request must not reach the second one.',
        );
    }

    public function testDispatcherModeClosesOutputBuffersLeftOpen(): void
    {
        $app = $this->application();

        $app->action = static function (): string {
            echo 'outer-';
            ob_start();
            echo 'inner';

            return 'probe';
        };

        $level = ob_get_level();

        $runtime = $this->dispatch($app, new FakeExchange());

        Assert::same(
            ob_get_level(),
            $level,
            'Nesting level must be restored.',
        );
        Assert::same(
            array_column($runtime->logs, 'context'),
            [['output' => 'outer-inner']],
            'Output of every buffer must be logged in order.',
        );
    }

    public function testDispatcherModeForwardsNativeHeaders(): void
    {
        $app = $this->application();

        $app->action = static function (ProbeApplication $app): string {
            HTTPFunctions::$headers = [
                'Cache-Control: no-store',
                'Link: </a.css>',
                'link:</b.css>',
                'Set-Cookie: native=1',
                'X-Mode: native',
                'X-Time: 12:30',
                ': nameless: header',
            ];

            $app->response->headers->set('X-Mode', 'response');
            $app->request->enableCookieValidation = false;
            $app->response->cookies->add(new Cookie(['name' => 'yii', 'value' => '1', 'httpOnly' => false]));

            return 'probe';
        };

        $exchange = new FakeExchange();

        $this->dispatch($app, $exchange);

        Assert::same(
            $exchange->header('Cache-Control'),
            'no-store',
            'Session cache limiter headers must reach the client.',
        );
        Assert::same(
            $exchange->header('Link'),
            '</a.css>, </b.css>',
            'Every value of a repeated header must be kept.',
        );
        Assert::same(
            $exchange->header('X-Mode'),
            'response',
            'Response header must replace the native one.',
        );
        Assert::same(
            $exchange->header('X-Time'),
            '12:30',
            'Only the first colon must separate name and value.',
        );
        Assert::null(
            $exchange->header('nameless'),
            'A header without a name must be ignored.',
        );
        Assert::string($exchange->header('Set-Cookie'))
            ->startsWith(
                'native=1, yii=1',
                'Cookies of the response must come last, so they prevail.',
            );
    }

    public function testDispatcherModeLogsStrayOutput(): void
    {
        $app = $this->application();

        $app->action = static function (): string {
            echo 'stray';

            return 'probe';
        };

        $exchange = new FakeExchange();

        ob_start();

        try {
            $runtime = $this->dispatch($app, $exchange);
        } finally {
            $output = ob_get_clean();
        }

        Assert::same(
            $output,
            '',
            'Nothing must be printed.',
        );
        Assert::same(
            $exchange->getBody(),
            'probe',
            'Response must not contain the output.',
        );
        Assert::same(
            $runtime->logs,
            [
                [
                    'message' => 'Discarded output written outside the response.',
                    'level' => LogLevel::Warning,
                    'context' => ['output' => 'stray'],
                ],
            ],
            'Output must be reported.',
        );
    }

    public function testDispatcherModeRecyclesWhenApplicationIsClean(): void
    {
        $app = $this->application();

        // current memory usage is always '>= 90%' of '1' byte
        $app->setMemoryLimit(1);

        $first = new FakeExchange();
        $second = new FakeExchange();

        $this->dispatch($app, $first, $second);

        Assert::same(
            $first->getBody(),
            'probe',
            'Current request must be answered.',
        );
        Assert::null(
            $second->status,
            'Next request must be left to a new application instance.',
        );
    }

    public function testDispatcherModeRecyclesWhenOutputBufferCannotBeRemoved(): void
    {
        $app = $this->application();

        $app->action = static function (): string {
            ob_start();
            echo 'locked-';

            HTTPFunctions::$lockedBuffer = ob_get_level();

            ob_start();
            echo 'inner';

            return 'probe';
        };

        $level = ob_get_level();

        $first = new FakeExchange();
        $second = new FakeExchange();

        try {
            $runtime = $this->dispatch($app, $first, $second);
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }

        Assert::same(
            $first->getBody(),
            'probe',
            'Current request must be answered.',
        );
        Assert::null(
            $second->status,
            'Next request must be left to a new application instance.',
        );
        Assert::same(
            $runtime->logs,
            [
                [
                    'message' => 'Discarded output written outside the response.',
                    'level' => LogLevel::Warning,
                    'context' => ['output' => 'locked-inner'],
                ],
                [
                    'message' => 'Recycling the application: an output buffer cannot be removed.',
                    'level' => LogLevel::Warning,
                    'context' => [],
                ],
            ],
            'Output that can be read and the reason must be reported once.',
        );
    }

    public function testDispatcherModeRecyclesWhenOutputReachesTheSapi(): void
    {
        $app = $this->application();

        $app->action = static function (): string {
            HTTPFunctions::$headersSent = true;

            return 'probe';
        };

        $first = new FakeExchange();
        $second = new FakeExchange();

        $runtime = $this->dispatch($app, $first, $second);

        Assert::same(
            $first->getBody(),
            'probe',
            'Current request must be answered.',
        );
        Assert::null(
            $second->status,
            'Next request must be left to a new application instance.',
        );
        Assert::same(
            $runtime->logs,
            [
                [
                    'message' => 'Recycling the application: output bypassed the request buffer.',
                    'level' => LogLevel::Warning,
                    'context' => ['file' => 'index.php', 'line' => 7],
                ],
            ],
            'Origin of the output must be reported.',
        );
    }

    public function testDispatcherModeReleasesFailedExchangeBeforeWaitingForTheNextOne(): void
    {
        $exchange = new FakeExchange();
        $reference = WeakReference::create($exchange);
        $dispatcher = new FakeHttpDispatcher($exchange);

        unset($exchange);

        $released = [];

        $runtime = $this->runtime(Mode::Dispatcher);

        $dispatcher->beforeReceive = static function () use ($reference, $runtime, &$released): void {
            // the test doubles keep the logged exception and the mocked calls, whose traces hold the exchange.
            $runtime->logs = [];
            MockerState::resetState();

            $released[] = $reference->get() === null;
        };

        $runtime->dispatcher = $dispatcher;

        new Rapira($this->failingApplication(10, ''))->run();

        Assert::same(
            $released,
            [false, true],
            'Host fails the request only once nothing references its exchange.',
        );
    }

    /**
     * @param list<string> $writes
     */
    #[DataSet([10, '', null, []], 'first byte')]
    #[DataSet([9_000_000, 'partial', 200, ['partial']], 'midway')]
    public function testDispatcherModeReportsBodyFailure(int $size, string $content, int|null $status, array $writes): void
    {
        $app = $this->failingApplication($size, $content);

        $first = new FakeExchange();
        $second = new FakeExchange();

        $runtime = $this->dispatch($app, $first, $second);

        Assert::same(
            $first->status,
            $status,
            'Head must be written only when the first bytes could be read.',
        );
        Assert::same(
            $first->chunks,
            $writes,
            'Only bytes read before the failure must be written.',
        );
        Assert::false(
            $first->isFinalized(),
            'Response must not look complete.',
        );
        Assert::same(
            $second->getBody(),
            'probe',
            'Following request must be served.',
        );
        Assert::same(
            $app->finalizations,
            [false, true],
            'Failed emission must be finalized once, as a failure.',
        );
        Assert::same(
            array_map(static fn(array $log): array => [$log['message'], $log['level']], $runtime->logs),
            [['Request failed.', LogLevel::Error]],
            'Failure must be visible with the default log level.',
        );

        $exception = $runtime->logs[0]['context']['exception'] ?? null;

        Assert::instanceOf(
            $exception,
            RuntimeException::class,
            'Report must include the exception.',
        );
        Assert::same(
            $exception->getMessage(),
            FailingStream::MESSAGE,
            'Original exception must be reported.',
        );
    }

    public function testDispatcherModeServesExchangesUntilTheHostCloses(): void
    {
        $app = $this->application();

        $app->action = static fn(ProbeApplication $app): string => $app->request->getPathInfo();

        $first = FakeExchange::for('/first');
        $second = FakeExchange::for('/second');

        $runtime = $this->runtime(Mode::Dispatcher);

        $runtime->dispatcher = new FakeHttpDispatcher($first, $second);

        Assert::same(
            new Rapira($app)->run(),
            ServerExitCode::OK->value,
            'Exit code must report success.',
        );
        Assert::same(
            [$first->getBody(), $second->getBody()],
            ['first', 'second'],
            'Each exchange must receive its own response.',
        );
        Assert::same(
            $app->finalizations,
            [true, true],
            'Each request must be finalized once.',
        );
        Assert::same(
            $runtime->logs,
            [],
            'Nothing must be reported.',
        );
    }

    public function testDispatcherModeSkipsExchangeCancelledInTheQueue(): void
    {
        $app = $this->application();

        $cancelled = new FakeExchange();
        $next = new FakeExchange();

        $cancelled->discard();

        $this->dispatch($app, $cancelled, $next);

        Assert::same(
            $app->finalizations,
            [true],
            'Application must handle only the open exchange.',
        );
        Assert::same(
            $next->getBody(),
            'probe',
            'Following exchange must be served.',
        );
    }

    public function testDispatcherModeSuppressesHeadBody(): void
    {
        $app = $this->application();

        $exchange = FakeExchange::for('/', 'HEAD');

        $this->dispatch($app, $exchange);

        Assert::same(
            $exchange->getBody(),
            '',
            'Body must be omitted.',
        );
        Assert::same(
            $exchange->header('Content-Length'),
            '5',
            'Length must be the size of the omitted body.',
        );
        Assert::same(
            $app->finalizations,
            [true],
            'A HEAD response must complete the send lifecycle.',
        );
    }

    public function testDispatcherModeTreatsDiscardedResponseAsNotEmitted(): void
    {
        $app = $this->application();

        $exchange = new FakeExchange();

        $exchange->discardOnWrite();

        $runtime = $this->dispatch($app, $exchange);

        Assert::same(
            $app->finalizations,
            [false],
            'After-send handlers must not run.',
        );
        Assert::same(
            $runtime->logs,
            [],
            'A client that left is not an error.',
        );
    }

    #[DataSet([Mode::Classic], 'classic')]
    #[DataSet([Mode::Dispatcher], 'dispatcher')]
    #[DataSet([Mode::Worker], 'worker')]
    public function testRunKeepsScriptRunningWhenClientDisconnects(Mode $mode): void
    {
        $runtime = $this->runtime($mode);

        $runtime->dispatcher = new FakeHttpDispatcher(new FakeExchange(), new FakeExchange());

        $runtime->queue('GET', '/')->queue('GET', '/');

        ob_start();

        try {
            new Rapira($this->application())->run();
        } finally {
            ob_end_clean();
        }

        Assert::same(
            HTTPFunctions::$ignoreUserAbort,
            [true],
            'Setting must be enabled once per instance.',
        );
    }

    #[DataSet([Mode::Classic], 'classic')]
    #[DataSet([Mode::Worker], 'worker')]
    public function testSapiModesCompleteResponseBeforeAfterSend(Mode $mode): void
    {
        $runtime = $this->runtime($mode)->queue('GET', '/');

        $finished = null;

        Event::on(
            Response::class,
            Response::EVENT_AFTER_SEND,
            static function () use ($runtime, &$finished): void {
                $finished = $runtime->finishedRequests;
            },
        );

        ob_start();

        try {
            new Rapira($this->application())->run();
        } finally {
            ob_end_clean();
        }

        Assert::same(
            $finished,
            1,
            'Client must have the response when after-send handlers run.',
        );
    }

    public function testThrowExceptionWhenDispatcherModeFinalizationFails(): void
    {
        $exception = new Exception('After-send failed.');

        Event::on(Response::class, Response::EVENT_AFTER_SEND, static fn(): never => throw $exception);

        $app = $this->application();

        $app->action = static function (): string {
            echo 'stray';

            return 'probe';
        };

        $level = ob_get_level();

        $first = new FakeExchange();
        $second = new FakeExchange();

        try {
            $this->dispatch($app, $first, $second);

            Assert::fail('After-send exception must propagate.');
        } catch (Exception $actual) {
            Assert::same(
                $actual,
                $exception,
                'Original exception must propagate.',
            );
        }

        Assert::true(
            $first->isFinalized(),
            'Response must be complete.',
        );
        Assert::null(
            $second->status,
            'Loop must end.',
        );
        Assert::same(
            $app->finalizations,
            [true],
            'Request must not be finalized again.',
        );
        Assert::same(
            ob_get_level(),
            $level,
            'Nesting level must be restored.',
        );
    }

    public function testThrowExceptionWhenWorkerModeFinalizationFails(): void
    {
        $exception = new Exception('After-send failed.');

        Event::on(Response::class, Response::EVENT_AFTER_SEND, static fn(): never => throw $exception);

        $app = $this->application();

        $runtime = $this->runtime(Mode::Worker)->queue('GET', '/');

        $handler = self::exceptionHandler();

        try {
            new Rapira($app)->run();

            Assert::fail('After-send exception must propagate.');
        } catch (Exception $actual) {
            Assert::same(
                $actual,
                $exception,
                'Original exception must propagate.',
            );
        }

        Assert::same(
            $app->finalizations,
            [true],
            'Request must not be finalized again.',
        );
        Assert::same(
            $runtime->outputs,
            ['probe'],
            'Body must be complete.',
        );
        Assert::same(
            $runtime->finishedRequests,
            1,
            'Host must hold the complete response before the exception reaches it.',
        );
        Assert::same(
            self::exceptionHandler(),
            $handler,
            'Yii must not consume the exception.',
        );
    }

    public function testThrowHeadersAlreadySentExceptionWhenOutputPrecedesTheDispatcherLoop(): void
    {
        HTTPFunctions::$headersSent = true;

        Expect::exception(HeadersAlreadySentException::class)
            ->withMessage("Output started at 'index.php:7', before the first request.");

        $this->dispatch($this->application(), new FakeExchange());
    }

    public function testThrowHeadersAlreadySentExceptionWhenWorkerModeEmissionFails(): void
    {
        HTTPFunctions::$headersSent = true;

        $app = $this->application();

        $runtime = $this->runtime(Mode::Worker)->queue('GET', '/');

        $handler = self::exceptionHandler();

        try {
            new Rapira($app)->run();

            Assert::fail('Emission failure must propagate.');
        } catch (HeadersAlreadySentException) {
            Assert::same(
                $app->finalizations,
                [false],
                'Failed emission must be finalized once, as a failure.',
            );
            Assert::same(
                $runtime->finishedRequests,
                0,
                'Failed response must not be completed.',
            );
            Assert::same(
                self::exceptionHandler(),
                $handler,
                'Yii must not consume the exception, or the host reports success.',
            );
        }
    }

    public function testThrowInvalidArgumentExceptionWhenWorkerModeRequestCannotBeCreated(): void
    {
        $app = $this->application();

        $this->runtime(Mode::Worker)->queue(
            'POST',
            '/',
            files: ['file' => ['name' => 'a.txt', 'tmp_name' => 1, 'type' => '', 'size' => 1, 'error' => 0]],
        );

        Expect::exception(InvalidArgumentException::class);

        new Rapira($app)->run();
    }

    public function testThrowInvalidConfigExceptionForDispatcherOfAnotherPlugin(): void
    {
        $this->runtime(Mode::Dispatcher)->dispatcher = new GrpcDispatcher();

        Expect::exception(InvalidConfigException::class)
            ->withMessage("Only the 'http' dispatcher is supported; 'grpc' given.");

        new Rapira($this->application())->run();
    }

    public function testWorkerModeFlushesNothingWithoutARequest(): void
    {
        $target = new RecordingTarget();

        $app = $this->application(['components' => ['log' => ['targets' => [$target]]]]);

        $this->runtime(Mode::Worker);

        new Rapira($app)->run();

        Assert::same(
            $target->finalFlushes,
            [],
            'A worker that stops before its first request has no log.',
        );
        Assert::same(
            $app->finalizations,
            [],
            'A host stop without a request must leave the bridge idle.',
        );
    }

    /**
     * @param int $exiting Number of the request that calls `exit()`; Rapira hands out no more after the fifth.
     */
    #[DataSet([1], 'the first request')]
    #[DataSet([2], 'a request between others')]
    #[DataSet([5], 'the last request')]
    public function testWorkerModeFlushesTheLogOfARequestThatExits(int $exiting): void
    {
        $target = new RecordingTarget();

        $app = $this->application(['components' => ['log' => ['targets' => [$target]]]]);

        $served = 0;

        $app->action = static function () use (&$served, $exiting): string {
            // Rapira gives each request its own output; the double does not.
            ob_clean();

            Yii::info('request ' . ++$served, 'probe');

            if ($served === $exiting) {
                Fiber::suspend();
            }

            return 'probe';
        };

        $runtime = new ExitingRuntime();

        // @phpstan-ignore staticMethod.internalClass (Installs a runtime double, as `rapira/testing` does.)
        Double::setRuntime($runtime);

        ob_start();

        try {
            new Rapira($app)->run();
        } finally {
            ob_end_clean();
        }

        Assert::same(
            $target->finalFlushes,
            array_map(static fn(int $request): array => ["request {$request}"], range(1, $exiting)),
            'The log of the request that ended must be flushed, and once.',
        );
        Assert::same(
            $app->finalizations,
            array_fill(0, $exiting - 1, true),
            'Only requests completed before exit() must reach finalization.',
        );
        Assert::same(
            $runtime->requests,
            $exiting,
            'The instance must not serve another request.',
        );
    }

    public function testWorkerModeFlushesTheLogOfEachRequestOnce(): void
    {
        $target = new RecordingTarget();

        $app = $this->application(['components' => ['log' => ['targets' => [$target]]]]);

        $app->action = static function (): string {
            Yii::info('served', 'probe');

            return 'probe';
        };

        $runtime = $this->runtime(Mode::Worker);

        for ($request = 0; $request < 100; ++$request) {
            $runtime->queue('GET', '/');
        }

        new Rapira($app)->run();

        Assert::same(
            $target->finalFlushes,
            array_fill(0, 100, ['served']),
            'A finalized request must not be flushed again.',
        );
    }

    public function testWorkerModeRecyclesWhenActionExits(): void
    {
        $runtime = new ExitingRuntime();

        // @phpstan-ignore staticMethod.internalClass (Installs a runtime double, as `rapira/testing` does.)
        Double::setRuntime($runtime);

        $app = $this->application();

        $app->action = static function () use ($runtime): string {
            if ($runtime->requests === 1) {
                Fiber::suspend();
            }

            return 'probe';
        };

        ob_start();

        try {
            $exitCode = new Rapira($app)->run();
        } finally {
            $output = ob_get_clean();
        }

        Assert::same(
            $output,
            'probe',
            'Only the finished request must write a response.',
        );
        Assert::same(
            $exitCode,
            ServerExitCode::OK->value,
            'Exit code must report success.',
        );
        Assert::same(
            $runtime->requests,
            2,
            'Loop must end with the request that never finished.',
        );
    }

    public function testWorkerModeRecyclesWhenApplicationIsClean(): void
    {
        $app = $this->application();

        // current memory usage is always '>= 90%' of '1' byte
        $app->setMemoryLimit(1);

        $runtime = $this->runtime(Mode::Worker)->queue('GET', '/')->queue('GET', '/');

        Assert::same(
            new Rapira($app)->run(),
            ServerExitCode::OK->value,
            'Exit code must report success.',
        );
        Assert::same(
            $runtime->servedRequests,
            1,
            'Next request must be left to a new application instance.',
        );
    }

    public function testWorkerModeServesRequestsUntilTheHostStops(): void
    {
        $app = $this->application();

        $app->action = static fn(ProbeApplication $app): string => $app->request->getPathInfo();

        $runtime = $this->runtime(Mode::Worker)->queue('GET', '/first')->queue('GET', '/second');

        Assert::same(
            new Rapira($app)->run(),
            ServerExitCode::OK->value,
            'Exit code must report success.',
        );
        Assert::same(
            $runtime->outputs,
            ['first', 'second'],
            'Each request must receive its own response.',
        );
        Assert::same(
            $app->finalizations,
            [true, true],
            'Each request must be finalized once.',
        );
        Assert::same(
            $runtime->finishedRequests,
            2,
            'Each response must be completed by the runner.',
        );
    }

    public function testWorkerModeSuppressesHeadBody(): void
    {
        $app = $this->application();

        $runtime = $this->runtime(Mode::Worker)->queue('HEAD', '/');

        new Rapira($app)->run();

        Assert::same(
            $runtime->outputs,
            [''],
            'Body must be omitted.',
        );
        Assert::same(
            $app->finalizations,
            [true],
            'A HEAD response must complete the send lifecycle.',
        );
    }

    /**
     * Returns the active exception handler without changing it.
     */
    private static function exceptionHandler(): mixed
    {
        $handler = set_exception_handler(null);

        restore_exception_handler();

        return $handler;
    }

    /**
     * Creates an application whose first request answers with a body that throws while it is read.
     *
     * @param int $size Size declared by the body.
     * @param string $content Content of the first read; empty to fail in that read.
     */
    private function failingApplication(int $size, string $content): ProbeApplication
    {
        $streamFactory = new ResourceStreamFactory(new FailingStream($content));

        $app = $this->application(
            [
                'container' => [
                    'definitions' => [
                        StreamFactoryInterface::class => static fn(): StreamFactoryInterface => $streamFactory,
                    ],
                ],
            ],
        );

        $app->action = static function (ProbeApplication $app) use ($size): Response {
            $app->action = null;

            $app->response->stream = [fopen('php://temp', 'rb'), 0, $size - 1];

            return $app->response;
        };

        return $app;
    }
}
