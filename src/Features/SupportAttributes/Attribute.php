<?php

namespace Livewire\Features\SupportAttributes;

use Livewire\Component;

use function Livewire\store;

abstract class Attribute
{
    protected Component $component;

    protected $subTarget;

    protected $subName;

    protected AttributeLevel $level;

    protected $levelName;

    public function __boot($component, AttributeLevel $level, $name = null, $subName = null, $subTarget = null)
    {
        $this->component = $component;
        $this->subName = $subName;
        $this->subTarget = $subTarget;
        $this->level = $level;
        $this->levelName = $name;
    }

    public function getComponent()
    {
        return $this->component;
    }

    public function getSubTarget()
    {
        return $this->subTarget;
    }

    public function getSubName()
    {
        return $this->subName;
    }

    public function getLevel()
    {
        return $this->level;
    }

    public function getName()
    {
        return $this->levelName;
    }

    public function getValue()
    {
        if ($this->level !== AttributeLevel::PROPERTY) {
            throw new \Exception('Can\'t get the value of a non-property attribute.');
        }

        return data_get($this->component->all(), $this->levelName);
    }

    public function setValue($value, ?bool $nullable = false)
    {
        if ($this->level !== AttributeLevel::PROPERTY) {
            throw new \Exception('Can\'t set the value of a non-property attribute.');
        }

        if ($enum = $this->tryingToSetStringOrIntegerToEnum($value)) {
            if($nullable) {
                $value = $enum::tryFrom($value);
            }

            else {
                $value = $enum::from($value);
            }
        }

        data_set($this->component, $this->levelName, $value);
    }

    protected function tryingToSetStringOrIntegerToEnum($subject)
    {
        if (! is_string($subject) && ! is_int($subject)) return;

        $target = $this->subTarget ?? $this->component;

        $name = $this->subName ?? $this->levelName;

        $property = str($name)->before('.')->toString();

        $reflection = new \ReflectionProperty($target, $property);

        $type = $reflection->getType();

        // If the type is available, display its name
        if ($type instanceof \ReflectionNamedType) {
            $name = $type->getName();

            // If the type is a BackedEnum then return it's name
            if (is_subclass_of($name, \BackedEnum::class)) {
                return $name;
            }
        }

        return false;
    }

    public function storeSet($key, $value)
    {
        store($this->component)->set($key, $value);
    }

    public function storePush($key, $value, $iKey = null)
    {
        store($this->component)->push($key, $value, $iKey);
    }

    public function storeGet($key, $default = null)
    {
        return store($this->component)->get($key, $default);
    }

    public function storeFind($key, $iKey = null, $default = null)
    {
        return store($this->component)->find($key, $iKey, $default);
    }

    public function storeHas($key)
    {
        return store($this->component)->has($key);
    }
}
