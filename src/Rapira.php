<?php

declare(strict_types=1);

namespace yii2\extensions\rapira;

use Closure;
use Psr\Http\Message\{
    ResponseInterface,
    ServerRequestFactoryInterface,
    StreamFactoryInterface,
    UploadedFileFactoryInterface,
};
use Rapira\Exception\{ClosedException, WorkDiscardedException};
use Rapira\Http\{Exchange, HttpDispatcher};
use Rapira\{LogLevel, Mode};
use Rapira\Sdk\Http\DispatcherRequestFactory;
use Throwable;
use Yii;
use yii\base\InvalidConfigException;
use yii\web\IdentityInterface;
use yii2\extensions\psrbridge\creator\ServerRequest;
use yii2\extensions\psrbridge\emitter\SapiEmitter;
use yii2\extensions\psrbridge\exception\HeadersAlreadySentException;
use yii2\extensions\psrbridge\http\{Application, ServerExitCode};

use function ob_get_contents;
use function ob_get_level;
use function ob_start;
use function preg_match;
use function Rapira\{get_dispatcher, get_mode, handle_request, log};
use function rapira_finish_request;
use function sprintf;
use function strtolower;

/**
 * Runs a Yii PSR bridge application under the Rapira application server.
 *
 * Detects the mode of the HTTP pool, so one entry script serves `worker`, `dispatcher`, and `classic`. In every mode the
 * response is complete before the bridge lifecycle is finalized, which happens once per request, and a failed emission
 * reaches the client as an error or a cut connection, never as a complete response.
 *
 * Outside `classic` mode, fatal errors such as an exhausted memory limit reach the Rapira log only, because Yii cannot
 * read them after Rapira ends the request.
 */
final class Rapira
{
    /**
     * Whether the last SAPI request reached finalization, which `exit()` skips; `true` before the first one.
     */
    private bool $finalized = true;

    /**
     * Creates a new instance of the {@see Rapira} class.
     *
     * @param Application $app PSR bridge application instance.
     *
     * @phpstan-param Application<IdentityInterface> $app
     */
    public function __construct(private readonly Application $app) {}

    /**
     * Serves requests until Rapira hands out no more of them or the application instance has to be replaced.
     *
     * Serves a single request in `classic` mode. In the other modes it also returns when {@see Application::clean()}
     * asks for a recycle or a request leaves state that a later one cannot trust. Rapira then runs the entry script
     * again while the requests of that worker wait. Rapira limits the requests per instance with `max_requests`.
     *
     * @throws HeadersAlreadySentException when output started before the dispatcher loop.
     * @throws InvalidConfigException when the pool provides a dispatcher other than `http`.
     * @throws Throwable when finalization fails in `dispatcher` mode, or when the request fails in `classic` mode.
     *
     * @return int Exit code indicating successful execution ({@see ServerExitCode::OK}).
     */
    public function run(): int
    {
        // prevent worker script termination when a client connection is interrupted
        ignore_user_abort(true);

        new Runtime($this->app)->register();

        match (get_mode()) {
            Mode::Classic => $this->createSapiHandler()(),
            Mode::Dispatcher => $this->runDispatcher(),
            Mode::Worker => $this->runWorker(),
        };

        return ServerExitCode::OK->value;
    }

    /**
     * Creates the handler that serves the request held in the PHP superglobals through PHP SAPI.
     *
     * @return Closure Handler that returns `true` once the response is emitted and the request is finalized.
     *
     * @phpstan-return Closure(): bool
     */
    private function createSapiHandler(): Closure
    {
        $emitter = Yii::$container->get(SapiEmitter::class);
        $streamFactory = Yii::$container->get(StreamFactoryInterface::class);
        $uploadedFileFactory = Yii::$container->get(UploadedFileFactoryInterface::class);

        return function () use ($emitter, $streamFactory, $uploadedFileFactory): bool {
            $this->finalized = false;

            $emitted = false;

            try {
                try {
                    $request = ServerRequest::fromGlobals($streamFactory, $uploadedFileFactory);

                    $response = $this->app->handle($request);

                    $emitter->emit($response, $request->getMethod() !== 'HEAD');

                    // in `classic` mode Rapira can drop the end of a streamed response that it completes after the
                    // script; completing it here also keeps a finalization failure from cutting it.
                    rapira_finish_request();

                    $emitted = true;
                } finally {
                    $this->finalized = true;

                    $this->app->finalize($emitted);
                }
            } catch (Throwable $e) {
                // the handler Yii registered would consume the exception, and Rapira then ends the failed response as
                // a complete one.
                if ($this->app->has('errorHandler')) {
                    $this->app->getErrorHandler()->unregister();
                }

                throw $e;
            }

            return $emitted;
        };
    }

    /**
     * Closes the output buffers opened since a level and logs their content, which is not part of the response.
     *
     * Stops at a buffer opened without `PHP_OUTPUT_HANDLER_REMOVABLE`, which PHP keeps until the script ends.
     *
     * @param int $level Nesting level to return to.
     *
     * @return bool Whether every buffer was closed.
     */
    private function discardOutput(int $level): bool
    {
        $output = '';
        $closed = true;

        while ($closed && ob_get_level() > $level) {
            $output = ob_get_contents() . $output;

            // PHP reports a refusal with a notice too, which Yii would turn into an exception.
            $closed = @ob_end_clean();
        }

        if ($output !== '') {
            log(
                'Discarded output written outside the response.',
                LogLevel::Warning,
                ['output' => $output],
            );
        }

        return $closed;
    }

    /**
     * Handles one request and writes its response into the exchange.
     *
     * A failure leaves the exchange unanswered, or cut when the head was already written. Rapira fails the request in
     * both cases when the exchange is released.
     *
     * @param Exchange $exchange Exchange to answer.
     * @param DispatcherRequestFactory $requestFactory Factory for the PSR-7 request.
     *
     * @throws Throwable when finalization fails.
     */
    private function respond(Exchange $exchange, DispatcherRequestFactory $requestFactory): void
    {
        $emitted = false;

        try {
            $request = $requestFactory->create($exchange);

            $response = $this->withNativeHeaders($this->app->handle($request));

            new ExchangeEmitter($exchange)->emit($response, $request->getMethod() !== 'HEAD');

            $emitted = true;
        } catch (WorkDiscardedException) {
            // the client left or the server is stopping, so nobody receives the response.
        } catch (Throwable $e) {
            log('Request failed.', LogLevel::Error, ['exception' => $e]);
        }

        $this->app->finalize($emitted);
    }

    /**
     * Serves the exchanges of the HTTP dispatcher one at a time.
     *
     * @throws HeadersAlreadySentException when output started before the loop.
     * @throws InvalidConfigException when the pool provides a dispatcher other than `http`.
     * @throws Throwable when finalization fails.
     */
    private function runDispatcher(): void
    {
        $dispatcher = get_dispatcher();

        if (!$dispatcher instanceof HttpDispatcher) {
            throw new InvalidConfigException(
                sprintf("Only the 'http' dispatcher is supported; '%s' given.", $dispatcher->name()),
            );
        }

        // Rapira never resets the SAPI in this mode, so headers marked as sent would break sessions in every request.
        if (headers_sent($file, $line)) {
            throw new HeadersAlreadySentException(
                sprintf("Output started at '%s:%d', before the first request.", $file, $line),
            );
        }

        $requestFactory = new DispatcherRequestFactory(
            Yii::$container->get(ServerRequestFactoryInterface::class),
            Yii::$container->get(UploadedFileFactoryInterface::class),
            Yii::$container->get(StreamFactoryInterface::class),
        );

        do {
            try {
                $exchange = $dispatcher->receive();
            } catch (ClosedException) {
                return;
            }

            $isolated = $this->serve($exchange, $requestFactory);

            // Rapira fails an unanswered request when its exchange is released, so release it before waiting again.
            unset($exchange);

            if (headers_sent($file, $line)) {
                log(
                    'Recycling the application: output bypassed the request buffer.',
                    LogLevel::Warning,
                    ['file' => $file, 'line' => $line],
                );

                return;
            }

            if ($isolated === false) {
                log('Recycling the application: an output buffer cannot be removed.', LogLevel::Warning);

                return;
            }
        } while ($this->app->clean() === false);
    }

    /**
     * Serves the requests that Rapira exposes through the PHP superglobals.
     */
    private function runWorker(): void
    {
        $handler = $this->createSapiHandler();

        do {
            $served = handle_request($handler);

            // Rapira keeps the loop running after `exit()`, which leaves the application in the middle of a request.
            if ($this->finalized === false) {
                // it also drops the shutdown functions after each request, while the logger registers its own only once.
                $this->app->getLog()->getLogger()->flush(true);

                return;
            }
        } while ($served && $this->app->clean() === false);
    }

    /**
     * Isolates the SAPI output and headers of one exchange while it is answered.
     *
     * @param Exchange $exchange Exchange to answer; skipped when Rapira already closed it.
     * @param DispatcherRequestFactory $requestFactory Factory for the PSR-7 request.
     *
     * @throws Throwable when finalization fails.
     *
     * @return bool Whether the output buffers are back at their previous level, so the next exchange can be isolated.
     */
    private function serve(Exchange $exchange, DispatcherRequestFactory $requestFactory): bool
    {
        if ($exchange->isCancelled()) {
            return true;
        }

        $level = ob_get_level();

        ob_start();
        header_remove();

        try {
            $this->respond($exchange, $requestFactory);
        } finally {
            $isolated = $this->discardOutput($level);
        }

        return $isolated;
    }

    /**
     * Adds the headers set with `header()`, `setcookie()`, or the session cache limiter while the request was handled.
     *
     * Behaves as PHP SAPI does when the response is emitted over them: a header of the response replaces the native one,
     * and native cookies are kept before those of the response, which prevail when the names are equal.
     *
     * @param ResponseInterface $response Response returned by the application.
     *
     * @return ResponseInterface Response with the native headers.
     */
    private function withNativeHeaders(ResponseInterface $response): ResponseInterface
    {
        $native = [];

        foreach (headers_list() as $header) {
            if (preg_match('/^([^:]+):\s*(.*)/', $header, $matches) === 1) {
                $native[strtolower($matches[1])][] = $matches[2];
            }
        }

        foreach ($native as $name => $values) {
            if ($name === 'set-cookie' || $response->hasHeader($name) === false) {
                $response = $response->withHeader($name, [...$values, ...$response->getHeader($name)]);
            }
        }

        return $response;
    }
}
