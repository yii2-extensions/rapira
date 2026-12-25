<?php

declare(strict_types=1);

use Testo\Application\Config\{ApplicationConfig, FinderConfig, SuiteConfig};
use yii2\extensions\rapira\tests\support\{FunctionMocks, StrictTestPlugin};

// Testo has no bootstrap option: the Yii constants, the `Yii` class, and the function mocks load before discovery.
require_once __DIR__ . '/tests/support/bootstrap.php';

FunctionMocks::load();

return new ApplicationConfig(
    src: ['src'],
    suites: [
        new SuiteConfig(
            name: 'Rapira',
            location: new FinderConfig(
                include: ['tests'],
                exclude: ['tests/support'],
            ),
        ),
    ],
    plugins: [new StrictTestPlugin()],
);
