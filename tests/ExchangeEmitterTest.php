<?php

declare(strict_types=1);

namespace yii2\extensions\rapira\tests;

use HttpSoft\Message\{Response, StreamFactory};
use Rapira\Exception\WorkDiscardedException;
use Rapira\Sdk\Testing\Double\Http\FakeExchange;
use RuntimeException;
use Testo\Assert;
use Testo\Data\DataSet;
use Testo\Expect;
use Testo\Filter\Group;
use Testo\Test;
use yii\base\InvalidArgumentException;
use yii2\extensions\psrbridge\adapter\RangeStream;
use yii2\extensions\rapira\ExchangeEmitter;
use yii2\extensions\rapira\tests\support\stub\{ChunkedStream, FailingStream, RawHeadersResponse};

use function count;
use function fopen;
use function is_resource;
use function str_repeat;

/**
 * Unit tests for the {@see ExchangeEmitter} response writer of `dispatcher` mode.
 */
#[Test]
#[Group('rapira')]
final class ExchangeEmitterTest
{
    public function testEmitDeclaresBodySizeWithoutBodyForHead(): void
    {
        $exchange = new FakeExchange();
        $response = $this->response('hello', ['Content-Length' => '999']);

        new ExchangeEmitter($exchange)->emit($response, false);

        Assert::same(
            $exchange->headers,
            ['content-length' => ['5']],
            'Length must be the size of the omitted body.',
        );
        Assert::same(
            $exchange->chunks,
            [''],
            'Body must not be written.',
        );
        Assert::true(
            $exchange->isFinalized(),
            'Exchange must be finalized.',
        );
    }

    public function testEmitDoesNotDeclareEmptySizeForHead(): void
    {
        $exchange = new FakeExchange();

        new ExchangeEmitter($exchange)->emit($this->response(''), false);

        Assert::same(
            $exchange->headers,
            [],
            "A size of '0' may come from a stream that cannot report it.",
        );
    }

    public function testEmitDoesNotForwardDeclaredContentLength(): void
    {
        $exchange = new FakeExchange();
        $response = $this->response('hello', ['CONTENT-LENGTH' => '999', 'Content-Type' => 'text/plain']);

        new ExchangeEmitter($exchange)->emit($response);

        Assert::same(
            $exchange->headers,
            ['Content-Type' => ['text/plain']],
            'Host must compute the length of a single write.',
        );
    }

    public function testEmitDoesNotReadBodyForHead(): void
    {
        $exchange = new FakeExchange();

        new ExchangeEmitter($exchange)->emit(new Response()->withBody(new FailingStream()), false);

        Assert::same(
            $exchange->status,
            200,
            'Head must be written.',
        );
        Assert::same(
            $exchange->chunks,
            [''],
            'Exchange must end without a body.',
        );
    }

    public function testEmitFinalizesExchangeForEmptyBody(): void
    {
        $exchange = new FakeExchange();

        new ExchangeEmitter($exchange)->emit(new Response(204));

        Assert::same(
            $exchange->status,
            204,
            'Status must be forwarded.',
        );
        Assert::same(
            $exchange->chunks,
            [''],
            'An empty write must end the response.',
        );
        Assert::true(
            $exchange->isFinalized(),
            'Exchange must be finalized.',
        );
    }

    public function testEmitForwardsHeaderValuesAsLists(): void
    {
        $exchange = new FakeExchange();
        $response = new RawHeadersResponse(
            ['Vary' => [1 => 'Accept', 3 => 'Cookie']],
            new StreamFactory()->createStream('hello'),
        );

        new ExchangeEmitter($exchange)->emit($response);

        Assert::same(
            $exchange->headers,
            ['Vary' => ['Accept', 'Cookie']],
            'PSR-7 allows any keys, but the host expects a list.',
        );
    }

    public function testEmitLeavesExchangeUnansweredWhenBodyFailsAtTheFirstByte(): void
    {
        $exchange = new FakeExchange();

        try {
            new ExchangeEmitter($exchange)->emit(new Response()->withBody(new FailingStream()));

            Assert::fail('Read failure must propagate.');
        } catch (RuntimeException $e) {
            Assert::same(
                $e->getMessage(),
                FailingStream::MESSAGE,
                'Original exception must propagate.',
            );
        }

        Assert::null(
            $exchange->status,
            'Head must not be written, so the host can still answer with an error.',
        );
    }

    public function testEmitLeavesExchangeUnfinalizedWhenBodyFailsMidway(): void
    {
        $exchange = new FakeExchange();

        try {
            new ExchangeEmitter($exchange)->emit(new Response()->withBody(new FailingStream('partial')));

            Assert::fail('Read failure must propagate.');
        } catch (RuntimeException $e) {
            Assert::same(
                $e->getMessage(),
                FailingStream::MESSAGE,
                'Original exception must propagate.',
            );
        }

        Assert::same(
            $exchange->chunks,
            ['partial'],
            'Bytes read before the failure must be written.',
        );
        Assert::false(
            $exchange->isFinalized(),
            'A partial response must stay open, so the host cuts it.',
        );
    }

    public function testEmitRewindsSeekableBody(): void
    {
        $exchange = new FakeExchange();
        $response = $this->response('hello');

        $response->getBody()->read(3);

        new ExchangeEmitter($exchange)->emit($response);

        Assert::same(
            $exchange->getBody(),
            'hello',
            'Body must start at its first byte.',
        );
    }

    #[DataSet([5], 'exact size')]
    #[DataSet([6], 'larger buffer')]
    public function testEmitSendsBodyThatFitsTheBufferInOneWrite(int $bufferSize): void
    {
        $exchange = new FakeExchange();
        $response = $this->response('hello', ['Content-Type' => 'text/plain', 'X-Id' => ['1', '2']])->withStatus(201);

        new ExchangeEmitter($exchange, $bufferSize)->emit($response);

        Assert::same(
            $exchange->status,
            201,
            'Status must be forwarded.',
        );
        Assert::same(
            $exchange->headers,
            ['Content-Type' => ['text/plain'], 'X-Id' => ['1', '2']],
            'Every header value must be forwarded without a declared length.',
        );
        Assert::same(
            $exchange->chunks,
            ['hello'],
            'Body must be written at once.',
        );
        Assert::true(
            $exchange->isFinalized(),
            'Exchange must be finalized.',
        );
    }

    public function testEmitSendsRequestedRangeOnly(): void
    {
        $exchange = new FakeExchange();
        $body = new StreamFactory()->createStream('0123456789');

        $body->seek(3);

        new ExchangeEmitter($exchange, 4)->emit(new Response(206)->withBody(new RangeStream($body, 3, 8)));

        Assert::same(
            $exchange->chunks,
            ['3456', '78'],
            'Only the bytes of the range must be written.',
        );
        Assert::same(
            $exchange->headers,
            ['content-length' => ['6']],
            'Length must be the size of the range.',
        );
    }

    public function testEmitSendsUnreadableBodyAsEmpty(): void
    {
        $resource = fopen('php://stdout', 'wb');

        Assert::true(is_resource($resource), 'Test setup must open a write-only stream.');

        $exchange = new FakeExchange();

        new ExchangeEmitter($exchange)->emit(
            new Response()->withBody(new StreamFactory()->createStreamFromResource($resource)),
        );

        Assert::same(
            $exchange->chunks,
            [''],
            'An unreadable body must end the response without bytes.',
        );
    }

    #[DataSet([null, false], 'no size')]
    #[DataSet([0, false], 'pipe')]
    #[DataSet([0, true], 'virtual file')]
    public function testEmitStreamsBodyOfUnknownSizeWithoutLength(int|null $size, bool $seekable): void
    {
        $exchange = new FakeExchange();
        $body = new ChunkedStream(['strea', 'med'], $size, $seekable);

        new ExchangeEmitter($exchange, 5)->emit(new Response()->withBody($body));

        Assert::same(
            $exchange->chunks,
            ['strea', 'med'],
            'Each read must be written as one chunk.',
        );
        Assert::same(
            $exchange->headers,
            [],
            'An unknown length must not be declared.',
        );
        Assert::true(
            $exchange->isFinalized(),
            'The last chunk must finalize the exchange.',
        );
    }

    public function testEmitStreamsLargeBodyInChunksWithItsLength(): void
    {
        $exchange = new FakeExchange();
        $response = $this->response(str_repeat('a', 10), ['Content-Length' => '999']);

        new ExchangeEmitter($exchange, 4)->emit($response);

        Assert::same(
            $exchange->headers,
            ['content-length' => ['10']],
            'Length must be the size reported by the body.',
        );
        Assert::same(
            $exchange->chunks,
            ['aaaa', 'aaaa', 'aa'],
            'Chunks must not exceed the buffer size.',
        );
        Assert::true(
            $exchange->isFinalized(),
            'The last chunk must finalize the exchange.',
        );
    }

    public function testEmitStreamsWithTheSmallestBuffer(): void
    {
        $exchange = new FakeExchange();

        new ExchangeEmitter($exchange, 1)->emit($this->response('ab'));

        Assert::same(
            $exchange->chunks,
            ['a', 'b', ''],
            "A buffer of '1' byte must be accepted.",
        );
    }

    #[DataSet([ExchangeEmitter::DEFAULT_BUFFER_SIZE, 1], 'at the limit')]
    #[DataSet([ExchangeEmitter::DEFAULT_BUFFER_SIZE + 1, 2], 'over the limit')]
    public function testEmitUsesDefaultBufferOfEightMebibytes(int $size, int $writes): void
    {
        $exchange = new FakeExchange();

        new ExchangeEmitter($exchange)->emit($this->response(str_repeat('a', $size)));

        Assert::same(
            count($exchange->chunks),
            $writes,
            'The buffer size must decide between one write and streaming.',
        );
        Assert::same(
            ExchangeEmitter::DEFAULT_BUFFER_SIZE,
            8 * 1024 * 1024,
            'Default must be 8 MiB.',
        );
    }

    public function testThrowInvalidArgumentExceptionForNonPositiveBufferSize(): void
    {
        Expect::exception(InvalidArgumentException::class)
            ->withMessage(
                "Buffer size for 'yii2\\extensions\\rapira\\ExchangeEmitter' must be greater than '0'; '0' given.",
            );

        new ExchangeEmitter(new FakeExchange(), 0);
    }

    public function testThrowWorkDiscardedExceptionWhenHostClosedTheExchange(): void
    {
        $exchange = new FakeExchange();

        $exchange->discard();

        Expect::exception(WorkDiscardedException::class);

        new ExchangeEmitter($exchange)->emit($this->response('hello'));
    }

    /**
     * Creates a response with a body held in a stream.
     *
     * @param string $body Body content.
     * @param array<string, string|list<string>> $headers Response headers.
     */
    private function response(string $body, array $headers = []): Response
    {
        return new Response(200, $headers)->withBody(new StreamFactory()->createStream($body));
    }
}
