<?php

declare(strict_types=1);

namespace yii2\extensions\rapira\tests\support\stub;

use LogicException;
use Rapira\{Dispatcher, DispatcherInfo, Work};

/**
 * Identifies itself as the dispatcher of the `grpc` plugin and hands out no work.
 */
final class GrpcDispatcher implements Dispatcher
{
    public function getInfo(): DispatcherInfo
    {
        throw new LogicException('Counters must not be read.');
    }

    public function name(): string
    {
        return 'grpc';
    }

    public function receive(int $timeout = -1): Work
    {
        throw new LogicException('Work must not be received.');
    }

    public function tryReceive(): Work|null
    {
        throw new LogicException('Work must not be received.');
    }
}
