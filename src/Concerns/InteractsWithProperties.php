<?php

namespace Livewire\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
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

        // Also sort the paths so that parents are handled before their children,
        // letting an excluded parent take priority over any of its nested keys...
        sort($properties);

        $resettable = $this->all();

        $defaults = (new \ReflectionClass($this))->getDefaultProperties();

        foreach ($properties as $path) {
            $segments = explode('.', $path);

            $key = array_shift($segments);

            // A form resets its own nested properties. It needs all of its paths in
            // a single call, as anything we don't pass to it will be reset...
            if ($segments !== [] && ($resettable[$key] ?? null) instanceof Form) {
                $formProperties = preg_filter("/^{$key}\./", '', $properties);

                $resettable[$key]->resetExcept($formProperties);

                // Remove the form here so it will not be fully reset below.
                unset($resettable[$key]);
            }

            foreach ($segments as $segment) {
                $value = $resettable[$key] ?? null;

                // Replace the parent with its children so they may be reset one at
                // a time. Any default keys that have since been removed are
                // added to the list too, so that they get restored.
                if (is_array($value)) {
                    $default = data_get($defaults, $key);

                    if (is_array($default)) {
                        $value += $default;
                    }

                    unset($resettable[$key]);

                    $resettable += Arr::prependKeysWith($value, "{$key}.");
                }

                $key .= ".{$segment}";
            }

            unset($resettable[$path]);
        }

        $keysToReset = array_keys($resettable);

        if ($keysToReset === []) {
            return;
        }

        $this->reset($keysToReset);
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
