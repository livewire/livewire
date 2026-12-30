<?php

namespace Livewire\Mechanisms\HandleSynths;

use Livewire\Component;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleComponents\HandleComponents;
use Livewire\Mechanisms\HandleComponents\Synthesizers\ArraySynth;
use Tests\TestCase;

class NativeSnapshotUnitTest extends TestCase
{
    public function test_native_snapshots_are_opt_in()
    {
        $this->assertFalse(app(HandleSynths::class)->usesNativeArraySnapshots());

        config()->set('livewire.native_array_snapshots', true);
        app(HandleSynths::class)->boot();

        $this->assertSame(extension_loaded('livewire_native_snapshots'), app(HandleSynths::class)->usesNativeArraySnapshots());
    }

    public function test_native_snapshots_match_stock_and_round_trip_an_update()
    {
        $this->requireExtension();
        $handler = app(HandleComponents::class);
        $component = Livewire::test(NativeSnapshotCart::class)->instance();
        $stock = $handler->snapshot($component);

        $this->enableExtension();
        $this->assertSame($stock, $handler->snapshot($component));

        Livewire::test(NativeSnapshotCart::class)
            ->set('items.0.quantity', 3)
            ->call('addItem')
            ->assertSet('items', [['id' => 17, 'quantity' => 3], ['id' => 42, 'quantity' => 1]])
            ->assertSee('2 items');
    }

    public function test_native_snapshots_preserve_shape_and_scalar_values()
    {
        $this->requireExtension();
        $data = ['rows' => [0 => ['ok' => true, 'n' => -0.0], 5 => ['value' => "mu\0lti", 'price' => 4.5]],
            'empty' => [], 'options' => ['x' => null, 'y' => false]];
        $packed = \livewire_native_pack_snapshot_data($data);
        $wanted = ['rows' => [[0 => [['ok' => true, 'n' => 0], ['s' => 'arr']],
            5 => [['value' => "mu\0lti", 'price' => 4.5], ['s' => 'arr']]], ['s' => 'arr']],
            'empty' => [[], ['s' => 'arr']], 'options' => [['x' => null, 'y' => false], ['s' => 'arr']]];
        $this->assertSame($wanted, $packed);

        $restored = \livewire_native_unpack_snapshot_data($packed);
        $expected = $data;
        $expected['rows'][0]['n'] = 0;
        $this->assertSame($expected, $restored);
        $this->assertSame(-0.0, $data['rows'][0]['n']);
    }

    public function test_native_snapshots_yield_to_object_synthesizers()
    {
        $this->requireExtension();
        $this->enableExtension();
        $this->assertNull(\livewire_native_pack_snapshot_data(['date' => new \DateTimeImmutable('2026-01-01')]));
        $this->assertNull(\livewire_native_unpack_snapshot_data(['state' => [[], ['s' => 'different']]]));

        $stock = Livewire::test(NativeSnapshotCart::class)->call('archive');
        $stock->call('addItem');
        $this->assertSame(['id' => 1], $stock->get('archived')->all());
    }

    public function test_native_snapshots_yield_to_custom_array_synthesizers()
    {
        $this->requireExtension();
        $this->enableExtension();
        Livewire::propertySynthesizer(NativeSnapshotCustomArraySynth::class);

        $this->assertFalse(app(HandleSynths::class)->usesNativeArraySnapshots());
        $component = Livewire::test(NativeSnapshotCart::class)->instance();
        $snapshot = app(HandleComponents::class)->snapshot($component);
        $this->assertSame('native_snapshot_test_array', $snapshot['data']['items'][1]['s']);
    }

    public function test_native_snapshots_yield_to_references_and_bounded_work()
    {
        $this->requireExtension();
        $reference = ['id' => 7];
        $data = ['ref' => &$reference];
        $this->assertNull(\livewire_native_pack_snapshot_data($data));
        $this->assertSame(['id' => 7], $reference);

        $deep = [];
        for ($i = 0; $i < 64; ++$i) $deep = [$deep];
        $this->assertNull(\livewire_native_pack_snapshot_data(['deep' => $deep]));
        $this->assertNull(\livewire_native_pack_snapshot_data(['large' => array_fill(0, 131072, 1)]));
    }

    private function requireExtension()
    {
        if (! extension_loaded('livewire_native_snapshots')) $this->markTestSkipped('Native snapshot extension is unavailable.');
    }

    private function enableExtension()
    {
        config()->set('livewire.native_array_snapshots', true);
        $synths = app(HandleSynths::class);
        $synths->boot();
        $this->assertTrue($synths->usesNativeArraySnapshots());
    }
}

class NativeSnapshotCart extends Component
{
    public array $items = [['id' => 17, 'quantity' => 1]];

    public $archived = null;

    public function addItem()
    {
        $this->items[] = ['id' => 42, 'quantity' => 1];
    }

    public function archive()
    {
        $this->archived = collect(['id' => 1]);
    }

    public function render()
    {
        return '<div>{{ count($items) }} items</div>';
    }
}

class NativeSnapshotCustomArraySynth extends ArraySynth
{
    public static $key = 'native_snapshot_test_array';
}
