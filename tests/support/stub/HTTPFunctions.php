<?php

declare(strict_types=1);

namespace yii2\extensions\rapira\tests\support\stub;

/**
 * Holds the PHP SAPI state that the mocked functions read and write during a test.
 */
final class HTTPFunctions
{
    /**
     * Native headers reported by `headers_list()`.
     *
     * @var list<string>
     */
    public static array $headers = [];

    /**
     * Whether `headers_sent()` reports that output reached the client.
     */
    public static bool $headersSent = false;

    /**
     * Values received by `ignore_user_abort()`.
     *
     * @var list<bool|null>
     */
    public static array $ignoreUserAbort = [];

    /**
     * Simulates `header_remove()` without arguments.
     */
    public static function header_remove(): void
    {
        self::$headers = [];
    }

    /**
     * Simulates `headers_list()`.
     *
     * @return list<string> Native headers set by the test.
     */
    public static function headers_list(): array
    {
        return self::$headers;
    }

    /**
     * Simulates `headers_sent()`, reporting `index.php:7` as the origin of the output.
     */
    public static function headers_sent(mixed &$file = null, mixed &$line = null): bool
    {
        $file = self::$headersSent ? 'index.php' : '';
        $line = self::$headersSent ? 7 : 0;

        return self::$headersSent;
    }

    /**
     * Simulates `ignore_user_abort()` and records the received value.
     */
    public static function ignore_user_abort(bool|null $enable): int
    {
        self::$ignoreUserAbort[] = $enable;

        return 0;
    }

    /**
     * Restores the state of a request without native headers or output.
     */
    public static function reset(): void
    {
        self::$headers = [];
        self::$headersSent = false;
        self::$ignoreUserAbort = [];
    }
}
