<?php

declare(strict_types=1);

namespace yii2\extensions\rapira\tests\support;

use Xepozz\InternalMocker\{Mocker, MockerState};
use yii2\extensions\rapira\tests\support\stub\HTTPFunctions;

/**
 * Loads the function mocks that replace PHP SAPI state in the runner and in the bridge emitter.
 *
 * PHP binds an unqualified function call the first time it runs, so `testo.php` loads the mocks before any source code.
 */
final class FunctionMocks
{
    /**
     * Loads configured function mocks and snapshots their initial state.
     */
    public static function load(): void
    {
        $mocks = [
            [
                'namespace' => 'yii2\extensions\psrbridge\emitter',
                'name' => 'headers_sent',
                'function' => static fn(mixed &$file = null, mixed &$line = null): bool => HTTPFunctions::headers_sent(
                    $file,
                    $line,
                ),
            ],
            [
                'namespace' => 'yii2\extensions\rapira',
                'name' => 'header_remove',
                'function' => static fn(string|null $name = null) => HTTPFunctions::header_remove(),
            ],
            [
                'namespace' => 'yii2\extensions\rapira',
                'name' => 'headers_list',
                'function' => static fn(): array => HTTPFunctions::headers_list(),
            ],
            [
                'namespace' => 'yii2\extensions\rapira',
                'name' => 'headers_sent',
                'function' => static fn(mixed &$file = null, mixed &$line = null): bool => HTTPFunctions::headers_sent(
                    $file,
                    $line,
                ),
            ],
            [
                'namespace' => 'yii2\extensions\rapira',
                'name' => 'ignore_user_abort',
                'function' => static fn(bool|null $enable): int => HTTPFunctions::ignore_user_abort($enable),
            ],
            [
                'namespace' => 'yii2\extensions\rapira',
                'name' => 'ob_end_clean',
                'function' => static fn(): bool => HTTPFunctions::ob_end_clean(),
            ],
        ];

        $mocker = new Mocker();

        $mocker->load($mocks);

        MockerState::saveState();
    }
}
