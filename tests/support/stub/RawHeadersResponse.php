<?php

declare(strict_types=1);

namespace yii2\extensions\rapira\tests\support\stub;

use HttpSoft\Message\ResponseTrait;
use Psr\Http\Message\{ResponseInterface, StreamInterface};

/**
 * Reports its headers exactly as given, while the HttpSoft response reindexes their values as lists.
 */
final class RawHeadersResponse implements ResponseInterface
{
    use ResponseTrait;

    /**
     * @param array<string, array<int, string>> $rawHeaders Header values indexed by name.
     * @param StreamInterface $body Response body.
     */
    public function __construct(private readonly array $rawHeaders, StreamInterface $body)
    {
        $this->init(body: $body);
    }

    /**
     * @return array<string, array<int, string>> Header values with their original keys.
     */
    public function getHeaders(): array
    {
        return $this->rawHeaders;
    }
}
