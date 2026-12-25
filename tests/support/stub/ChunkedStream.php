<?php

declare(strict_types=1);

namespace yii2\extensions\rapira\tests\support\stub;

use HttpSoft\Message\StreamTrait;
use LogicException;
use Psr\Http\Message\StreamInterface;

use function array_shift;

/**
 * Yields one chunk per read from a source that cannot be positioned and does not know its size.
 */
final class ChunkedStream implements StreamInterface
{
    use StreamTrait;

    /**
     * @param list<string> $chunks Content of each read, in order.
     */
    public function __construct(private array $chunks)
    {
        $this->init('php://temp', 'r');
    }

    public function eof(): bool
    {
        return $this->chunks === [];
    }

    public function getSize(): int|null
    {
        return null;
    }

    public function isSeekable(): bool
    {
        return false;
    }

    public function read(int $length): string
    {
        return array_shift($this->chunks) ?? throw new LogicException('Stream must not be read past its end.');
    }
}
