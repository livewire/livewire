<?php

namespace Livewire\Features\SupportValidation;

use Livewire\Drawer\Utils;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\ViewErrorBag;
use Livewire\ComponentHook;
use function Livewire\on;

class SupportValidation extends ComponentHook
{
    public static $view;

    public static function provide()
    {
        static::$view = null;

        on('flush-state', function () {
            static::$view = null;
        });
    }

    public function hydrate($memo)
    {
        $this->component->setErrorBag(
            $memo['errors'] ?? []
        );
    }

    public function render($view, $data)
    {
        $errors = $this->viewErrorBag();

        $revert = Utils::shareWithViews('errors', $errors);

        return function () use ($revert) {
            // After the component has rendered, let's revert our global
            // sharing of the "errors" variable with blade views...
            $revert();
        };
    }

    public function renderIsland($name, $view, $data)
    {
        $errors = $this->viewErrorBag();

        $revert = Utils::shareWithViews('errors', $errors);

        return function () use ($revert) {
            $revert();
        };
    }

    public function dehydrate($context)
    {
        $errors = $this->component->getErrorBag()->toArray();

        // Only persist errors that were born from properties on the component
        // and not from custom validators (Validator::make) that were run.
        $context->addMemo('errors', collect($errors)
            ->filter(function ($value, $key) {
                return Utils::hasProperty($this->component, $key);
            })
            ->toArray()
        );
    }

    public function exception($e, $stopPropagation)
    {
        if (! $e instanceof ValidationException) return;

        $this->component->setErrorBag($e->validator->errors());

        $stopPropagation();
    }

    protected function viewErrorBag(): ViewErrorBag
    {
        $view = static::$view ??= app('view');

        $previouslySharedErrors = $view->getShared()['errors'] ?? null;

        $errors = $previouslySharedErrors instanceof ViewErrorBag
            ? clone $previouslySharedErrors
            : new ViewErrorBag;

        return $errors->put('default', $this->component->getErrorBag());
    }
}

