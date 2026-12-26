<?php

declare(strict_types=1);

namespace yii2\extensions\rapira;

use Rapira\Mode;
use yii2\extensions\psrbridge\runtime\AbstractRuntime;

use function Rapira\{get_dispatcher, get_mode, get_version};
use function strtolower;

/**
 * Describes the Rapira server to a debugger.
 *
 * {@see Rapira::run()} registers it in every mode; applications do not construct it.
 */
final class Runtime extends AbstractRuntime
{
    /**
     * Returns the mode of the HTTP pool and, in `dispatcher` mode, the length of its queue.
     *
     * @return array{sections: array{Rapira: array<string, int|string>}} Values by label.
     */
    public function getDetails(): array
    {
        $mode = get_mode();

        $values = ['Mode' => strtolower($mode->name)];

        if ($mode === Mode::Dispatcher) {
            $values['Requests waiting for a worker'] = get_dispatcher()->getInfo()->pendingCount();
        }

        return ['sections' => ['Rapira' => $values]];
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
