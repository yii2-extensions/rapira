<?php

declare(strict_types=1);

namespace yii2\extensions\rapira\tests\support\stub;

use HttpSoft\Message\StreamTrait;
use LogicException;
use Psr\Http\Message\StreamInterface;

use function array_shift;

/**
 * Yields one chunk per read from a source whose size is unknown, or reported as `0` like that of a pipe.
 */
final class ChunkedStream implements StreamInterface
{
    use StreamTrait;

    /**
     * @param list<string> $chunks Content of each read, in order.
     * @param int|null $size Size to report, whatever the content is.
     * @param bool $seekable Whether the source can be positioned.
     */
    public function __construct(private array $chunks, int|null $size = null, bool $seekable = false)
    {
        $this->init('php://temp', 'r');

        $this->size = $size;
        $this->seekable = $seekable;
    }

    public function eof(): bool
    {
        return $this->chunks === [];
    }

    public function getSize(): int|null
    {
        return $this->size;
    }

    public function read(int $length): string
    {
        return array_shift($this->chunks) ?? throw new LogicException('Stream must not be read past its end.');
    }
}
