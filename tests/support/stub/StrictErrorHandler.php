<?php

declare(strict_types=1);

namespace yii2\extensions\rapira\tests\support\stub;

use yii2\extensions\psrbridge\http\ErrorHandler;

use function is_callable;
use function restore_error_handler;
use function set_error_handler;

/**
 * Reports each PHP error to the handler that was active before the application, and then handles it as the bridge does.
 *
 * Yii turns a PHP error into an exception without calling the previous handler, which would hide a warning raised while
 * a request is handled from the test.
 */
final class StrictErrorHandler extends ErrorHandler
{
    /**
     * PHP error handler replaced by this one.
     */
    private mixed $previous = null;

    public function handleError($code, $message, $file, $line): bool
    {
        if (is_callable($this->previous)) {
            ($this->previous)($code, $message, $file, $line);
        }

        return parent::handleError($code, $message, $file, $line);
    }

    public function register(): void
    {
        $this->previous = set_error_handler(null);

        restore_error_handler();

        parent::register();
    }
}
