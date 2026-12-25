<?php

declare(strict_types=1);

namespace yii2\extensions\rapira\tests\support\stub;

use HttpSoft\Message\StreamFactory;
use LogicException;
use Psr\Http\Message\{StreamFactoryInterface, StreamInterface};

/**
 * Creates real streams from strings and answers with a prepared stream when the body comes from a resource.
 */
final class ResourceStreamFactory implements StreamFactoryInterface
{
    /**
     * @param StreamInterface $stream Stream returned for every resource.
     */
    public function __construct(private readonly StreamInterface $stream) {}

    public function createStream(string $content = ''): StreamInterface
    {
        return new StreamFactory()->createStream($content);
    }

    public function createStreamFromFile(string $filename, string $mode = 'r'): StreamInterface
    {
        throw new LogicException('Stream must not be created from a file.');
    }

    public function createStreamFromResource($resource): StreamInterface
    {
        return $this->stream;
    }
}
