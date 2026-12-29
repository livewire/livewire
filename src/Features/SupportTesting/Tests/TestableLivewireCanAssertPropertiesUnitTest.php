<?php

namespace Livewire\Features\SupportTesting\Tests;

use Livewire\Livewire;
use Tests\TestComponent;

class TestableLivewireCanAssertPropertiesUnitTest extends \Tests\TestCase
{
    public function test_can_assert_basic_property_value()
    {
        Livewire::test(PropertyTestingComponent::class)
            ->assertSetStrict('foo', 'bar')
            ->set('foo', 'baz')
            ->assertSetStrict('foo', 'baz');
    }

    public function test_can_assert_computed_property_value()
    {
        Livewire::test(PropertyTestingComponent::class)
            ->assertSetStrict('bob', 'lob');
    }

    public function test_swallows_property_not_found_exceptions()
    {
        Livewire::test(PropertyTestingComponent::class)
            ->assertSetStrict('nonExistentProperty', null);
    }

    public function test_throws_non_property_not_found_exceptions()
    {
        $this->markTestSkipped('In V2 computed properties are "LAZY", what should we do in V3?');

        $this->expectException(\Exception::class);

        Livewire::test(ComputedPropertyWithExceptionTestingComponent::class)
            ->assertSetStrict('throwsException', null);
    }
}

class PropertyTestingComponent extends TestComponent
{
    public $foo = 'bar';

    public function getBobProperty()
    {
        return 'lob';
    }
}

class ComputedPropertyWithExceptionTestingComponent extends TestComponent
{
    public function getThrowsExceptionProperty()
    {
        throw new \Exception('Test exception');
    }
}
