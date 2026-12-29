<?php

declare(strict_types=1);

namespace yii2\extensions\rapira;

use Psr\Http\Message\{ResponseInterface, StreamInterface};
use Rapira\Http\Exchange;
use yii\base\InvalidArgumentException;

use function array_values;
use function sprintf;
use function strtolower;

/**
 * Emits a PSR-7 response through the Rapira {@see Exchange} of a dispatcher-mode request.
 *
 * Counterpart of {@see \yii2\extensions\psrbridge\emitter\SapiEmitter}, which emits through PHP SAPI in the other modes.
 * One emitter serves one exchange, and a complete response finalizes that exchange.
 */
final readonly class ExchangeEmitter
{
    /**
     * Default maximum number of bytes per body write: 8 MiB.
     */
    public const int DEFAULT_BUFFER_SIZE = 8_388_608;

    /**
     * Creates a new instance of the {@see ExchangeEmitter} class.
     *
     * @param Exchange $exchange Exchange that receives the response.
     * @param int $bufferSize Maximum bytes per body write. A body that reports a size no larger than this, other than
     * `0`, is sent in a single write.
     *
     * @throws InvalidArgumentException when the buffer size is less than 1.
     */
    public function __construct(
        private Exchange $exchange,
        private int $bufferSize = self::DEFAULT_BUFFER_SIZE,
    ) {
        if ($bufferSize < 1) {
            throw new InvalidArgumentException(
                sprintf("Buffer size for '%s' must be greater than '0'; '%d' given.", self::class, $bufferSize),
            );
        }
    }

    /**
     * Writes status, headers, and optionally the body, then finalizes the exchange.
     *
     * Ignores the `Content-Length` header of the response, because the host rejects a body that exceeds it, and
     * declares the size reported by the body stream instead. The host computes the length of a body sent in a single
     * write. The first bytes are read before the head is written, so a body that fails at the start leaves the exchange
     * unanswered.
     *
     * @param ResponseInterface $response Response to emit.
     * @param bool $body Whether to emit the body; pass `false` for HEAD, which declares the body size without reading
     * the body.
     *
     * @throws \Rapira\Exception\WorkDiscardedException when the host closed the exchange first.
     * @throws \RuntimeException when reading or positioning the body stream fails.
     * @throws \ValueError when the status or a header is not representable on the wire.
     */
    public function emit(ResponseInterface $response, bool $body = true): void
    {
        /**
         * @var int<100, 599> $status
         */
        $status = $response->getStatusCode();
        $headers = $this->collectHeaders($response);
        $stream = $response->getBody();

        if ($stream->isReadable() === false) {
            $this->write($status, $headers, '');

            return;
        }

        $size = $stream->getSize();

        // '0' does not mean empty: pipes, sockets, and files such as '/proc/self/status' report it whatever they hold.
        if ($size === 0) {
            $size = null;
        }

        if ($size !== null && ($body === false || $size > $this->bufferSize)) {
            $headers['content-length'] = [(string) $size];
        }

        if ($body === false) {
            $this->write($status, $headers, '');

            return;
        }

        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        if ($size !== null && $size <= $this->bufferSize) {
            $this->write($status, $headers, $stream->getContents());

            return;
        }

        $this->stream($status, $headers, $stream);
    }

    /**
     * Returns the response headers without `Content-Length`.
     *
     * @param ResponseInterface $response Response to read.
     *
     * @return array<non-empty-string, list<string>> Header values indexed by name.
     */
    private function collectHeaders(ResponseInterface $response): array
    {
        $headers = [];

        /**
         * @var non-empty-string $name
         * @var string[] $values
         */
        foreach ($response->getHeaders() as $name => $values) {
            if (strtolower($name) !== 'content-length') {
                $headers[$name] = array_values($values);
            }
        }

        return $headers;
    }

    /**
     * Writes the head and the body in chunks, finalizing the exchange with the last one.
     *
     * @param int $status Response status code.
     * @param array $headers Header values indexed by name.
     * @param StreamInterface $stream Body stream positioned at its first byte.
     *
     * @phpstan-param int<100, 599> $status
     * @phpstan-param array<non-empty-string, list<string>> $headers
     */
    private function stream(int $status, array $headers, StreamInterface $stream): void
    {
        $chunk = $stream->read($this->bufferSize);

        $this->exchange->writeHead($status, $headers);

        while ($stream->eof() === false) {
            $this->exchange->writeBody($chunk, false);

            $chunk = $stream->read($this->bufferSize);
        }

        $this->exchange->writeBody($chunk);
    }

    /**
     * Writes the head and the complete body, finalizing the exchange.
     *
     * @param int $status Response status code.
     * @param array $headers Header values indexed by name.
     * @param string $content Complete body.
     *
     * @phpstan-param int<100, 599> $status
     * @phpstan-param array<non-empty-string, list<string>> $headers
     */
    private function write(int $status, array $headers, string $content): void
    {
        $this->exchange->writeHead($status, $headers);
        $this->exchange->writeBody($content);
    }
}
