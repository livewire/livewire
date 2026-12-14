<?php

namespace Livewire\Exceptions;

class MaxNestingDepthExceededException extends \Exception
{
    public function __construct(string $path, int $maxDepth)
    {
        $message = "Property path [{$path}] exceeds the maximum nesting depth of {$maxDepth} levels. "
            . "You can configure this limit in config/livewire.php under 'payload.max_nesting_depth'.";

        parent::__construct($message);
    }

    public function report(): bool
    {
        return ! config('app.debug');
    }

    // In debug mode, let Laravel render the full error page.
    // In production, return a generic 419 to avoid leaking details.
    public function render($request)
    {
        if (config('app.debug')) return false;

        return response('', 419);
    }
}
