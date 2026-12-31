<?php

namespace Livewire\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Livewire\Drawer\Utils;
use Livewire\Form;

trait InteractsWithProperties
{
    public function hasProperty($prop)
    {
        return property_exists($this, Utils::beforeFirstDot($prop));
    }

    public function getPropertyValue($name)
    {
        $value = $this->{Utils::beforeFirstDot($name)};

        if (Utils::containsDots($name)) {
            return data_get($value, Utils::afterFirstDot($name));
        }

        return $value;
    }

    public function fill($values)
    {
        $publicProperties = array_keys($this->all());
        $model = $values instanceof Model ? $values : null;

        if ($model) $values = $model->toArray();

        foreach ($values as $key => $value) {
            if (! in_array(Utils::beforeFirstDot($key), $publicProperties)) continue;

            try {
                data_set($this, $key, $value);
            } catch (\TypeError $exception) {
                if (! $model) throw $exception;

                data_set($this, $key, $model->getAttribute($key));
            }
        }
    }

    public function reset(...$properties)
    {
        $properties = count($properties) && is_array($properties[0])
            ? $properties[0]
            : $properties;

        // Reset all
        if (empty($properties)) {
            $properties = array_keys($this->all());
        }

        $freshInstance = new static;

        foreach ($properties as $property) {
            $property = str($property);

            // Check if the property contains a dot which means it is actually on a nested object like a FormObject
            if (str($property)->contains('.')) {
                $propertyName = $property->afterLast('.');
                $objectName = $property->before('.');

                // form object reset
                if (is_subclass_of($this->{$objectName}, Form::class)) {
                    $this->{$objectName}->reset(Utils::afterFirstDot((string) $property));
                    continue;
                }

                $object = data_get($freshInstance, $objectName, null);

                if (is_object($object)) {
                    $isInitialized = (new \ReflectionProperty($object, (string) $propertyName))->isInitialized($object);
                } elseif (is_array($object)) {
                    $isInitialized = Arr::has($freshInstance->{$objectName}, Utils::afterFirstDot((string) $property));
                } else {
                    $isInitialized = false;
                }
            } else {
                // Form objects are typed and have no default, so they appear
                // uninitialized on a fresh instance. Reset their internal state
                // instead of unsetting the property.
                if (isset($this->{$property}) && is_subclass_of($this->{$property}, Form::class)) {
                    $this->{$property}->reset();
                    continue;
                }

                $isInitialized = (new \ReflectionProperty($freshInstance, (string) $property))->isInitialized($freshInstance);
            }

            // Handle resetting properties that are not initialized by default.
            if (! $isInitialized) {
                data_forget($this, (string) $property);
                continue;
            }

            data_set($this, $property, data_get($freshInstance, $property));
        }
    }

    public function resetExcept(...$properties)
    {
        if (count($properties) && is_array($properties[0])) {
            $properties = $properties[0];
        }

        // A trailing wildcard means the same thing as its parent...
        $properties = preg_replace('/\.\*$/', '', $properties);

        $resettable = $this->all();

        $paths = array_values(array_diff(array_keys($resettable), $properties));

        if (! array_filter($properties, fn ($property) => str_contains($property, '.'))) {
            if ($paths !== []) {
                $this->reset($paths);
            }

            return;
        }

        $defaults = ($this instanceof Form 
            ? new static($this->getComponent(), $this->getPropertyName()) 
            : new static
        )->all();

        // Current values, plus any default keys that have since been removed...
        $state = array_replace_recursive($defaults, $resettable);

        // "form.title" becomes ['form' => ['title' => ...]]...
        $tree = Arr::undot(array_flip($properties));

        // Reset each path as a whole, unless something inside it is excepted,
        // in which case we go one level deeper and check its children...
        $keysToReset = [];
        for ($i = 0; $i < count($paths); $i++) {
            $path = $paths[$i];

            // Only look inside when something in there is excepted...
            if (is_array(Arr::get($tree, $path))) {
                $nested = collect($properties)
                    ->filter(fn ($property) => Str::startsWith($property, "{$path}."))
                    ->map(fn ($property) => Str::after($property, "{$path}."))
                    ->all();

                $value = data_get($state, $path);

                // A form knows its own defaults, so let it handle its own paths...
                if ($value instanceof Form) {
                    $value->resetExcept($nested);

                    continue;
                }

                if (is_array($value) && Arr::hasAny($value, $nested)) {
                    $children = array_keys(Arr::prependKeysWith($value, "{$path}."));

                    array_push($paths, ...array_diff($children, $properties));

                    continue;
                }
            }

            $keysToReset[] = $path;
        }

        // Keys without a default were added at runtime, so they are removed...
        [$keysToReset, $keysToForget] = collect($keysToReset)->partition(fn ($key) => Arr::has($defaults, $key));

        $keysToForget->each(fn ($key) => data_forget($this, $key));

        if ($keysToReset->isNotEmpty()) {
            $this->reset($keysToReset->all());
        }
    }

    public function pull($properties = null)
    {
        $wantsASingleValue = is_string($properties);

        $properties = is_array($properties) ? $properties : func_get_args();

        $beforeReset = match (true) {
            empty($properties) => $this->all(),
            $wantsASingleValue => $this->getPropertyValue($properties[0]),
            default => $this->only($properties),
        };

        $this->reset($properties);

        return $beforeReset;
    }

    public function only($properties)
    {
        $results = [];

        foreach (is_array($properties) ? $properties : func_get_args() as $property) {
            $results[$property] = $this->hasProperty($property) ? $this->getPropertyValue($property) : null;
        }

        return $results;
    }

    public function except($properties)
    {
        $properties = is_array($properties) ? $properties : func_get_args();

        return array_diff_key($this->all(), array_flip($properties));
    }

    public function all()
    {
        return Utils::getPublicPropertiesDefinedOnSubclass($this);
    }
}
