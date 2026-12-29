<?php

namespace Livewire\Mechanisms\HandleSynths;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Validate;
use Livewire\Form;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleComponents\ComponentContext;
use Livewire\Mechanisms\HandleComponents\Synthesizers\ArrayShapedSynth;
use Livewire\Mechanisms\HandleComponents\Synthesizers\CollectionSynth;
use Livewire\Mechanisms\HandleComponents\Synthesizers\Synth;
use Livewire\Selection;
use Tests\TestComponent;

class UnitTest extends \Tests\TestCase
{
    public function test_dehydrate_passes_primitives_through_unchanged()
    {
        $synths = app(HandleSynths::class);
        $context = new ComponentContext(new TestComponent);

        $this->assertSame(42, $synths->dehydrate(42, $context, ''));
        $this->assertSame('foo', $synths->dehydrate('foo', $context, ''));
        $this->assertTrue($synths->dehydrate(true, $context, ''));
        $this->assertNull($synths->dehydrate(null, $context, ''));
    }

    public function test_dehydrate_returns_a_synthetic_tuple_for_non_primitives()
    {
        $synths = app(HandleSynths::class);
        $context = new ComponentContext(new TestComponent);

        [$data, $meta] = $synths->dehydrate(collect([1, 2, 3]), $context, '');

        $this->assertSame([1, 2, 3], $data);
        $this->assertSame(CollectionSynth::$key, $meta['s']);
        $this->assertSame(Collection::class, $meta['class']);
    }

    public function test_hydrate_round_trips_a_collection()
    {
        $synths = app(HandleSynths::class);
        $context = new ComponentContext(new TestComponent);

        $original = collect([1, 2, 3]);

        $tuple = $synths->dehydrate($original, $context, '');
        $hydrated = $synths->hydrate($tuple, $context, '');

        $this->assertInstanceOf(Collection::class, $hydrated);
        $this->assertSame([1, 2, 3], $hydrated->all());
    }

    public function test_hydrate_passes_non_tuple_values_through_unchanged()
    {
        $synths = app(HandleSynths::class);
        $context = new ComponentContext(new TestComponent);

        $this->assertSame(42, $synths->hydrate(42, $context, ''));
        $this->assertSame('foo', $synths->hydrate('foo', $context, ''));
        $this->assertSame(['plain', 'array'], $synths->hydrate(['plain', 'array'], $context, ''));
    }

    public function test_find_resolves_a_synth_by_key()
    {
        $synths = app(HandleSynths::class);

        $synth = $synths->find(CollectionSynth::$key, new TestComponent);

        $this->assertInstanceOf(CollectionSynth::class, $synth);
    }

    public function test_find_resolves_a_synth_by_target_value()
    {
        $synths = app(HandleSynths::class);

        $synth = $synths->find(collect([1, 2, 3]), new TestComponent);

        $this->assertInstanceOf(CollectionSynth::class, $synth);
    }

    public function test_find_returns_null_for_an_unknown_key()
    {
        $synths = app(HandleSynths::class);

        $this->assertNull($synths->find('not-a-real-synth-key', new TestComponent));
    }

    public function test_register_synth_adds_a_synth_to_the_registry()
    {
        $synths = app(HandleSynths::class);

        $synths->registerSynth(CustomThingSynth::class);

        $synth = $synths->find(new CustomThing, new TestComponent);

        $this->assertInstanceOf(CustomThingSynth::class, $synth);
    }

    public function test_is_removal_recognises_the_removal_sentinel()
    {
        $synths = app(HandleSynths::class);

        $this->assertTrue($synths->isRemoval('__rm__'));
        $this->assertFalse($synths->isRemoval('rm'));
        $this->assertFalse($synths->isRemoval(null));
        $this->assertFalse($synths->isRemoval(''));
    }

    public function test_hydrate_blocks_denylisted_classes_via_the_security_policy()
    {
        $synths = app(HandleSynths::class);
        $context = new ComponentContext(new TestComponent);

        // A forged tuple whose meta declares a denylisted gadget class. The
        // SecurityPolicy denylist must fire before any synth instantiates it.
        $tuple = [['x' => 1], ['s' => 'arr', 'class' => \Symfony\Component\Process\Process::class]];

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('is not allowed to be instantiated');

        $synths->hydrate($tuple, $context, 'evil');
    }

    public function test_hydrate_property_update_blocks_denylisted_classes_via_the_security_policy()
    {
        $synths = app(HandleSynths::class);
        $context = new ComponentContext(new TestComponent);

        $tuple = [['x' => 1], ['s' => 'arr', 'class' => \Symfony\Component\Process\Process::class]];

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('is not allowed to be instantiated');

        $synths->hydratePropertyUpdate($tuple, $context, 'evil');
    }

    public function test_hydrate_property_update_validates_classes_before_skipping_array_shaped_synths()
    {
        $synths = app(HandleSynths::class);
        $context = new ComponentContext(new TestComponent);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('is not allowed to be instantiated');

        $synths->hydratePropertyUpdate([
            1,
            ['s' => 'arr', 'class' => \Symfony\Component\Process\Process::class],
        ], $context, 'evil');
    }

    /*
     * An update sends values without synthesizer meta — the browser strips
     * it. When the updated path sits ABOVE a synthesized value (updating
     * `data.section` when `data.section.row.tags` is a collection), the
     * nested values can only be reconstructed from the meta in the previous,
     * checksum-verified snapshot. See hydratePropertyUpdate().
     */

    public function test_hydrate_for_update_recursively_hydrates_nested_synthetic_values()
    {
        $synths = app(HandleSynths::class);
        $context = new ComponentContext(new TestComponent);
        $raw = ['data' => $synths->dehydrate([
            'section' => ['row' => ['tags' => collect(['a']), 'title' => 'Original']],
        ], $context, 'data')];

        $updated = $synths->hydrateForUpdate($raw, 'data.section', [
            'row' => ['tags' => ['a', 'b'], 'title' => 'Updated'],
        ], $context);

        $this->assertInstanceOf(Collection::class, $updated['row']['tags']);
        $this->assertSame(['a', 'b'], $updated['row']['tags']->all());
        $this->assertSame('Updated', $updated['row']['title']);
    }

    public function test_hydrate_for_update_leaves_children_without_snapshot_meta_alone()
    {
        $synths = app(HandleSynths::class);
        $context = new ComponentContext(new TestComponent);
        $raw = ['data' => $synths->dehydrate([
            'section' => ['tags' => collect(['a'])],
        ], $context, 'data')];

        $updated = $synths->hydrateForUpdate($raw, 'data.section', [
            'tags' => ['a'],
            'brandNew' => ['some' => 'array'],
        ], $context);

        $this->assertInstanceOf(Collection::class, $updated['tags']);
        $this->assertSame(['some' => 'array'], $updated['brandNew']);
    }

    public function test_hydrate_for_update_leaves_collection_children_replaced_with_scalars_alone()
    {
        $synths = app(HandleSynths::class);
        $context = new ComponentContext(new TestComponent);

        $raw = ['data' => $synths->dehydrate([
            'section' => ['tags' => collect(['a']), 'other' => collect(['b'])],
        ], $context, 'data')];

        $updated = $synths->hydrateForUpdate($raw, 'data.section', [
            'tags' => 1,
            'other' => ['b'],
        ], $context);

        $this->assertSame(1, $updated['tags']);
        $this->assertInstanceOf(Collection::class, $updated['other']);
    }

    public function test_hydrate_for_update_leaves_stdclass_children_replaced_with_scalars_alone()
    {
        $synths = app(HandleSynths::class);
        $context = new ComponentContext(new TestComponent);

        $raw = ['data' => $synths->dehydrate([
            'section' => [
                'item' => (object) ['name' => 'a'],
                'other' => (object) ['name' => 'b'],
            ],
        ], $context, 'data')];

        $updated = $synths->hydrateForUpdate($raw, 'data.section', [
            'item' => 1,
            'other' => ['name' => 'b'],
        ], $context);

        $this->assertSame(1, $updated['item']);
        $this->assertInstanceOf(\stdClass::class, $updated['other']);
        $this->assertSame('b', $updated['other']->name);
    }

    public function test_hydrate_for_update_leaves_top_level_array_shaped_values_replaced_with_scalars_alone()
    {
        $synths = app(HandleSynths::class);
        $context = new ComponentContext(new TestComponent);

        $collection = ['item' => $synths->dehydrate(collect(['a']), $context, 'item')];
        $stdClass = ['item' => $synths->dehydrate((object) ['name' => 'a'], $context, 'item')];

        $this->assertSame(1, $synths->hydrateForUpdate($collection, 'item', 1, $context));
        $this->assertSame(1, $synths->hydrateForUpdate($stdClass, 'item', 1, $context));
        $this->assertNull($synths->hydrateForUpdate($collection, 'item', null, $context));
    }

    public function test_hydrate_for_update_still_applies_scalar_shaped_synths()
    {
        $synths = app(HandleSynths::class);
        $context = new ComponentContext(new TestComponent);

        $raw = ['date' => $synths->dehydrate(Carbon::parse('2026-01-01'), $context, 'date')];
        $updated = $synths->hydrateForUpdate($raw, 'date', '2026-08-29T12:00:00+00:00', $context);

        $this->assertInstanceOf(Carbon::class, $updated);
        $this->assertSame('2026-08-29T12:00:00+00:00', $updated->format(\DateTimeInterface::ATOM));
    }

    public function test_userland_array_shaped_synths_can_allow_scalar_replacements()
    {
        $synths = app(HandleSynths::class);
        $synths->registerSynth(CustomThingSynth::class);
        $context = new ComponentContext(new TestComponent);

        $raw = ['thing' => $synths->dehydrate(new CustomThing('original'), $context, 'thing')];

        $this->assertSame(1, $synths->hydrateForUpdate($raw, 'thing', 1, $context));
    }

    public function test_unmarked_userland_synths_keep_hydrating_non_array_updates()
    {
        $synths = app(HandleSynths::class);
        $synths->registerSynth(ScalarFriendlyThingSynth::class);
        $context = new ComponentContext(new TestComponent);

        $raw = ['thing' => $synths->dehydrate(new ScalarFriendlyThing('original'), $context, 'thing')];
        $updated = $synths->hydrateForUpdate($raw, 'thing', 1, $context);

        $this->assertInstanceOf(ScalarFriendlyThing::class, $updated);
        $this->assertSame(1, $updated->value);
    }

    public function test_hydrate_for_update_passes_nested_removals_through_untouched()
    {
        $synths = app(HandleSynths::class);
        $context = new ComponentContext(new TestComponent);

        $raw = ['data' => $synths->dehydrate([
            'section' => ['tags' => collect(['a']), 'other' => collect(['b'])],
        ], $context, 'data')];

        $updated = $synths->hydrateForUpdate($raw, 'data.section', [
            'tags' => '__rm__',
            'other' => ['b'],
        ], $context);

        $this->assertSame('__rm__', $updated['tags']);
        $this->assertInstanceOf(Collection::class, $updated['other']);
    }

    public function test_hydrate_for_update_leaves_already_hydrated_children_alone()
    {
        $synths = app(HandleSynths::class);
        $context = new ComponentContext(new TestComponent);
        $raw = ['data' => $synths->dehydrate([
            'section' => ['tags' => collect(['a'])],
        ], $context, 'data')];
        $tags = collect(['a', 'b']);

        $updated = $synths->hydrateForUpdate($raw, 'data.section', ['tags' => $tags], $context);

        $this->assertSame($tags, $updated['tags']);
    }

    public function test_hydrate_for_update_runs_the_security_policy_over_nested_meta()
    {
        $synths = app(HandleSynths::class);
        $context = new ComponentContext(new TestComponent);
        $raw = ['data' => [[
            'section' => [[
                'nested' => [['x' => 1], ['s' => 'arr', 'class' => \Symfony\Component\Process\Process::class]],
            ], ['s' => 'arr']],
        ], ['s' => 'arr']]];

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('is not allowed to be instantiated');

        $synths->hydrateForUpdate($raw, 'data.section', ['nested' => ['x' => 2]], $context);
    }

    public function test_hydrate_for_update_only_reads_nested_meta_from_synths_that_hydrate_children()
    {
        $synths = app(HandleSynths::class);
        $synths->registerSynth(ScalarFriendlyThingSynth::class);
        $context = new ComponentContext(new TestComponent);
        $raw = ['thing' => $synths->dehydrate(
            new ScalarFriendlyThing(['', ['s' => 'clctn', 'class' => Collection::class]]), $context, 'thing'
        )];

        $this->assertSame([1], $synths->hydrateForUpdate($raw, 'thing.value', [1], $context));
    }

    /*
     * Typed public properties whose synthesizer knows how to initialize
     * them (an initialize() method on the synth) spring to life
     * automatically: `public Selection $selection` needs no mount()
     * assignment. See initializeProperties().
     */

    public function test_a_typed_selection_property_is_automatically_initialized()
    {
        Livewire::test(new class extends TestComponent {
            public Selection $selection;
        })
        ->assertSet('selection', fn ($selection) => $selection instanceof Selection && $selection->isEmpty())
        ;
    }

    public function test_a_selection_subclass_is_initialized_as_the_subclass()
    {
        Livewire::test(new class extends TestComponent {
            public InitializableSelectionSubclass $selection;
        })
        ->assertSet('selection', fn ($selection) => $selection instanceof InitializableSelectionSubclass)
        ;
    }

    public function test_a_mount_assignment_is_never_clobbered()
    {
        Livewire::test(new class extends TestComponent {
            public Selection $selection;

            public function mount()
            {
                $this->selection = new Selection(['9']);
            }
        })
        ->assertSet('selection', fn ($selection) => $selection->keys() === ['9'])
        ;
    }

    public function test_a_typed_form_object_initializes_through_the_shared_scan()
    {
        Livewire::test(new class extends TestComponent {
            public InitializableFormStub $form;
        })
        ->assertSetStrict('form.title', '')
        ->set('form.title', 'Some title')
        ->assertSetStrict('form.title', 'Some title')
        ;
    }

    public function test_untyped_and_builtin_properties_are_untouched()
    {
        Livewire::test(new class extends TestComponent {
            public $plain;

            public string $string = 'default';

            public Selection $selection;
        })
        ->assertSetStrict('plain', null)
        ->assertSetStrict('string', 'default')
        ->assertSet('selection', fn ($selection) => $selection instanceof Selection)
        ;
    }
}

class InitializableSelectionSubclass extends Selection
{
    //
}

class InitializableFormStub extends Form
{
    #[Validate('required')]
    public $title = '';
}

class CustomThing
{
    public function __construct(public string $value = 'default') {}
}

class CustomThingSynth extends Synth implements ArrayShapedSynth
{
    public static $key = 'custom-thing';

    public static function match($target)
    {
        return $target instanceof CustomThing;
    }

    public function dehydrate($target)
    {
        return [['value' => $target->value], []];
    }

    public function hydrate($value)
    {
        return new CustomThing($value['value']);
    }
}

class ScalarFriendlyThing
{
    public function __construct(public mixed $value) {}
}

class ScalarFriendlyThingSynth extends Synth
{
    public static $key = 'scalar-friendly-thing';

    public static function match($target)
    {
        return $target instanceof ScalarFriendlyThing;
    }

    public function dehydrate($target)
    {
        return [['value' => $target->value], []];
    }

    public function hydrate($value)
    {
        return new ScalarFriendlyThing($value);
    }
}
