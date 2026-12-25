<?php

declare(strict_types=1);

namespace yii2\extensions\rapira\tests\support\stub;

use HttpSoft\Message\StreamTrait;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * Yields its content in the first read and throws in the next one, or in the first one when it has no content.
 */
final class FailingStream implements StreamInterface
{
    use StreamTrait;

    /**
     * Message of the exception thrown by the failing read.
     */
    public const string MESSAGE = 'Body stream read failed.';

    public function __construct(private string $content = '')
    {
        $this->init('php://temp', 'r');
    }

    public function eof(): bool
    {
        return false;
    }

    public function getContents(): string
    {
        return $this->read(1);
    }

    public function getSize(): int|null
    {
        return null;
    }

    public function read(int $length): string
    {
        if ($this->content === '') {
            throw new RuntimeException(self::MESSAGE);
        }

        $content = $this->content;

        $this->content = '';

        return $content;
    }
}
