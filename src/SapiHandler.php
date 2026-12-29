<?php

declare(strict_types=1);

namespace yii2\extensions\rapira;

use Psr\Http\Message\{StreamFactoryInterface, UploadedFileFactoryInterface};
use Throwable;
use Yii;
use yii\web\IdentityInterface;
use yii2\extensions\psrbridge\creator\ServerRequest;
use yii2\extensions\psrbridge\emitter\SapiEmitter;
use yii2\extensions\psrbridge\http\Application;

use function rapira_finish_request;

/**
 * Serves the requests exposed through PHP SAPI in classic and worker modes.
 */
final class SapiHandler
{
    /**
     * Whether the last request reached finalization. A worker can stop before its first request.
     */
    public private(set) bool $finalized = true;

    /**
     * Emitter that writes the response through PHP SAPI.
     */
    private readonly SapiEmitter $emitter;

    /**
     * Factory for the body stream of each request.
     */
    private readonly StreamFactoryInterface $streamFactory;

    /**
     * Factory for the uploaded files of each request.
     */
    private readonly UploadedFileFactoryInterface $uploadedFileFactory;

    /**
     * Creates a new instance of the {@see SapiHandler} class.
     *
     * Reads the emitter and the PSR-17 factories from `Yii::$container` once, for every request it serves.
     *
     * @param Application $app PSR bridge application instance.
     *
     * @phpstan-param Application<IdentityInterface> $app
     */
    public function __construct(private readonly Application $app)
    {
        $this->emitter = Yii::$container->get(SapiEmitter::class);
        $this->streamFactory = Yii::$container->get(StreamFactoryInterface::class);
        $this->uploadedFileFactory = Yii::$container->get(UploadedFileFactoryInterface::class);
    }

    /**
     * Emits the current response before finalizing the bridge lifecycle.
     *
     * @throws Throwable when request handling, emission or finalization fails.
     *
     * @return true Once emission and finalization complete.
     */
    public function handle(): true
    {
        $this->finalized = false;
        $emitted = false;

        try {
            try {
                $request = ServerRequest::fromGlobals($this->streamFactory, $this->uploadedFileFactory);

                $response = $this->app->handle($request);

                $this->emitter->emit($response, $request->getMethod() !== 'HEAD');

                // Finish here so classic mode sends the last chunk even if an after-send handler fails.
                rapira_finish_request();

                $emitted = true;
            } finally {
                $this->finalized = true;

                $this->app->finalize($emitted);
            }
        } catch (Throwable $e) {
            // Yii would consume the exception and Rapira would report the failed response as complete.
            if ($this->app->has('errorHandler')) {
                $this->app->getErrorHandler()->unregister();
            }

            throw $e;
        }

        return $emitted;
    }
}
