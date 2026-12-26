<?php

declare(strict_types=1);

namespace yii2\extensions\rapira\tests\support\stub;

use LogicException;
use Rapira\{Dispatcher, DispatcherInfo, Work};

/**
 * Reports a fixed queue length, which the dispatcher of `rapira/testing` does not support, and hands out no work.
 */
final class CountingDispatcher implements Dispatcher
{
    /**
     * @param int<0, max> $pending Units not handed to any worker.
     */
    public function __construct(private readonly int $pending) {}

    public function getInfo(): DispatcherInfo
    {
        return new class ($this->pending) implements DispatcherInfo {
            /**
             * @param int<0, max> $pending
             */
            public function __construct(private readonly int $pending) {}

            public function activeCount(): int
            {
                return 1;
            }

            public function pendingCount(): int
            {
                return $this->pending;
            }
        };
    }

    public function name(): string
    {
        return 'http';
    }

    public function receive(int $timeout = -1): Work
    {
        throw new LogicException(
            'Work must not be received.',
        );
    }

    public function tryReceive(): Work|null
    {
        throw new LogicException(
            'Work must not be received.',
        );
    }
}
