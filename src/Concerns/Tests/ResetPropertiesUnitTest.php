<?php

namespace Livewire\Concerns\Tests;

use Livewire\Livewire;
use Tests\TestComponent;

class ResetPropertiesUnitTest extends \Tests\TestCase
{
    public function test_can_reset_properties()
    {
        Livewire::test(ResetPropertiesComponent::class)
            ->assertSetStrict('foo', 'bar')
            ->assertSetStrict('bob', 'lob')
            ->assertSetStrict('mwa', 'hah')
            ->set('foo', 'baz')
            ->set('bob', 'law')
            ->set('mwa', 'aha')
            ->assertSetStrict('foo', 'baz')
            ->assertSetStrict('bob', 'law')
            ->assertSetStrict('mwa', 'aha')
            // Reset all.
            ->call('resetAll')
            ->assertSetStrict('foo', 'bar')
            ->assertSetStrict('bob', 'lob')
            ->assertSetStrict('mwa', 'hah')
            ->set('foo', 'baz')
            ->set('bob', 'law')
            ->set('mwa', 'aha')
            ->assertSetStrict('foo', 'baz')
            ->assertSetStrict('bob', 'law')
            ->assertSetStrict('mwa', 'aha')
            // Reset foo and bob.
            ->call('resetKeys', ['foo', 'bob'])
            ->assertSetStrict('foo', 'bar')
            ->assertSetStrict('bob', 'lob')
            ->assertSetStrict('mwa', 'aha')
            ->set('foo', 'baz')
            ->set('bob', 'law')
            ->set('mwa', 'aha')
            ->assertSetStrict('foo', 'baz')
            ->assertSetStrict('bob', 'law')
            ->assertSetStrict('mwa', 'aha')
            // Reset only foo.
            ->call('resetKeys', 'foo')
            ->assertSetStrict('foo', 'bar')
            ->assertSetStrict('bob', 'law')
            ->assertSetStrict('mwa', 'aha')
            ->set('foo', 'baz')
            ->set('bob', 'law')
            ->set('mwa', 'aha')
            ->assertSetStrict('foo', 'baz')
            ->assertSetStrict('bob', 'law')
            ->assertSetStrict('mwa', 'aha')
            // Reset all except foo.
            ->call('resetKeysExcept', 'foo')
            ->assertSetStrict('foo', 'baz')
            ->assertSetStrict('bob', 'lob')
            ->assertSetStrict('mwa', 'hah')
            ->set('foo', 'baz')
            ->set('bob', 'law')
            ->set('mwa', 'aha')
            ->assertSetStrict('foo', 'baz')
            ->assertSetStrict('bob', 'law')
            ->assertSetStrict('mwa', 'aha')
            // Reset all except foo and bob.
            ->call('resetKeysExcept', ['foo', 'bob'])
            ->assertSetStrict('foo', 'baz')
            ->assertSetStrict('bob', 'law')
            ->assertSetStrict('mwa', 'hah')
            // Reset all except all
            ->call('resetKeysExcept', ['foo', 'bob', 'mwa', 'notSet', 'nullProp', 'pullResult'])
            ->assertSetStrict('foo', 'baz')
            ->assertSetStrict('bob', 'law')
            ->assertSetStrict('mwa', 'hah');
    }

    public function test_can_reset_unset_properties()
    {
        $component = Livewire::test(ResetPropertiesComponent::class)
            ->set('notSet', 1)
            ->assertSetStrict('notSet', 1)
            // Reset only notSet.
            ->call('resetKeys', 'notSet');

        $this->assertFalse(isset($component->notSet));
    }

    public function test_can_reset_null_properties()
    {
        $component = Livewire::test(ResetPropertiesComponent::class)
            ->set('nullProp', 1)
            ->assertSetStrict('nullProp', 1)
            // Reset only nullProp.
            ->call('resetKeys', 'nullProp')
            ->assertSetStrict('nullProp', null);

        $this->assertTrue(is_null($component->nullProp));
    }

    public function test_can_reset_array_properties()
    {
        $component = Livewire::test(ResetPropertiesComponent::class)
            ->set('arrayProp', ['bar'])
            ->assertSetStrict('arrayProp', ['bar'])
            ->call('resetKeys', 'arrayProp');

        $this->assertTrue($component->arrayProp === []);
    }

    public function test_can_reset_nested_array_properties()
    {
        $component = Livewire::test(ResetPropertiesComponent::class)
            ->set('nestedArrayProp.foo', 'bar')
            ->assertSetStrict('nestedArrayProp.foo', 'bar')
            ->call('resetKeys', 'nestedArrayProp.foo')
            ->assertSetStrict('nestedArrayProp.foo', '');
    }

    public function test_can_reset_dynamically_added_nested_array_key()
    {
        $component = Livewire::test(ResetPropertiesComponent::class)
            ->set('nestedArrayProp.newKey', 'dynamic')
            ->assertSetStrict('nestedArrayProp.newKey', 'dynamic')
            ->call('resetKeys', 'nestedArrayProp.newKey');

        $this->assertFalse(array_key_exists('newKey', $component->nestedArrayProp));
    }

    public function test_can_reset_nested_array_property_with_null_default()
    {
        Livewire::test(ResetPropertiesComponent::class)
            ->set('nestedArrayProp.nullValue', 'changed')
            ->assertSetStrict('nestedArrayProp.nullValue', 'changed')
            ->call('resetKeys', 'nestedArrayProp.nullValue')
            ->assertSetStrict('nestedArrayProp.nullValue', null);
    }

    public function test_can_pull_nested_array_property()
    {
        Livewire::test(ResetPropertiesComponent::class)
            ->set('nestedArrayProp.foo', 'bar')
            ->assertSetStrict('nestedArrayProp.foo', 'bar')
            ->call('proxyPull', 'nestedArrayProp.foo')
            ->assertSetStrict('pullResult', 'bar')
            ->assertSetStrict('nestedArrayProp.foo', '');
    }

    public function test_can_reset_and_return_property_with_pull_method()
    {
        $component = Livewire::test(ResetPropertiesComponent::class)
            ->assertSetStrict('foo', 'bar')
            ->set('foo', 'baz')
            ->assertSetStrict('foo', 'baz')
            ->assertSetStrict('pullResult', null)
            ->call('proxyPull', 'foo')
            ->assertSetStrict('foo', 'bar')
            ->assertSetStrict('pullResult', 'baz');
    }

    public function test_can_pull_all_properties()
    {
        $component = Livewire::test(ResetPropertiesComponent::class)
            ->assertSetStrict('foo', 'bar')
            ->set('foo', 'baz')
            ->assertSetStrict('foo', 'baz')
            ->assertSetStrict('pullResult', null)
            ->call('proxyPull');

        $this->assertEquals('baz', $component->pullResult['foo']);
        $this->assertEquals('lob', $component->pullResult['bob']);
    }

    public function test_can_pull_some_properties()
    {
        $component = Livewire::test(ResetPropertiesComponent::class)
            ->assertSetStrict('foo', 'bar')
            ->set('foo', 'baz')
            ->assertSetStrict('foo', 'baz')
            ->assertSetStrict('pullResult', null)
            ->call('proxyPull', ['foo']);

        $this->assertEquals('baz', $component->pullResult['foo']);
        $this->assertFalse(array_key_exists('bob', $component->pullResult));
    }

    public function test_reset_except_nested_array_property()
    {
        Livewire::test(ResetPropertiesComponent::class)
            ->set('foo', 'baz')
            ->set('nestedArrayProp.foo', 'changed')
            ->set('nestedArrayProp.newKey', 'dynamic')
            ->call('resetKeysExcept', 'nestedArrayProp.foo')
            ->assertSetStrict('foo', 'bar')
            ->assertSetStrict('nestedArrayProp', ['foo' => 'changed', 'nullValue' => null]);
    }

    public function test_reset_except_keeps_null_value_nested_array_property()
    {
        Livewire::test(ResetPropertiesComponent::class)
            ->set('nestedArrayProp.foo', null)
            ->call('resetKeysExcept', 'nestedArrayProp.foo')
            ->assertSetStrict('nestedArrayProp.foo', null);
    }

    public function test_reset_except_nested_array_property_branch()
    {
        Livewire::test(ResetPropertiesComponent::class)
            ->set('nestedArrayProp.foo', ['bar' => 'changed'])
            ->set('nestedArrayProp.nullValue', 'changed')
            ->call('resetKeysExcept', 'nestedArrayProp.foo')
            ->assertSetStrict('nestedArrayProp.foo', ['bar' => 'changed'])
            ->assertSetStrict('nestedArrayProp.nullValue', null);
    }

    public function test_reset_except_preserves_nested_array_property_when_excluding_its_child()
    {
        Livewire::test(ResetPropertiesComponent::class)
            ->set('nestedArrayProp.foo', ['bar' => 'baz'])
            ->call('resetKeysExcept', 'nestedArrayProp.foo.bar')
            ->assertSetStrict('nestedArrayProp.foo', ['bar' => 'baz']);
    }

    public function test_reset_except_does_not_restore_missing_nested_array_property()
    {
        Livewire::test(ResetPropertiesComponent::class)
            ->set('nestedArrayProp', ['nullValue' => null])
            ->call('resetKeysExcept', 'nestedArrayProp.foo')
            ->assertSetStrict('nestedArrayProp', ['nullValue' => null]);
    }

    // This is for Laravel 10.x and 11.x related to stale nested references in `Arr::forget()`
    public function test_reset_except_handles_nested_and_top_level_exclusions_with_same_key()
    {
        Livewire::test(ResetPropertiesComponent::class)
            ->set('nestedArrayProp.foo', 'nested changed')
            ->set('nestedArrayProp.nullValue', 'nested null changed')
            ->set('foo', 'top-level changed')
            ->call('resetKeysExcept', ['nestedArrayProp.nullValue', 'foo'])
            ->assertSetStrict('nestedArrayProp.foo', '')
            ->assertSetStrict('nestedArrayProp.nullValue', 'nested null changed')
            ->assertSetStrict('foo', 'top-level changed');
    }
}

class ResetPropertiesComponent extends TestComponent
{
    public $foo = 'bar';

    public $bob = 'lob';

    public $mwa = 'hah';

    public int $notSet;

    public ?int $nullProp = null;

    public $pullResult = null;

    public array $arrayProp = [];

    public array $nestedArrayProp = [
        'foo' => '',
        'nullValue' => null,
    ];

    public function resetAll()
    {
        $this->reset();
    }

    public function resetKeys($keys)
    {
        $this->reset($keys);
    }

    public function resetKeysExcept($keys)
    {
        $this->resetExcept($keys);
    }

    public function proxyPull(...$args)
    {
        $this->pullResult = $this->pull(...$args);
    }
}
