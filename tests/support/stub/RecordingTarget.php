<?php

declare(strict_types=1);

namespace yii2\extensions\rapira\tests\support\stub;

use yii\log\Target;

use function is_array;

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

    /**
     * Keeps the text of each `probe` message and closes the list on a final flush.
     *
     * @param array<array-key, mixed> $messages Messages of the logger; Yii 2.0 does not type their shape.
     * @param bool $final Whether the logger is flushing for the last time in this request.
     */
    public function collect($messages, $final): void
    {
        foreach ($messages as $message) {
            if (is_array($message) && ($message[2] ?? null) === 'probe') {
                $this->received[] = $message[0] ?? null;
            }
        }

        if ($final) {
            $this->finalFlushes[] = $this->received;

            $this->received = [];
        }
    }

    public function export(): void {}
}
