<?php

namespace Livewire\Features\SupportAuthorization;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Arr;
use Livewire\Features\SupportAttributes\Attribute as LivewireAttribute;
use Livewire\Features\SupportJson\SupportJson;
use Livewire\ImplicitlyBoundMethod;

use function Illuminate\Support\enum_value;
use function Livewire\trigger;

#[\Attribute(\Attribute::IS_REPEATABLE | \Attribute::TARGET_METHOD)]
class BaseAuthorize extends LivewireAttribute
{
    use AuthorizesRequests;

    public function __construct(
        public \UnitEnum|string $ability,
        public array|string|null $argument = null,
    ) {}

    public function call(array $parameters, ?\Closure $returnEarly = null) : bool
    {
        // SupportJson already authorized this call before running the method...
        if ($returnEarly && $this->isJsonMethod()) return true;

        $authorized = false;

        try {
            $authorized = $this->runAuthorization($parameters);
        } catch (\Throwable $e) {
            $shouldPropagate = true;

            $stopPropagation = function () use (&$shouldPropagate) {
                $shouldPropagate = false;
            };

            // Indicates the caller is SupportJson which doesnt need exception()
            if (! $returnEarly && $this->isJsonMethod()) {
                SupportJson::setExceptionForMethod($e, $this->getName());

                return false;
            }

            trigger('exception', $this->component, $e, $stopPropagation);

            $shouldPropagate && throw $e;
        }

        // When the component's exception() hook stops propagation, return early,
        // the same as when $this->authorize() throws inside the method...
        if (! $authorized && $returnEarly) $returnEarly();

        return $authorized;
    }

    protected function runAuthorization($parameters) : bool
    {
        // Authorize defined gate or class name
        if (is_null($this->argument)) {
            $this->authorize($this->ability);

            return true;
        }

        // Resolve method dependencies lazily, then reuse them for multi-argument authorization checks...
        $methodDependencies = null;
        $resolveMethodDependencies = function () use (&$methodDependencies, $parameters): array {
            return $methodDependencies ??= ImplicitlyBoundMethod::resolveMethodDependencies(
                app(),
                [$this->component, $this->getName()],
                $parameters,
            );
        };

        // Resolve each argument (prioritize method parameters first, then component properties)
        $resolved = [];
        foreach (Arr::wrap($this->argument) as $arg) {
            $resolved[] = $this->resolveArgument($arg, $resolveMethodDependencies);
        }

        $this->authorize($this->ability, $resolved);

        return true;
    }

    protected function resolveArgument(string $arg, \Closure $resolveMethodDependencies): mixed
    {
        // Action that does not require a model, for example a 'create' action...
        if (class_exists($arg)) {
            return $arg;
        }

        // Try method parameter first (prioritized per rules)
        $methodArgument = Arr::first(
            (new \ReflectionMethod($this->component, $this->getName()))->getParameters(),
            fn (\ReflectionParameter $parameter) : bool => $parameter->getName() === $arg,
        );

        if ($methodArgument instanceof \ReflectionParameter) {
            $methodDependencies = $resolveMethodDependencies();

            return $methodDependencies['named'][$arg];
        }

        // Fall back to component property
        return data_get($this->component, $arg);
    }

    protected function parseAbilityAndArguments($ability, $arguments)
    {
        $ability = enum_value($ability);

        if (is_string($ability) && ! str_contains($ability, '\\')) {
            return [$ability, $arguments];
        }

        return [$this->normalizeGuessedAbilityName($this->getName()), $ability];
    }

    protected function isJsonMethod()
    {
        return SupportJson::isJsonMethod($this->component, $this->getName());
    }
}
