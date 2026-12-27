<?php

declare(strict_types=1);

namespace yii2\extensions\rapira;

use Rapira\Mode;
use yii2\extensions\psrbridge\runtime\{AbstractRuntime, RuntimeLogoInterface};

use function dirname;
use function file_get_contents;
use function Rapira\{get_dispatcher, get_mode, get_version};

/**
 * Describes the Rapira server to a debugger.
 *
 * {@see Rapira::run()} registers it in every mode; applications do not construct it.
 */
final class Runtime extends AbstractRuntime implements RuntimeLogoInterface
{
    /**
     * Returns, in `dispatcher` mode, that mode and the length of its queue.
     *
     * @return array{sections?: array{Rapira: array<string, int|string>}} Values by label; `[]` in the other modes.
     */
    public function getDetails(): array
    {
        // the panel already shows classic or worker as the mode; only the dispatcher adds something to it.
        if (get_mode() !== Mode::Dispatcher) {
            return [];
        }

        return [
            'sections' => [
                'Rapira' => [
                    'Pool mode' => 'dispatcher',
                    'Requests waiting for a worker' => get_dispatcher()->getInfo()->pendingCount(),
                ],
            ],
        ];
    }

    /**
     * Returns the logo of Rapira as an SVG document.
     */
    public function getLogo(): string
    {
        return (string) file_get_contents(dirname(__DIR__) . '/resources/logo.svg');
    }

    /**
     * Returns the display name of the server.
     */
    public function getName(): string
    {
        return 'Rapira';
    }

    /**
     * Returns the version of the Rapira server.
     */
    public function getVersion(): string
    {
        return get_version();
    }

    /**
     * Returns `false` in `classic` mode, where the runner also handles a PSR-7 request but serves only one.
     */
    public function isWorker(): bool
    {
        return get_mode() !== Mode::Classic;
    }
}
