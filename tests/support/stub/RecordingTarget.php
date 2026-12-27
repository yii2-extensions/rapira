<?php

declare(strict_types=1);

namespace yii2\extensions\rapira\tests\support\stub;

use yii\log\Target;

/**
 * Records the messages of the `probe` category that each final flush of the logger completes.
 */
final class RecordingTarget extends Target
{
    /**
     * Messages of each final flush, in flush order.
     *
     * @var list<list<mixed>>
     */
    public array $finalFlushes = [];

    /**
     * Messages received since the last final flush.
     *
     * @var list<mixed>
     */
    private array $received = [];

    public function collect($messages, $final): void
    {
        foreach ($messages as $message) {
            if ($message[2] === 'probe') {
                $this->received[] = $message[0];
            }
        }

        if ($final) {
            $this->finalFlushes[] = $this->received;

            $this->received = [];
        }
    }

    public function export(): void {}
}
