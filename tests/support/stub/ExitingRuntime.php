<?php

declare(strict_types=1);

namespace yii2\extensions\rapira\tests\support\stub;

use Fiber;
use Rapira\Internal\Runtime;
use Rapira\Mode;

/**
 * Leaves a request unfinished when its handler suspends, as `exit()` in an action does in worker mode.
 *
 * Rapira ends only that request and keeps the loop running. PHP unwinds `exit()` without running `finally`, which a test
 * cannot do without ending its own process, so a suspended {@see Fiber} stands for it.
 */
final class ExitingRuntime extends Runtime // @phpstan-ignore class.extendsInternalClass (Extension point for doubles.)
{
    /**
     * Handler calls, kept so a suspended one is not unwound while the loop runs.
     *
     * @var list<Fiber<mixed, mixed, mixed, mixed>>
     */
    public array $fibers = [];

    /**
     * Number of requests handed out.
     */
    public int $requests = 0;

    public function handleRequest(callable $handler): bool
    {
        $fiber = new Fiber($handler);

        $this->fibers[] = $fiber;

        $fiber->start();

        return ++$this->requests < 5;
    }

    public function mode(): Mode
    {
        return Mode::Worker;
    }
}
