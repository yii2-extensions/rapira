<?php

declare(strict_types=1);

namespace yii2\extensions\rapira\tests;

use Rapira\Http\{FormField, Multipart, UploadedFile as HostUploadedFile};
use Rapira\Sdk\Testing\Double\Http\FakeExchange;
use Testo\Assert;
use Testo\Data\DataSet;
use Testo\Filter\Group;
use Testo\Test;
use Yii;
use yii\helpers\Url;
use yii\web\Cookie;
use yii2\extensions\psrbridge\http\{Request, UploadedFile};
use yii2\extensions\rapira\Rapira;
use yii2\extensions\rapira\tests\support\stub\ProbeApplication;
use yii2\extensions\rapira\tests\support\TestCase;

use function explode;
use function file_put_contents;
use function strlen;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

use const UPLOAD_ERR_OK;

/**
 * Unit tests for the request a Yii application reads when {@see Rapira} serves it in `dispatcher` mode.
 *
 * The exchange of the host replaces the PHP superglobals, so each case expects what PHP-FPM shows for the same request.
 */
#[Test]
#[Group('rapira')]
final class DispatcherRequestTest extends TestCase
{
    public function testClientAndHostComeFromTheConnection(): void
    {
        $actual = $this->read(
            FakeExchange::for('/probe'),
            static fn(Request $request): array => [$request->getUserIP(), $request->getHostInfo()],
        );

        Assert::same(
            $actual,
            ['10.0.0.7', 'http://localhost:8080'],
            'Client address and host must be those of the request.',
        );
    }

    /**
     * @param list<string> $header
     * @param array<string, string> $expected
     */
    #[DataSet([['theme=dark; theme=light'], ['theme' => 'dark']], 'duplicate name')]
    #[DataSet([['theme=dark', 'lang=en'], ['theme' => 'dark', 'lang' => 'en']], 'split field')]
    public function testCookiesAreParsedAsPhpDoes(array $header, array $expected): void
    {
        $actual = $this->read(
            FakeExchange::for('/probe', headers: ['cookie' => $header]),
            static fn(Request $request): array => $request->getPsr7Request()->getCookieParams(),
        );

        Assert::same(
            $actual,
            $expected,
            'First of duplicate names must win and split fields must be joined.',
        );
    }

    public function testCookieSetByTheApplicationIsReadBack(): void
    {
        $response = FakeExchange::for('/set');

        $this->read(
            $response,
            static fn(Request $request) => Yii::$app->response->cookies->add(
                new Cookie(['name' => 'theme', 'value' => 'dark;blue+1']),
            ),
        );

        $cookie = explode(';', (string) $response->header('Set-Cookie'), 2)[0];

        Assert::same(
            $this->read(
                FakeExchange::for('/get', headers: ['cookie' => [$cookie]]),
                static fn(Request $request): mixed => $request->getCookies()->getValue('theme'),
            ),
            'dark;blue+1',
            'Signed value must survive the round trip.',
        );
    }

    /**
     * @param non-empty-string $method
     */
    #[DataSet(['POST', 'Application/X-WWW-Form-Urlencoded; charset=UTF-8'], 'mixed case with charset')]
    #[DataSet(['PUT', 'application/x-www-form-urlencoded'], 'PUT')]
    #[DataSet(['QUERY', 'application/x-www-form-urlencoded'], 'QUERY')]
    public function testFormBodyIsParsedForAnyMethod(string $method, string $contentType): void
    {
        $actual = $this->read(
            FakeExchange::for('/probe', $method, ['content-type' => [$contentType]], 'name=Alice&tags%5B%5D=a'),
            static fn(Request $request): array => [$request->getMethod(), $request->getBodyParams()],
        );

        Assert::same(
            $actual,
            [$method, ['name' => 'Alice', 'tags' => ['a']]],
            'Content type must decide how the body is parsed.',
        );
    }

    public function testJsonBodyReachesTheConfiguredParser(): void
    {
        $actual = $this->read(
            FakeExchange::for('/probe', 'POST', ['content-type' => ['application/json']], '{"a":{"b":1}}'),
            static fn(Request $request): mixed => $request->getBodyParams(),
        );

        Assert::same(
            $actual,
            ['a' => ['b' => 1]],
            'Body must be parsed by the configured parser.',
        );
    }

    public function testMultipartFileIsReadNextToAField(): void
    {
        $contents = "line one\nline two\n";
        $path = sys_get_temp_dir() . '/' . uniqid('rapira', true);

        file_put_contents($path, $contents);

        try {
            $actual = $this->read(
                FakeExchange::for(
                    '/probe',
                    'POST',
                    ['content-type' => ['multipart/form-data; boundary=parity']],
                    new Multipart(
                        [new FormField('title', 'Quarterly report', [])],
                        [
                            new HostUploadedFile(
                                'attachment',
                                'report.txt',
                                'text/plain',
                                [],
                                $path,
                                strlen($contents),
                            ),
                        ],
                    ),
                ),
                static function (Request $request): array {
                    $file = UploadedFile::getInstanceByName('attachment');

                    return [
                        $request->getBodyParams(),
                        $file?->name,
                        $file?->type,
                        $file?->size,
                        $file?->error,
                    ];
                },
            );
        } finally {
            unlink($path);
        }

        Assert::same(
            $actual,
            [['title' => 'Quarterly report'], 'report.txt', 'text/plain', strlen($contents), UPLOAD_ERR_OK],
            'File and field must both be available.',
        );
    }

    public function testUrlsAreGeneratedWithoutScriptName(): void
    {
        $actual = $this->read(
            FakeExchange::for('/list?filter=a%20b'),
            static fn(Request $request): array => [
                $request->getQueryString(),
                $request->getQueryParams(),
                $request->getScriptUrl(),
                Url::to(['/item/view', 'id' => 42]),
                Url::to(['/item/view', 'id' => 42], true),
            ],
        );

        Assert::same(
            $actual,
            [
                'filter=a%20b',
                ['filter' => 'a b'],
                '',
                '/item/view?id=42',
                'http://localhost:8080/item/view?id=42',
            ],
            'Host reports no script name in this mode.',
        );
    }

    /**
     * Serves the exchange and returns what the action read from the request.
     *
     * @param FakeExchange $exchange Exchange to serve.
     * @param callable(Request): mixed $read Reads the request.
     */
    private function read(FakeExchange $exchange, callable $read): mixed
    {
        $actual = null;

        $app = $this->application();

        $app->action = static function (ProbeApplication $app) use ($read, &$actual): string {
            Assert::instanceOf($app->request, Request::class, 'Application must use the bridge request.');

            $actual = $read($app->request);

            return 'probe';
        };

        $this->dispatch($app, $exchange);

        Assert::same(
            $exchange->getBody(),
            'probe',
            'Request must be served.',
        );

        return $actual;
    }
}
