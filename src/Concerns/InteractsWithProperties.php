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

        // Build a tree of the excluded property paths so nested paths
        // like "items.foo" exclude only that branch, mirroring reset().
        // A null leaf means the whole property is excluded.
        $excluded = [];

        foreach ($properties as $property) {
            $segments = explode('.', (string) $property);
            $node = &$excluded;

            foreach ($segments as $index => $segment) {
                if ($index === count($segments) - 1) {
                    $node[$segment] = null;
                    break;
                }

                if (array_key_exists($segment, $node) && $node[$segment] === null) {
                    // A parent path is already fully excluded.
                    break;
                }

                $node[$segment] ??= [];
                $node = &$node[$segment];
            }

            unset($node);
        }

        $allKeys = array_keys($this->all());

        $hasKeysToReset = false;

        foreach ($allKeys as $key) {
            if (! array_key_exists($key, $excluded) || $excluded[$key] !== null) {
                $hasKeysToReset = true;
                break;
            }
        }

        if (! $hasKeysToReset) {
            return;
        }

        $freshInstance = new static;
        $keysToReset = [];

        $childValue = function ($value, $key) {
            if (is_array($value)) {
                return array_key_exists($key, $value) ? $value[$key] : null;
            }

            if (is_object($value)) {
                return isset($value->{$key}) ? $value->{$key} : null;
            }

            return null;
        };

        // Collect the sibling paths around each excluded branch. Keys are
        // taken from both the current and the fresh (default) value so
        // dynamically added keys are reset and deleted keys stay deleted
        // when they are the excluded branch.
        $collect = function ($prefix, array $excludedTree, $current, $fresh) use (&$collect, &$keysToReset, $childValue) {
            $keys = [];

            foreach ([$current, $fresh] as $value) {
                if ($value instanceof Form) {
                    $valueKeys = array_keys($value->all());
                } elseif (is_array($value)) {
                    $valueKeys = array_keys($value);
                } elseif (is_object($value)) {
                    $valueKeys = array_keys(get_object_vars($value));
                } else {
                    continue;
                }

                foreach ($valueKeys as $valueKey) {
                    if (! in_array($valueKey, $keys, true)) {
                        $keys[] = $valueKey;
                    }
                }
            }

            foreach ($keys as $key) {
                $path = $prefix.'.'.$key;

                if (! array_key_exists($key, $excludedTree)) {
                    $keysToReset[] = $path;
                } elseif ($excludedTree[$key] !== null) {
                    $collect($path, $excludedTree[$key], $childValue($current, $key), $childValue($fresh, $key));
                }
            }
        };

        foreach ($allKeys as $key) {
            if (! array_key_exists($key, $excluded)) {
                $keysToReset[] = $key;
            } elseif ($excluded[$key] !== null) {
                $collect(
                    (string) $key,
                    $excluded[$key],
                    isset($this->{$key}) ? $this->{$key} : null,
                    isset($freshInstance->{$key}) ? $freshInstance->{$key} : null
                );
            }
        }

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
