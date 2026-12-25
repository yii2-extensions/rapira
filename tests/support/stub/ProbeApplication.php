<?php

declare(strict_types=1);

namespace yii2\extensions\rapira\tests\support\stub;

use Closure;
use yii\web\{IdentityInterface, Response};
use yii2\extensions\psrbridge\http\Application;

/**
 * Runs a test callback as the action through the real bridge lifecycle and records finalization attempts.
 *
 * @extends Application<IdentityInterface>
 */
final class ProbeApplication extends Application
{
    /**
     * Action of the next requests; the default answers with the `probe` body.
     *
     * @var (Closure(self): (Response|string))|null
     */
    public Closure|null $action = null;

    /**
     * Emission results passed to the bridge finalizer.
     *
     * @var list<bool>
     */
    public array $finalizations = [];

    public function finalize(bool $success = true): void
    {
        $this->finalizations[] = $success;

        parent::finalize($success);
    }

    public function handleRequest($request): Response
    {
        $result = $this->action === null ? 'probe' : ($this->action)($this);

        if ($result instanceof Response) {
            return $result;
        }

        $this->response->format = Response::FORMAT_RAW;
        $this->response->content = $result;

        return $this->response;
    }
}
